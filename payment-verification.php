<?php
require_once 'auth.php';

// Redirect if not logged in or not admin
if (!isLoggedIn() || $_SESSION['user_type'] !== 'admin') {
    header("Location: dashboard.php");
    exit();
}

$success_message = '';
$error_message = '';

// Handle verification actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'verify_payment') {
        $payment_id = intval($_POST['payment_id']);
        $verification_status = $_POST['verification_status'];
        $verification_notes = $_POST['verification_notes'] ?? '';
        
        try {
            $stmt = $pdo->prepare("
                UPDATE payments SET 
                verification_status = ?, 
                verified_by = ?, 
                verified_at = NOW(),
                verification_notes = ?
                WHERE payment_id = ?
            ");
            $stmt->execute([
                $verification_status,
                $_SESSION['user_id'],
                $verification_notes,
                $payment_id
            ]);
            
            $success_message = 'Payment verification updated successfully.';
        } catch (PDOException $e) {
            $error_message = 'Error updating verification: ' . $e->getMessage();
        }
    }
}

// Get pending payments for verification
function getPendingPayments() {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT p.*, sr.*, s.school_name, u.full_name as processed_by_name
            FROM payments p
            JOIN school_registrations sr ON p.registration_id = sr.registration_id
            JOIN schools s ON sr.school_id = s.school_id
            LEFT JOIN users u ON p.processed_by = u.user_id
            WHERE p.payment_method = 'offline' AND p.verification_status = 'pending'
            ORDER BY p.payment_date DESC
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

$pending_payments = getPendingPayments();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Verification - CSI Admin</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f6fa;
            margin: 0;
            padding: 20px;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .header {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            text-align: center;
        }
        
        .payment-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            overflow: hidden;
        }
        
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
        }
        
        .card-content {
            padding: 25px;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .info-item {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 8px;
        }
        
        .info-label {
            font-weight: bold;
            color: #666;
            font-size: 12px;
            text-transform: uppercase;
        }
        
        .info-value {
            font-size: 16px;
            color: #333;
            margin-top: 5px;
        }
        
        .proof-section {
            margin-top: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .verification-form {
            margin-top: 20px;
            padding: 20px;
            background: #fff3cd;
            border-radius: 8px;
            border-left: 4px solid #ffc107;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            margin-right: 10px;
        }
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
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
    </style>
</head>
<body>
    <?php include 'navbar.php'; ?>
    
    <div class="container">
        <div class="header">
            <h1>Payment Verification Dashboard</h1>
            <p>Verify offline payments and upload proofs</p>
        </div>
        
        <?php if ($success_message): ?>
            <div class="alert alert-success">
                <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
            <div class="alert alert-error">
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>
        
        <?php if (empty($pending_payments)): ?>
            <div class="payment-card">
                <div class="card-content">
                    <p style="text-align: center; color: #666;">No pending payments for verification.</p>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($pending_payments as $payment): ?>
            <div class="payment-card">
                <div class="card-header">
                    <h3><?php echo htmlspecialchars($payment['school_name']); ?></h3>
                    <p>Payment Reference: <?php echo htmlspecialchars($payment['payment_reference']); ?></p>
                </div>
                
                <div class="card-content">
                    <div class="info-grid">
                        <div class="info-item">
                            <div class="info-label">Amount</div>
                            <div class="info-value">₹<?php echo number_format($payment['amount'], 2); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Payment Method</div>
                            <div class="info-value"><?php echo ucfirst($payment['gateway_type']); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Payment Date</div>
                            <div class="info-value"><?php echo date('d-m-Y H:i', strtotime($payment['payment_date'])); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label">Processed By</div>
                            <div class="info-value"><?php echo htmlspecialchars($payment['processed_by_name'] ?? 'N/A'); ?></div>
                        </div>
                    </div>
                    
                    <?php if ($payment['cheque_dd_number']): ?>
                    <div class="info-grid">
                        <div class="info-item">
                            <div class="info-label">Cheque/DD Number</div>
                            <div class="info-value"><?php echo htmlspecialchars($payment['cheque_dd_number']); ?></div>
                        </div>
                        <?php if ($payment['cheque_dd_date']): ?>
                        <div class="info-item">
                            <div class="info-label">Cheque/DD Date</div>
                            <div class="info-value"><?php echo date('d-m-Y', strtotime($payment['cheque_dd_date'])); ?></div>
                        </div>
                        <?php endif; ?>
                        <?php if ($payment['bank_name']): ?>
                        <div class="info-item">
                            <div class="info-label">Bank Name</div>
                            <div class="info-value"><?php echo htmlspecialchars($payment['bank_name']); ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <?php if ($payment['verification_proof']): ?>
                    <div class="proof-section">
                        <h4>📎 Payment Proof</h4>
                        <p><strong>File:</strong> <?php echo htmlspecialchars($payment['proof_filename']); ?></p>
                        <p><strong>Type:</strong> <?php echo htmlspecialchars($payment['proof_filetype']); ?></p>
                        
                        <?php if (strpos($payment['proof_filetype'], 'image') === 0): ?>
                            <img src="data:<?php echo $payment['proof_filetype']; ?>;base64,<?php echo $payment['verification_proof']; ?>" 
                                 style="max-width: 300px; max-height: 200px; border-radius: 8px; margin-top: 10px;">
                        <?php else: ?>
                            <a href="data:<?php echo $payment['proof_filetype']; ?>;base64,<?php echo $payment['verification_proof']; ?>" 
                               download="<?php echo $payment['proof_filename']; ?>" 
                               style="color: #007bff; text-decoration: none;">
                                📄 Download <?php echo $payment['proof_filename']; ?>
                            </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="verification-form">
                        <h4>Verification Action</h4>
                        <form method="POST" style="margin-top: 10px;">
                            <input type="hidden" name="action" value="verify_payment">
                            <input type="hidden" name="payment_id" value="<?php echo $payment['payment_id']; ?>">
                            
                            <div style="margin-bottom: 15px;">
                                <label style="display: block; margin-bottom: 5px; font-weight: bold;">Verification Notes:</label>
                                <textarea name="verification_notes" rows="3" style="width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px;" placeholder="Enter verification notes..."></textarea>
                            </div>
                            
                            <button type="submit" name="verification_status" value="verified" class="btn btn-success">
                                ✅ Approve Payment
                            </button>
                            <button type="submit" name="verification_status" value="rejected" class="btn btn-danger">
                                ❌ Reject Payment
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</body>
</html>
