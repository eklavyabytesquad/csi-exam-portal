<?php
require_once 'auth.php';

// Redirect if not logged in or not school admin
if (!isLoggedIn() || $_SESSION['user_type'] !== 'school_admin') {
    header("Location: dashboard.php");
    exit();
}

$success_message = '';
$error_message = '';
$current_year = date('Y');

// Handle exam registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'register_exam') {
    $exam_year = intval($_POST['exam_year'] ?? $current_year);
    $cs_total = intval($_POST['cs_total'] ?? 0);
    $ca_total = intval($_POST['ca_total'] ?? 0);
    $cbse_cs_total = intval($_POST['cbse_cs_total'] ?? 0);
    $ip_total = intval($_POST['ip_total'] ?? 0);
    
    // Validation
    if ($exam_year < $current_year || $exam_year > ($current_year + 2)) {
        $error_message = 'Invalid exam year';
    } elseif (($cs_total + $ca_total + $cbse_cs_total + $ip_total) <= 0) {
        $error_message = 'At least one student count must be greater than 0';
    } else {
        $registration_data = [
            'exam_year' => $exam_year,
            'cs_total' => $cs_total,
            'ca_total' => $ca_total,
            'cbse_cs_total' => $cbse_cs_total,
            'ip_total' => $ip_total
        ];
        
        $result = registerSchoolForExam($registration_data, $_SESSION['user_id']);
        if ($result['success']) {
            $success_message = $result['message'];
            // Clear form data
            $_POST = [];
        } else {
            $error_message = $result['message'];
        }
    }
}

// Get current registration if exists
$current_registration = getSchoolExamRegistration($_SESSION['user_id'], $current_year);
$payment_status = getRegistrationPaymentStatus($_SESSION['user_id'], $current_year);
$user_name = $_SESSION['full_name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Registration - CSI Exam Management</title>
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

        .page-header p {
            color: #666;
            font-size: 16px;
        }

        .registration-status {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .status-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .status-badges {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .status-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
        }

        .status-registered {
            background: #d4edda;
            color: #155724;
        }

        .status-approved {
            background: #cce5ff;
            color: #004085;
        }

        .status-pending {
            background: #fff3cd;
            color: #856404;
        }

        .status-rejected {
            background: #f8d7da;
            color: #721c24;
        }

        .status-payment-pending {
            background: #ffebee;
            color: #c62828;
        }

        .status-payment-success {
            background: #e8f5e8;
            color: #2e7d32;
        }

        .status-payment-failed {
            background: #ffebee;
            color: #d32f2f;
        }

        .payment-alert {
            background: linear-gradient(135deg, #ffebee 0%, #fff3e0 100%);
            border: 2px solid #ff9800;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            text-align: center;
        }

        .payment-alert h4 {
            color: #e65100;
            margin: 0 0 10px 0;
            font-size: 18px;
        }

        .payment-alert p {
            margin: 10px 0;
            color: #bf360c;
        }

        .payment-details {
            background: rgba(255, 152, 0, 0.1);
            padding: 15px;
            border-radius: 8px;
            margin: 15px 0;
            font-size: 18px;
            color: #e65100;
        }

        .payment-btn {
            display: inline-block;
            background: linear-gradient(135deg, #ff6b35 0%, #f7931e 100%);
            color: white;
            padding: 12px 25px;
            border-radius: 25px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
            margin-top: 15px;
        }

        .payment-btn:hover {
            background: linear-gradient(135deg, #e55722 0%, #de7c0c 100%);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 107, 53, 0.4);
        }

        .payment-success {
            background: linear-gradient(135deg, #e8f5e8 0%, #f1f8e9 100%);
            border: 2px solid #4caf50;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            text-align: center;
        }

        .payment-success h4 {
            color: #2e7d32;
            margin: 0 0 10px 0;
            font-size: 18px;
        }

        .payment-success p {
            margin: 10px 0;
            color: #388e3c;
        }

        .payment-success small {
            color: #689f38;
        }

        .registration-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .detail-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
        }

        .detail-number {
            font-size: 28px;
            font-weight: bold;
            color: #667eea;
            display: block;
            margin-bottom: 5px;
        }

        .detail-label {
            color: #666;
            font-size: 14px;
        }

        .registration-form {
            background: white;
            padding: 0;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .form-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            margin: 0;
            border-radius: 15px 15px 0 0;
        }

        .form-content {
            padding: 30px;
        }

        .form-header h2 {
            margin: 0;
            font-size: 20px;
        }

        .form-row {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            flex: 1;
            margin-bottom: 20px;
        }

        .form-group.full-width {
            flex: none;
            width: 100%;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
        }

        .form-group label .required {
            color: #e74c3c;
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

        .subject-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .subject-card {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 12px;
            border: 2px solid #e9ecef;
            transition: all 0.3s;
            position: relative;
        }

        .subject-card:focus-within {
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .subject-card.cbse {
            border-color: #ff6b6b;
            background: linear-gradient(135deg, #ffe0e0 0%, #fff0f0 100%);
        }

        .subject-card.state {
            border-color: #4ecdc4;
            background: linear-gradient(135deg, #e0f7f7 0%, #f0fffe 100%);
        }

        .subject-title {
            font-weight: 600;
            color: #333;
            margin-bottom: 8px;
            font-size: 18px;
        }

        .subject-desc {
            font-size: 13px;
            color: #666;
            margin-bottom: 10px;
        }

        .subject-fee {
            font-size: 14px;
            font-weight: 600;
            color: #667eea;
            margin-bottom: 15px;
        }

        .cbse .subject-fee {
            color: #e74c3c;
        }

        .state .subject-fee {
            color: #16a085;
        }

        .fee-calculation {
            background: linear-gradient(135deg, #e3f2fd 0%, #f3e5f5 100%);
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            border: 2px solid #2196f3;
        }

        .fee-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            font-size: 15px;
        }

        .fee-breakdown {
            background: rgba(255,255,255,0.7);
            padding: 15px;
            border-radius: 8px;
            margin: 15px 0;
        }

        .fee-total {
            font-size: 20px;
            font-weight: bold;
            border-top: 3px solid #2196f3;
            padding-top: 15px;
            margin-top: 15px;
            color: #1565c0;
        }

        .submit-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 40px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
            width: 100%;
        }

        .submit-btn:hover {
            transform: translateY(-2px);
        }

        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .alert-error {
            background: #fee;
            color: #c33;
            border: 1px solid #fcc;
        }

        .alert-success {
            background: #efe;
            color: #3c3;
            border: 1px solid #cfc;
        }

        .info-box {
            background: #e8f4fd;
            padding: 20px;
            border-radius: 10px;
            border-left: 5px solid #2196f3;
            margin-bottom: 20px;
        }

        .info-box h4 {
            color: #1565c0;
            margin-bottom: 10px;
        }

        .info-box ul {
            color: #666;
            margin: 10px 0 0 20px;
        }

        @media (max-width: 768px) {
            .form-row {
                flex-direction: column;
                gap: 0;
            }
            
            .subject-grid {
                grid-template-columns: 1fr;
            }
            
            .registration-details {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="main-content">
        <div class="page-header">
            <h1>📝 Exam Registration</h1>
            <p>Register your school for CSI Chennai Chapter Model Exam <?php echo $current_year; ?></p>
        </div>

        <?php if ($error_message): ?>
            <div class="alert alert-error">
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <?php if ($success_message): ?>
            <div class="alert alert-success">
                <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>

        <?php if ($current_registration): ?>
        <div class="registration-status">
            <div class="status-header">
                <h3>Current Registration Status</h3>
                <div class="status-badges">
                    <span class="status-badge status-<?php echo $current_registration['status']; ?>">
                        Registration: <?php echo ucfirst($current_registration['status']); ?>
                    </span>
                    <?php if ($payment_status): ?>
                        <span class="status-badge status-payment-<?php echo $payment_status['payment_status'] ?? 'pending'; ?>">
                            Payment: <?php echo $payment_status['payment_status'] ? ucfirst($payment_status['payment_status']) : 'Pending'; ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if ($payment_status && !$payment_status['payment_status']): ?>
            <div class="payment-alert">
                <h4>⚠️ Payment Pending</h4>
                <p>Your registration has been submitted but payment is still pending. Please complete the payment to confirm your registration.</p>
                <div class="payment-details">
                    <strong>Amount Due: ₹<?php echo number_format($payment_status['total_amount'], 2); ?></strong>
                </div>
                <a href="payments.php?registration_id=<?php echo $payment_status['registration_id']; ?>" class="payment-btn">
                    💳 Make Payment Now
                </a>
            </div>
            <?php elseif ($payment_status && $payment_status['payment_status'] === 'success'): ?>
            <div class="payment-success">
                <h4>✅ Payment Completed</h4>
                <p>Payment of ₹<?php echo number_format($payment_status['paid_amount'], 2); ?> was successfully processed on <?php echo date('d-m-Y', strtotime($payment_status['payment_date'])); ?>.</p>
                <small>Payment Reference: <?php echo htmlspecialchars($payment_status['payment_reference']); ?></small>
            </div>
            <?php endif; ?>
            
            <div class="registration-details">
                <div class="detail-card">
                    <span class="detail-number"><?php echo $current_registration['cs_total']; ?></span>
                    <div class="detail-label">Computer Science</div>
                </div>
                <div class="detail-card">
                    <span class="detail-number"><?php echo $current_registration['ca_total']; ?></span>
                    <div class="detail-label">Computer Applications</div>
                </div>
                <div class="detail-card">
                    <span class="detail-number"><?php echo $current_registration['cbse_cs_total']; ?></span>
                    <div class="detail-label">CBSE Computer Science</div>
                </div>
                <div class="detail-card">
                    <span class="detail-number"><?php echo $current_registration['ip_total']; ?></span>
                    <div class="detail-label">Informatics Practices</div>
                </div>
                <div class="detail-card">
                    <span class="detail-number"><?php echo $current_registration['total_students']; ?></span>
                    <div class="detail-label">Total Students</div>
                </div>
                <div class="detail-card">
                    <span class="detail-number">₹<?php echo number_format($current_registration['total_amount'], 2); ?></span>
                    <div class="detail-label">Total Amount</div>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div class="info-box">
            <h4>Registration Information</h4>
            <ul>
                <li>Registration for CSI Chennai Chapter Model Exam <?php echo $current_year; ?></li>
                <li><strong>State Board Subjects:</strong> ₹55 per student (CS, CA)</li>
                <li><strong>CBSE Board Subjects:</strong> ₹20 per student (CBSE CS, IP)</li>
                <li>Payment required after registration approval</li>
            </ul>
        </div>

        <div class="registration-form">
            <div class="form-header">
                <h2>Register for Exam <?php echo $current_year; ?></h2>
            </div>
            
            <div class="form-content">
            <form method="POST" id="examRegistrationForm">
                <input type="hidden" name="action" value="register_exam">
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="exam_year">Exam Year <span class="required">*</span></label>
                        <select id="exam_year" name="exam_year" required>
                            <?php for ($year = $current_year; $year <= $current_year + 2; $year++): ?>
                                <option value="<?php echo $year; ?>" <?php echo ($year == $current_year) ? 'selected' : ''; ?>>
                                    <?php echo $year; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>

                <h3 style="margin-bottom: 25px; color: #333;">Subject-wise Student Count</h3>
                
                <div class="subject-grid">
                    <div class="subject-card state">
                        <div class="subject-title">Computer Science (CS)</div>
                        <div class="subject-desc">State Board Computer Science</div>
                        <div class="subject-fee">₹55 per student</div>
                        <input type="number" id="cs_total" name="cs_total" min="0" value="0" 
                               placeholder="Number of students">
                    </div>
                    
                    <div class="subject-card state">
                        <div class="subject-title">Computer Applications (CA)</div>
                        <div class="subject-desc">State Board Computer Applications</div>
                        <div class="subject-fee">₹55 per student</div>
                        <input type="number" id="ca_total" name="ca_total" min="0" value="0" 
                               placeholder="Number of students">
                    </div>
                    
                    <div class="subject-card cbse">
                        <div class="subject-title">CBSE Computer Science</div>
                        <div class="subject-desc">CBSE Board Computer Science</div>
                        <div class="subject-fee">₹20 per student</div>
                        <input type="number" id="cbse_cs_total" name="cbse_cs_total" min="0" value="0" 
                               placeholder="Number of students">
                    </div>
                    
                    <div class="subject-card cbse">
                        <div class="subject-title">Informatics Practices (IP)</div>
                        <div class="subject-desc">CBSE Board Informatics Practices</div>
                        <div class="subject-fee">₹20 per student</div>
                        <input type="number" id="ip_total" name="ip_total" min="0" value="0" 
                               placeholder="Number of students">
                    </div>
                </div>

                <div class="fee-calculation">
                    <h4>Fee Calculation</h4>
                    
                    <div class="fee-breakdown">
                        <div class="fee-row">
                            <span><strong>State Board Subjects:</strong></span>
                            <span></span>
                        </div>
                        <div class="fee-row">
                            <span>• CS Students: <span id="display_cs">0</span> × ₹55</span>
                            <span>₹<span id="cs_amount">0.00</span></span>
                        </div>
                        <div class="fee-row">
                            <span>• CA Students: <span id="display_ca">0</span> × ₹55</span>
                            <span>₹<span id="ca_amount">0.00</span></span>
                        </div>
                        
                        <div class="fee-row" style="margin-top: 15px;">
                            <span><strong>CBSE Board Subjects:</strong></span>
                            <span></span>
                        </div>
                        <div class="fee-row">
                            <span>• CBSE CS Students: <span id="display_cbse_cs">0</span> × ₹20</span>
                            <span>₹<span id="cbse_cs_amount">0.00</span></span>
                        </div>
                        <div class="fee-row">
                            <span>• IP Students: <span id="display_ip">0</span> × ₹20</span>
                            <span>₹<span id="ip_amount">0.00</span></span>
                        </div>
                    </div>
                    
                    <div class="fee-row">
                        <span><strong>Total Students:</strong></span>
                        <span><strong><span id="total_students">0</span></strong></span>
                    </div>
                    <div class="fee-row fee-total">
                        <span>Total Amount:</span>
                        <span>₹<span id="total_amount">0.00</span></span>
                    </div>
                </div>

                <button type="submit" class="submit-btn">Register for Exam</button>
            </form>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script>
        function calculateTotal() {
            const cs = parseInt(document.getElementById('cs_total').value) || 0;
            const ca = parseInt(document.getElementById('ca_total').value) || 0;
            const cbse_cs = parseInt(document.getElementById('cbse_cs_total').value) || 0;
            const ip = parseInt(document.getElementById('ip_total').value) || 0;
            
            // State board subjects: ₹55 per student
            const cs_amount = cs * 55;
            const ca_amount = ca * 55;
            
            // CBSE subjects: ₹20 per student
            const cbse_cs_amount = cbse_cs * 20;
            const ip_amount = ip * 20;
            
            const total_students = cs + ca + cbse_cs + ip;
            const total_amount = cs_amount + ca_amount + cbse_cs_amount + ip_amount;
            
            // Update display
            document.getElementById('display_cs').textContent = cs;
            document.getElementById('display_ca').textContent = ca;
            document.getElementById('display_cbse_cs').textContent = cbse_cs;
            document.getElementById('display_ip').textContent = ip;
            
            document.getElementById('cs_amount').textContent = cs_amount.toFixed(2);
            document.getElementById('ca_amount').textContent = ca_amount.toFixed(2);
            document.getElementById('cbse_cs_amount').textContent = cbse_cs_amount.toFixed(2);
            document.getElementById('ip_amount').textContent = ip_amount.toFixed(2);
            
            document.getElementById('total_students').textContent = total_students;
            document.getElementById('total_amount').textContent = total_amount.toFixed(2);
        }

        // Add event listeners for real-time calculation
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = ['cs_total', 'ca_total', 'cbse_cs_total', 'ip_total'];
            inputs.forEach(id => {
                document.getElementById(id).addEventListener('input', calculateTotal);
            });
            
            calculateTotal(); // Initial calculation
        });

        document.getElementById('examRegistrationForm').addEventListener('submit', function(e) {
            const total_students = parseInt(document.getElementById('total_students').textContent);
            
            if (total_students <= 0) {
                e.preventDefault();
                alert('Please enter at least one student count');
                return false;
            }
            
            if (!confirm(`Confirm registration for ${total_students} students with total amount ₹${document.getElementById('total_amount').textContent}?`)) {
                e.preventDefault();
                return false;
            }
        });
    </script>
</body>
</html>
