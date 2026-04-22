<?php
require_once 'auth.php';

// Redirect if not logged in or not teacher
if (!isLoggedIn() || getUserRole() !== 'teacher') {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get teacher's evaluation assignments
function getTeacherEvaluations($teacher_user_id) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT e.*, 
                   (SELECT COUNT(*) FROM JSON_EXTRACT(e.assigned_schools, '$[*]')) as assigned_schools_count
            FROM evaluators e 
            WHERE e.teacher_user_id = ? 
            ORDER BY e.assigned_at DESC
        ");
        $stmt->execute([$teacher_user_id]);
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        return [];
    }
}

// Get evaluation statistics
function getEvaluationStats($teacher_user_id) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT 
                SUM(scripts_assigned) as total_assigned,
                SUM(scripts_evaluated) as total_evaluated,
                SUM(total_payment) as total_earnings,
                COUNT(*) as total_assignments
            FROM evaluators 
            WHERE teacher_user_id = ?
        ");
        $stmt->execute([$teacher_user_id]);
        $result = $stmt->fetch();
        
        return [
            'total_assigned' => $result['total_assigned'] ?: 0,
            'total_evaluated' => $result['total_evaluated'] ?: 0,
            'total_earnings' => $result['total_earnings'] ?: 0,
            'total_assignments' => $result['total_assignments'] ?: 0,
            'pending_scripts' => ($result['total_assigned'] ?: 0) - ($result['total_evaluated'] ?: 0)
        ];
    } catch(PDOException $e) {
        return [
            'total_assigned' => 0,
            'total_evaluated' => 0,
            'total_earnings' => 0,
            'total_assignments' => 0,
            'pending_scripts' => 0
        ];
    }
}

// Handle AJAX requests
if (isset($_GET['action'])) {
    switch ($_GET['action']) {
        case 'update_evaluation':
            if (isset($_POST['evaluator_id']) && isset($_POST['scripts_evaluated'])) {
                $evaluator_id = (int)$_POST['evaluator_id'];
                $scripts_evaluated = (int)$_POST['scripts_evaluated'];
                
                try {
                    // Get current data
                    $stmt = $pdo->prepare("SELECT scripts_assigned, fee_per_script FROM evaluators WHERE evaluator_id = ? AND teacher_user_id = ?");
                    $stmt->execute([$evaluator_id, $user_id]);
                    $current = $stmt->fetch();
                    
                    if ($current && $scripts_evaluated <= $current['scripts_assigned']) {
                        // Update evaluation progress
                        $total_payment = $scripts_evaluated * $current['fee_per_script'];
                        
                        $stmt = $pdo->prepare("
                            UPDATE evaluators 
                            SET scripts_evaluated = ?, total_payment = ? 
                            WHERE evaluator_id = ? AND teacher_user_id = ?
                        ");
                        $stmt->execute([$scripts_evaluated, $total_payment, $evaluator_id, $user_id]);
                        
                        header('Content-Type: application/json');
                        echo json_encode(['success' => true, 'message' => 'Evaluation updated successfully']);
                        exit();
                    }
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

$evaluations = getTeacherEvaluations($user_id);
$stats = getEvaluationStats($user_id);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Evaluations - CSI Chennai</title>
    <link rel="stylesheet" href="css/dashboard.css">
    <style>
        .main-content {
            max-width: 1400px;
            margin: 20px auto;
            padding: 0 20px;
        }
        
        .page-header {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            text-align: center;
        }
        
        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            text-align: center;
            border-left: 5px solid #28a745;
        }
        
        .stat-number {
            font-size: 32px;
            font-weight: 700;
            color: #28a745;
            margin-bottom: 8px;
        }
        
        .stat-label {
            color: #666;
            font-size: 14px;
            font-weight: 500;
        }
        
        .evaluations-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .table-header {
            background: #f8f9fa;
            padding: 20px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .evaluations-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .evaluations-table th,
        .evaluations-table td {
            padding: 15px 12px;
            text-align: left;
            border-bottom: 1px solid #dee2e6;
        }
        
        .evaluations-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #333;
        }
        
        .evaluations-table tr:hover {
            background: #f8f9fa;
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
            height: 20px;
            background: #e9ecef;
            border-radius: 10px;
            overflow: hidden;
            position: relative;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #28a745, #20c997);
            transition: width 0.3s ease;
        }
        
        .progress-text {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 11px;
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
        
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
        }
        
        .btn-primary {
            background: #007bff;
            color: white;
        }
        
        .btn-primary:hover {
            background: #0056b3;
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
        
        .update-form {
            display: inline-flex;
            gap: 8px;
            align-items: center;
        }
        
        .update-form input {
            width: 80px;
            padding: 4px 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="main-content">
        <div class="page-header">
            <h1>📋 My Evaluation Assignments</h1>
            <p>Track your script evaluation progress and earnings</p>
        </div>

        <!-- Statistics Overview -->
        <div class="stats-overview">
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_assignments']; ?></div>
                <div class="stat-label">Total Assignments</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_assigned']; ?></div>
                <div class="stat-label">Scripts Assigned</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_evaluated']; ?></div>
                <div class="stat-label">Scripts Evaluated</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['pending_scripts']; ?></div>
                <div class="stat-label">Pending Scripts</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">₹<?php echo number_format($stats['total_earnings'], 2); ?></div>
                <div class="stat-label">Total Earnings</div>
            </div>
        </div>

        <!-- Evaluations Table -->
        <div class="evaluations-container">
            <div class="table-header">
                <h3>📋 Evaluation Assignments (<?php echo count($evaluations); ?>)</h3>
            </div>

            <?php if (empty($evaluations)): ?>
                <div style="padding: 50px; text-align: center; color: #666;">
                    <h3>No Evaluation Assignments</h3>
                    <p>You have not been assigned any evaluation tasks yet.</p>
                </div>
            <?php else: ?>
                <table class="evaluations-table">
                    <thead>
                        <tr>
                            <th>Assignment ID</th>
                            <th>Year</th>
                            <th>Subject</th>
                            <th>Schools</th>
                            <th>Scripts Progress</th>
                            <th>Fee/Script</th>
                            <th>Earnings</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($evaluations as $eval): ?>
                        <tr>
                            <td><strong><?php echo $eval['evaluator_id']; ?></strong></td>
                            <td><?php echo $eval['exam_year']; ?></td>
                            <td>
                                <span class="subject-badge subject-<?php echo $eval['subject_type']; ?>">
                                    <?php echo $eval['subject_type']; ?>
                                </span>
                            </td>
                            <td><?php echo $eval['assigned_schools_count']; ?> schools</td>
                            <td>
                                <div class="progress-bar">
                                    <?php 
                                    $percentage = $eval['scripts_assigned'] > 0 ? 
                                        ($eval['scripts_evaluated'] / $eval['scripts_assigned']) * 100 : 0;
                                    ?>
                                    <div class="progress-fill" style="width: <?php echo $percentage; ?>%;"></div>
                                    <div class="progress-text">
                                        <?php echo $eval['scripts_evaluated']; ?>/<?php echo $eval['scripts_assigned']; ?>
                                    </div>
                                </div>
                            </td>
                            <td>₹<?php echo number_format($eval['fee_per_script'], 2); ?></td>
                            <td>₹<?php echo number_format($eval['total_payment'], 2); ?></td>
                            <td>
                                <span class="payment-status status-<?php echo $eval['payment_status']; ?>">
                                    <?php echo ucfirst($eval['payment_status']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($eval['scripts_evaluated'] < $eval['scripts_assigned']): ?>
                                <form class="update-form" onsubmit="updateEvaluation(event, <?php echo $eval['evaluator_id']; ?>)">
                                    <input type="number" 
                                           min="<?php echo $eval['scripts_evaluated']; ?>" 
                                           max="<?php echo $eval['scripts_assigned']; ?>" 
                                           value="<?php echo $eval['scripts_evaluated']; ?>"
                                           name="scripts_evaluated" 
                                           id="scripts_<?php echo $eval['evaluator_id']; ?>">
                                    <button type="submit" class="btn btn-success">Update</button>
                                </form>
                                <?php else: ?>
                                <span style="color: #28a745; font-weight: 600;">✓ Completed</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function updateEvaluation(event, evaluatorId) {
            event.preventDefault();
            
            const scriptsEvaluated = document.getElementById('scripts_' + evaluatorId).value;
            
            if (!scriptsEvaluated || scriptsEvaluated < 0) {
                alert('Please enter a valid number of scripts evaluated.');
                return;
            }
            
            const formData = new FormData();
            formData.append('evaluator_id', evaluatorId);
            formData.append('scripts_evaluated', scriptsEvaluated);
            
            fetch('?action=update_evaluation', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Evaluation progress updated successfully!');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('An error occurred while updating evaluation progress.');
                console.error('Error:', error);
            });
        }
    </script>
</body>
</html>
