<?php
require_once 'auth.php';
require_once 'razorpay-config.php';

// Redirect if not logged in or not school admin
if (!isLoggedIn() || $_SESSION['user_type'] !== 'school_admin') {
    header("Location: dashboard.php");
    exit();
}

$success_message = '';
$error_message = '';

// Get registration ID from URL
$registration_id = isset($_GET['registration_id']) ? intval($_GET['registration_id']) : 0;

// Verify registration belongs to this user's school
function verifyRegistrationAccess($registration_id, $user_id) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT sr.*, s.school_name, s.school_code 
            FROM school_registrations sr
            JOIN school_teachers st ON sr.school_id = st.school_id
            JOIN schools s ON sr.school_id = s.school_id
            WHERE sr.registration_id = ? AND st.user_id = ? AND st.is_active = 1
            LIMIT 1
        ");
        $stmt->execute([$registration_id, $user_id]);
        return $stmt->fetch();
    } catch(PDOException $e) {
        return null;
    }
}

// Get payment history for registration
function getPaymentHistory($registration_id) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM payments 
            WHERE registration_id = ? 
            ORDER BY payment_date DESC
        ");
        $stmt->execute([$registration_id]);
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        return [];
    }
}

// Handle payment form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'initiate_payment') {
        $payment_method = $_POST['payment_method'] ?? '';
        $gateway_type = $_POST['gateway_type'] ?? 'razorpay';
        
        if (empty($payment_method)) {
            $error_message = 'Please select a payment method';
        } else {
            $registration = verifyRegistrationAccess($registration_id, $_SESSION['user_id']);
            if (!$registration) {
                $error_message = 'Invalid registration';
            } else {
                $payment_reference = 'CSI' . date('Ymd') . '-' . $registration_id . '-' . rand(1000, 9999);
                
                try {
                    $stmt = $pdo->prepare("
                        INSERT INTO payments (registration_id, payment_reference, payment_method, gateway_type, amount, payment_status, processed_by) 
                        VALUES (?, ?, ?, ?, ?, 'initiated', ?)
                    ");
                    $stmt->execute([
                        $registration_id,
                        $payment_reference,
                        $payment_method,
                        $gateway_type,
                        $registration['total_amount'],
                        $_SESSION['user_id']
                    ]);
                    
                    $payment_id = $pdo->lastInsertId();
                    
                    if ($payment_method === 'online' && $gateway_type === 'razorpay') {
                        // Create Razorpay Payment Link
                        $razorpay_response = createRazorpayPaymentLink($payment_reference, $registration['total_amount'], $registration);
                        if ($razorpay_response && isset($razorpay_response['short_url'])) {
                            // Update payment with Razorpay details
                            $stmt = $pdo->prepare("UPDATE payments SET gateway_payment_id = ? WHERE payment_id = ?");
                            $stmt->execute([$razorpay_response['id'], $payment_id]);
                            
                            // Redirect to Razorpay
                            header("Location: " . $razorpay_response['short_url']);
                            exit();
                        } else {
                            $error_message = 'Unable to create payment link. Please try again.';
                        }
                    } else {
                        $success_message = "Payment initiated successfully. Reference: " . $payment_reference;
                        if ($payment_method === 'offline') {
                            $success_message .= "<br><strong>Next Step:</strong> Please upload payment proof below.";
                        }
                    }
                } catch(PDOException $e) {
                    $error_message = 'Database error occurred';
                    error_log("Payment initiation error: " . $e->getMessage());
                }
            }
        }
    } elseif (isset($_POST['action']) && $_POST['action'] === 'upload_proof') {
        // Handle proof upload for offline payments
        $payment_id = intval($_POST['payment_id']);
        $cheque_dd_number = $_POST['cheque_dd_number'] ?? '';
        $cheque_dd_date = $_POST['cheque_dd_date'] ?? '';
        $bank_name = $_POST['bank_name'] ?? '';
        
        if (isset($_FILES['proof_file']) && $_FILES['proof_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['proof_file'];
            $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'application/pdf'];
            $max_size = 5 * 1024 * 1024; // 5MB
            
            if (!in_array($file['type'], $allowed_types)) {
                $error_message = 'Only JPG, PNG, and PDF files are allowed';
            } elseif ($file['size'] > $max_size) {
                $error_message = 'File size must be less than 5MB';
            } else {
                // Convert file to base64
                $file_content = file_get_contents($file['tmp_name']);
                $base64_content = base64_encode($file_content);
                
                try {
                    $stmt = $pdo->prepare("
                        UPDATE payments SET 
                        cheque_dd_number = ?, 
                        cheque_dd_date = ?, 
                        bank_name = ?, 
                        verification_proof = ?, 
                        proof_filename = ?, 
                        proof_filetype = ?,
                        payment_status = 'success',
                        verification_status = 'pending'
                        WHERE payment_id = ? AND registration_id = ?
                    ");
                    $stmt->execute([
                        $cheque_dd_number,
                        $cheque_dd_date ?: null,
                        $bank_name,
                        $base64_content,
                        $file['name'],
                        $file['type'],
                        $payment_id,
                        $registration_id
                    ]);
                    
                    // Update registration payment status
                    $stmt = $pdo->prepare("UPDATE school_registrations SET payment_status = 'completed' WHERE registration_id = ?");
                    $stmt->execute([$registration_id]);
                    
                    $success_message = 'Payment proof uploaded successfully. Your payment is under verification.';
                } catch(PDOException $e) {
                    $error_message = 'Error uploading proof: ' . $e->getMessage();
                }
            }
        } else {
            $error_message = 'Please select a file to upload';
        }
    }
}

// Function to create Razorpay Payment Link
function createRazorpayPaymentLink($payment_reference, $amount, $registration) {
    $amount_paise = convertToPaise($amount);
    
    $data = array(
        'amount' => $amount_paise,
        'currency' => PAYMENT_CURRENCY,
        'accept_partial' => false,
        'reference_id' => $payment_reference,
        'description' => 'CSI Exam Registration Fee - ' . $registration['school_name'],
        'customer' => array(
            'name' => $registration['school_name'],
            'email' => $_SESSION['email'] ?? 'school@csi.com',
            'contact' => '1234567890'
        ),
        'notify' => array(
            'sms' => false,
            'email' => true
        ),
        'reminder_enable' => true,
        'callback_url' => PAYMENT_SUCCESS_URL,
        'callback_method' => 'get'
    );
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, RAZORPAY_API_URL . 'payment_links');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_USERPWD, RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
        'Content-Type: application/json'
    ));
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // Log the API call
    logPaymentActivity('Razorpay Payment Link API Call', [
        'payment_reference' => $payment_reference,
        'amount' => $amount,
        'http_code' => $http_code,
        'response' => $response
    ]);
    
    if ($http_code === 200) {
        return json_decode($response, true);
    }
    
    error_log("Razorpay API Error: " . $response);
    return null;
}

// Get registration details
$registration = null;
$payment_history = [];
if ($registration_id > 0) {
    $registration = verifyRegistrationAccess($registration_id, $_SESSION['user_id']);
    if ($registration) {
        $payment_history = getPaymentHistory($registration_id);
    }
}

if (!$registration) {
    header("Location: exam-registration.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment - CSI Exam Management</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f6fa;
            min-height: 100vh;
            margin: 0;
        }

        .main-content {
            max-width: 100%;
            margin: 0;
            padding: 20px;
        }

        .page-header {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            text-align: center;
        }

        .page-header h1 {
            color: #333;
            font-size: 28px;
            margin-bottom: 10px;
        }

        .payment-container {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        @media (max-width: 768px) {
            .payment-container {
                grid-template-columns: 1fr;
            }
        }

        .payment-form {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        .payment-summary {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            height: fit-content;
        }

        .form-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            margin: 0;
        }

        .form-header h2 {
            margin: 0;
            font-size: 20px;
        }

        .form-content {
            padding: 30px;
        }

        .summary-header {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
            padding: 25px;
            margin: 0;
        }

        .summary-header h3 {
            margin: 0;
            font-size: 18px;
        }

        .summary-content {
            padding: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
        }

        .payment-methods {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 20px;
        }

        .payment-method {
            border: 2px solid #e1e8ed;
            border-radius: 10px;
            padding: 15px;
            cursor: pointer;
            transition: all 0.3s;
            text-align: center;
        }

        .payment-method:hover {
            border-color: #667eea;
            background: #f8f9ff;
        }

        .payment-method.selected {
            border-color: #667eea;
            background: #f8f9ff;
        }

        .payment-method input[type="radio"] {
            display: none;
        }

        .gateway-options {
            display: none;
            margin-top: 15px;
        }

        .gateway-options.show {
            display: block;
        }

        .gateway-option {
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 10px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.3s;
        }

        .gateway-option:hover,
        .gateway-option.selected {
            border-color: #667eea;
            background: #f8f9ff;
        }

        .summary-item {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #eee;
        }

        .summary-item:last-child {
            border-bottom: none;
            font-weight: bold;
            font-size: 18px;
            color: #667eea;
        }

        .btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
            width: 100%;
        }

        .btn:hover {
            background: linear-gradient(135deg, #5a67d8 0%, #6b46c1 100%);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }

        .btn:disabled {
            background: #ccc;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .back-link {
            display: inline-block;
            color: #667eea;
            text-decoration: none;
            margin-bottom: 20px;
            font-weight: 500;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        .payment-history {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-top: 30px;
            overflow: hidden;
        }

        .history-header {
            background: linear-gradient(135deg, #ff9a9e 0%, #fecfef 100%);
            color: #5a5a5a;
            padding: 20px;
        }

        .history-content {
            padding: 20px;
        }

        .history-item {
            border: 1px solid #eee;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
        }

        .history-item:last-child {
            margin-bottom: 0;
        }

        .status-initiated { color: #ffc107; }
        .status-success { color: #28a745; }
        .status-failed { color: #dc3545; }
        .status-refunded { color: #6c757d; }
        
        .status-pending { color: #ffc107; }
        .status-verified { color: #28a745; }
        .status-rejected { color: #dc3545; }
        
        .upload-section {
            margin-top: 15px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #007bff;
        }
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>
    
    <div class="main-content">
        <a href="exam-registration.php" class="back-link">← Back to Exam Registration</a>
        
        <div class="page-header">
            <h1>Complete Payment</h1>
            <p>Secure payment processing for <?php echo htmlspecialchars($registration['school_name']); ?></p>
        </div>

        <?php if ($error_message): ?>
            <div class="alert alert-error">
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <?php if ($success_message): ?>
            <div class="alert alert-success">
                <?php echo $success_message; ?>
            </div>
        <?php endif; ?>

        <div class="payment-container">
            <div class="payment-form">
                <div class="form-header">
                    <h2>💳 Payment Method</h2>
                </div>
                
                <div class="form-content">
                    <form method="POST" id="paymentForm">
                        <input type="hidden" name="action" value="initiate_payment">
                        
                        <div class="form-group">
                            <label>Select Payment Method</label>
                            <div class="payment-methods">
                                <div class="payment-method" onclick="selectPaymentMethod('online')">
                                    <input type="radio" name="payment_method" value="online" id="online">
                                    <div>
                                        <h4>💻 Online Payment</h4>
                                        <p>Pay instantly using UPI, Card, Net Banking</p>
                                    </div>
                                </div>
                                <div class="payment-method" onclick="selectPaymentMethod('offline')">
                                    <input type="radio" name="payment_method" value="offline" id="offline">
                                    <div>
                                        <h4>🏦 Offline Payment</h4>
                                        <p>Bank Transfer, DD, Cheque</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="gateway-options" id="onlineGateways">
                            <h4>Select Payment Gateway</h4>
                            <div class="gateway-option" onclick="selectGateway('razorpay')">
                                <input type="radio" name="gateway_type" value="razorpay" id="razorpay">
                                <strong>Razorpay</strong> - UPI, Cards, Net Banking, Wallets
                            </div>
                        </div>

                        <div class="gateway-options" id="offlineGateways">
                            <h4>Select Payment Mode</h4>
                            <div class="gateway-option" onclick="selectGateway('bank_transfer')">
                                <input type="radio" name="gateway_type" value="bank_transfer" id="bank_transfer">
                                <strong>Bank Transfer</strong> - NEFT/RTGS/IMPS
                            </div>
                            <div class="gateway-option" onclick="selectGateway('cheque')">
                                <input type="radio" name="gateway_type" value="cheque" id="cheque">
                                <strong>Cheque</strong> - Bank Cheque
                            </div>
                            <div class="gateway-option" onclick="selectGateway('demand_draft')">
                                <input type="radio" name="gateway_type" value="demand_draft" id="demand_draft">
                                <strong>Demand Draft</strong> - Bank DD
                            </div>
                        </div>

                        <button type="submit" class="btn" id="submitBtn" disabled>
                            🔒 Proceed to Payment
                        </button>
                    </form>
                </div>
            </div>

            <div class="payment-summary">
                <div class="summary-header">
                    <h3>📋 Payment Summary</h3>
                </div>
                
                <div class="summary-content">
                    <div class="summary-item">
                        <span>Computer Science (State)</span>
                        <span><?php echo $registration['cs_total']; ?> × ₹55</span>
                    </div>
                    <div class="summary-item">
                        <span>Computer Applications (State)</span>
                        <span><?php echo $registration['ca_total']; ?> × ₹55</span>
                    </div>
                    <div class="summary-item">
                        <span>Computer Science (CBSE)</span>
                        <span><?php echo $registration['cbse_cs_total']; ?> × ₹20</span>
                    </div>
                    <div class="summary-item">
                        <span>Informatics Practices (CBSE)</span>
                        <span><?php echo $registration['ip_total']; ?> × ₹20</span>
                    </div>
                    <div class="summary-item">
                        <span>Total Students</span>
                        <span><?php echo $registration['total_students']; ?></span>
                    </div>
                    <div class="summary-item">
                        <span>Total Amount</span>
                        <span>₹<?php echo number_format($registration['total_amount'], 2); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!empty($payment_history)): ?>
        <div class="payment-history">
            <div class="history-header">
                <h3>📜 Payment History</h3>
            </div>
            
            <div class="history-content">
                <?php foreach ($payment_history as $payment): ?>
                <div class="history-item">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <strong>₹<?php echo number_format($payment['amount'], 2); ?></strong>
                            <span class="status-<?php echo $payment['payment_status']; ?>">
                                (<?php echo ucfirst($payment['payment_status']); ?>)
                            </span>
                            <?php if ($payment['verification_status']): ?>
                            <br><small>Verification: <?php echo ucfirst($payment['verification_status']); ?></small>
                            <?php endif; ?>
                        </div>
                        <div style="text-align: right;">
                            <div><?php echo date('d-m-Y H:i', strtotime($payment['payment_date'])); ?></div>
                            <small>Ref: <?php echo htmlspecialchars($payment['payment_reference']); ?></small>
                            <?php if ($payment['cheque_dd_number']): ?>
                            <br><small>Cheque/DD: <?php echo htmlspecialchars($payment['cheque_dd_number']); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($payment['notes']): ?>
                        <div style="margin-top: 10px; color: #666;">
                            <small><?php echo htmlspecialchars($payment['notes']); ?></small>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($payment['payment_method'] === 'offline' && $payment['payment_status'] === 'initiated'): ?>
                    <div style="margin-top: 15px; padding: 15px; background: #f8f9fa; border-radius: 8px;">
                        <h4>📎 Upload Payment Proof</h4>
                        <form method="POST" enctype="multipart/form-data" style="margin-top: 10px;">
                            <input type="hidden" name="action" value="upload_proof">
                            <input type="hidden" name="payment_id" value="<?php echo $payment['payment_id']; ?>">
                            
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px;">
                                <div>
                                    <label style="display: block; margin-bottom: 5px;">Cheque/DD Number:</label>
                                    <input type="text" name="cheque_dd_number" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                                </div>
                                <div>
                                    <label style="display: block; margin-bottom: 5px;">Date:</label>
                                    <input type="date" name="cheque_dd_date" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                                </div>
                            </div>
                            
                            <div style="margin-bottom: 10px;">
                                <label style="display: block; margin-bottom: 5px;">Bank Name:</label>
                                <input type="text" name="bank_name" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                            </div>
                            
                            <div style="margin-bottom: 10px;">
                                <label style="display: block; margin-bottom: 5px;">Upload Proof (JPG, PNG, PDF - Max 5MB):</label>
                                <input type="file" name="proof_file" accept="image/*,application/pdf" required style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
                            </div>
                            
                            <button type="submit" style="background: #28a745; color: white; border: none; padding: 10px 20px; border-radius: 4px; cursor: pointer;">
                                📤 Upload Proof
                            </button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script>
        function selectPaymentMethod(method) {
            // Clear previous selections
            document.querySelectorAll('.payment-method').forEach(el => el.classList.remove('selected'));
            document.querySelectorAll('.gateway-options').forEach(el => el.classList.remove('show'));
            
            // Select the clicked method
            document.querySelector(`#${method}`).checked = true;
            document.querySelector(`#${method}`).closest('.payment-method').classList.add('selected');
            
            // Show appropriate gateway options
            if (method === 'online') {
                document.getElementById('onlineGateways').classList.add('show');
                // Auto-select Razorpay for online
                selectGateway('razorpay');
            } else {
                document.getElementById('offlineGateways').classList.add('show');
            }
            
            updateSubmitButton();
        }

        function selectGateway(gateway) {
            // Clear previous gateway selections
            document.querySelectorAll('.gateway-option').forEach(el => el.classList.remove('selected'));
            
            // Select the clicked gateway
            document.querySelector(`#${gateway}`).checked = true;
            document.querySelector(`#${gateway}`).closest('.gateway-option').classList.add('selected');
            
            updateSubmitButton();
        }

        function updateSubmitButton() {
            const paymentMethod = document.querySelector('input[name="payment_method"]:checked');
            const gatewayType = document.querySelector('input[name="gateway_type"]:checked');
            const submitBtn = document.getElementById('submitBtn');
            
            if (paymentMethod && gatewayType) {
                submitBtn.disabled = false;
                if (paymentMethod.value === 'online') {
                    submitBtn.innerHTML = '🔒 Proceed to ' + gatewayType.value.charAt(0).toUpperCase() + gatewayType.value.slice(1);
                } else {
                    submitBtn.innerHTML = '📄 Generate Payment Instructions';
                }
            } else {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '🔒 Proceed to Payment';
            }
        }
    </script>
</body>
</html>
