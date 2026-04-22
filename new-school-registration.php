<?php
require_once 'auth.php';

// Redirect if not logged in
if (!isLoggedIn()) {
    header("Location: index.php");
    exit();
}

// Check if user already has a school association
if (hasSchoolAssociation($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}

$success_message = '';
$error_message = '';

// Handle school registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'register_school') {
    $school_name = trim($_POST['school_name'] ?? '');
    $school_code = trim($_POST['school_code'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $district = trim($_POST['district'] ?? '');
    $pincode = trim($_POST['pincode'] ?? '');
    $board_type = $_POST['board_type'] ?? '';
    $contact_person = trim($_POST['contact_person'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    
    // Validation
    if (empty($school_name) || empty($school_code) || empty($address) || empty($district) || 
        empty($pincode) || empty($board_type) || empty($contact_person) || empty($phone) || empty($email)) {
        $error_message = 'All fields are required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Invalid email format';
    } elseif (!preg_match('/^[6-9]\d{9}$/', $phone)) {
        $error_message = 'Invalid mobile number format (must be 10 digits starting with 6-9)';
    } elseif (!preg_match('/^\d{6}$/', $pincode)) {
        $error_message = 'Invalid pincode format (must be 6 digits)';
    } elseif (strlen($school_code) < 3) {
        $error_message = 'School code must be at least 3 characters long';
    } else {
        $school_data = [
            'school_name' => $school_name,
            'school_code' => strtoupper($school_code),
            'address' => $address,
            'district' => $district,
            'pincode' => $pincode,
            'board_type' => $board_type,
            'contact_person' => $contact_person,
            'phone' => $phone,
            'email' => $email
        ];
        
        $result = registerSchool($school_data);
        if ($result['success']) {
            $success_message = $result['message'];
            // Redirect to dashboard after successful registration
            echo "<script>
                setTimeout(function() {
                    window.location.href = 'dashboard.php';
                }, 2000);
            </script>";
        } else {
            $error_message = $result['message'];
        }
    }
}

$user_name = $_SESSION['full_name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Registration - CSI Exam Management</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px 0;
        }

        .header {
            background: rgba(255,255,255,0.1);
            padding: 15px 0;
            margin-bottom: 30px;
        }

        .header-content {
            max-width: 800px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: white;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .logo img {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            border: 2px solid rgba(255,255,255,0.3);
        }

        .logo-text h1 {
            font-size: 18px;
            margin: 0;
        }

        .logo-text p {
            font-size: 11px;
            margin: 0;
            opacity: 0.9;
        }

        .user-info {
            color: white;
            text-align: right;
        }

        .registration-container {
            background: white;
            border-radius: 15px;
            padding: 40px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 800px;
            margin: 0 auto;
        }

        .page-title {
            text-align: center;
            margin-bottom: 30px;
        }

        .page-title h2 {
            color: #333;
            font-size: 28px;
            margin-bottom: 10px;
        }

        .page-title p {
            color: #666;
            font-size: 16px;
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
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s;
        }

        .form-group textarea {
            min-height: 80px;
            resize: vertical;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
        }

        .register-btn {
            width: 100%;
            padding: 15px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
        }

        .register-btn:hover {
            transform: translateY(-2px);
        }

        .back-link {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }

        .back-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 500;
        }

        .back-link a:hover {
            text-decoration: underline;
        }

        .alert {
            padding: 12px;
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

        .field-help {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }

        @media (max-width: 768px) {
            .form-row {
                flex-direction: column;
                gap: 0;
            }
            
            .registration-container {
                padding: 20px;
            }

            .header-content {
                flex-direction: column;
                gap: 10px;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div class="logo">
                <img src="csi.jpg" alt="CSI Logo">
                <div class="logo-text">
                    <h1>COMPUTER SOCIETY OF INDIA</h1>
                    <p>CHENNAI CHAPTER - MODEL EXAM MANAGEMENT SYSTEM</p>
                </div>
            </div>
            <div class="user-info">
                <div style="font-weight: 600;"><?php echo htmlspecialchars($user_name); ?></div>
                <div style="font-size: 12px; opacity: 0.8;">School Registration</div>
            </div>
        </div>
    </div>

    <div class="registration-container">
        <div class="page-title">
            <h2>🏫 Register Your School</h2>
            <p>Complete the form below to register your school with CSI Chennai Chapter</p>
            <div style="background: #e3f2fd; padding: 12px; border-radius: 8px; margin-top: 15px; font-size: 14px; color: #1565c0;">
                <strong>Note:</strong> New users can register both their account and school together using the <a href="new-registration.php" style="color: #1565c0; font-weight: 600;">New Registration</a> page by selecting "School Administrator" as user type.
            </div>
        </div>

        <?php if ($error_message): ?>
            <div class="alert alert-error">
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <?php if ($success_message): ?>
            <div class="alert alert-success">
                <?php echo htmlspecialchars($success_message); ?>
                <div style="margin-top: 10px; font-size: 14px;">
                    Redirecting to dashboard...
                </div>
            </div>
        <?php endif; ?>

        <form method="POST" id="schoolRegistrationForm">
            <input type="hidden" name="action" value="register_school">
            
            <div class="form-row">
                <div class="form-group">
                    <label for="school_name">School Name <span class="required">*</span></label>
                    <input type="text" id="school_name" name="school_name" required
                           value="<?php echo htmlspecialchars($_POST['school_name'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label for="school_code">School Code <span class="required">*</span></label>
                    <input type="text" id="school_code" name="school_code" required minlength="3" 
                           style="text-transform: uppercase;"
                           value="<?php echo htmlspecialchars($_POST['school_code'] ?? ''); ?>">
                    <div class="field-help">Unique identifier for your school (min 3 chars)</div>
                </div>
            </div>

            <div class="form-group full-width">
                <label for="address">School Address <span class="required">*</span></label>
                <textarea id="address" name="address" required><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="district">District <span class="required">*</span></label>
                    <input type="text" id="district" name="district" required
                           value="<?php echo htmlspecialchars($_POST['district'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label for="pincode">Pincode <span class="required">*</span></label>
                    <input type="text" id="pincode" name="pincode" required pattern="[0-9]{6}"
                           value="<?php echo htmlspecialchars($_POST['pincode'] ?? ''); ?>">
                    <div class="field-help">6-digit pincode</div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="board_type">Board Type <span class="required">*</span></label>
                    <select id="board_type" name="board_type" required>
                        <option value="">Select Board Type</option>
                        <option value="CBSE" <?php echo (($_POST['board_type'] ?? '') === 'CBSE') ? 'selected' : ''; ?>>CBSE</option>
                        <option value="TNSC" <?php echo (($_POST['board_type'] ?? '') === 'TNSC') ? 'selected' : ''; ?>>State Board</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="contact_person">Contact Person <span class="required">*</span></label>
                    <input type="text" id="contact_person" name="contact_person" required
                           value="<?php echo htmlspecialchars($_POST['contact_person'] ?? ''); ?>">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="phone">Contact Phone <span class="required">*</span></label>
                    <input type="tel" id="phone" name="phone" required pattern="[6-9][0-9]{9}" 
                           placeholder="Enter 10-digit mobile number"
                           value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                    <div class="field-help">10 digits starting with 6-9</div>
                </div>
                
                <div class="form-group">
                    <label for="email">Contact Email <span class="required">*</span></label>
                    <input type="email" id="email" name="email" required
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                </div>
            </div>

            <button type="submit" class="register-btn">Register School</button>
        </form>

        <div class="back-link">
            <p><a href="dashboard.php">← Back to Dashboard</a></p>
        </div>
    </div>

    <script>
        document.getElementById('schoolRegistrationForm').addEventListener('submit', function(e) {
            const phone = document.getElementById('phone').value;
            const pincode = document.getElementById('pincode').value;
            const email = document.getElementById('email').value;
            
            // Validate phone number
            if (!/^[6-9]\d{9}$/.test(phone)) {
                e.preventDefault();
                alert('Please enter a valid 10-digit mobile number starting with 6-9');
                return false;
            }
            
            // Validate pincode
            if (!/^\d{6}$/.test(pincode)) {
                e.preventDefault();
                alert('Please enter a valid 6-digit pincode');
                return false;
            }
            
            // Validate email
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                e.preventDefault();
                alert('Please enter a valid email address');
                return false;
            }
        });

        // Real-time validation
        document.getElementById('phone').addEventListener('input', function() {
            const phone = this.value;
            if (phone && !/^[6-9]\d{9}$/.test(phone)) {
                this.style.borderColor = '#e74c3c';
            } else {
                this.style.borderColor = '#ddd';
            }
        });

        document.getElementById('pincode').addEventListener('input', function() {
            const pincode = this.value;
            if (pincode && !/^\d{6}$/.test(pincode)) {
                this.style.borderColor = '#e74c3c';
            } else {
                this.style.borderColor = '#ddd';
            }
        });

        document.getElementById('email').addEventListener('input', function() {
            const email = this.value;
            if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                this.style.borderColor = '#e74c3c';
            } else {
                this.style.borderColor = '#ddd';
            }
        });

        // Auto-uppercase school code
        document.getElementById('school_code').addEventListener('input', function() {
            this.value = this.value.toUpperCase();
        });
    </script>
</body>
</html>
