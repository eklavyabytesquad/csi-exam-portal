<?php
session_start();

// Database configuration
$host = 'localhost:3308';
$database = 'new_school';
$username = 'root'; // Default XAMPP username
$password = ''; // Default XAMPP password (empty)

// Create connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Function to hash password
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

// Function to verify password
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// Function to login user
function loginUser($username, $password) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT user_id, username, email, password_hash, full_name, phone, user_type, status FROM users WHERE (username = ? OR email = ?) AND status = 'active'");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch();
        
        if ($user && verifyPassword($password, $user['password_hash'])) {
            // Update last login
            $updateStmt = $pdo->prepare("UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE user_id = ?");
            $updateStmt->execute([$user['user_id']]);
            
            // Set session variables
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['phone'] = $user['phone'];
            $_SESSION['user_type'] = $user['user_type'];
            $_SESSION['logged_in'] = true;
            $_SESSION['login_time'] = time();
            
            return true;
        }
        return false;
    } catch(PDOException $e) {
        error_log("Login error: " . $e->getMessage());
        return false;
    }
}

// Function to register new user
function registerUser($data) {
    global $pdo;
    
    try {
        // Check if username or email already exists
        $checkStmt = $pdo->prepare("SELECT user_id FROM users WHERE username = ? OR email = ?");
        $checkStmt->execute([$data['username'], $data['email']]);
        if ($checkStmt->fetch()) {
            return ['success' => false, 'message' => 'Username or email already exists'];
        }
        
        // Start transaction if school_admin
        if ($data['user_type'] === 'school_admin' && isset($data['school_data'])) {
            $pdo->beginTransaction();
            
            // Check if school code already exists
            $checkSchoolStmt = $pdo->prepare("SELECT school_id FROM schools WHERE school_code = ?");
            $checkSchoolStmt->execute([$data['school_data']['school_code']]);
            if ($checkSchoolStmt->fetch()) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'School code already exists'];
            }
            
            // Insert school first
            $schoolStmt = $pdo->prepare("INSERT INTO schools (school_name, school_code, address, district, pincode, board_type, contact_person, phone, email) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $schoolResult = $schoolStmt->execute([
                $data['school_data']['school_name'],
                $data['school_data']['school_code'],
                $data['school_data']['address'],
                $data['school_data']['district'],
                $data['school_data']['pincode'],
                $data['school_data']['board_type'],
                $data['school_data']['contact_person'],
                $data['school_data']['phone'],
                $data['school_data']['email']
            ]);
            
            if (!$schoolResult) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Failed to register school'];
            }
            
            $school_id = $pdo->lastInsertId();
        }
        
        // Insert new user
        $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, full_name, phone, user_type) VALUES (?, ?, ?, ?, ?, ?)");
        $hashedPassword = hashPassword($data['password']);
        
        $result = $stmt->execute([
            $data['username'],
            $data['email'],
            $hashedPassword,
            $data['full_name'],
            $data['phone'],
            $data['user_type']
        ]);
        
        if (!$result) {
            if ($data['user_type'] === 'school_admin' && isset($data['school_data'])) {
                $pdo->rollBack();
            }
            return ['success' => false, 'message' => 'Registration failed'];
        }
        
        $user_id = $pdo->lastInsertId();
        
        // If school_admin, create school-teacher association
        if ($data['user_type'] === 'school_admin' && isset($school_id)) {
            $teacherStmt = $pdo->prepare("INSERT INTO school_teachers (user_id, school_id, designation, joining_date) VALUES (?, ?, ?, CURDATE())");
            $teacherResult = $teacherStmt->execute([$user_id, $school_id, 'Administrator']);
            
            if (!$teacherResult) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Failed to associate user with school'];
            }
            
            $pdo->commit();
            return ['success' => true, 'message' => 'Registration successful! School registered with code: ' . $data['school_data']['school_code']];
        }
        
        return ['success' => true, 'message' => 'Registration successful'];
        
    } catch(PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Registration error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error occurred'];
    }
}

// Function to check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true;
}

// Function to logout user
function logoutUser() {
    session_unset();
    session_destroy();
    header("Location: index.php");
    exit();
}

// Function to get user role
function getUserRole() {
    return isset($_SESSION['user_type']) ? $_SESSION['user_type'] : null;
}

// Function to check user permission
function hasPermission($requiredRole) {
    if (!isLoggedIn()) {
        return false;
    }
    
    $userRole = getUserRole();
    $hierarchy = ['student' => 1, 'teacher' => 2, 'school_admin' => 3, 'admin' => 4];
    
    return isset($hierarchy[$userRole]) && isset($hierarchy[$requiredRole]) && 
           $hierarchy[$userRole] >= $hierarchy[$requiredRole];
}

// Function to check if user has school association
function hasSchoolAssociation($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM school_teachers WHERE user_id = ? AND is_active = 1");
        $stmt->execute([$user_id]);
        $result = $stmt->fetch();
        return $result['count'] > 0;
    } catch(PDOException $e) {
        error_log("School association check error: " . $e->getMessage());
        return false;
    }
}

// Function to register new school
function registerSchool($data) {
    global $pdo;
    
    try {
        // Check if school code already exists
        $checkStmt = $pdo->prepare("SELECT school_id FROM schools WHERE school_code = ?");
        $checkStmt->execute([$data['school_code']]);
        if ($checkStmt->fetch()) {
            return ['success' => false, 'message' => 'School code already exists'];
        }
        
        // Insert new school
        $stmt = $pdo->prepare("INSERT INTO schools (school_name, school_code, address, district, pincode, board_type, contact_person, phone, email) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $result = $stmt->execute([
            $data['school_name'],
            $data['school_code'],
            $data['address'],
            $data['district'],
            $data['pincode'],
            $data['board_type'],
            $data['contact_person'],
            $data['phone'],
            $data['email']
        ]);
        
        if ($result) {
            $school_id = $pdo->lastInsertId();
            
            // Create school-teacher association
            $teacherStmt = $pdo->prepare("INSERT INTO school_teachers (user_id, school_id, designation, joining_date) VALUES (?, ?, ?, CURDATE())");
            $teacherStmt->execute([$_SESSION['user_id'], $school_id, 'Administrator']);
            
            return ['success' => true, 'message' => 'School registration successful', 'school_id' => $school_id];
        } else {
            return ['success' => false, 'message' => 'School registration failed'];
        }
        
    } catch(PDOException $e) {
        error_log("School registration error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error occurred'];
    }
}

// Function to get school teachers
function getSchoolTeachers($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT u.user_id, u.username, u.email, u.full_name, u.phone, u.created_at, u.last_login,
                   st.designation, st.joining_date, st.is_active,
                   s.school_name, s.school_id
            FROM users u
            JOIN school_teachers st ON u.user_id = st.user_id
            JOIN schools s ON st.school_id = s.school_id
            WHERE s.school_id = (
                SELECT school_id FROM school_teachers WHERE user_id = ? AND is_active = 1 LIMIT 1
            )
            AND u.user_type IN ('teacher', 'school_admin')
            ORDER BY st.joining_date DESC
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        error_log("Get school teachers error: " . $e->getMessage());
        return [];
    }
}

// Function to count school teachers
function countSchoolTeachers($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as teacher_count
            FROM school_teachers st
            JOIN users u ON st.user_id = u.user_id
            WHERE st.school_id = (
                SELECT school_id FROM school_teachers WHERE user_id = ? AND is_active = 1 LIMIT 1
            )
            AND u.user_type = 'teacher'
            AND st.is_active = 1
        ");
        $stmt->execute([$user_id]);
        $result = $stmt->fetch();
        return $result['teacher_count'];
    } catch(PDOException $e) {
        error_log("Count school teachers error: " . $e->getMessage());
        return 0;
    }
}

// Function to add teacher to school
function addTeacherToSchool($data, $school_admin_id) {
    global $pdo;
    
    try {
        // Get the school_id of the admin
        $schoolStmt = $pdo->prepare("SELECT school_id FROM school_teachers WHERE user_id = ? AND is_active = 1 LIMIT 1");
        $schoolStmt->execute([$school_admin_id]);
        $school = $schoolStmt->fetch();
        
        if (!$school) {
            return ['success' => false, 'message' => 'School not found'];
        }
        
        $school_id = $school['school_id'];
        
        // Check if username or email already exists
        $checkStmt = $pdo->prepare("SELECT user_id FROM users WHERE username = ? OR email = ?");
        $checkStmt->execute([$data['username'], $data['email']]);
        if ($checkStmt->fetch()) {
            return ['success' => false, 'message' => 'Username or email already exists'];
        }
        
        // Check teacher limit
        $teacherCount = countSchoolTeachers($school_admin_id);
        if ($teacherCount >= 3) {
            return ['success' => false, 'message' => 'Maximum 3 teachers allowed per school'];
        }
        
        // Start transaction
        $pdo->beginTransaction();
        
        // Insert new user
        $userStmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, full_name, phone, user_type) VALUES (?, ?, ?, ?, ?, 'teacher')");
        $hashedPassword = hashPassword($data['password']);
        
        $userResult = $userStmt->execute([
            $data['username'],
            $data['email'],
            $hashedPassword,
            $data['full_name'],
            $data['phone']
        ]);
        
        if (!$userResult) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Failed to create user account'];
        }
        
        $new_user_id = $pdo->lastInsertId();
        
        // Insert into school_teachers
        $teacherStmt = $pdo->prepare("INSERT INTO school_teachers (user_id, school_id, designation, joining_date, is_active) VALUES (?, ?, ?, CURDATE(), 1)");
        $teacherResult = $teacherStmt->execute([
            $new_user_id,
            $school_id,
            $data['designation'] ?? 'Teacher'
        ]);
        
        if (!$teacherResult) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Failed to associate teacher with school'];
        }
        
        $pdo->commit();
        return ['success' => true, 'message' => 'Teacher added successfully'];
        
    } catch(PDOException $e) {
        $pdo->rollBack();
        error_log("Add teacher error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error occurred'];
    }
}

// Function to get school exam registration
function getSchoolExamRegistration($user_id, $exam_year = null) {
    global $pdo;
    
    try {
        $exam_year = $exam_year ?? date('Y');
        $stmt = $pdo->prepare("
            SELECT sr.*, s.school_name, s.school_code 
            FROM school_registrations sr
            JOIN school_teachers st ON sr.school_id = st.school_id
            JOIN schools s ON sr.school_id = s.school_id
            WHERE st.user_id = ? AND st.is_active = 1 AND sr.exam_year = ?
            LIMIT 1
        ");
        $stmt->execute([$user_id, $exam_year]);
        return $stmt->fetch();
    } catch(PDOException $e) {
        error_log("Get exam registration error: " . $e->getMessage());
        return null;
    }
}

// Function to get payment status for school registration
function getRegistrationPaymentStatus($user_id, $exam_year = null) {
    global $pdo;
    
    try {
        $exam_year = $exam_year ?? date('Y');
        
        // Get the most recent registration for this school and year
        $stmt = $pdo->prepare("
            SELECT 
                sr.registration_id,
                sr.total_amount,
                sr.payment_status as reg_payment_status,
                sr.status as registration_status,
                p.payment_id,
                p.payment_status as payment_status,
                p.amount as paid_amount,
                p.payment_date,
                p.payment_reference,
                s.school_name
            FROM school_registrations sr
            JOIN school_teachers st ON sr.school_id = st.school_id
            JOIN schools s ON sr.school_id = s.school_id
            LEFT JOIN payments p ON sr.registration_id = p.registration_id 
                AND p.payment_status = 'success'
            WHERE st.user_id = ? AND st.is_active = 1 AND sr.exam_year = ?
            ORDER BY sr.registration_date DESC
            LIMIT 1
        ");
        $stmt->execute([$user_id, $exam_year]);
        return $stmt->fetch();
    } catch(PDOException $e) {
        error_log("Get payment status error: " . $e->getMessage());
        return null;
    }
}

// Function to register school for exam
function registerSchoolForExam($data, $user_id) {
    global $pdo;
    
    try {
        // Get the school_id of the admin
        $schoolStmt = $pdo->prepare("SELECT school_id FROM school_teachers WHERE user_id = ? AND is_active = 1 LIMIT 1");
        $schoolStmt->execute([$user_id]);
        $school = $schoolStmt->fetch();
        
        if (!$school) {
            return ['success' => false, 'message' => 'School not found'];
        }
        
        $school_id = $school['school_id'];
        $exam_year = $data['exam_year'];
        
        // Check if already registered for this year
        $checkStmt = $pdo->prepare("SELECT registration_id FROM school_registrations WHERE school_id = ? AND exam_year = ?");
        $checkStmt->execute([$school_id, $exam_year]);
        if ($checkStmt->fetch()) {
            return ['success' => false, 'message' => 'School already registered for this exam year'];
        }
        
        // Calculate total amount based on different fees
        $cs_amount = ($data['cs_total'] ?? 0) * 55; // State board: ₹55
        $ca_amount = ($data['ca_total'] ?? 0) * 55; // State board: ₹55
        $cbse_cs_amount = ($data['cbse_cs_total'] ?? 0) * 20; // CBSE: ₹20
        $ip_amount = ($data['ip_total'] ?? 0) * 20; // CBSE: ₹20
        
        $total_amount = $cs_amount + $ca_amount + $cbse_cs_amount + $ip_amount;
        $total_students = ($data['cs_total'] ?? 0) + ($data['ca_total'] ?? 0) + ($data['cbse_cs_total'] ?? 0) + ($data['ip_total'] ?? 0);
        
        // Use average fee for storage (for compatibility)
        $avg_fee = $total_students > 0 ? $total_amount / $total_students : 0;
        
        // Insert registration
        $stmt = $pdo->prepare("
            INSERT INTO school_registrations 
            (school_id, exam_year, registered_by, cs_total, ca_total, cbse_cs_total, ip_total, fee_per_student) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $result = $stmt->execute([
            $school_id,
            $exam_year,
            $user_id,
            $data['cs_total'] ?? 0,
            $data['ca_total'] ?? 0,
            $data['cbse_cs_total'] ?? 0,
            $data['ip_total'] ?? 0,
            $avg_fee
        ]);
        
        if ($result) {
            return ['success' => true, 'message' => 'Exam registration successful'];
        } else {
            return ['success' => false, 'message' => 'Registration failed'];
        }
        
    } catch(PDOException $e) {
        error_log("Exam registration error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error occurred'];
    }
}

// Handle AJAX login request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    header('Content-Type: application/json');
    
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Username and password are required']);
        exit();
    }
    
    if (loginUser($username, $password)) {
        echo json_encode(['success' => true, 'message' => 'Login successful', 'redirect' => 'dashboard.php']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
    }
    exit();
}

// Handle logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    logoutUser();
}
?>
