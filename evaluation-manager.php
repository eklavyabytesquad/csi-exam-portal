<?php
require_once 'auth.php';
require_once 'includes/evaluator-helpers.php';

// Redirect if not logged in or not admin
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: index.php");
    exit();
}

// Get all evaluators and their assignments
function getAllEvaluators() {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT e.*, u.full_name, u.email, u.phone
            FROM evaluators e
            JOIN users u ON e.teacher_user_id = u.user_id
            ORDER BY e.assigned_at DESC
        ");
        $stmt->execute();
        $results = $stmt->fetchAll();
        error_log("Retrieved " . count($results) . " evaluators");
        return $results;
    } catch(PDOException $e) {
        error_log("Error in getAllEvaluators: " . $e->getMessage());
        echo "<div style='color:red; padding:20px; background:#ffe6e6; margin:20px;'>";
        echo "<strong>Database Error:</strong> " . htmlspecialchars($e->getMessage());
        echo "</div>";
        return [];
    }
}

// Get evaluation statistics
function getEvaluationOverview() {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total_evaluators,
                SUM(scripts_assigned) as total_scripts_assigned,
                SUM(scripts_evaluated) as total_scripts_evaluated,
                SUM(total_payment) as total_payments,
                COUNT(CASE WHEN payment_status = 'completed' THEN 1 END) as completed_payments,
                COUNT(CASE WHEN payment_status = 'pending' THEN 1 END) as pending_payments
            FROM evaluators
        ");
        $stmt->execute();
        $result = $stmt->fetch();
        
        return [
            'total_evaluators' => $result['total_evaluators'] ?: 0,
            'total_scripts_assigned' => $result['total_scripts_assigned'] ?: 0,
            'total_scripts_evaluated' => $result['total_scripts_evaluated'] ?: 0,
            'total_payments' => $result['total_payments'] ?: 0,
            'completed_payments' => $result['completed_payments'] ?: 0,
            'pending_payments' => $result['pending_payments'] ?: 0,
            'pending_scripts' => ($result['total_scripts_assigned'] ?: 0) - ($result['total_scripts_evaluated'] ?: 0)
        ];
    } catch(PDOException $e) {
        return [
            'total_evaluators' => 0,
            'total_scripts_assigned' => 0,
            'total_scripts_evaluated' => 0,
            'total_payments' => 0,
            'completed_payments' => 0,
            'pending_payments' => 0,
            'pending_scripts' => 0
        ];
    }
}

// Get teachers and school admins for assignment
function getAvailableTeachers() {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT u.user_id, u.full_name, u.email, u.phone, u.user_type,
                   s.school_name, s.school_code
            FROM users u
            LEFT JOIN school_teachers st ON u.user_id = st.user_id AND st.is_active = 1
            LEFT JOIN schools s ON st.school_id = s.school_id
            WHERE u.user_type IN ('teacher', 'school_admin') AND u.status = 'active'
            ORDER BY u.user_type, u.full_name
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        return [];
    }
}

// Get available roll numbers for assignment
function getAvailableRollNumbers($exam_year, $subject_type) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT s.roll_number, s.school_id, sc.school_name
            FROM students s
            LEFT JOIN schools sc ON s.school_id = sc.school_id
            WHERE s.exam_year = ? AND s.subject = ? AND s.is_active = 1
            ORDER BY s.roll_number
        ");
        $stmt->execute([$exam_year, $subject_type]);
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        return [];
    }
}

// Handle AJAX requests
if (isset($_GET['action'])) {
    switch ($_GET['action']) {
        case 'assign_evaluator':
            if (isset($_POST['teacher_id']) && isset($_POST['exam_year']) && isset($_POST['subject_type'])) {
                $teacher_id = (int)$_POST['teacher_id'];
                $exam_year = (int)$_POST['exam_year'];
                $subject_type = $_POST['subject_type'];
                $scripts_assigned = (int)($_POST['scripts_assigned'] ?? 0);
                $fee_per_script = (float)($_POST['fee_per_script'] ?? 5.00);
                $assigned_schools = $_POST['assigned_schools'] ?? '[]';
                $start_roll_no = (int)($_POST['start_roll_no'] ?? 0);
                $end_roll_no = (int)($_POST['end_roll_no'] ?? 0);
                $roll_numbers = $_POST['roll_numbers'] ?? '[]';
                $school_id = (int)($_POST['school_id'] ?? 0);
                
                try {
                    // Start transaction
                    $pdo->beginTransaction();
                    
                    // Insert evaluator record
                    $stmt = $pdo->prepare("
                        INSERT INTO evaluators 
                        (teacher_user_id, exam_year, subject_type, scripts_assigned, fee_per_script, assigned_schools, start_roll_no, end_roll_no, roll_numbers, assigned_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$teacher_id, $exam_year, $subject_type, $scripts_assigned, $fee_per_script, $assigned_schools, $start_roll_no, $end_roll_no, $roll_numbers, $_SESSION['user_id']]);
                    
                    $evaluator_id = $pdo->lastInsertId();
                    
                    // Get registration_id for this school and exam year
                    $regStmt = $pdo->prepare("
                        SELECT registration_id 
                        FROM school_registrations 
                        WHERE school_id = ? AND exam_year = ?
                        LIMIT 1
                    ");
                    $regStmt->execute([$school_id, $exam_year]);
                    $registration = $regStmt->fetch();
                    $registration_id = $registration ? $registration['registration_id'] : null;
                    
                    // Parse roll numbers JSON
                    $rollNumbersArray = json_decode($roll_numbers, true);
                    
                    if ($rollNumbersArray && is_array($rollNumbersArray) && count($rollNumbersArray) > 0) {
                        // Prepare statement for student_exam_records
                        $examRecordStmt = $pdo->prepare("
                            INSERT INTO student_exam_records 
                            (student_id, registration_id, subject_type, exam_roll_number, attendance, result_status, entered_by, entered_at)
                            VALUES (?, ?, ?, ?, 'present', 'pending', ?, NOW())
                        ");
                        
                        $insertedCount = 0;
                        foreach ($rollNumbersArray as $rollNumber) {
                            // Get student_id from students table
                            $studentStmt = $pdo->prepare("
                                SELECT student_id 
                                FROM students 
                                WHERE roll_number = ? AND exam_year = ? AND subject = ? AND school_id = ?
                                LIMIT 1
                            ");
                            $studentStmt->execute([$rollNumber, $exam_year, $subject_type, $school_id]);
                            $student = $studentStmt->fetch();
                            
                            if ($student) {
                                $student_id = $student['student_id'];
                                
                                // Check if record already exists
                                $checkStmt = $pdo->prepare("
                                    SELECT record_id FROM student_exam_records 
                                    WHERE student_id = ? AND subject_type = ? AND exam_roll_number = ?
                                ");
                                $checkStmt->execute([$student_id, $subject_type, $rollNumber]);
                                
                                if (!$checkStmt->fetch()) {
                                    // Insert exam record
                                    $examRecordStmt->execute([
                                        $student_id,
                                        $registration_id,
                                        $subject_type,
                                        $rollNumber,
                                        $_SESSION['user_id']
                                    ]);
                                    $insertedCount++;
                                }
                            }
                        }
                    }
                    
                    // Commit transaction
                    $pdo->commit();
                    
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success' => true, 
                        'message' => "Evaluator assigned successfully! Created $insertedCount exam records.",
                        'evaluator_id' => $evaluator_id,
                        'exam_records_created' => $insertedCount
                    ]);
                    exit();
                } catch(PDOException $e) {
                    // Rollback transaction on error
                    $pdo->rollBack();
                    
                    error_log("Error in assign_evaluator: " . $e->getMessage());
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
                    exit();
                }
            }
            
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Invalid data']);
            exit();
            break;
            
        case 'get_roll_numbers':
            if (isset($_GET['exam_year']) && isset($_GET['subject_type'])) {
                $exam_year = (int)$_GET['exam_year'];
                $subject_type = $_GET['subject_type'];
                
                $rolls = getAvailableRollNumbers($exam_year, $subject_type);
                
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'rolls' => $rolls]);
                exit();
            }
            
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
            exit();
            break;
            
        case 'get_schools':
            $schools = getAllSchools();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'schools' => $schools]);
            exit();
            break;
            
        case 'get_school_subjects':
            if (isset($_GET['school_id']) && isset($_GET['exam_year'])) {
                $school_id = (int)$_GET['school_id'];
                $exam_year = (int)$_GET['exam_year'];
                $subjects = getSchoolSubjects($school_id, $exam_year);
                
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'subjects' => $subjects]);
                exit();
            }
            
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
            exit();
            break;
            
        case 'get_school_students':
            if (isset($_GET['school_id']) && isset($_GET['subject']) && isset($_GET['exam_year'])) {
                $school_id = (int)$_GET['school_id'];
                $subject = $_GET['subject'];
                $exam_year = (int)$_GET['exam_year'];
                
                $students = getSchoolStudents($school_id, $subject, $exam_year);
                $rollRange = getRollNumberRange($school_id, $subject, $exam_year);
                
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'students' => $students,
                    'rollRange' => $rollRange
                ]);
                exit();
            }
            
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
            exit();
            break;
            
        case 'update_payment_status':
            if (isset($_POST['evaluator_id']) && isset($_POST['payment_status'])) {
                $evaluator_id = (int)$_POST['evaluator_id'];
                $payment_status = $_POST['payment_status'];
                
                try {
                    $stmt = $pdo->prepare("
                        UPDATE evaluators 
                        SET payment_status = ? 
                        WHERE evaluator_id = ?
                    ");
                    $stmt->execute([$payment_status, $evaluator_id]);
                    
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'message' => 'Payment status updated successfully']);
                    exit();
                } catch(PDOException $e) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Database error']);
                    exit();
                }
            }
            
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Invalid data']);
            exit();
            break;
    }
}

$evaluators = getAllEvaluators();
$stats = getEvaluationOverview();
$teachers = getAvailableTeachers();
$schools = getAllSchools();

// Debug output
error_log("Total evaluators found: " . count($evaluators));
error_log("Total schools found: " . count($schools));
error_log("Total teachers found: " . count($teachers));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Evaluation Manager - CSI Chennai</title>
    <link rel="stylesheet" href="css/dashboard.css">
    <link rel="stylesheet" href="css/evaluator-modal.css">
    <style>
        .main-content {
            max-width: 1600px;
            margin: 20px auto;
            padding: 0 20px;
        }
        
        .page-header {
            background: linear-gradient(135deg, #6f42c1 0%, #6610f2 100%);
            color: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            text-align: center;
        }
        
        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            text-align: center;
            border-left: 5px solid #6f42c1;
        }
        
        .stat-number {
            font-size: 28px;
            font-weight: 700;
            color: #6f42c1;
            margin-bottom: 8px;
        }
        
        .stat-label {
            color: #666;
            font-size: 13px;
            font-weight: 500;
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        
        .btn {
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }
        
        .btn-primary {
            background: #6f42c1;
            color: white;
        }
        
        .btn-primary:hover {
            background: #5a32a3;
            color: white;
        }
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        .btn-success:hover {
            background: #1e7e34;
            color: white;
        }
        
        .btn-warning {
            background: #ffc107;
            color: #212529;
        }
        
        .btn-warning:hover {
            background: #e0a800;
            color: #212529;
        }
        
        .evaluators-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .table-header {
            background: #f8f9fa;
            padding: 20px;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .evaluators-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .evaluators-table th,
        .evaluators-table td {
            padding: 12px 10px;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
        }
        
        .evaluators-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #333;
            font-size: 13px;
        }
        
        .evaluators-table tr:hover {
            background: #f8f9fa;
        }
        
        .teacher-info {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        
        .teacher-name {
            font-weight: 600;
            color: #333;
            font-size: 14px;
        }
        
        .teacher-contact {
            font-size: 12px;
            color: #666;
        }
        
        .subject-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            color: white;
        }
        
        .subject-CS { background: #007bff; }
        .subject-CA { background: #28a745; }
        .subject-CBSE_CS { background: #fd7e14; }
        .subject-IP { background: #6f42c1; }
        
        .progress-bar {
            width: 100%;
            height: 18px;
            background: #e9ecef;
            border-radius: 9px;
            overflow: hidden;
            position: relative;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #6f42c1, #8e65d3);
            transition: width 0.3s ease;
        }
        
        .progress-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 10px;
            font-weight: 600;
            color: #333;
        }
        
        .payment-status {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .status-pending { background: #fff3cd; color: #856404; }
        .status-completed { background: #d4edda; color: #155724; }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 50px auto;
            padding: 0;
            border-radius: 12px;
            width: 90%;
            max-width: 600px;
        }
        
        .modal-header {
            background: linear-gradient(135deg, #6f42c1 0%, #6610f2 100%);
            color: white;
            padding: 20px;
            border-radius: 12px 12px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }
        
        .form-group select,
        .form-group input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }
        
        .form-group select:focus,
        .form-group input:focus {
            outline: none;
            border-color: #6f42c1;
        }
        
        .close {
            color: white;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        
        .close:hover {
            opacity: 0.7;
        }
    </style>
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="main-content">
        <div class="page-header">
            <h1>📊 Evaluation Manager</h1>
            <p>Manage evaluation assignments and track progress</p>
        </div>

        <!-- Statistics Overview -->
        <div class="stats-overview">
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_evaluators']; ?></div>
                <div class="stat-label">Total Evaluators</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_scripts_assigned']; ?></div>
                <div class="stat-label">Scripts Assigned</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_scripts_evaluated']; ?></div>
                <div class="stat-label">Scripts Evaluated</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['pending_scripts']; ?></div>
                <div class="stat-label">Pending Scripts</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">₹<?php echo number_format($stats['total_payments'], 2); ?></div>
                <div class="stat-label">Total Payments</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['completed_payments']; ?></div>
                <div class="stat-label">Completed Payments</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['pending_payments']; ?></div>
                <div class="stat-label">Pending Payments</div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="action-buttons">
            <button class="btn btn-primary" onclick="openAssignModal()">
                ➕ Assign New Evaluator
            </button>
            <a href="#" class="btn btn-success">📊 Export Report</a>
            <a href="#" class="btn btn-warning">💰 Payment Summary</a>
        </div>

        <!-- Evaluators Table -->
        <div class="evaluators-container">
            <div class="table-header">
                <h3>📋 All Evaluators (<?php echo count($evaluators); ?>)</h3>
            </div>

            <?php if (empty($evaluators)): ?>
                <div style="padding: 50px; text-align: center; color: #666;">
                    <h3>No Evaluators Assigned</h3>
                    <p>No evaluation assignments have been created yet.</p>
                    <p style="font-size: 12px; color: #999;">Debug: Total evaluators in database: <?php 
                        try {
                            $debugStmt = $pdo->query("SELECT COUNT(*) as total FROM evaluators");
                            $debugResult = $debugStmt->fetch();
                            echo $debugResult['total'];
                        } catch(PDOException $e) {
                            echo "Error: " . $e->getMessage();
                        }
                    ?></p>
                </div>
            <?php else: ?>
                <table class="evaluators-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Evaluator</th>
                            <th>Year</th>
                            <th>Subject</th>
                            <th>Roll Range</th>
                            <th>Roll Numbers</th>
                            <th>Progress</th>
                            <th>Fee/Script</th>
                            <th>Earnings</th>
                            <th>Payment</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($evaluators as $evaluator): ?>
                        <tr>
                            <td><strong><?php echo $evaluator['evaluator_id']; ?></strong></td>
                            <td>
                                <div class="teacher-info">
                                    <div class="teacher-name"><?php echo htmlspecialchars($evaluator['full_name']); ?></div>
                                    <div class="teacher-contact"><?php echo htmlspecialchars($evaluator['email']); ?></div>
                                </div>
                            </td>
                            <td><?php echo $evaluator['exam_year']; ?></td>
                            <td>
                                <span class="subject-badge subject-<?php echo $evaluator['subject_type']; ?>">
                                    <?php echo $evaluator['subject_type']; ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($evaluator['start_roll_no'] && $evaluator['end_roll_no']): ?>
                                    <strong><?php echo $evaluator['start_roll_no']; ?></strong> - <strong><?php echo $evaluator['end_roll_no']; ?></strong>
                                <?php else: ?>
                                    <span style="color: #999;">Not assigned</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php 
                                $rollNumbers = json_decode($evaluator['roll_numbers'], true);
                                if ($rollNumbers && is_array($rollNumbers) && count($rollNumbers) > 0): 
                                ?>
                                    <button class="btn" style="font-size: 11px; padding: 4px 8px; background: #007bff; color: white;" 
                                            onclick="showRollNumbers(<?php echo $evaluator['evaluator_id']; ?>, <?php echo htmlspecialchars(json_encode($rollNumbers)); ?>)">
                                        📋 View <?php echo count($rollNumbers); ?> Rolls
                                    </button>
                                <?php else: ?>
                                    <span style="color: #999; font-size: 11px;">No rolls</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="progress-bar">
                                    <?php 
                                    $percentage = $evaluator['scripts_assigned'] > 0 ? 
                                        ($evaluator['scripts_evaluated'] / $evaluator['scripts_assigned']) * 100 : 0;
                                    ?>
                                    <div class="progress-fill" style="width: <?php echo $percentage; ?>%;"></div>
                                    <div class="progress-text">
                                        <?php echo $evaluator['scripts_evaluated']; ?>/<?php echo $evaluator['scripts_assigned']; ?>
                                    </div>
                                </div>
                            </td>
                            <td>₹<?php echo number_format($evaluator['fee_per_script'], 2); ?></td>
                            <td>₹<?php echo number_format($evaluator['total_payment'], 2); ?></td>
                            <td>
                                <span class="payment-status status-<?php echo $evaluator['payment_status']; ?>">
                                    <?php echo ucfirst($evaluator['payment_status']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($evaluator['payment_status'] === 'pending'): ?>
                                <button class="btn btn-success" style="font-size: 11px; padding: 4px 8px;" 
                                        onclick="updatePaymentStatus(<?php echo $evaluator['evaluator_id']; ?>, 'completed')">
                                    Mark Paid
                                </button>
                                <?php else: ?>
                                <span style="color: #28a745; font-size: 11px;">✓ Paid</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Assign Evaluator Modal -->
    <div id="assignModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Assign New Evaluator</h2>
                <span class="close" onclick="closeAssignModal()">&times;</span>
            </div>
            <div class="modal-body">
                <form id="assignForm" onsubmit="assignEvaluator(event)">
                    <div class="form-group">
                        <label for="teacher_id">Select Evaluator (Teacher/School Admin):</label>
                        <select id="teacher_id" name="teacher_id" required>
                            <option value="">Choose an evaluator...</option>
                            <?php foreach ($teachers as $teacher): ?>
                            <option value="<?php echo $teacher['user_id']; ?>">
                                <?php echo htmlspecialchars($teacher['full_name']); ?> - <?php echo ucwords(str_replace('_', ' ', $teacher['user_type'])); ?><?php echo $teacher['school_name'] ? ' - ' . htmlspecialchars($teacher['school_name']) : ''; ?> - <?php echo htmlspecialchars($teacher['email']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="exam_year">Exam Year:</label>
                        <input type="number" id="exam_year" name="exam_year" min="2020" max="2030" value="2025" required onchange="loadSchools()">
                    </div>
                    
                    <div class="form-group">
                        <label for="school_id">Select School:</label>
                        <select id="school_id" name="school_id" required onchange="loadSchoolSubjects()">
                            <option value="">Choose a school...</option>
                        </select>
                        <small>Select a school to see available subjects</small>
                    </div>
                    
                    <div class="form-group hidden" id="subject_group">
                        <label for="subject_type">Subject Type:</label>
                        <select id="subject_type" name="subject_type" required onchange="loadStudents()">
                            <option value="">Choose subject...</option>
                        </select>
                        <small>Subjects registered by the selected school</small>
                    </div>
                    
                    <div class="form-group hidden" id="students_preview_group">
                        <div class="students-preview" id="students_list">
                            <h4>📋 Students List</h4>
                            <div id="students_container"></div>
                        </div>
                        <div class="roll-range-info" id="roll_range_info" style="display: none;">
                            <strong>Roll Number Range:</strong> <span id="range_display"></span><br>
                            <strong>Total Students:</strong> <span id="total_students_display"></span>
                        </div>
                    </div>
                    
                    <div class="form-group hidden" id="roll_group">
                        <label for="start_roll_no">Start Roll Number:</label>
                        <input type="number" id="start_roll_no" name="start_roll_no" min="1" placeholder="Auto-filled from selection" onchange="calculateScripts()">
                        <small>Starting roll number for this evaluator</small>
                    </div>
                    
                    <div class="form-group hidden" id="end_roll_group">
                        <label for="end_roll_no">End Roll Number:</label>
                        <input type="number" id="end_roll_no" name="end_roll_no" min="1" placeholder="Auto-filled from selection" onchange="calculateScripts()">
                        <small>Ending roll number for this evaluator</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="scripts_assigned">Scripts to Assign:</label>
                        <input type="number" id="scripts_assigned" name="scripts_assigned" min="1" value="50" required readonly>
                        <small>Auto-calculated based on selected students</small>
                    </div>
                    
                    <div class="form-group">
                        <label for="fee_per_script">Fee per Script (₹):</label>
                        <input type="number" id="fee_per_script" name="fee_per_script" min="1" step="0.01" value="5.00" required>
                    </div>
                    
                    <input type="hidden" id="roll_numbers" name="roll_numbers" value="[]">
                    <input type="hidden" id="assigned_schools" name="assigned_schools" value="[]">
                    <input type="hidden" id="school_id" name="school_id" value="">
                    
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">✓ Assign Evaluator</button>
                        <button type="button" class="btn btn-warning" onclick="closeAssignModal()">✗ Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Roll Numbers Modal -->
    <div id="rollNumbersModal" class="modal">
        <div class="modal-content" style="max-width: 700px;">
            <div class="modal-header" style="background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);">
                <h2>📋 Assigned Roll Numbers</h2>
                <span class="close" onclick="closeRollNumbersModal()">&times;</span>
            </div>
            <div class="modal-body">
                <div id="rollNumbersContent" style="max-height: 500px; overflow-y: auto;">
                    <!-- Roll numbers will be displayed here -->
                </div>
                <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #dee2e6;">
                    <button class="btn btn-primary" onclick="copyRollNumbers()">📋 Copy All</button>
                    <button class="btn btn-warning" onclick="closeRollNumbersModal()">✗ Close</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentStudents = [];
        let currentRollNumbers = [];
        
        function showRollNumbers(evaluatorId, rollNumbers) {
            currentRollNumbers = rollNumbers;
            const content = document.getElementById('rollNumbersContent');
            
            if (rollNumbers && rollNumbers.length > 0) {
                let html = '<div style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 15px;">';
                html += '<strong>Total Roll Numbers:</strong> ' + rollNumbers.length;
                html += '</div>';
                
                html += '<div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 10px;">';
                rollNumbers.forEach((roll, index) => {
                    html += `<div style="background: white; padding: 10px; border: 2px solid #007bff; border-radius: 6px; text-align: center; font-weight: 600; font-size: 13px;">
                        ${roll}
                    </div>`;
                });
                html += '</div>';
                
                content.innerHTML = html;
            } else {
                content.innerHTML = '<p style="text-align: center; color: #999;">No roll numbers assigned</p>';
            }
            
            document.getElementById('rollNumbersModal').style.display = 'block';
        }
        
        function closeRollNumbersModal() {
            document.getElementById('rollNumbersModal').style.display = 'none';
            currentRollNumbers = [];
        }
        
        function copyRollNumbers() {
            if (currentRollNumbers.length > 0) {
                const text = currentRollNumbers.join(', ');
                navigator.clipboard.writeText(text).then(() => {
                    alert('Roll numbers copied to clipboard!');
                }).catch(err => {
                    console.error('Failed to copy:', err);
                    alert('Failed to copy roll numbers');
                });
            }
        }
        
        function openAssignModal() {
            document.getElementById('assignModal').style.display = 'block';
            loadSchools();
        }
        
        function closeAssignModal() {
            document.getElementById('assignModal').style.display = 'none';
            document.getElementById('assignForm').reset();
            currentStudents = [];
            hideAllGroups();
        }
        
        function hideAllGroups() {
            document.getElementById('subject_group').classList.add('hidden');
            document.getElementById('students_preview_group').classList.add('hidden');
            document.getElementById('roll_group').classList.add('hidden');
            document.getElementById('end_roll_group').classList.add('hidden');
        }
        
        function loadSchools() {
            const examYear = document.getElementById('exam_year').value;
            if (!examYear) return;
            
            fetch('?action=get_schools')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const schoolSelect = document.getElementById('school_id');
                        schoolSelect.innerHTML = '<option value="">Choose a school...</option>';
                        
                        data.schools.forEach(school => {
                            const option = document.createElement('option');
                            option.value = school.school_id;
                            option.textContent = `${school.school_name} (${school.school_code}) - ${school.district}`;
                            schoolSelect.appendChild(option);
                        });
                    }
                })
                .catch(error => {
                    console.error('Error loading schools:', error);
                });
        }
        
        function loadSchoolSubjects() {
            const schoolId = document.getElementById('school_id').value;
            const examYear = document.getElementById('exam_year').value;
            
            if (!schoolId || !examYear) return;
            // Store school_id in hidden field for form submission
            document.querySelector('input[name="school_id"]').value = schoolId;
            
            
            hideAllGroups();
            
            fetch(`?action=get_school_subjects&school_id=${schoolId}&exam_year=${examYear}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.subjects.length > 0) {
                        const subjectSelect = document.getElementById('subject_type');
                        subjectSelect.innerHTML = '<option value="">Choose subject...</option>';
                        
                        data.subjects.forEach(subject => {
                            const option = document.createElement('option');
                            option.value = subject.subject_type;
                            option.textContent = `${getSubjectName(subject.subject_type)} (${subject.count} students)`;
                            subjectSelect.appendChild(option);
                        });
                        
                        document.getElementById('subject_group').classList.remove('hidden');
                    } else {
                        alert('No subjects registered for this school and year.');
                    }
                })
                .catch(error => {
                    console.error('Error loading subjects:', error);
                    alert('Error loading subjects. Please try again.');
                });
        }
        
        function loadStudents() {
            const schoolId = document.getElementById('school_id').value;
            const subject = document.getElementById('subject_type').value;
            const examYear = document.getElementById('exam_year').value;
            
            if (!schoolId || !subject || !examYear) return;
            
            const container = document.getElementById('students_container');
            container.innerHTML = '<div class="loading-indicator">Loading students...</div>';
            document.getElementById('students_preview_group').classList.remove('hidden');
            
            fetch(`?action=get_school_students&school_id=${schoolId}&subject=${subject}&exam_year=${examYear}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        currentStudents = data.students;
                        displayStudents(data.students);
                        
                        if (data.rollRange) {
                            document.getElementById('start_roll_no').value = data.rollRange.min_roll;
                            document.getElementById('end_roll_no').value = data.rollRange.max_roll;
                            document.getElementById('scripts_assigned').value = data.rollRange.total_students;
                            
                            document.getElementById('range_display').textContent = 
                                `${data.rollRange.min_roll} - ${data.rollRange.max_roll}`;
                            document.getElementById('total_students_display').textContent = 
                                data.rollRange.total_students;
                            document.getElementById('roll_range_info').style.display = 'block';
                            
                            document.getElementById('roll_group').classList.remove('hidden');
                            document.getElementById('end_roll_group').classList.remove('hidden');
                            
                            // Build roll numbers JSON
                            const rollNumbers = data.students.map(s => s.roll_number);
                            document.getElementById('roll_numbers').value = JSON.stringify(rollNumbers);
                            
                            // Build assigned schools JSON
                            const schoolData = [{
                                school_id: parseInt(schoolId),
                                subject: subject
                            }];
                            document.getElementById('assigned_schools').value = JSON.stringify(schoolData);
                        }
                    }
                })
                .catch(error => {
                    console.error('Error loading students:', error);
                    container.innerHTML = '<div style="color: red;">Error loading students</div>';
                });
        }
        
        function displayStudents(students) {
            const container = document.getElementById('students_container');
            
            if (students.length === 0) {
                container.innerHTML = '<div style="text-align: center; color: #999;">No students found</div>';
                return;
            }
            
            container.innerHTML = students.map(student => `
                <div class="student-item">
                    <span><strong>${student.roll_number}</strong> - ${student.full_name}</span>
                    <span style="color: #666;">${student.class}</span>
                </div>
            `).join('');
        }
        
        function getSubjectName(code) {
            const subjects = {
                'CS': 'Computer Science',
                'CA': 'Computer Applications',
                'CBSE_CS': 'CBSE Computer Science',
                'IP': 'Informatics Practices'
            };
            return subjects[code] || code;
        }
        
        function calculateScripts() {
            const startRoll = parseInt(document.getElementById('start_roll_no').value) || 0;
            const endRoll = parseInt(document.getElementById('end_roll_no').value) || 0;
            
            if (startRoll > 0 && endRoll > 0 && endRoll >= startRoll) {
                const scripts = endRoll - startRoll + 1;
                document.getElementById('scripts_assigned').value = scripts;
            }
        }
        
        function assignEvaluator(event) {
            event.preventDefault();
            
            const formData = new FormData(document.getElementById('assignForm'));
            
            fetch('?action=assign_evaluator', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Evaluator assigned successfully!');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('An error occurred while assigning evaluator.');
                console.error('Error:', error);
            });
        }
        
        function updatePaymentStatus(evaluatorId, status) {
            if (!confirm('Are you sure you want to mark this payment as completed?')) {
                return;
            }
            
            const formData = new FormData();
            formData.append('evaluator_id', evaluatorId);
            formData.append('payment_status', status);
            
            fetch('?action=update_payment_status', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Payment status updated successfully!');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('An error occurred while updating payment status.');
                console.error('Error:', error);
            });
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const assignModal = document.getElementById('assignModal');
            const rollModal = document.getElementById('rollNumbersModal');
            
            if (event.target === assignModal) {
                closeAssignModal();
            }
            if (event.target === rollModal) {
                closeRollNumbersModal();
            }
        }
    </script>
</body>
</html>