<?php
require_once 'auth.php';

// Redirect if not logged in
if (!isLoggedIn()) {
    header("Location: index.php");
    exit();
}

$user_type = getUserRole();
$user_name = $_SESSION['full_name'];
$has_school = hasSchoolAssociation($_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CSI School Management - Dashboard</title>
    <link rel="stylesheet" href="css/dashboard.css">
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="main-content">
        <div class="welcome-card">
            <h2>Welcome to CSI Exam Management System</h2>
            <p>Computer Society of India - Chennai Chapter Model Exam Portal</p>
        </div>

        <?php if (($user_type === 'school_admin') && !$has_school): ?>
        <div class="school-register-alert">
            <h3 style="color: #856404; margin-bottom: 10px;">🏫 School Registration Required</h3>
            <p style="color: #856404; margin: 0;">You need to register your school to access full features of the system.</p>
            <a href="new-school-registration.php" class="school-register-btn">Register Your School</a>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>
