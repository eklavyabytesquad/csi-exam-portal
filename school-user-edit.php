<?php
require_once 'auth.php';

// Redirect if not logged in or not school admin
if (!isLoggedIn() || $_SESSION['user_type'] !== 'school_admin') {
    header("Location: dashboard.php");
    exit();
}

$response = ['success' => false, 'message' => ''];

// Function to get teacher details by user_id
function getTeacherDetails($user_id, $school_admin_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT u.user_id, u.username, u.email, u.full_name, u.phone, 
                   st.designation, st.is_active, s.school_id
            FROM users u
            JOIN school_teachers st ON u.user_id = st.user_id
            JOIN schools s ON st.school_id = s.school_id
            WHERE u.user_id = ? 
            AND s.school_id = (
                SELECT school_id FROM school_teachers 
                WHERE user_id = ? AND is_active = 1 LIMIT 1
            )
            AND u.user_type IN ('teacher', 'school_admin')
        ");
        $stmt->execute([$user_id, $school_admin_id]);
        return $stmt->fetch();
    } catch(PDOException $e) {
        error_log("Get teacher details error: " . $e->getMessage());
        return null;
    }
}

// Function to update teacher details
function updateTeacherDetails($data, $school_admin_id) {
    global $pdo;
    
    try {
        $user_id = $data['user_id'];
        
        // Verify that this teacher belongs to the same school as the admin
        $teacher = getTeacherDetails($user_id, $school_admin_id);
        if (!$teacher) {
            return ['success' => false, 'message' => 'Teacher not found or access denied'];
        }
        
        // Check if username or email already exists for other users
        $checkStmt = $pdo->prepare("SELECT user_id FROM users WHERE (username = ? OR email = ?) AND user_id != ?");
        $checkStmt->execute([$data['username'], $data['email'], $user_id]);
        if ($checkStmt->fetch()) {
            return ['success' => false, 'message' => 'Username or email already exists'];
        }
        
        // Start transaction
        $pdo->beginTransaction();
        
        // Update users table
        $userUpdateStmt = $pdo->prepare("
            UPDATE users 
            SET username = ?, email = ?, full_name = ?, phone = ?
            WHERE user_id = ?
        ");
        
        $userResult = $userUpdateStmt->execute([
            $data['username'],
            $data['email'],
            $data['full_name'],
            $data['phone'],
            $user_id
        ]);
        
        // Update school_teachers table
        $teacherUpdateStmt = $pdo->prepare("
            UPDATE school_teachers 
            SET designation = ?, is_active = ?
            WHERE user_id = ?
        ");
        
        $teacherResult = $teacherUpdateStmt->execute([
            $data['designation'],
            $data['is_active'],
            $user_id
        ]);
        
        // Update password if provided
        if (!empty($data['new_password'])) {
            $passwordStmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
            $hashedPassword = hashPassword($data['new_password']);
            $passwordResult = $passwordStmt->execute([$hashedPassword, $user_id]);
            
            if (!$passwordResult) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Failed to update password'];
            }
        }
        
        if ($userResult && $teacherResult) {
            $pdo->commit();
            return ['success' => true, 'message' => 'Teacher details updated successfully'];
        } else {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Failed to update teacher details'];
        }
        
    } catch(PDOException $e) {
        $pdo->rollBack();
        error_log("Update teacher error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error occurred'];
    }
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'get_teacher':
            $user_id = intval($_POST['user_id'] ?? 0);
            $teacher = getTeacherDetails($user_id, $_SESSION['user_id']);
            
            if ($teacher) {
                $response = ['success' => true, 'data' => $teacher];
            } else {
                $response = ['success' => false, 'message' => 'Teacher not found'];
            }
            break;
            
        case 'update_teacher':
            // Validation
            $user_id = intval($_POST['user_id'] ?? 0);
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $full_name = trim($_POST['full_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $designation = trim($_POST['designation'] ?? 'Teacher');
            $is_active = intval($_POST['is_active'] ?? 1);
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            
            // Basic validation
            if (empty($username) || empty($email) || empty($full_name)) {
                $response = ['success' => false, 'message' => 'Username, email, and full name are required'];
                break;
            }
            
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $response = ['success' => false, 'message' => 'Invalid email format'];
                break;
            }
            
            if (!empty($phone) && !preg_match('/^[6-9]\d{9}$/', $phone)) {
                $response = ['success' => false, 'message' => 'Invalid mobile number format'];
                break;
            }
            
            if (strlen($username) < 3) {
                $response = ['success' => false, 'message' => 'Username must be at least 3 characters long'];
                break;
            }
            
            // Password validation if provided
            if (!empty($new_password)) {
                if (strlen($new_password) < 6) {
                    $response = ['success' => false, 'message' => 'Password must be at least 6 characters long'];
                    break;
                }
                
                if ($new_password !== $confirm_password) {
                    $response = ['success' => false, 'message' => 'Passwords do not match'];
                    break;
                }
            }
            
            $data = [
                'user_id' => $user_id,
                'username' => $username,
                'email' => $email,
                'full_name' => $full_name,
                'phone' => $phone,
                'designation' => $designation,
                'is_active' => $is_active,
                'new_password' => $new_password
            ];
            
            $response = updateTeacherDetails($data, $_SESSION['user_id']);
            break;
            
        default:
            $response = ['success' => false, 'message' => 'Invalid action'];
    }
    
    echo json_encode($response);
    exit();
}

// If not AJAX request, redirect back
header("Location: teacher-menu.php");
exit();
?>