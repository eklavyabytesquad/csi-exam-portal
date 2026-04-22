<?php
require_once 'auth.php';
require_once 'razorpay-config.php';

$success_message = '';
$error_message = '';

// Handle Razorpay callback
if (isset($_GET['razorpay_payment_link_id']) && isset($_GET['razorpay_payment_link_reference_id'])) {
    $payment_link_id = $_GET['razorpay_payment_link_id'];
    $payment_link_reference_id = $_GET['razorpay_payment_link_reference_id'];
    $payment_status = $_GET['razorpay_payment_link_status'] ?? 'failed';
    
    try {
        // Verify payment with Razorpay API
        $payment_details = verifyRazorpayPayment($payment_link_id);
        
        if ($payment_details && $payment_details['status'] === 'paid') {
            // Update payment status in database
            $stmt = $pdo->prepare("
                UPDATE payments SET 
                payment_status = 'success', 
                transaction_id = ?, 
                gateway_payment_id = ? 
                WHERE payment_reference = ?
            ");
            $stmt->execute([
                $payment_details['payments'][0]['payment_id'] ?? '',
                $payment_link_id,
                $payment_link_reference_id
            ]);
            
            // Update registration payment status
            $stmt = $pdo->prepare("
                UPDATE school_registrations sr
                JOIN payments p ON sr.registration_id = p.registration_id
                SET sr.payment_status = 'completed'
                WHERE p.payment_reference = ?
            ");
            $stmt->execute([$payment_link_reference_id]);
            
            $success_message = 'Payment completed successfully!';
            
            // Get registration_id for redirect
            $stmt = $pdo->prepare("SELECT registration_id FROM payments WHERE payment_reference = ?");
            $stmt->execute([$payment_link_reference_id]);
            $payment = $stmt->fetch();
            
            if ($payment) {
                header("Location: payments.php?registration_id=" . $payment['registration_id'] . "&success=1");
                exit();
            }
        } else {
            // Payment failed
            $stmt = $pdo->prepare("UPDATE payments SET payment_status = 'failed' WHERE payment_reference = ?");
            $stmt->execute([$payment_link_reference_id]);
            
            $error_message = 'Payment failed. Please try again.';
        }
    } catch (Exception $e) {
        error_log("Payment callback error: " . $e->getMessage());
        $error_message = 'Payment verification failed. Please contact support.';
    }
} else {
    $error_message = 'Invalid payment callback.';
}

function verifyRazorpayPayment($payment_link_id) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, RAZORPAY_API_URL . 'payment_links/' . $payment_link_id);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_USERPWD, RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // Log the verification attempt
    logPaymentActivity('Razorpay Payment Verification', [
        'payment_link_id' => $payment_link_id,
        'http_code' => $http_code,
        'response' => $response
    ]);
    
    if ($http_code === 200) {
        return json_decode($response, true);
    }
    
    return null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Status - CSI Exam Management</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f6fa;
            margin: 0;
            padding: 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }
        
        .status-container {
            background: white;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            text-align: center;
            max-width: 500px;
            width: 100%;
        }
        
        .success {
            color: #28a745;
        }
        
        .error {
            color: #dc3545;
        }
        
        .btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            margin-top: 20px;
        }
        
        .btn:hover {
            background: linear-gradient(135deg, #5a67d8 0%, #6b46c1 100%);
        }
    </style>
</head>
<body>
    <div class="status-container">
        <?php if ($success_message): ?>
            <div class="success">
                <h2>✅ Payment Successful</h2>
                <p><?php echo htmlspecialchars($success_message); ?></p>
            </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
            <div class="error">
                <h2>❌ Payment Failed</h2>
                <p><?php echo htmlspecialchars($error_message); ?></p>
            </div>
        <?php endif; ?>
        
        <a href="exam-registration.php" class="btn">Back to Dashboard</a>
    </div>
</body>
</html>
