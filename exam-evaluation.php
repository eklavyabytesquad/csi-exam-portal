<?php
require_once 'auth.php';

// Redirect if not logged in or not teacher/school_admin
if (!isLoggedIn() || !in_array(getUserRole(), ['teacher', 'school_admin'])) {
    header("Location: index.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get evaluator assignments for this user
function getMyEvaluatorAssignments($user_id) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT e.*, 
                   (SELECT COUNT(*) FROM student_exam_records ser 
                    WHERE JSON_CONTAINS(e.roll_numbers, CONCAT('\"', ser.exam_roll_number, '\"'))
                    AND ser.subject_type = e.subject_type) as total_records,
                   (SELECT COUNT(*) FROM student_exam_records ser 
                    WHERE JSON_CONTAINS(e.roll_numbers, CONCAT('\"', ser.exam_roll_number, '\"'))
                    AND ser.subject_type = e.subject_type 
                    AND ser.marks_obtained IS NOT NULL) as evaluated_records
            FROM evaluators e
            WHERE e.teacher_user_id = ?
            ORDER BY e.assigned_at DESC
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        error_log("Error in getMyEvaluatorAssignments: " . $e->getMessage());
        return [];
    }
}

// Get student exam records for a specific evaluator
function getStudentExamRecords($evaluator_id, $user_id) {
    global $pdo;
    try {
        // First get the evaluator details
        $evalStmt = $pdo->prepare("
            SELECT roll_numbers, subject_type, exam_year 
            FROM evaluators 
            WHERE evaluator_id = ? AND teacher_user_id = ?
        ");
        $evalStmt->execute([$evaluator_id, $user_id]);
        $evaluator = $evalStmt->fetch();
        
        if (!$evaluator) {
            return [];
        }
        
        $rollNumbers = json_decode($evaluator['roll_numbers'], true);
        if (!$rollNumbers || !is_array($rollNumbers)) {
            return [];
        }
        
        // Get student exam records
        $placeholders = str_repeat('?,', count($rollNumbers) - 1) . '?';
        $stmt = $pdo->prepare("
            SELECT ser.*, s.roll_number, u.full_name, s.class, sc.school_name
            FROM student_exam_records ser
            JOIN students s ON ser.student_id = s.student_id
            JOIN users u ON s.user_id = u.user_id
            LEFT JOIN schools sc ON s.school_id = sc.school_id
            WHERE ser.exam_roll_number IN ($placeholders)
            AND ser.subject_type = ?
            ORDER BY ser.exam_roll_number
        ");
        
        $params = array_merge($rollNumbers, [$evaluator['subject_type']]);
        $stmt->execute($params);
        
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        error_log("Error in getStudentExamRecords: " . $e->getMessage());
        return [];
    }
}

// Handle AJAX requests
if (isset($_GET['action'])) {
    switch ($_GET['action']) {
        case 'get_students':
            if (isset($_GET['evaluator_id'])) {
                $evaluator_id = (int)$_GET['evaluator_id'];
                $students = getStudentExamRecords($evaluator_id, $user_id);
                
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'students' => $students]);
                exit();
            }
            break;
            
        case 'update_marks':
            if (isset($_POST['record_id']) && isset($_POST['marks'])) {
                $record_id = (int)$_POST['record_id'];
                $marks = (float)$_POST['marks'];
                $max_marks = (float)($_POST['max_marks'] ?? 100);
                $attendance = $_POST['attendance'] ?? 'present';
                $remarks = $_POST['remarks'] ?? '';
                
                // Determine result status
                $result_status = 'pending';
                if ($attendance === 'absent') {
                    $result_status = 'absent';
                } elseif ($marks !== null) {
                    $pass_percentage = 35; // 35% to pass
                    $pass_marks = ($max_marks * $pass_percentage) / 100;
                    $result_status = ($marks >= $pass_marks) ? 'pass' : 'fail';
                }
                
                try {
                    $stmt = $pdo->prepare("
                        UPDATE student_exam_records 
                        SET marks_obtained = ?, 
                            max_marks = ?,
                            attendance = ?,
                            result_status = ?,
                            remarks = ?,
                            entered_by = ?,
                            entered_at = NOW()
                        WHERE record_id = ?
                    ");
                    $stmt->execute([$marks, $max_marks, $attendance, $result_status, $remarks, $user_id, $record_id]);
                    
                    // Update evaluator's evaluated count
                    $updateEvalStmt = $pdo->prepare("
                        UPDATE evaluators e
                        SET scripts_evaluated = (
                            SELECT COUNT(*) FROM student_exam_records ser
                            WHERE JSON_CONTAINS(e.roll_numbers, CONCAT('\"', ser.exam_roll_number, '\"'))
                            AND ser.subject_type = e.subject_type
                            AND ser.marks_obtained IS NOT NULL
                        ),
                        total_payment = scripts_evaluated * fee_per_script
                        WHERE teacher_user_id = ?
                    ");
                    $updateEvalStmt->execute([$user_id]);
                    
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'message' => 'Marks updated successfully']);
                    exit();
                } catch(PDOException $e) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
                    exit();
                }
            }
            break;
            
        case 'bulk_update_marks':
            if (isset($_POST['records'])) {
                // Decode JSON if it's a string
                $records = $_POST['records'];
                if (is_string($records)) {
                    $records = json_decode($records, true);
                }
                
                if (!is_array($records) || empty($records)) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Invalid records data']);
                    exit();
                }
                
                $success_count = 0;
                $error_count = 0;
                $errors = [];
                
                try {
                    $pdo->beginTransaction();
                    
                    foreach ($records as $record) {
                        try {
                            $record_id = (int)$record['record_id'];
                            $marks = isset($record['marks']) && $record['marks'] !== '' ? (float)$record['marks'] : null;
                            $max_marks = (float)($record['max_marks'] ?? 100);
                            $attendance = $record['attendance'] ?? 'present';
                            $remarks = $record['remarks'] ?? '';
                            
                            // Skip if no marks entered for present students
                            if ($attendance === 'present' && $marks === null) {
                                continue;
                            }
                            
                            // Determine result status
                            $result_status = 'pending';
                            if ($attendance === 'absent') {
                                $result_status = 'absent';
                                $marks = 0; // Set marks to 0 for absent students
                            } elseif ($marks !== null) {
                                $pass_percentage = 35; // 35% to pass
                                $pass_marks = ($max_marks * $pass_percentage) / 100;
                                $result_status = ($marks >= $pass_marks) ? 'pass' : 'fail';
                            }
                            
                            $stmt = $pdo->prepare("
                                UPDATE student_exam_records 
                                SET marks_obtained = ?, 
                                    max_marks = ?,
                                    attendance = ?,
                                    result_status = ?,
                                    remarks = ?,
                                    entered_by = ?,
                                    entered_at = NOW()
                                WHERE record_id = ?
                            ");
                            $result = $stmt->execute([$marks, $max_marks, $attendance, $result_status, $remarks, $user_id, $record_id]);
                            
                            if ($result) {
                                $success_count++;
                            } else {
                                $error_count++;
                                $errors[] = "Record ID {$record_id}: Failed to update";
                            }
                        } catch (PDOException $e) {
                            $error_count++;
                            $errors[] = "Record ID {$record_id}: " . $e->getMessage();
                            error_log("Bulk update error for record {$record_id}: " . $e->getMessage());
                        }
                    }
                    
                    // Update evaluator's evaluated count
                    $updateEvalStmt = $pdo->prepare("
                        UPDATE evaluators e
                        SET scripts_evaluated = (
                            SELECT COUNT(*) FROM student_exam_records ser
                            WHERE JSON_CONTAINS(e.roll_numbers, CONCAT('\"', ser.exam_roll_number, '\"'))
                            AND ser.subject_type = e.subject_type
                            AND ser.marks_obtained IS NOT NULL
                        ),
                        total_payment = scripts_evaluated * fee_per_script
                        WHERE teacher_user_id = ?
                    ");
                    $updateEvalStmt->execute([$user_id]);
                    
                    $pdo->commit();
                    
                    header('Content-Type: application/json');
                    echo json_encode([
                        'success' => true, 
                        'message' => "Successfully updated {$success_count} record(s)." . 
                                    ($error_count > 0 ? " {$error_count} failed." : ""),
                        'success_count' => $success_count,
                        'error_count' => $error_count,
                        'errors' => $errors
                    ]);
                    exit();
                } catch(PDOException $e) {
                    $pdo->rollBack();
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Transaction error: ' . $e->getMessage()]);
                    exit();
                }
            }
            break;
    }
}

$assignments = getMyEvaluatorAssignments($user_id);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Evaluation - CSI Chennai</title>
    <link rel="stylesheet" href="css/dashboard.css">
    <link rel="stylesheet" href="css/exam-evaluation.css">
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="main-content">
        <div class="page-header">
            <h1>📝 Exam Evaluation</h1>
            <p>Evaluate assigned student exam scripts and track your earnings</p>
        </div>

        <!-- My Assignments -->
        <div class="assignments-container">
            <h2>📋 My Evaluation Assignments</h2>
            
            <?php if (empty($assignments)): ?>
                <div class="empty-state">
                    <h3>No Assignments Yet</h3>
                    <p>You have not been assigned any evaluation tasks.</p>
                </div>
            <?php else: ?>
                <div class="assignments-grid">
                    <?php foreach ($assignments as $assignment): ?>
                    <div class="assignment-card">
                        <div class="card-header">
                            <span class="subject-badge subject-<?php echo $assignment['subject_type']; ?>">
                                <?php echo $assignment['subject_type']; ?>
                            </span>
                            <span class="year-badge"><?php echo $assignment['exam_year']; ?></span>
                        </div>
                        
                        <div class="card-body">
                            <div class="stat-row">
                                <span class="label">Scripts Assigned:</span>
                                <span class="value"><?php echo $assignment['scripts_assigned']; ?></span>
                            </div>
                            <div class="stat-row">
                                <span class="label">Evaluated:</span>
                                <span class="value"><?php echo $assignment['scripts_evaluated']; ?></span>
                            </div>
                            <div class="stat-row">
                                <span class="label">Pending:</span>
                                <span class="value pending"><?php echo $assignment['scripts_assigned'] - $assignment['scripts_evaluated']; ?></span>
                            </div>
                            <div class="stat-row">
                                <span class="label">Fee/Script:</span>
                                <span class="value">₹<?php echo number_format($assignment['fee_per_script'], 2); ?></span>
                            </div>
                            <div class="stat-row earnings">
                                <span class="label">Total Earnings:</span>
                                <span class="value">₹<?php echo number_format($assignment['total_payment'], 2); ?></span>
                            </div>
                            
                            <div class="progress-bar">
                                <?php 
                                $percentage = $assignment['scripts_assigned'] > 0 ? 
                                    ($assignment['scripts_evaluated'] / $assignment['scripts_assigned']) * 100 : 0;
                                ?>
                                <div class="progress-fill" style="width: <?php echo $percentage; ?>%;"></div>
                                <div class="progress-text"><?php echo round($percentage); ?>%</div>
                            </div>
                        </div>
                        
                        <div class="card-footer">
                            <button class="btn btn-primary" onclick="openEvaluationModal(<?php echo $assignment['evaluator_id']; ?>)">
                                📝 Start Evaluation
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Evaluation Modal -->
    <div id="evaluationModal" class="modal">
        <div class="modal-content large">
            <div class="modal-header">
                <h2>📝 Student Evaluation</h2>
                <span class="close" onclick="closeEvaluationModal()">&times;</span>
            </div>
            <div class="modal-body">
                <div id="studentsTable">
                    <div class="loading">Loading students...</div>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentEvaluatorId = null;
        
        function openEvaluationModal(evaluatorId) {
            currentEvaluatorId = evaluatorId;
            document.getElementById('evaluationModal').style.display = 'block';
            loadStudents(evaluatorId);
        }
        
        function closeEvaluationModal() {
            document.getElementById('evaluationModal').style.display = 'none';
            currentEvaluatorId = null;
        }
        
        function loadStudents(evaluatorId) {
            const container = document.getElementById('studentsTable');
            container.innerHTML = '<div class="loading">Loading students...</div>';
            
            fetch(`?action=get_students&evaluator_id=${evaluatorId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.students.length > 0) {
                        displayStudentsTable(data.students);
                    } else {
                        container.innerHTML = '<div class="empty-state">No students found</div>';
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    container.innerHTML = '<div class="error">Error loading students</div>';
                });
        }
        
        function displayStudentsTable(students) {
            const container = document.getElementById('studentsTable');
            
            let html = '<div class="bulk-actions">';
            html += '<button class="btn btn-primary btn-large" onclick="bulkSaveMarks()">';
            html += '💾 Bulk Save All Entries';
            html += '</button>';
            html += '<button class="btn btn-secondary" onclick="selectAllStudents()">';
            html += '✓ Select All';
            html += '</button>';
            html += '<button class="btn btn-secondary" onclick="clearAllSelections()">';
            html += '✗ Clear All';
            html += '</button>';
            html += '<button class="btn btn-secondary" onclick="toggleEditMode()">';
            html += '✏️ <span id="editModeText">Enable Edit Mode</span>';
            html += '</button>';
            html += '<span id="selectedCount" class="selected-count">0 students selected</span>';
            html += '</div>';
            
            html += '<table class="students-eval-table">';
            html += '<thead><tr>';
            html += '<th><input type="checkbox" id="selectAllCheckbox" onchange="toggleAllCheckboxes(this)"></th>';
            html += '<th>Roll No</th>';
            html += '<th>Student Name</th>';
            html += '<th>School</th>';
            html += '<th>Attendance</th>';
            html += '<th>Marks (out of 100)</th>';
            html += '<th>Status</th>';
            html += '<th>Remarks</th>';
            html += '<th>Quick Save</th>';
            html += '</tr></thead><tbody>';
            
            students.forEach(student => {
                const isEvaluated = student.marks_obtained !== null && student.marks_obtained !== '';
                const rowClass = isEvaluated ? 'evaluated-row' : '';
                
                html += `<tr class="${rowClass}">`;
                html += `<td><input type="checkbox" class="student-checkbox" data-record-id="${student.record_id}" onchange="updateSelectedCount()"></td>`;
                html += `<td><strong>${student.exam_roll_number}</strong></td>`;
                html += `<td>${student.full_name}<br><small>${student.class}</small></td>`;
                html += `<td><small>${student.school_name || 'N/A'}</small></td>`;
                html += `<td>
                    <select class="form-control attendance-field" id="attendance_${student.record_id}" 
                            onchange="handleAttendanceChange(${student.record_id})"
                            ${isEvaluated ? 'disabled' : ''}>
                        <option value="present" ${student.attendance === 'present' ? 'selected' : ''}>Present</option>
                        <option value="absent" ${student.attendance === 'absent' ? 'selected' : ''}>Absent</option>
                    </select>
                </td>`;
                html += `<td>
                    <input type="number" class="form-control marks-input marks-field" id="marks_${student.record_id}" 
                           value="${student.marks_obtained !== null ? student.marks_obtained : ''}" 
                           min="0" max="100" step="0.01" placeholder="Enter marks"
                           onchange="autoCheckOnInput(${student.record_id})"
                           ${isEvaluated ? 'disabled' : ''}>
                </td>`;
                html += `<td><span class="status-badge status-${student.result_status}">${student.result_status}</span></td>`;
                html += `<td>
                    <input type="text" class="form-control remarks-field" id="remarks_${student.record_id}" 
                           value="${student.remarks || ''}" placeholder="Optional"
                           ${isEvaluated ? 'disabled' : ''}>
                </td>`;
                html += `<td>
                    <button class="btn btn-sm btn-success save-btn" id="saveBtn_${student.record_id}"
                            onclick="saveMarks(${student.record_id})" title="Save this student only"
                            ${isEvaluated ? 'disabled' : ''}>
                        💾
                    </button>
                </td>`;
                html += '</tr>';
            });
            
            html += '</tbody></table>';
            
            html += '<div class="bulk-actions-bottom">';
            html += '<button class="btn btn-primary btn-large" onclick="bulkSaveMarks()">';
            html += '💾 Bulk Save All Entries';
            html += '</button>';
            html += '</div>';
            
            container.innerHTML = html;
            updateSelectedCount();
        }
        
        function saveMarks(recordId) {
            const marks = document.getElementById(`marks_${recordId}`).value;
            const attendance = document.getElementById(`attendance_${recordId}`).value;
            const remarks = document.getElementById(`remarks_${recordId}`).value;
            
            if (attendance === 'present' && !marks) {
                alert('Please enter marks for present students');
                return;
            }
            
            const formData = new FormData();
            formData.append('record_id', recordId);
            formData.append('marks', marks || 0);
            formData.append('attendance', attendance);
            formData.append('remarks', remarks);
            
            fetch('?action=update_marks', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Marks saved successfully!');
                    loadStudents(currentEvaluatorId);
                    setTimeout(() => location.reload(), 1000);
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while saving marks');
            });
        }
        
        function bulkSaveMarks() {
            const checkboxes = document.querySelectorAll('.student-checkbox');
            const records = [];
            let hasError = false;
            let errorMessage = '';
            
            checkboxes.forEach(checkbox => {
                if (checkbox.checked) {
                    const recordId = checkbox.getAttribute('data-record-id');
                    const marks = document.getElementById(`marks_${recordId}`).value;
                    const attendance = document.getElementById(`attendance_${recordId}`).value;
                    const remarks = document.getElementById(`remarks_${recordId}`).value;
                    
                    // Validate present students have marks
                    if (attendance === 'present' && (!marks || marks === '')) {
                        hasError = true;
                        errorMessage = 'Please enter marks for all selected present students';
                    }
                    
                    records.push({
                        record_id: recordId,
                        marks: marks || '',
                        attendance: attendance,
                        remarks: remarks,
                        max_marks: 100
                    });
                }
            });
            
            if (records.length === 0) {
                alert('⚠️ Please select at least one student to save');
                return;
            }
            
            if (hasError) {
                alert('⚠️ ' + errorMessage);
                return;
            }
            
            if (!confirm(`📝 Save marks for ${records.length} student(s)?`)) {
                return;
            }
            
            // Show loading state
            const buttons = document.querySelectorAll('.btn-large');
            const originalText = [];
            buttons.forEach((btn, idx) => {
                originalText[idx] = btn.innerHTML;
                btn.disabled = true;
                btn.innerHTML = '⏳ Saving...';
            });
            
            const formData = new FormData();
            formData.append('records', JSON.stringify(records));
            
            console.log('Sending records:', records); // Debug log
            
            fetch('?action=bulk_update_marks', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                console.log('Response status:', response.status); // Debug log
                return response.text().then(text => {
                    console.log('Response text:', text); // Debug log
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        console.error('JSON parse error:', e);
                        throw new Error('Invalid JSON response: ' + text.substring(0, 100));
                    }
                });
            })
            .then(data => {
                console.log('Response data:', data); // Debug log
                if (data.success) {
                    alert(`✅ Successfully saved marks for ${data.success_count} student(s)!` + 
                          (data.error_count > 0 ? `\n⚠️ ${data.error_count} failed.` : ''));
                    loadStudents(currentEvaluatorId);
                    setTimeout(() => location.reload(), 1500);
                } else {
                    alert('❌ Error: ' + (data.message || 'Unknown error occurred'));
                    buttons.forEach((btn, idx) => {
                        btn.disabled = false;
                        btn.innerHTML = originalText[idx];
                    });
                }
            })
            .catch(error => {
                console.error('Fetch error:', error);
                alert('❌ An error occurred while saving marks: ' + error.message);
                buttons.forEach((btn, idx) => {
                    btn.disabled = false;
                    btn.innerHTML = originalText[idx];
                });
            });
        }
        
        function toggleAllCheckboxes(masterCheckbox) {
            const checkboxes = document.querySelectorAll('.student-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = masterCheckbox.checked;
            });
            updateSelectedCount();
        }
        
        function selectAllStudents() {
            const checkboxes = document.querySelectorAll('.student-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = true;
            });
            document.getElementById('selectAllCheckbox').checked = true;
            updateSelectedCount();
        }
        
        function clearAllSelections() {
            const checkboxes = document.querySelectorAll('.student-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = false;
            });
            document.getElementById('selectAllCheckbox').checked = false;
            updateSelectedCount();
        }
        
        function updateSelectedCount() {
            const checkedBoxes = document.querySelectorAll('.student-checkbox:checked');
            const count = checkedBoxes.length;
            const countElement = document.getElementById('selectedCount');
            if (countElement) {
                countElement.textContent = `${count} student${count !== 1 ? 's' : ''} selected`;
                countElement.style.color = count > 0 ? '#28a745' : '#666';
                countElement.style.fontWeight = count > 0 ? 'bold' : 'normal';
            }
        }
        
        function autoCheckOnInput(recordId) {
            const checkbox = document.querySelector(`.student-checkbox[data-record-id="${recordId}"]`);
            const marksInput = document.getElementById(`marks_${recordId}`);
            
            if (marksInput.value && !checkbox.checked) {
                checkbox.checked = true;
                updateSelectedCount();
            }
        }
        
        function handleAttendanceChange(recordId) {
            const attendance = document.getElementById(`attendance_${recordId}`).value;
            const marksInput = document.getElementById(`marks_${recordId}`);
            const checkbox = document.querySelector(`.student-checkbox[data-record-id="${recordId}"]`);
            
            if (attendance === 'absent') {
                marksInput.value = '0';
                marksInput.disabled = true;
                if (!checkbox.checked) {
                    checkbox.checked = true;
                    updateSelectedCount();
                }
            } else {
                marksInput.disabled = false;
            }
        }
        
        function toggleEditMode() {
            const fields = document.querySelectorAll('.marks-field, .attendance-field, .remarks-field, .save-btn');
            const editModeText = document.getElementById('editModeText');
            const isDisabled = fields[0].disabled;
            
            fields.forEach(field => {
                field.disabled = !isDisabled;
            });
            
            if (isDisabled) {
                editModeText.textContent = 'Disable Edit Mode';
                alert('✏️ Edit mode enabled. You can now modify already evaluated records.');
            } else {
                editModeText.textContent = 'Enable Edit Mode';
                alert('🔒 Edit mode disabled. Evaluated records are now locked.');
            }
        }
        
        window.onclick = function(event) {
            const modal = document.getElementById('evaluationModal');
            if (event.target === modal) {
                closeEvaluationModal();
            }
        }
    </script>
</body>
</html>
