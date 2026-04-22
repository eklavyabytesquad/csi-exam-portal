<?php
require_once 'auth.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header("Location: dashboard.php");
    exit();
}

$success_message = '';
$error_message = '';

// Handle registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'register') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $user_type = $_POST['user_type'] ?? '';
    
    // Validation for user fields
    if (empty($username) || empty($email) || empty($password) || empty($full_name) || empty($user_type)) {
        $error_message = 'All required fields must be filled';
    } elseif ($password !== $confirm_password) {
        $error_message = 'Passwords do not match';
    } elseif (strlen($password) < 6) {
        $error_message = 'Password must be at least 6 characters long';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Invalid email format';
    } elseif (!empty($phone) && !preg_match('/^[6-9]\d{9}$/', $phone)) {
        $error_message = 'Invalid mobile number format (must be 10 digits starting with 6-9)';
    } elseif (strlen($username) < 3) {
        $error_message = 'Username must be at least 3 characters long';
    } else {
        // If user type is school_admin, validate school fields
        if ($user_type === 'school_admin') {
            $school_name = trim($_POST['school_name'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $district = trim($_POST['district'] ?? '');
            $pincode = trim($_POST['pincode'] ?? '');
            $board_type = $_POST['board_type'] ?? '';
            
            // Auto-generate school code using PDO
            try {
                $stmt = $pdo->prepare("SELECT school_code FROM schools ORDER BY school_id DESC LIMIT 1");
                $stmt->execute();
                $last_school = $stmt->fetch();
                
                if ($last_school) {
                    $last_code = intval($last_school['school_code']);
                    $school_code = str_pad($last_code + 1, 3, '0', STR_PAD_LEFT);
                } else {
                    $school_code = '001'; // First school
                }
            } catch(PDOException $e) {
                $school_code = '001'; // Default to first school on error
            }
            
            if (empty($school_name) || empty($address) || 
                empty($district) || empty($pincode) || empty($board_type)) {
                $error_message = 'All school fields are required for School Admin registration';
            } elseif (!preg_match('/^\d{6}$/', $pincode)) {
                $error_message = 'Invalid pincode format (must be 6 digits)';
            }
        }
        
        if (empty($error_message)) {
            $registration_data = [
                'username' => $username,
                'email' => $email,
                'password' => $password,
                'full_name' => $full_name,
                'phone' => $phone,
                'user_type' => $user_type
            ];
            
            // Add school data if user is school admin
            if ($user_type === 'school_admin') {
                $registration_data['school_data'] = [
                    'school_name' => $school_name,
                    'school_code' => strtoupper($school_code),
                    'address' => $address,
                    'district' => $district,
                    'pincode' => $pincode,
                    'board_type' => $board_type,
                    'contact_person' => $full_name,
                    'phone' => $phone,
                    'email' => $email
                ];
            }
            
            $result = registerUser($registration_data);
            if ($result['success']) {
                // Auto-login the user after successful registration
                if (loginUser($username, $password)) {
                    header("Location: dashboard.php");
                    exit();
                } else {
                    $success_message = $result['message'] . '. You can now login with your credentials.';
                }
            } else {
                $error_message = $result['message'];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CSI School Management - New Registration</title>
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

        .registration-container {
            background: white;
            border-radius: 15px;
            padding: 40px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 600px;
            margin: 0 auto;
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
        }

        .header h1 {
            color: #333;
            font-size: 28px;
            margin-bottom: 5px;
        }

        .header p {
            color: #666;
            font-size: 14px;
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
            font-family: inherit;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 60px;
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

        .login-link {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }

        .login-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 500;
        }

        .login-link a:hover {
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

        .password-requirements {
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
        }
    </style>
</head>
<body>
    <div class="registration-container">
        <div class="header">
            <div style="display: flex; align-items: center; justify-content: center; gap: 15px;">
                <img src="csi.jpg" alt="CSI Logo" style="width: 60px; height: 60px; border-radius: 50%;">
                <div>
                    <h1>COMPUTER SOCIETY OF INDIA</h1>
                    <p>CHENNAI CHAPTER - MODEL EXAM MANAGEMENT SYSTEM</p>
                    <p style="margin-top: 5px; font-size: 16px; font-weight: 500;">School Administrator Registration</p>
                </div>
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
            </div>
        <?php endif; ?>

        <form method="POST" id="registrationForm">
            <input type="hidden" name="action" value="register">
            <input type="hidden" name="user_type" value="school_admin">
            
            <!-- User Information Section -->
            <div style="background: #f8f9fa; padding: 20px; border-radius: 10px; margin-bottom: 25px;">
                <h3 style="color: #333; margin-bottom: 20px; font-size: 18px;">👤 Administrator Information</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="username">Username <span class="required">*</span></label>
                        <input type="text" id="username" name="username" required minlength="3" 
                               value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email <span class="required">*</span></label>
                        <input type="email" id="email" name="email" required
                               value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="full_name">Full Name <span class="required">*</span></label>
                        <input type="text" id="full_name" name="full_name" required
                               value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Phone Number <span class="required">*</span></label>
                        <input type="tel" id="phone" name="phone" pattern="[6-9][0-9]{9}" required
                               placeholder="Enter 10-digit mobile number"
                               value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                        <div class="password-requirements">
                            Must be 10 digits starting with 6-9
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Password <span class="required">*</span></label>
                        <input type="password" id="password" name="password" required minlength="6">
                        <div class="password-requirements">
                            Minimum 6 characters required
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
                    </div>
                </div>
            </div>

            <!-- School Information Section -->
            <div id="schoolSection" style="background: #e8f5e9; padding: 20px; border-radius: 10px; margin-bottom: 25px; border: 2px solid #4caf50;">
                <h3 style="color: #2e7d32; margin-bottom: 15px; font-size: 18px;">🏫 School Information</h3>
                <p style="color: #2e7d32; font-size: 14px; margin-bottom: 20px;">Please provide your school details. You will be registered as the administrator for this school. <strong>School code will be auto-generated.</strong></p>
                
                <div class="form-group full-width">
                    <label for="school_name">School Name <span class="required">*</span></label>
                    <input type="text" id="school_name" name="school_name"
                           value="<?php echo htmlspecialchars($_POST['school_name'] ?? ''); ?>">
                </div>

                <div class="form-group full-width">
                    <label for="address">School Address <span class="required">*</span></label>
                    <textarea id="address" name="address" rows="2"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="district">District <span class="required">*</span></label>
                        <input type="text" id="district" name="district"
                               value="<?php echo htmlspecialchars($_POST['district'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="pincode">Pincode <span class="required">*</span></label>
                        <input type="text" id="pincode" name="pincode" pattern="[0-9]{6}"
                               value="<?php echo htmlspecialchars($_POST['pincode'] ?? ''); ?>">
                        <div class="password-requirements">
                            6-digit pincode
                        </div>
                    </div>
                </div>

                <div class="form-group full-width">
                    <label for="board_type">Board Type <span class="required">*</span></label>
                    <select id="board_type" name="board_type">
                        <option value="">Select Board Type</option>
                        <option value="CBSE" <?php echo (($_POST['board_type'] ?? '') === 'CBSE') ? 'selected' : ''; ?>>CBSE</option>
                        <option value="TNSC" <?php echo (($_POST['board_type'] ?? '') === 'TNSC') ? 'selected' : ''; ?>>State Board</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="register-btn">Create Account</button>
        </form>

        <div class="login-link">
            <p>Already have an account? <a href="index.php">Login here</a></p>
        </div>
    </div>

    <script>
        // Set school fields as required on page load
        document.addEventListener('DOMContentLoaded', function() {
            const schoolFields = ['school_name', 'address', 'district', 'pincode', 'board_type'];
            schoolFields.forEach(fieldId => {
                const field = document.getElementById(fieldId);
                if (field) field.required = true;
            });
        });

        document.getElementById('registrationForm').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            const phone = document.getElementById('phone').value;
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
                return false;
            }
            
            if (password.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long!');
                return false;
            }

            if (!phone || !/^[6-9]\d{9}$/.test(phone)) {
                e.preventDefault();
                alert('Please enter a valid 10-digit mobile number starting with 6-9');
                return false;
            }

            // Validate school fields
            const schoolName = document.getElementById('school_name').value.trim();
            const address = document.getElementById('address').value.trim();
            const district = document.getElementById('district').value.trim();
            const pincode = document.getElementById('pincode').value.trim();
            const boardType = document.getElementById('board_type').value;
            
            if (!schoolName || !address || !district || !pincode || !boardType) {
                e.preventDefault();
                alert('All school fields are required!');
                return false;
            }
            
            if (!/^\d{6}$/.test(pincode)) {
                e.preventDefault();
                alert('Please enter a valid 6-digit pincode');
                return false;
            }
        });

        // Real-time email validation
        document.getElementById('email').addEventListener('input', function() {
            const email = this.value;
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            
            if (email && !emailRegex.test(email)) {
                this.style.borderColor = '#e74c3c';
            } else {
                this.style.borderColor = '#ddd';
            }
        });

        // Real-time phone validation
        document.getElementById('phone').addEventListener('input', function() {
            const phone = this.value;
            const phoneRegex = /^[6-9]\d{9}$/;
            
            if (phone && !phoneRegex.test(phone)) {
                this.style.borderColor = '#e74c3c';
            } else {
                this.style.borderColor = '#ddd';
            }
        });

        // Real-time password confirmation validation
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            
            if (confirmPassword && password !== confirmPassword) {
                this.style.borderColor = '#e74c3c';
            } else {
                this.style.borderColor = '#ddd';
            }
        });

        // Real-time pincode validation
        const pincodeField = document.getElementById('pincode');
        if (pincodeField) {
            pincodeField.addEventListener('input', function() {
                const pincode = this.value;
                if (pincode && !/^\d{6}$/.test(pincode)) {
                    this.style.borderColor = '#e74c3c';
                } else {
                    this.style.borderColor = '#ddd';
                }
            });
        }
    </script>
</body>
</html>
