<?php
require_once 'auth.php';


// Redirect if not logged in or not school admin
if (!isLoggedIn() || $_SESSION['user_type'] !== 'school_admin') {
    header("Location: dashboard.php");
    exit();
}

$success_message = '';
$error_message = '';
$upload_results = [];

// Handle AJAX delete request
if (isset($_POST['action']) && $_POST['action'] === 'delete_student') {
    header('Content-Type: application/json');
    
    if (!isset($_POST['user_id'])) {
        echo json_encode(['success' => false, 'message' => 'User ID is required']);
        exit();
    }
    
    $user_id = (int)$_POST['user_id'];
    
    try {
        // First, get student info for confirmation
        $stmt = $pdo->prepare("SELECT s.*, u.full_name FROM students s JOIN users u ON s.user_id = u.user_id WHERE s.user_id = ?");
        $stmt->execute([$user_id]);
        $student = $stmt->fetch();
        
        if (!$student) {
            echo json_encode(['success' => false, 'message' => 'Student not found']);
            exit();
        }
        
        $pdo->beginTransaction();
        
        // Delete from students table first (child table)
        $stmt = $pdo->prepare("DELETE FROM students WHERE user_id = ?");
        $deleted_students = $stmt->execute([$user_id]);
        
        // Delete from users table (parent table)
        $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
        $deleted_users = $stmt->execute([$user_id]);
        
        $pdo->commit();
        
        echo json_encode([
            'success' => true, 
            'message' => 'Student "' . htmlspecialchars($student['full_name']) . '" deleted successfully from both tables'
        ]);
        exit();
        
    } catch(Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        exit();
    }
}

// Handle AJAX bulk delete request
if (isset($_POST['action']) && $_POST['action'] === 'bulk_delete_students') {
    header('Content-Type: application/json');
    
    if (!isset($_POST['user_ids']) || empty($_POST['user_ids'])) {
        echo json_encode(['success' => false, 'message' => 'No students selected']);
        exit();
    }
    
    $user_ids = json_decode($_POST['user_ids'], true);
    
    if (!is_array($user_ids) || empty($user_ids)) {
        echo json_encode(['success' => false, 'message' => 'Invalid student IDs']);
        exit();
    }
    
    $deleted_count = 0;
    $failed_count = 0;
    $deleted_names = [];
    
    try {
        foreach ($user_ids as $user_id) {
            $user_id = (int)$user_id;
            
            try {
                // Get student info
                $stmt = $pdo->prepare("SELECT s.*, u.full_name FROM students s JOIN users u ON s.user_id = u.user_id WHERE s.user_id = ?");
                $stmt->execute([$user_id]);
                $student = $stmt->fetch();
                
                if (!$student) {
                    $failed_count++;
                    continue;
                }
                
                $pdo->beginTransaction();
                
                // Delete from students table first
                $stmt = $pdo->prepare("DELETE FROM students WHERE user_id = ?");
                $stmt->execute([$user_id]);
                
                // Delete from users table
                $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
                $stmt->execute([$user_id]);
                
                $pdo->commit();
                
                $deleted_count++;
                $deleted_names[] = $student['full_name'];
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $failed_count++;
            }
        }
        
        $message = "Successfully deleted $deleted_count student(s)";
        if ($failed_count > 0) {
            $message .= " ($failed_count failed)";
        }
        
        echo json_encode([
            'success' => true, 
            'message' => $message,
            'deleted_count' => $deleted_count,
            'failed_count' => $failed_count
        ]);
        exit();
        
    } catch(Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        exit();
    }
}

// Get school information for the logged-in user
function getUserSchool($user_id) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT s.*, st.designation 
            FROM schools s
            JOIN school_teachers st ON s.school_id = st.school_id
            WHERE st.user_id = ? AND st.is_active = 1 AND s.status = 'active'
            LIMIT 1
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetch();
    } catch(PDOException $e) {
        return null;
    }
}

// Get subject code from subject identifier
function getSubjectCode($subject) {
    $subject_codes = [
        'CS' => '01',
        'CA' => '02',
        'CBSE-CS' => '03',
        'IP' => '04'
    ];
    return $subject_codes[$subject] ?? '00';
}

// Normalize subject input (accepts full name, code, or shortform)
function normalizeSubject($input) {
    $input = trim($input);
    
    // Mapping of all accepted formats to shortform
    $subject_mapping = [
        // Shortforms (already normalized)
        'CS' => 'CS',
        'CA' => 'CA',
        'CBSE-CS' => 'CBSE-CS',
        'IP' => 'IP',
        
        // Numeric codes (both with and without leading zero - Excel removes leading zeros)
        '01' => 'CS',
        '1' => 'CS',
        '02' => 'CA',
        '2' => 'CA',
        '03' => 'CBSE-CS',
        '3' => 'CBSE-CS',
        '04' => 'IP',
        '4' => 'IP',
        
        // Full names - Computer Science variations
        'COMPUTER SCIENCE' => 'CS',
        'COMPUTER SCIENCE (CS)' => 'CS',
        'STATE BOARD COMPUTER SCIENCE' => 'CS',
        'COMPUTER SCIENCE (STATE BOARD)' => 'CS',
        'COMPUTER SCIENCE - STATE BOARD' => 'CS',
        
        // Full names - Computer Applications variations
        'COMPUTER APPLICATIONS' => 'CA',
        'COMPUTER APPLICATIONS (CA)' => 'CA',
        'STATE BOARD COMPUTER APPLICATIONS' => 'CA',
        'COMPUTER APPLICATIONS (STATE BOARD)' => 'CA',
        'COMPUTER APPLICATIONS - STATE BOARD' => 'CA',
        
        // Full names - CBSE Computer Science variations
        'CBSE COMPUTER SCIENCE' => 'CBSE-CS',
        'CBSE CS' => 'CBSE-CS',
        'CBSE - COMPUTER SCIENCE' => 'CBSE-CS',
        'CBSE BOARD COMPUTER SCIENCE' => 'CBSE-CS',
        'COMPUTER SCIENCE (CBSE)' => 'CBSE-CS',
        'COMPUTER SCIENCE - CBSE' => 'CBSE-CS',
        
        // Full names - Informatics Practices variations
        'INFORMATICS PRACTICES' => 'IP',
        'INFORMATICS PRACTICES (IP)' => 'IP',
        'IP - INFORMATICS PRACTICES' => 'IP',
        'CBSE INFORMATICS PRACTICES' => 'IP',
        'INFORMATICS PRACTICES (CBSE)' => 'IP',
        'INFORMATICS PRACTICES - CBSE' => 'IP',
    ];
    
    // Convert to uppercase for case-insensitive matching
    $input_upper = strtoupper($input);
    
    // Return normalized shortform or null if not found
    return $subject_mapping[$input_upper] ?? null;
}

// Get subject full name from code
function getSubjectName($subject_code) {
    $subject_names = [
        'CS' => 'Computer Science (State Board)',
        'CA' => 'Computer Applications (State Board)',
        'CBSE-CS' => 'CBSE Computer Science',
        'IP' => 'Informatics Practices (CBSE)'
    ];
    return $subject_names[$subject_code] ?? $subject_code;
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $school = getUserSchool($_SESSION['user_id']);
    if (!$school) {
        $error_message = 'School information not found';
    } else {
        if (isset($_POST['action']) && $_POST['action'] === 'add_student') {
            // Handle individual student addition
            $full_name = trim($_POST['full_name']);
            $email = trim($_POST['email']);
            $class = trim($_POST['class']);
            $subject = trim($_POST['subject']);
            $exam_year = date('Y'); // Current year
            
            if (empty($full_name) || empty($email) || empty($class) || empty($subject)) {
                $error_message = 'All fields are required: Full Name, Email, Class, and Subject';
            } else {
                // Check registration and limits
                $registration = getSchoolRegistration($school['school_id']);
                if (!$registration) {
                    $error_message = 'Please register for the exam first before adding students.';
                } elseif ($registration['status'] !== 'approved') {
                    $error_message = 'Your exam registration is ' . $registration['status'] . '. Please wait for admin approval before adding students.';
                } else {
                    // Check subject-wise limit
                    $subject_limits = [
                        'CS' => $registration['cs_total'],
                        'CA' => $registration['ca_total'],
                        'CBSE-CS' => $registration['cbse_cs_total'],
                        'IP' => $registration['ip_total']
                    ];
                    
                    $current_count = getStudentCountBySubject($school['school_id'], $subject);
                    $allowed_count = $subject_limits[$subject] ?? 0;
                    
                    // Check if subject was registered (has allocation > 0)
                    if ($allowed_count <= 0) {
                        $error_message = "You did not register for $subject in your exam registration. Please register for this subject first or choose a different subject.";
                    } elseif ($current_count >= $allowed_count) {
                        $error_message = "Student limit reached for $subject. You can only register $allowed_count students for this subject. Currently: $current_count students.";
                    } else {
                try {
                    $pdo->beginTransaction();
                    
                    // Get subject code
                    $subject_code = getSubjectCode($subject);
                    
                    // Auto-generate GRNO: school_code(3) + subject_code(2) + sequential(3)
                    $stmt = $pdo->prepare("SELECT MAX(CAST(SUBSTRING(roll_number, 6, 3) AS UNSIGNED)) as max_seq FROM students WHERE school_id = ? AND exam_year = ? AND subject = ?");
                    $stmt->execute([$school['school_id'], $exam_year, $subject]);
                    $result = $stmt->fetch();
                    $next_seq = $result['max_seq'] ? $result['max_seq'] + 1 : 1;
                    $sequential = str_pad($next_seq, 3, '0', STR_PAD_LEFT);
                    
                    // Format: SchoolCode(3) + SubjectCode(2) + Sequential(3)
                    $roll_number = $school['school_code'] . $subject_code . $sequential;
                    
                    // Create username from email
                    $username = explode('@', $email)[0];
                    $original_username = $username;
                    $counter = 1;
                    
                    // Check for duplicate username
                    while (true) {
                        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
                        $stmt->execute([$username]);
                        if ($stmt->fetchColumn() == 0) break;
                        $username = $original_username . $counter++;
                    }
                    
                    // Create user account
                    $password = 'student' . rand(1000, 9999); // Generate random password
                    $password_hash = password_hash($password, PASSWORD_DEFAULT);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO users (username, email, password_hash, full_name, user_type, status) 
                        VALUES (?, ?, ?, ?, 'student', 'active')
                    ");
                    $stmt->execute([$username, $email, $password_hash, $full_name]);
                    $user_id = $pdo->lastInsertId();
                    
                    // Create student record
                    $stmt = $pdo->prepare("
                        INSERT INTO students (user_id, school_id, roll_number, class, exam_year, subject, is_active) 
                        VALUES (?, ?, ?, ?, ?, ?, 1)
                    ");
                    $stmt->execute([$user_id, $school['school_id'], $roll_number, $class, $exam_year, $subject]);
                    
                    $pdo->commit();
                    $roll_number_formatted = substr($roll_number, 0, 3) . ' - ' . substr($roll_number, 3, 2) . ' - ' . substr($roll_number, 5, 3);
                    $success_message = "Student added successfully! GRNO: <strong style='font-size: 18px; color: #667eea;'>$roll_number_formatted</strong>, Username: $username, Password: $password";
                    
                } catch(PDOException $e) {
                    $pdo->rollBack();
                    if ($e->getCode() == 23000) { // Integrity constraint violation
                        if (strpos($e->getMessage(), 'email') !== false) {
                            $error_message = 'Email already exists';
                        } elseif (strpos($e->getMessage(), 'unique_roll_school_year') !== false) {
                            $error_message = 'Roll number already exists for this year';
                        } else {
                            $error_message = 'Duplicate entry found';
                        }
                    } else {
                        $error_message = 'Database error: ' . $e->getMessage();
                    }
                }
                    }
                }
            }
        } elseif (isset($_POST['action']) && $_POST['action'] === 'bulk_upload') {
            // Handle CSV bulk upload
            // Check registration first
            $registration = getSchoolRegistration($school['school_id']);
            if (!$registration) {
                $error_message = 'Please register for the exam first before uploading students.';
            } elseif ($registration['status'] !== 'approved') {
                $error_message = 'Your exam registration is ' . $registration['status'] . '. Please wait for admin approval before uploading students.';
            } elseif (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['csv_file'];
                
                if ($file['type'] !== 'text/csv' && pathinfo($file['name'], PATHINFO_EXTENSION) !== 'csv') {
                    $error_message = 'Please upload a CSV file';
                } else {
                    // Get subject limits
                    $subject_limits = [
                        'CS' => $registration['cs_total'],
                        'CA' => $registration['ca_total'],
                        'CBSE-CS' => $registration['cbse_cs_total'],
                        'IP' => $registration['ip_total']
                    ];
                    $csv_data = array_map('str_getcsv', file($file['tmp_name']));
                    $header = array_shift($csv_data); // Remove header row
                    
                    $successful_imports = 0;
                    $failed_imports = 0;
                    $upload_results = [];
                    
                    foreach ($csv_data as $row_index => $row) {
                        if (count($row) < 4) continue; // Skip incomplete rows
                        
                        $full_name = trim($row[0]);
                        $email = trim($row[1]);
                        $class = trim($row[2]);
                        $subject_input = trim($row[3]);
                        $exam_year = date('Y'); // Current year
                        
                        // Normalize subject to shortform
                        $subject = normalizeSubject($subject_input);
                        
                        if (!$subject) {
                            $upload_results[] = [
                                'row' => $row_index + 2,
                                'status' => 'failed',
                                'message' => "Invalid subject: '$subject_input'. Use CS, CA, CBSE-CS, IP, or full names",
                                'data' => $row
                            ];
                            $failed_imports++;
                            continue;
                        }
                        
                        // Check if subject was registered (has allocation > 0)
                        $allowed_count = $subject_limits[$subject] ?? 0;
                        if ($allowed_count <= 0) {
                            $upload_results[] = [
                                'row' => $row_index + 2,
                                'status' => 'failed',
                                'message' => "Subject $subject not registered. Please register for this subject first.",
                                'data' => $row
                            ];
                            $failed_imports++;
                            continue;
                        }
                        
                        // Check subject limit
                        $current_count = getStudentCountBySubject($school['school_id'], $subject);
                        
                        if ($current_count >= $allowed_count) {
                            $upload_results[] = [
                                'row' => $row_index + 2,
                                'status' => 'failed',
                                'message' => "Limit reached for $subject (max: $allowed_count)",
                                'data' => $row
                            ];
                            $failed_imports++;
                            continue;
                        }
                        
                        if (empty($full_name) || empty($email) || empty($class) || empty($subject_input)) {
                            $upload_results[] = [
                                'row' => $row_index + 2,
                                'status' => 'failed',
                                'message' => 'Missing required fields (Name, Email, Class, Subject)',
                                'data' => $row
                            ];
                            $failed_imports++;
                            continue;
                        }
                        
                        try {
                            $pdo->beginTransaction();
                            
                            // Get subject code
                            $subject_code = getSubjectCode($subject);
                            
                            // Auto-generate GRNO: school_code(3) + subject_code(2) + sequential(3)
                            $stmt = $pdo->prepare("SELECT MAX(CAST(SUBSTRING(roll_number, 6, 3) AS UNSIGNED)) as max_seq FROM students WHERE school_id = ? AND exam_year = ? AND subject = ?");
                            $stmt->execute([$school['school_id'], $exam_year, $subject]);
                            $result = $stmt->fetch();
                            $next_seq = $result['max_seq'] ? $result['max_seq'] + 1 : 1;
                            $sequential = str_pad($next_seq, 3, '0', STR_PAD_LEFT);
                            
                            // Format: SchoolCode(3) + SubjectCode(2) + Sequential(3)
                            $roll_number = $school['school_code'] . $subject_code . $sequential;
                            
                            // Create username from email
                            $username = explode('@', $email)[0];
                            $original_username = $username;
                            $counter = 1;
                            
                            // Check for duplicate username
                            while (true) {
                                $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE username = ?");
                                $stmt->execute([$username]);
                                if ($stmt->fetchColumn() == 0) break;
                                $username = $original_username . $counter++;
                            }
                            
                            // Create user account
                            $password = 'student' . rand(1000, 9999);
                            $password_hash = password_hash($password, PASSWORD_DEFAULT);
                            
                            $stmt = $pdo->prepare("
                                INSERT INTO users (username, email, password_hash, full_name, user_type, status) 
                                VALUES (?, ?, ?, ?, 'student', 'active')
                            ");
                            $stmt->execute([$username, $email, $password_hash, $full_name]);
                            $user_id = $pdo->lastInsertId();
                            
                            // Create student record
                            $stmt = $pdo->prepare("
                                INSERT INTO students (user_id, school_id, roll_number, class, exam_year, subject, is_active) 
                                VALUES (?, ?, ?, ?, ?, ?, 1)
                            ");
                            $stmt->execute([$user_id, $school['school_id'], $roll_number, $class, $exam_year, $subject]);
                            
                            $pdo->commit();
                            
                            // Format roll number for display
                            $roll_number_formatted = substr($roll_number, 0, 3) . ' - ' . substr($roll_number, 3, 2) . ' - ' . substr($roll_number, 5, 3);
                            
                            $upload_results[] = [
                                'row' => $row_index + 2,
                                'status' => 'success',
                                'message' => "GRNO: $roll_number_formatted, Username: $username, Password: $password",
                                'data' => $row
                            ];
                            $successful_imports++;
                            
                        } catch(PDOException $e) {
                            $pdo->rollBack();
                            $error_msg = 'Database error';
                            if ($e->getCode() == 23000) {
                                if (strpos($e->getMessage(), 'email') !== false) {
                                    $error_msg = 'Email already exists';
                                } elseif (strpos($e->getMessage(), 'unique_roll_school_year') !== false) {
                                    $error_msg = 'Roll number already exists for this year';
                                } else {
                                    $error_msg = 'Duplicate entry';
                                }
                            }
                            
                            $upload_results[] = [
                                'row' => $row_index + 2,
                                'status' => 'failed',
                                'message' => $error_msg,
                                'data' => $row
                            ];
                            $failed_imports++;
                        }
                    }
                    
                    // Store results in session and redirect to prevent form resubmission
                    $_SESSION['upload_success'] = "Import completed! Successful: $successful_imports, Failed: $failed_imports";
                    $_SESSION['upload_results'] = $upload_results;
                    header("Location: students.php");
                    exit();
                }
            } else {
                $error_message = 'Please select a CSV file to upload';
            }
        }
    }
}

// Retrieve upload results from session (if any) and clear them
if (isset($_SESSION['upload_results'])) {
    $upload_results = $_SESSION['upload_results'];
    unset($_SESSION['upload_results']);
}

if (isset($_SESSION['upload_success'])) {
    $success_message = $_SESSION['upload_success'];
    unset($_SESSION['upload_success']);
}

// Get school registration for current year
function getSchoolRegistration($school_id) {
    global $pdo;
    $current_year = date('Y');
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM school_registrations 
            WHERE school_id = ? AND exam_year = ?
            ORDER BY registration_date DESC 
            LIMIT 1
        ");
        $stmt->execute([$school_id, $current_year]);
        return $stmt->fetch();
    } catch(PDOException $e) {
        return null;
    }
}

// Get student count by subject for current year
function getStudentCountBySubject($school_id, $subject) {
    global $pdo;
    $current_year = date('Y');
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM students 
            WHERE school_id = ? AND subject = ? AND exam_year = ? AND is_active = 1
        ");
        $stmt->execute([$school_id, $subject, $current_year]);
        return (int)$stmt->fetchColumn();
    } catch(PDOException $e) {
        return 0;
    }
}

// Get current students
function getSchoolStudents($school_id) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT s.*, u.full_name, u.email, u.phone, u.username, u.status as user_status
            FROM students s
            JOIN users u ON s.user_id = u.user_id
            WHERE s.school_id = ? AND s.is_active = 1
            ORDER BY s.exam_year DESC, s.subject, CAST(s.roll_number AS UNSIGNED)
        ");
        $stmt->execute([$school_id]);
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        return [];
    }
}

$school = getUserSchool($_SESSION['user_id']);
$students = $school ? getSchoolStudents($school['school_id']) : [];
$registration = $school ? getSchoolRegistration($school['school_id']) : null;

// Get current counts by subject for current year
$current_year = date('Y');
$subject_counts = [
    'CS' => $school ? getStudentCountBySubject($school['school_id'], 'CS') : 0,
    'CA' => $school ? getStudentCountBySubject($school['school_id'], 'CA') : 0,
    'CBSE-CS' => $school ? getStudentCountBySubject($school['school_id'], 'CBSE-CS') : 0,
    'IP' => $school ? getStudentCountBySubject($school['school_id'], 'IP') : 0
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Management - CSI Exam Management</title>
    <link rel="stylesheet" href="css/students.css">
</head>
<body>
    <?php include 'navbar.php'; ?>
    
    <div class="container">
        <div class="header">
            <h1>Student Management</h1>
            <p>Add and manage students for <?php echo htmlspecialchars($school['school_name'] ?? 'your school'); ?></p>
        </div>
        
        <!-- Registration Status and Limits -->
        <?php if (!$registration): ?>
            <div class="alert" style="background: #fff3cd; border-left: 4px solid #ffc107; color: #856404; padding: 20px; margin-bottom: 20px; border-radius: 8px;">
                <h3 style="margin: 0 0 10px 0; font-size: 18px;">⚠️ Please Register for Exam</h3>
                <p style="margin: 0 0 15px 0;">You need to register for the <?php echo $current_year; ?> examination before you can add students.</p>
                <a href="exam-registration.php" style="display: inline-block; background: #667eea; color: white; padding: 10px 20px; border-radius: 6px; text-decoration: none; font-weight: 500;">📝 Register Now</a>
            </div>
        <?php elseif ($registration['status'] === 'registered'): ?>
            <div class="alert" style="background: #e3f2fd; border-left: 4px solid #2196f3; color: #0d47a1; padding: 20px; margin-bottom: 20px; border-radius: 8px;">
                <h3 style="margin: 0 0 10px 0; font-size: 18px;">⏳ Registration Pending Approval</h3>
                <p style="margin: 0;">Your exam registration is under review. You'll be able to add students once the admin approves your registration.</p>
                <p style="margin: 10px 0 0 0; font-size: 14px; opacity: 0.8;">Registered on: <?php echo date('d M Y', strtotime($registration['registration_date'])); ?></p>
            </div>
        <?php elseif ($registration['status'] === 'rejected'): ?>
            <div class="alert" style="background: #ffebee; border-left: 4px solid #f44336; color: #c62828; padding: 20px; margin-bottom: 20px; border-radius: 8px;">
                <h3 style="margin: 0 0 10px 0; font-size: 18px;">❌ Registration Rejected</h3>
                <p style="margin: 0 0 15px 0;">Your exam registration was rejected. Please contact the admin or register again.</p>
                <a href="exam-registration.php" style="display: inline-block; background: #667eea; color: white; padding: 10px 20px; border-radius: 6px; text-decoration: none; font-weight: 500;">📝 Register Again</a>
            </div>
        <?php elseif ($registration['status'] === 'approved'): ?>
            <div class="alert" style="background: #e8f5e9; border-left: 4px solid #4caf50; color: #2e7d32; padding: 20px; margin-bottom: 20px; border-radius: 8px;">
                <h3 style="margin: 0 0 15px 0; font-size: 18px;">✅ Registration Approved - Student Upload Limits</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                    <div style="background: white; padding: 15px; border-radius: 6px; border: 1px solid #c8e6c9;">
                        <div style="font-size: 13px; color: #666; margin-bottom: 5px;">Computer Science (State)</div>
                        <div style="font-size: 20px; font-weight: 600; color: #2e7d32;">
                            <?php echo $subject_counts['CS']; ?> / <?php echo $registration['cs_total']; ?>
                        </div>
                        <div style="margin-top: 8px; background: #e8f5e9; height: 6px; border-radius: 3px; overflow: hidden;">
                            <div style="width: <?php echo $registration['cs_total'] > 0 ? ($subject_counts['CS'] / $registration['cs_total'] * 100) : 0; ?>%; background: #4caf50; height: 100%;"></div>
                        </div>
                    </div>
                    <div style="background: white; padding: 15px; border-radius: 6px; border: 1px solid #c8e6c9;">
                        <div style="font-size: 13px; color: #666; margin-bottom: 5px;">Computer Applications (State)</div>
                        <div style="font-size: 20px; font-weight: 600; color: #2e7d32;">
                            <?php echo $subject_counts['CA']; ?> / <?php echo $registration['ca_total']; ?>
                        </div>
                        <div style="margin-top: 8px; background: #e8f5e9; height: 6px; border-radius: 3px; overflow: hidden;">
                            <div style="width: <?php echo $registration['ca_total'] > 0 ? ($subject_counts['CA'] / $registration['ca_total'] * 100) : 0; ?>%; background: #4caf50; height: 100%;"></div>
                        </div>
                    </div>
                    <div style="background: white; padding: 15px; border-radius: 6px; border: 1px solid #c8e6c9;">
                        <div style="font-size: 13px; color: #666; margin-bottom: 5px;">CBSE Computer Science</div>
                        <div style="font-size: 20px; font-weight: 600; color: #2e7d32;">
                            <?php echo $subject_counts['CBSE-CS']; ?> / <?php echo $registration['cbse_cs_total']; ?>
                        </div>
                        <div style="margin-top: 8px; background: #e8f5e9; height: 6px; border-radius: 3px; overflow: hidden;">
                            <div style="width: <?php echo $registration['cbse_cs_total'] > 0 ? ($subject_counts['CBSE-CS'] / $registration['cbse_cs_total'] * 100) : 0; ?>%; background: #4caf50; height: 100%;"></div>
                        </div>
                    </div>
                    <div style="background: white; padding: 15px; border-radius: 6px; border: 1px solid #c8e6c9;">
                        <div style="font-size: 13px; color: #666; margin-bottom: 5px;">Informatics Practices (CBSE)</div>
                        <div style="font-size: 20px; font-weight: 600; color: #2e7d32;">
                            <?php echo $subject_counts['IP']; ?> / <?php echo $registration['ip_total']; ?>
                        </div>
                        <div style="margin-top: 8px; background: #e8f5e9; height: 6px; border-radius: 3px; overflow: hidden;">
                            <div style="width: <?php echo $registration['ip_total'] > 0 ? ($subject_counts['IP'] / $registration['ip_total'] * 100) : 0; ?>%; background: #4caf50; height: 100%;"></div>
                        </div>
                    </div>
                </div>
                <p style="margin: 15px 0 0 0; font-size: 13px; opacity: 0.9;">💡 You can only upload students up to the approved limits for each subject.</p>
            </div>
        <?php endif; ?>
        
        <?php if ($success_message): ?>
            <div class="alert alert-success">
                <?php echo $success_message; ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
            <div class="alert alert-error">
                <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>
        
        <?php if ($registration && $registration['status'] === 'approved'): ?>
        <div class="content-grid">
            <!-- Add Individual Student -->
            <div class="card">
                <div class="card-header">
                    <h3>👤 Add Individual Student</h3>
                </div>
                <div class="card-content">
                    <form method="POST">
                        <input type="hidden" name="action" value="add_student">
                        
                        <div class="form-group">
                            <label>Full Name *</label>
                            <input type="text" name="full_name" required placeholder="Enter student's full name">
                        </div>
                        
                        <div class="form-group">
                            <label>Email *</label>
                            <input type="email" name="email" required placeholder="student@example.com">
                        </div>
                        
                        <div class="form-group">
                            <label>Class *</label>
                            <select name="class" required>
                                <option value="">Select Class</option>
                                <option value="11">Class 11</option>
                                <option value="12">Class 12</option>
                                <option value="UG">UG</option>
                                <option value="PG">PG</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>Subject *</label>
                            <select name="subject" required>
                                <option value="">Select Subject</option>
                                <?php if ($registration && $registration['status'] === 'approved'): ?>
                                    <?php if ($registration['cs_total'] > 0): ?>
                                        <option value="CS">Computer Science (CS) - State Board (<?php echo $subject_counts['CS']; ?>/<?php echo $registration['cs_total']; ?> students)</option>
                                    <?php endif; ?>
                                    <?php if ($registration['ca_total'] > 0): ?>
                                        <option value="CA">Computer Applications (CA) - State Board (<?php echo $subject_counts['CA']; ?>/<?php echo $registration['ca_total']; ?> students)</option>
                                    <?php endif; ?>
                                    <?php if ($registration['cbse_cs_total'] > 0): ?>
                                        <option value="CBSE-CS">CBSE Computer Science (<?php echo $subject_counts['CBSE-CS']; ?>/<?php echo $registration['cbse_cs_total']; ?> students)</option>
                                    <?php endif; ?>
                                    <?php if ($registration['ip_total'] > 0): ?>
                                        <option value="IP">Informatics Practices (IP) - CBSE (<?php echo $subject_counts['IP']; ?>/<?php echo $registration['ip_total']; ?> students)</option>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <option value="CS">Computer Science (CS) - State Board</option>
                                    <option value="CA">Computer Applications (CA) - State Board</option>
                                    <option value="CBSE-CS">CBSE Computer Science</option>
                                    <option value="IP">Informatics Practices (IP) - CBSE</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        
                        <div style="padding: 12px; background: #e8f5e9; border-radius: 6px; margin-top: 15px; font-size: 13px; color: #2e7d32;">
                            <strong>ℹ️ Note:</strong> GRNO (General Roll Number) will be automatically generated in format: <code style="background: white; padding: 4px 10px; border-radius: 3px; font-size: 14px;">XXX - XX - XXX</code> (School Code - Subject Code - Sequential Number)
                        </div>
                        
                        <button type="submit" class="btn">➕ Add Student</button>
                    </form>
                </div>
            </div>
            
            <!-- Bulk CSV Upload -->
            <div class="card">
                <div class="card-header">
                    <h3>📁 Bulk Upload (CSV)</h3>
                </div>
                <div class="card-content">
                    <div class="csv-template">
                        <div style="background: #e8f5e9; padding: 20px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #4caf50;">
                            <h4 style="color: #2e7d32; margin: 0 0 10px 0; font-size: 16px;">🎯 Simplified Upload Process</h4>
                            <p style="color: #2e7d32; margin: 0; font-size: 14px;">
                                <strong>We will automatically generate roll numbers</strong> for all students. You only need to provide basic student information.
                            </p>
                        </div>

                        <strong style="font-size: 15px;">📊 Required CSV Format (4 Columns Only):</strong>
                        <div style="overflow-x: auto; margin-top: 15px;">
                            <table style="width: 100%; border-collapse: collapse; font-size: 13px; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                                <thead>
                                    <tr style="background: #667eea; color: white;">
                                        <th style="padding: 12px; text-align: left; border: 1px solid #ddd;">Column #</th>
                                        <th style="padding: 12px; text-align: left; border: 1px solid #ddd;">Field Name</th>
                                        <th style="padding: 12px; text-align: left; border: 1px solid #ddd;">Example</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td style="padding: 12px; border: 1px solid #ddd; font-weight: bold; background: #f8f9fa;">1</td>
                                        <td style="padding: 12px; border: 1px solid #ddd; font-weight: 600;">Full Name</td>
                                        <td style="padding: 12px; border: 1px solid #ddd;">John Doe</td>
                                    </tr>
                                    <tr style="background: #fafafa;">
                                        <td style="padding: 12px; border: 1px solid #ddd; font-weight: bold; background: #f8f9fa;">2</td>
                                        <td style="padding: 12px; border: 1px solid #ddd; font-weight: 600;">Email</td>
                                        <td style="padding: 12px; border: 1px solid #ddd;">john.doe@example.com</td>
                                    </tr>
                                    <tr>
                                        <td style="padding: 12px; border: 1px solid #ddd; font-weight: bold; background: #f8f9fa;">3</td>
                                        <td style="padding: 12px; border: 1px solid #ddd; font-weight: 600;">Class</td>
                                        <td style="padding: 12px; border: 1px solid #ddd;">11, 12, UG, or PG</td>
                                    </tr>
                                    <tr style="background: #fafafa;">
                                        <td style="padding: 12px; border: 1px solid #ddd; font-weight: bold; background: #f8f9fa;">4</td>
                                        <td style="padding: 12px; border: 1px solid #ddd; font-weight: 600;">Subject</td>
                                        <td style="padding: 12px; border: 1px solid #ddd;">Any format (see below)</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        
                        <div style="margin-top: 20px; padding: 15px; background: #f0f4ff; border-radius: 8px; border-left: 4px solid #667eea;">
                            <strong style="color: #333; font-size: 14px;">📚 Subject - Accepted Formats (Use ANY of these):</strong>
                            <table style="width: 100%; margin-top: 10px; font-size: 13px;">
                                <thead style="background: #e8eaf6;">
                                    <tr>
                                        <th style="padding: 8px; text-align: left; border-bottom: 2px solid #667eea;">Subject</th>
                                        <th style="padding: 8px; text-align: left; border-bottom: 2px solid #667eea;">Short Form</th>
                                        <th style="padding: 8px; text-align: left; border-bottom: 2px solid #667eea;">Code</th>
                                        <th style="padding: 8px; text-align: left; border-bottom: 2px solid #667eea;">Full Name</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr style="border-bottom: 1px solid #ddd;">
                                        <td style="padding: 8px; font-weight: 600; background: #fff3e0;">State Board CS</td>
                                        <td style="padding: 8px;"><code style="background: white; padding: 2px 6px; border-radius: 3px;">CS</code></td>
                                        <td style="padding: 8px;"><code style="background: white; padding: 2px 6px; border-radius: 3px;">01</code></td>
                                        <td style="padding: 8px;">Computer Science</td>
                                    </tr>
                                    <tr style="border-bottom: 1px solid #ddd;">
                                        <td style="padding: 8px; font-weight: 600; background: #e8f5e9;">State Board CA</td>
                                        <td style="padding: 8px;"><code style="background: white; padding: 2px 6px; border-radius: 3px;">CA</code></td>
                                        <td style="padding: 8px;"><code style="background: white; padding: 2px 6px; border-radius: 3px;">02</code></td>
                                        <td style="padding: 8px;">Computer Applications</td>
                                    </tr>
                                    <tr style="border-bottom: 1px solid #ddd;">
                                        <td style="padding: 8px; font-weight: 600; background: #e3f2fd;">CBSE CS</td>
                                        <td style="padding: 8px;"><code style="background: white; padding: 2px 6px; border-radius: 3px;">CBSE-CS</code></td>
                                        <td style="padding: 8px;"><code style="background: white; padding: 2px 6px; border-radius: 3px;">03</code></td>
                                        <td style="padding: 8px;">CBSE Computer Science</td>
                                    </tr>
                                    <tr>
                                        <td style="padding: 8px; font-weight: 600; background: #f3e5f5;">CBSE IP</td>
                                        <td style="padding: 8px;"><code style="background: white; padding: 2px 6px; border-radius: 3px;">IP</code></td>
                                        <td style="padding: 8px;"><code style="background: white; padding: 2px 6px; border-radius: 3px;">04</code></td>
                                        <td style="padding: 8px;">Informatics Practices</td>
                                    </tr>
                                </tbody>
                            </table>
                            <div style="margin-top: 12px; padding: 10px; background: #fff; border-radius: 4px; font-size: 12px; color: #666;">
                                <strong>✓ Flexible Input:</strong> You can use Short Form (CS), Code (01), or Full Name (Computer Science) - all work!
                            </div>
                        </div>
                        
                        <div style="margin-top: 20px; text-align: center; padding: 20px; background: #f8f9fa; border-radius: 8px; border: 2px dashed #667eea;">
                            <p style="margin: 0 0 15px 0; color: #333; font-weight: 500;">📥 Download Sample CSV Template</p>
                            <a href="download-sample-csv.php" download="student_upload_template.csv" 
                               style="display: inline-block; padding: 12px 30px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; text-decoration: none; border-radius: 8px; font-weight: 600; box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);">
                                ⬇️ Download Template CSV
                            </a>
                            <p style="margin: 15px 0 0 0; color: #666; font-size: 13px;">Template includes header and sample data</p>
                        </div>
                        
                        <div style="margin-top: 20px; padding: 15px; background: #fff3cd; border-radius: 6px; font-size: 13px; color: #856404;">
                            <strong>⚠️ Important:</strong>
                            <ul style="margin: 8px 0 0 20px; padding: 0; line-height: 1.8;">
                                <li>First row must contain the header: <code style="background: white; padding: 2px 6px; border-radius: 3px;">Full Name,Email,Class,Subject</code></li>
                                <li>Email must be unique for each student</li>
                                <li><strong>Subject accepts ANY format:</strong> Short form (CS), Code (01), or Full name (Computer Science)</li>
                                <li><strong>GRNO (General Roll Number) will be auto-generated</strong> in format: <code style="background: white; padding: 4px 10px; border-radius: 3px; font-size: 14px;">XXX - XX - XXX</code> (School - Subject - Sequential)</li>
                                <li>Example GRNO: <code style="background: white; padding: 4px 10px; border-radius: 3px; font-size: 14px;">001 - 01 - 001</code> (School: 001, Subject: 01, Student: 001)</li>
                                <li>All fields are required</li>
                            </ul>
                        </div>
                    </div>
                    
                    <form method="POST" enctype="multipart/form-data" style="margin-top: 25px;">
                        <input type="hidden" name="action" value="bulk_upload">
                        
                        <div class="form-group">
                            <label>CSV File *</label>
                            <input type="file" name="csv_file" accept=".csv" required>
                        </div>
                        
                        <button type="submit" class="btn btn-secondary">📤 Upload CSV</button>
                    </form>
                    
                    <?php if (!empty($upload_results)): ?>
                        <div class="upload-results">
                            <h4>Upload Results:</h4>
                            <?php foreach ($upload_results as $result): ?>
                                <div class="result-item result-<?php echo $result['status']; ?>">
                                    <strong>Row <?php echo $result['row']; ?>:</strong> 
                                    <?php echo htmlspecialchars($result['data'][0]); ?> - 
                                    <?php echo $result['message']; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- PDF Download Section -->
        <?php if (!empty($students)): ?>
        <div style="background: white; padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.08); display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
            <h4 style="margin: 0; color: #333; font-size: 14px; font-weight: 600;">📥 Download Attendance:</h4>
            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                <a href="download-student-pdf.php?type=all" target="_blank" style="background: #667eea; padding: 8px 16px; font-size: 13px; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; color: white; border-radius: 5px; transition: all 0.2s;" onmouseover="this.style.background='#5568d3'" onmouseout="this.style.background='#667eea'">
                    All Students
                </a>
                <a href="download-student-pdf.php?subject=CS" target="_blank" style="background: #667eea; padding: 8px 16px; font-size: 13px; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; color: white; border-radius: 5px; transition: all 0.2s;" onmouseover="this.style.background='#5568d3'" onmouseout="this.style.background='#667eea'">
                    CS
                </a>
                <a href="download-student-pdf.php?subject=CA" target="_blank" style="background: #667eea; padding: 8px 16px; font-size: 13px; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; color: white; border-radius: 5px; transition: all 0.2s;" onmouseover="this.style.background='#5568d3'" onmouseout="this.style.background='#667eea'">
                    CA
                </a>
                <a href="download-student-pdf.php?subject=CBSE-CS" target="_blank" style="background: #667eea; padding: 8px 16px; font-size: 13px; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; color: white; border-radius: 5px; transition: all 0.2s;" onmouseover="this.style.background='#5568d3'" onmouseout="this.style.background='#667eea'">
                    CBSE-CS
                </a>
                <a href="download-student-pdf.php?subject=IP" target="_blank" style="background: #667eea; padding: 8px 16px; font-size: 13px; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; color: white; border-radius: 5px; transition: all 0.2s;" onmouseover="this.style.background='#5568d3'" onmouseout="this.style.background='#667eea'">
                    IP
                </a>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Students List -->
        <div class="students-table">
            <div class="table-header">
                <h3>📋 Current Students (<?php echo count($students); ?>)</h3>
                <div id="bulkActions" style="display: none; align-items: center; gap: 10px;">
                    <span id="selectedCount" style="font-size: 14px; color: #667eea; font-weight: 600;">0 selected</span>
                    <button onclick="bulkDeleteStudents()" style="background: #f44336; color: white; border: none; padding: 8px 16px; border-radius: 5px; cursor: pointer; font-size: 13px; font-weight: 500; box-shadow: 0 2px 4px rgba(244, 67, 54, 0.3);">
                        🗑️ Delete Selected
                    </button>
                    <button onclick="clearSelection()" style="background: #666; color: white; border: none; padding: 8px 16px; border-radius: 5px; cursor: pointer; font-size: 13px; font-weight: 500;">
                        ✖️ Clear
                    </button>
                </div>
            </div>
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 40px;">
                                <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)" style="cursor: pointer; width: 18px; height: 18px;">
                            </th>
                            <th>GRNO</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Class</th>
                            <th>Subject</th>
                            <th>Username</th>
                            <th>Status</th>
                            <th>Added</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr>
                                <td colspan="10" style="text-align: center; color: #666; padding: 30px;">
                                    No students added yet
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($students as $student): ?>
                            <tr>
                                <td style="text-align: center;">
                                    <input type="checkbox" class="student-checkbox" value="<?php echo $student['user_id']; ?>" onchange="updateBulkActions()" style="cursor: pointer; width: 18px; height: 18px;">
                                </td>
                                <td><strong style="color: #667eea; font-family: monospace; font-size: 16px; letter-spacing: 1px;"><?php 
                                    $grno = htmlspecialchars($student['roll_number']);
                                    echo substr($grno, 0, 3) . ' - ' . substr($grno, 3, 2) . ' - ' . substr($grno, 5, 3);
                                ?></strong></td>
                                <td><?php echo htmlspecialchars($student['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($student['email']); ?></td>
                                <td><span style="background: #007bff; color: white; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: bold;"><?php echo htmlspecialchars($student['class']); ?></span></td>
                                <td>
                                    <span style="background: #6f42c1; color: white; padding: 4px 10px; border-radius: 10px; font-size: 12px;">
                                        <?php echo htmlspecialchars(getSubjectName($student['subject'])); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($student['username']); ?></td>
                                <td>
                                    <span class="status-<?php echo $student['user_status']; ?>">
                                        <?php echo ucfirst($student['user_status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('d-m-Y', strtotime($student['created_at'])); ?></td>
                                <td>
                                    <button onclick="editStudent(<?php echo $student['user_id']; ?>)" class="btn btn-small btn-edit" title="Edit Student" style="margin-right: 5px;">
                                        ✏️ Edit
                                    </button>
                                    <a href="download-student-pdf.php?type=single&student_id=<?php echo $student['user_id']; ?>" target="_blank" class="btn btn-small" style="background: #667eea; color: white; text-decoration: none; display: inline-block; padding: 6px 12px; font-size: 12px; border-radius: 4px; box-shadow: 0 2px 4px rgba(102, 126, 234, 0.3); margin-right: 5px;" title="View PDF">
                                        📄 PDF
                                    </a>
                                    <button onclick="deleteStudent(<?php echo $student['user_id']; ?>, '<?php echo htmlspecialchars(addslashes($student['full_name'])); ?>')" class="btn btn-small" style="background: #f44336; color: white; border: none; cursor: pointer; padding: 6px 12px; font-size: 12px; border-radius: 4px; box-shadow: 0 2px 4px rgba(244, 67, 54, 0.3);" title="Delete Student">
                                        🗑️ Delete
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Edit Student Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">Edit Student Details</h2>
                <button class="close" onclick="closeEditModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="editStudentForm">
                    <input type="hidden" id="edit_user_id" name="user_id">
                    <input type="hidden" name="action" value="update_student">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_username">Username <span class="required">*</span></label>
                            <input type="text" id="edit_username" name="username" required minlength="3">
                        </div>
                        
                        <div class="form-group">
                            <label for="edit_email">Email <span class="required">*</span></label>
                            <input type="email" id="edit_email" name="email" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="edit_full_name">Full Name <span class="required">*</span></label>
                        <input type="text" id="edit_full_name" name="full_name" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_phone">Phone Number</label>
                            <input type="tel" id="edit_phone" name="phone" pattern="[6-9][0-9]{9}" 
                                   placeholder="Enter 10-digit mobile number">
                        </div>
                        
                        <div class="form-group">
                            <label for="edit_roll_number">Roll Number <span class="required">*</span></label>
                            <input type="text" id="edit_roll_number" name="roll_number" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_class">Class <span class="required">*</span></label>
                            <select id="edit_class" name="class" required>
                                <option value="">Select Class</option>
                                <option value="11">Class 11</option>
                                <option value="12">Class 12</option>
                                <option value="UG">UG</option>
                                <option value="PG">PG</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="edit_exam_year">Exam Year <span class="required">*</span></label>
                            <select id="edit_exam_year" name="exam_year" required>
                                <option value="">Select Year</option>
                                <?php for ($year = date('Y'); $year <= date('Y') + 2; $year++): ?>
                                    <option value="<?php echo $year; ?>">
                                        <?php echo $year; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_subject">Subject (Optional)</label>
                            <input type="text" id="edit_subject" name="subject" placeholder="e.g., Computer Science">
                        </div>
                        
                        <div class="form-group">
                            <label for="edit_marks">Marks (Optional)</label>
                            <input type="number" id="edit_marks" name="marks" min="0" max="100" step="0.01" placeholder="Enter marks (0-100)">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_status">Account Status</label>
                            <select id="edit_status" name="status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="edit_is_active">Student Status</label>
                            <select id="edit_is_active" name="is_active">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <hr style="margin: 25px 0; border: none; border-top: 1px solid #eee;">
                    
                    <h4 style="color: #333; margin-bottom: 15px;">Change Password (Optional)</h4>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_new_password">New Password</label>
                            <input type="password" id="edit_new_password" name="new_password" minlength="6">
                            <div style="font-size: 12px; color: #666; margin-top: 5px;">Leave blank to keep current password</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="edit_confirm_password">Confirm New Password</label>
                            <input type="password" id="edit_confirm_password" name="confirm_password" minlength="6">
                        </div>
                    </div>

                    <div style="text-align: center; margin-top: 30px;">
                        <button type="button" onclick="closeEditModal()" class="btn btn-secondary">Cancel</button>
                        <button type="submit" class="btn">Update Student</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function editStudent(userId) {
            // Show modal
            document.getElementById('editModal').classList.add('show');
            
            // Fetch student data
            fetch('student-edit.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=get_student&user_id=${userId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const student = data.data;
                    document.getElementById('edit_user_id').value = student.user_id;
                    document.getElementById('edit_username').value = student.username;
                    document.getElementById('edit_email').value = student.email;
                    document.getElementById('edit_full_name').value = student.full_name;
                    document.getElementById('edit_phone').value = student.phone || '';
                    document.getElementById('edit_roll_number').value = student.roll_number;
                    document.getElementById('edit_class').value = student.class;
                    document.getElementById('edit_exam_year').value = student.exam_year;
                    document.getElementById('edit_subject').value = student.subject || '';
                    document.getElementById('edit_marks').value = student.marks || '';
                    document.getElementById('edit_status').value = student.status;
                    document.getElementById('edit_is_active').value = student.is_active;
                    
                    // Clear password fields
                    document.getElementById('edit_new_password').value = '';
                    document.getElementById('edit_confirm_password').value = '';
                } else {
                    alert('Error: ' + data.message);
                    closeEditModal();
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while fetching student data');
                closeEditModal();
            });
        }

        function closeEditModal() {
            document.getElementById('editModal').classList.remove('show');
        }
        
        function deleteStudent(userId, studentName) {
            if (!confirm(`⚠️ Are you sure you want to delete student "${studentName}"?\n\nThis will permanently delete:\n• Student record from students table\n• User account from users table\n\nThis action CANNOT be undone!`)) {
                return;
            }
            
            // Show loading indicator
            const loadingMsg = document.createElement('div');
            loadingMsg.id = 'deleteLoading';
            loadingMsg.style.cssText = 'position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: rgba(0,0,0,0.9); color: white; padding: 20px 40px; border-radius: 8px; z-index: 10000; font-size: 16px;';
            loadingMsg.innerHTML = '🗑️ Deleting student...';
            document.body.appendChild(loadingMsg);
            
            fetch('students.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=delete_student&user_id=${userId}`
            })
            .then(response => response.json())
            .then(data => {
                document.body.removeChild(loadingMsg);
                
                if (data.success) {
                    alert('✅ ' + data.message);
                    location.reload(); // Refresh page to show updated list
                } else {
                    alert('❌ Failed to delete student: ' + data.message);
                }
            })
            .catch(error => {
                document.body.removeChild(loadingMsg);
                console.error('Error:', error);
                alert('❌ An error occurred while deleting the student. Please try again.');
            });
        }
        
        function toggleSelectAll(checkbox) {
            const checkboxes = document.querySelectorAll('.student-checkbox');
            checkboxes.forEach(cb => {
                cb.checked = checkbox.checked;
            });
            updateBulkActions();
        }
        
        function updateBulkActions() {
            const checkboxes = document.querySelectorAll('.student-checkbox:checked');
            const count = checkboxes.length;
            const bulkActions = document.getElementById('bulkActions');
            const selectedCount = document.getElementById('selectedCount');
            const selectAll = document.getElementById('selectAll');
            
            if (count > 0) {
                bulkActions.style.display = 'flex';
                selectedCount.textContent = `${count} selected`;
            } else {
                bulkActions.style.display = 'none';
            }
            
            // Update select all checkbox state
            const allCheckboxes = document.querySelectorAll('.student-checkbox');
            selectAll.checked = allCheckboxes.length > 0 && count === allCheckboxes.length;
            selectAll.indeterminate = count > 0 && count < allCheckboxes.length;
        }
        
        function clearSelection() {
            const checkboxes = document.querySelectorAll('.student-checkbox');
            checkboxes.forEach(cb => cb.checked = false);
            document.getElementById('selectAll').checked = false;
            updateBulkActions();
        }
        
        function bulkDeleteStudents() {
            const checkboxes = document.querySelectorAll('.student-checkbox:checked');
            const count = checkboxes.length;
            
            if (count === 0) {
                alert('⚠️ Please select at least one student to delete.');
                return;
            }
            
            if (!confirm(`⚠️ Are you sure you want to delete ${count} student(s)?\n\nThis will permanently delete:\n• ${count} student record(s) from students table\n• ${count} user account(s) from users table\n\nThis action CANNOT be undone!`)) {
                return;
            }
            
            const userIds = Array.from(checkboxes).map(cb => cb.value);
            
            // Show loading indicator
            const loadingMsg = document.createElement('div');
            loadingMsg.id = 'bulkDeleteLoading';
            loadingMsg.style.cssText = 'position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); background: rgba(0,0,0,0.9); color: white; padding: 20px 40px; border-radius: 8px; z-index: 10000; font-size: 16px; text-align: center;';
            loadingMsg.innerHTML = `🗑️ Deleting ${count} student(s)...<br><span style="font-size: 14px; opacity: 0.8; margin-top: 8px; display: block;">Please wait...</span>`;
            document.body.appendChild(loadingMsg);
            
            fetch('students.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=bulk_delete_students&user_ids=${JSON.stringify(userIds)}`
            })
            .then(response => response.json())
            .then(data => {
                document.body.removeChild(loadingMsg);
                
                if (data.success) {
                    alert(`✅ ${data.message}\n\nDeleted: ${data.deleted_count} student(s)${data.failed_count > 0 ? '\nFailed: ' + data.failed_count : ''}`);
                    location.reload(); // Refresh page to show updated list
                } else {
                    alert('❌ Failed to delete students: ' + data.message);
                }
            })
            .catch(error => {
                document.body.removeChild(loadingMsg);
                console.error('Error:', error);
                alert('❌ An error occurred while deleting students. Please try again.');
            });
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('editModal');
            if (event.target == modal) {
                closeEditModal();
            }
        }

        // Handle edit form submission
        document.getElementById('editStudentForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const newPassword = document.getElementById('edit_new_password').value;
            const confirmPassword = document.getElementById('edit_confirm_password').value;
            
            // Validate passwords if provided
            if (newPassword) {
                if (newPassword.length < 6) {
                    alert('Password must be at least 6 characters long!');
                    return;
                }
                
                if (newPassword !== confirmPassword) {
                    alert('Passwords do not match!');
                    return;
                }
            }
            
            // Get form data
            const formData = new FormData(this);
            
            // Convert to URLSearchParams
            const params = new URLSearchParams();
            for (let [key, value] of formData.entries()) {
                params.append(key, value);
            }
            
            // Submit form
            fetch('student-edit.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: params.toString()
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Student details updated successfully!');
                    closeEditModal();
                    location.reload(); // Refresh page to show updated data
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while updating student details');
            });
        });
    </script>
</body>
</html>
