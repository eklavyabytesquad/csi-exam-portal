<?php
require_once 'auth.php';

// Redirect if not logged in or not school admin
if (!isLoggedIn() || $_SESSION['user_type'] !== 'school_admin') {
    header("Location: dashboard.php");
    exit();
}

$response = ['success' => false, 'message' => ''];

// Function to get student details by user_id
function getStudentDetails($user_id, $school_admin_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT u.user_id, u.username, u.email, u.full_name, u.phone, u.status,
                   s.student_id, s.roll_number, s.class, s.exam_year, s.subject, s.marks, s.is_active,
                   sc.school_id
            FROM users u
            JOIN students s ON u.user_id = s.user_id
            JOIN schools sc ON s.school_id = sc.school_id
            WHERE u.user_id = ? 
            AND sc.school_id = (
                SELECT school_id FROM school_teachers 
                WHERE user_id = ? AND is_active = 1 LIMIT 1
            )
            AND u.user_type = 'student'
        ");
        $stmt->execute([$user_id, $school_admin_id]);
        return $stmt->fetch();
    } catch(PDOException $e) {
        error_log("Get student details error: " . $e->getMessage());
        return null;
    }
}

// Function to update student details
function updateStudentDetails($data, $school_admin_id) {
    global $pdo;
    
    try {
        $user_id = $data['user_id'];
        
        // Verify that this student belongs to the same school as the admin
        $student = getStudentDetails($user_id, $school_admin_id);
        if (!$student) {
            return ['success' => false, 'message' => 'Student not found or access denied'];
        }
        
        // Check if username or email already exists for other users
        $checkStmt = $pdo->prepare("SELECT user_id FROM users WHERE (username = ? OR email = ?) AND user_id != ?");
        $checkStmt->execute([$data['username'], $data['email'], $user_id]);
        if ($checkStmt->fetch()) {
            return ['success' => false, 'message' => 'Username or email already exists'];
        }
        
        // Check if roll number already exists for other students in same school and year
        $rollCheckStmt = $pdo->prepare("
            SELECT student_id FROM students 
            WHERE roll_number = ? AND school_id = ? AND exam_year = ? AND user_id != ?
        ");
        $rollCheckStmt->execute([$data['roll_number'], $student['school_id'], $data['exam_year'], $user_id]);
        if ($rollCheckStmt->fetch()) {
            return ['success' => false, 'message' => 'Roll number already exists for this year'];
        }
        
        // Start transaction
        $pdo->beginTransaction();
        
        // Update users table
        $userUpdateStmt = $pdo->prepare("
            UPDATE users 
            SET username = ?, email = ?, full_name = ?, phone = ?, status = ?
            WHERE user_id = ?
        ");
        
        $userResult = $userUpdateStmt->execute([
            $data['username'],
            $data['email'],
            $data['full_name'],
            $data['phone'],
            $data['status'],
            $user_id
        ]);
        
        // Update students table
        $studentUpdateStmt = $pdo->prepare("
            UPDATE students 
            SET roll_number = ?, class = ?, exam_year = ?, subject = ?, marks = ?, is_active = ?
            WHERE user_id = ?
        ");
        
        $studentResult = $studentUpdateStmt->execute([
            $data['roll_number'],
            $data['class'],
            $data['exam_year'],
            $data['subject'],
            $data['marks'],
            $data['is_active'],
            $user_id
        ]);
        
        // Update password if provided
        if (!empty($data['new_password'])) {
            $passwordStmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
            $hashedPassword = password_hash($data['new_password'], PASSWORD_DEFAULT);
            $passwordResult = $passwordStmt->execute([$hashedPassword, $user_id]);
            
            if (!$passwordResult) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Failed to update password'];
            }
        }
        
        if ($userResult && $studentResult) {
            $pdo->commit();
            return ['success' => true, 'message' => 'Student details updated successfully'];
        } else {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Failed to update student details'];
        }
        
    } catch(PDOException $e) {
        $pdo->rollBack();
        error_log("Update student error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error occurred'];
    }
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    $action = $_POST['action'] ?? '';
    
    switch ($action) {
        case 'get_student':
            $user_id = intval($_POST['user_id'] ?? 0);
            $student = getStudentDetails($user_id, $_SESSION['user_id']);
            
            if ($student) {
                $response = ['success' => true, 'data' => $student];
            } else {
                $response = ['success' => false, 'message' => 'Student not found'];
            }
            break;
            
        case 'update_student':
            // Validation
            $user_id = intval($_POST['user_id'] ?? 0);
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $full_name = trim($_POST['full_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $roll_number = trim($_POST['roll_number'] ?? '');
            $class = trim($_POST['class'] ?? '');
            $exam_year = intval($_POST['exam_year'] ?? 0);
            $subject = trim($_POST['subject'] ?? '') ?: null;
            $marks = !empty($_POST['marks']) ? floatval($_POST['marks']) : null;
            $status = $_POST['status'] ?? 'active';
            $is_active = intval($_POST['is_active'] ?? 1);
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            
            // Basic validation
            if (empty($username) || empty($email) || empty($full_name) || empty($roll_number) || empty($class) || empty($exam_year)) {
                $response = ['success' => false, 'message' => 'All required fields must be filled'];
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
            
            if ($marks !== null && ($marks < 0 || $marks > 100)) {
                $response = ['success' => false, 'message' => 'Marks must be between 0 and 100'];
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
                'roll_number' => $roll_number,
                'class' => $class,
                'exam_year' => $exam_year,
                'subject' => $subject,
                'marks' => $marks,
                'status' => $status,
                'is_active' => $is_active,
                'new_password' => $new_password
            ];
            
            $response = updateStudentDetails($data, $_SESSION['user_id']);
            break;
            
        default:
            $response = ['success' => false, 'message' => 'Invalid action'];
    }
    
    echo json_encode($response);
    exit();
}

// If not AJAX request, redirect back
header("Location: students.php");
exit();
?>