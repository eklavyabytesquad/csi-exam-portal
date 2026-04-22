<?php
/**
 * Razorpay Configuration File
 * Replace these with your actual Razorpay credentials
 */

// Razorpay API Configuration
define('RAZORPAY_KEY_ID', 'rzp_live_lkPXnHwY5AYagZ'); // Live Razorpay Key ID
define('RAZORPAY_KEY_SECRET', 'P2ulZgdo8xZ9j98xn5n9KoCt'); // Live Razorpay Secret Key

// Razorpay Webhook Secret (Optional - for webhook verification)
define('RAZORPAY_WEBHOOK_SECRET', 'your_webhook_secret_here');

// Environment (test/live)
define('RAZORPAY_ENV', 'live'); // Changed to live for production

// API URLs
define('RAZORPAY_API_URL', 'https://api.razorpay.com/v1/');

// Payment Configuration
define('PAYMENT_CURRENCY', 'INR');
define('PAYMENT_TIMEOUT', 900); // 15 minutes in seconds

/**
 * CSI Exam Fee Structure (in rupees)
 */
define('STATE_CS_FEE', 55); // State Board Computer Science
define('STATE_CA_FEE', 55); // State Board Computer Applications
define('CBSE_CS_FEE', 20);  // CBSE Computer Science
define('CBSE_IP_FEE', 20);  // CBSE Informatics Practices

/**
 * File Upload Configuration
 */
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_FILE_TYPES', ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf']);

/**
 * Payment Callback URLs
 */
$base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . 
            '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']);

define('PAYMENT_SUCCESS_URL', $base_url . '/payment-callback.php');
define('PAYMENT_CANCEL_URL', $base_url . '/payments.php');

/**
 * Database Configuration for Payments
 */
define('PAYMENT_TABLE', 'payments');
define('REGISTRATION_TABLE', 'school_registrations');

/**
 * Email Configuration (Optional)
 */
define('SEND_PAYMENT_EMAILS', false); // Set to true to enable email notifications
define('ADMIN_EMAIL', 'admin@csi.com');
define('FROM_EMAIL', 'noreply@csi.com');

/**
 * Logging Configuration
 */
define('LOG_PAYMENTS', true); // Set to false to disable payment logging
define('LOG_FILE_PATH', __DIR__ . '/logs/payments.log');

/**
 * Security Configuration
 */
define('PAYMENT_REFERENCE_PREFIX', 'CSI');
define('PAYMENT_REFERENCE_LENGTH', 20);

/**
 * Helper Functions
 */

/**
 * Convert amount from rupees to paise (for Razorpay)
 */
function convertToPaise($amount) {
    return intval($amount * 100);
}

/**
 * Convert amount from paise to rupees
 */
function convertToRupees($amount) {
    return floatval($amount / 100);
}

/**
 * Generate unique payment reference
 */
function generatePaymentReference($registration_id) {
    return PAYMENT_REFERENCE_PREFIX . date('Ymd') . '-' . $registration_id . '-' . rand(1000, 9999);
}

/**
 * Log payment activity
 */
function logPaymentActivity($message, $data = []) {
    if (!LOG_PAYMENTS) return;
    
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'message' => $message,
        'data' => $data
    ];
    
    $log_line = json_encode($log_entry) . PHP_EOL;
    
    // Ensure log directory exists
    $log_dir = dirname(LOG_FILE_PATH);
    if (!is_dir($log_dir)) {
        mkdir($log_dir, 0755, true);
    }
    
    file_put_contents(LOG_FILE_PATH, $log_line, FILE_APPEND | LOCK_EX);
}

/**
 * Validate file upload
 */
function validateFileUpload($file) {
    $errors = [];
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'File upload error occurred';
        return $errors;
    }
    
    if ($file['size'] > MAX_FILE_SIZE) {
        $errors[] = 'File size must be less than ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB';
    }
    
    if (!in_array($file['type'], ALLOWED_FILE_TYPES)) {
        $errors[] = 'Only JPG, PNG, and PDF files are allowed';
    }
    
    return $errors;
}

/**
 * Send email notification (if enabled)
 */
function sendPaymentNotification($to, $subject, $message) {
    if (!SEND_PAYMENT_EMAILS) return false;
    
    $headers = [
        'From: ' . FROM_EMAIL,
        'Reply-To: ' . FROM_EMAIL,
        'Content-Type: text/html; charset=UTF-8'
    ];
    
    return mail($to, $subject, $message, implode("\r\n", $headers));
}
?>
