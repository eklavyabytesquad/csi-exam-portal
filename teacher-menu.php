<?php
require_once 'auth.php';

// Redirect if not logged in or not school admin
if (!isLoggedIn() || $_SESSION['user_type'] !== 'school_admin') {
    header("Location: dashboard.php");
    exit();
}

$success_message = '';
$error_message = '';

// Handle add teacher form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_teacher') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $designation = trim($_POST['designation'] ?? 'Teacher');
    
    // Validation
    if (empty($username) || empty($email) || empty($password) || empty($full_name)) {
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
        $teacher_data = [
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'full_name' => $full_name,
            'phone' => $phone,
            'designation' => $designation
        ];
        
        $result = addTeacherToSchool($teacher_data, $_SESSION['user_id']);
        if ($result['success']) {
            $success_message = $result['message'];
            // Clear form data
            $_POST = [];
        } else {
            $error_message = $result['message'];
        }
    }
}

// Get school teachers
$teachers = getSchoolTeachers($_SESSION['user_id']);
$teacher_count = countSchoolTeachers($_SESSION['user_id']);
$can_add_teacher = $teacher_count < 3;

$user_name = $_SESSION['full_name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Management - CSI Exam Management</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f6fa;
            min-height: 100vh;
            margin: 0;
        }

        .main-content {
            max-width: 100%;
            margin: 0;
            padding: 20px;
        }

        .page-header {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            text-align: center;
        }

        .page-header h1 {
            color: #333;
            font-size: 28px;
            margin-bottom: 10px;
        }

        .page-header p {
            color: #666;
            font-size: 16px;
        }

        .teacher-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            text-align: center;
        }

        .stat-number {
            font-size: 36px;
            font-weight: bold;
            color: #667eea;
            display: block;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #666;
            font-size: 14px;
        }

        .teachers-section {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            overflow: hidden;
            margin-bottom: 30px;
        }

        .section-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .section-title {
            font-size: 20px;
            margin: 0;
        }

        .add-teacher-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            border: 1px solid rgba(255,255,255,0.3);
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
        }

        .add-teacher-btn:hover {
            background: rgba(255,255,255,0.3);
            color: white;
            text-decoration: none;
        }

        .add-teacher-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .teachers-table {
            width: 100%;
            border-collapse: collapse;
        }

        .teachers-table th,
        .teachers-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .teachers-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #333;
        }

        .teachers-table tr:hover {
            background: #f8f9fa;
        }

        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }

        .status-active {
            background: #d4edda;
            color: #155724;
        }

        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }

        .add-teacher-form {
            padding: 0;
            display: none;
            background: #f8f9fa;
        }

        .add-teacher-form.show {
            display: block;
        }

        .form-content {
            padding: 30px;
            background: white;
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
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
        }

        .submit-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s;
        }

        .submit-btn:hover {
            transform: translateY(-2px);
        }

        .cancel-btn {
            background: #6c757d;
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            margin-left: 10px;
        }

        .alert {
            padding: 15px;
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

        .no-teachers {
            padding: 40px;
            text-align: center;
            color: #666;
        }

        .field-help {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }

        .edit-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 6px;
            font-size: 12px;
            cursor: pointer;
            transition: all 0.3s;
        }

        .edit-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 3px 8px rgba(102, 126, 234, 0.3);
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            animation: fadeIn 0.3s;
        }

        .modal.show {
            display: block;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 0;
            border-radius: 15px;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            animation: slideIn 0.3s;
        }

        @keyframes slideIn {
            from { transform: translateY(-50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 30px;
            border-radius: 15px 15px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-title {
            margin: 0;
            font-size: 20px;
        }

        .close {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
            padding: 0;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.3s;
        }

        .close:hover {
            background-color: rgba(255,255,255,0.2);
        }

        .modal-body {
            padding: 30px;
        }

        .switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 24px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked + .slider {
            background-color: #667eea;
        }

        input:checked + .slider:before {
            transform: translateX(26px);
        }

        .status-switch {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 10px;
        }

        @media (max-width: 768px) {
            .form-row {
                flex-direction: column;
                gap: 0;
            }
            
            .teachers-table {
                font-size: 14px;
            }
            
            .teachers-table th,
            .teachers-table td {
                padding: 10px 8px;
            }

            .modal-content {
                width: 95%;
                margin: 10% auto;
            }

            .modal-body {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="main-content">
        <div class="page-header">
            <h1>👨‍🏫 Teacher Management</h1>
            <p>Manage teachers for your school (Maximum 3 teachers allowed)</p>
        </div>

        <div class="teacher-stats">
            <div class="stat-card">
                <span class="stat-number"><?php echo count($teachers); ?></span>
                <div class="stat-label">Total Members</div>
            </div>
            <div class="stat-card">
                <span class="stat-number"><?php echo $teacher_count; ?></span>
                <div class="stat-label">Teachers</div>
            </div>
            <div class="stat-card">
                <span class="stat-number"><?php echo (3 - $teacher_count); ?></span>
                <div class="stat-label">Available Slots</div>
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

        <div class="teachers-section">
            <div class="section-header">
                <h2 class="section-title">School Teachers</h2>
                <?php if ($can_add_teacher): ?>
                    <button onclick="toggleAddForm()" class="add-teacher-btn" id="addTeacherBtn">
                        ➕ Add Teacher
                    </button>
                <?php else: ?>
                    <span style="opacity: 0.7;">Maximum teachers reached (3/3)</span>
                <?php endif; ?>
            </div>

            <?php if ($can_add_teacher): ?>
            <div class="add-teacher-form" id="addTeacherForm">
                <div class="form-content">
                <form method="POST" id="teacherForm">
                    <input type="hidden" name="action" value="add_teacher">
                    
                    <h3 style="margin-bottom: 25px; color: #333; text-align: center;">Add New Teacher</h3>
                    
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

                    <div class="form-group full-width">
                        <label for="full_name">Full Name <span class="required">*</span></label>
                        <input type="text" id="full_name" name="full_name" required
                               value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="phone">Phone Number</label>
                            <input type="tel" id="phone" name="phone" pattern="[6-9][0-9]{9}" 
                                   placeholder="Enter 10-digit mobile number"
                                   value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
                            <div class="field-help">10 digits starting with 6-9</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="designation">Designation</label>
                            <input type="text" id="designation" name="designation" 
                                   value="<?php echo htmlspecialchars($_POST['designation'] ?? 'Teacher'); ?>"
                                   placeholder="e.g., Computer Science Teacher">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="password">Password <span class="required">*</span></label>
                            <input type="password" id="password" name="password" required minlength="6">
                            <div class="field-help">Minimum 6 characters required</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="confirm_password">Confirm Password <span class="required">*</span></label>
                            <input type="password" id="confirm_password" name="confirm_password" required minlength="6">
                        </div>
                    </div>

                    <div style="text-align: center; margin-top: 30px;">
                        <button type="button" onclick="toggleAddForm()" class="cancel-btn">Cancel</button>
                        <button type="submit" class="submit-btn">Add Teacher</button>
                    </div>
                </form>
                </div>
            </div>
            <?php endif; ?>

            <?php if (empty($teachers)): ?>
                <div class="no-teachers">
                    <h3>No teachers found</h3>
                    <p>Add teachers to your school to get started.</p>
                </div>
            <?php else: ?>
                <table class="teachers-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Designation</th>
                            <th>Joined</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($teachers as $teacher): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($teacher['full_name']); ?></strong>
                                    <?php if ($teacher['user_id'] == $_SESSION['user_id']): ?>
                                        <small style="color: #667eea;">(You)</small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($teacher['username']); ?></td>
                                <td><?php echo htmlspecialchars($teacher['email']); ?></td>
                                <td><?php echo htmlspecialchars($teacher['phone'] ?: 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($teacher['designation'] ?: 'Teacher'); ?></td>
                                <td><?php echo date('M d, Y', strtotime($teacher['joining_date'])); ?></td>
                                <td>
                                    <span class="status-badge <?php echo $teacher['is_active'] ? 'status-active' : 'status-inactive'; ?>">
                                        <?php echo $teacher['is_active'] ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </td>
                                <td>
                                    <button onclick="editTeacher(<?php echo $teacher['user_id']; ?>)" class="edit-btn" title="Edit Teacher">
                                        ✏️ Edit
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Edit Teacher Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">Edit Teacher Details</h2>
                <button class="close" onclick="closeEditModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form id="editTeacherForm">
                    <input type="hidden" id="edit_user_id" name="user_id">
                    <input type="hidden" name="action" value="update_teacher">
                    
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

                    <div class="form-group full-width">
                        <label for="edit_full_name">Full Name <span class="required">*</span></label>
                        <input type="text" id="edit_full_name" name="full_name" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_phone">Phone Number</label>
                            <input type="tel" id="edit_phone" name="phone" pattern="[6-9][0-9]{9}" 
                                   placeholder="Enter 10-digit mobile number">
                            <div class="field-help">10 digits starting with 6-9</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="edit_designation">Designation</label>
                            <input type="text" id="edit_designation" name="designation" 
                                   placeholder="e.g., Computer Science Teacher">
                        </div>
                    </div>

                    <div class="form-group full-width">
                        <label>Status</label>
                        <div class="status-switch">
                            <span>Inactive</span>
                            <label class="switch">
                                <input type="checkbox" id="edit_is_active" name="is_active" value="1">
                                <span class="slider"></span>
                            </label>
                            <span>Active</span>
                        </div>
                    </div>

                    <hr style="margin: 25px 0; border: none; border-top: 1px solid #eee;">
                    
                    <h4 style="color: #333; margin-bottom: 15px;">Change Password (Optional)</h4>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit_new_password">New Password</label>
                            <input type="password" id="edit_new_password" name="new_password" minlength="6">
                            <div class="field-help">Leave blank to keep current password</div>
                        </div>
                        
                        <div class="form-group">
                            <label for="edit_confirm_password">Confirm New Password</label>
                            <input type="password" id="edit_confirm_password" name="confirm_password" minlength="6">
                        </div>
                    </div>

                    <div style="text-align: center; margin-top: 30px;">
                        <button type="button" onclick="closeEditModal()" class="cancel-btn">Cancel</button>
                        <button type="submit" class="submit-btn">Update Teacher</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function toggleAddForm() {
            const form = document.getElementById('addTeacherForm');
            const btn = document.getElementById('addTeacherBtn');
            
            if (form.classList.contains('show')) {
                form.classList.remove('show');
                btn.textContent = '➕ Add Teacher';
            } else {
                form.classList.add('show');
                btn.textContent = '❌ Cancel';
                document.getElementById('username').focus();
            }
        }

        function editTeacher(userId) {
            // Show modal
            document.getElementById('editModal').classList.add('show');
            
            // Fetch teacher data
            fetch('school-user-edit.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=get_teacher&user_id=${userId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const teacher = data.data;
                    document.getElementById('edit_user_id').value = teacher.user_id;
                    document.getElementById('edit_username').value = teacher.username;
                    document.getElementById('edit_email').value = teacher.email;
                    document.getElementById('edit_full_name').value = teacher.full_name;
                    document.getElementById('edit_phone').value = teacher.phone || '';
                    document.getElementById('edit_designation').value = teacher.designation || '';
                    document.getElementById('edit_is_active').checked = teacher.is_active == 1;
                    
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
                alert('An error occurred while fetching teacher data');
                closeEditModal();
            });
        }

        function closeEditModal() {
            document.getElementById('editModal').classList.remove('show');
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('editModal');
            if (event.target == modal) {
                closeEditModal();
            }
        }

        document.getElementById('teacherForm').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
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
        });

        // Handle edit form submission
        document.getElementById('editTeacherForm').addEventListener('submit', function(e) {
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
            
            // Handle checkbox
            if (document.getElementById('edit_is_active').checked) {
                params.set('is_active', '1');
            } else {
                params.set('is_active', '0');
            }
            
            // Submit form
            fetch('school-user-edit.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: params.toString()
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Teacher details updated successfully!');
                    closeEditModal();
                    location.reload(); // Refresh page to show updated data
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while updating teacher details');
            });
        });

        // Real-time validation for add form
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            
            if (confirmPassword && password !== confirmPassword) {
                this.style.borderColor = '#e74c3c';
            } else {
                this.style.borderColor = '#ddd';
            }
        });

        document.getElementById('phone').addEventListener('input', function() {
            const phone = this.value;
            if (phone && !/^[6-9]\d{9}$/.test(phone)) {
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

        // Real-time validation for edit form
        document.getElementById('edit_confirm_password').addEventListener('input', function() {
            const password = document.getElementById('edit_new_password').value;
            const confirmPassword = this.value;
            
            if (confirmPassword && password !== confirmPassword) {
                this.style.borderColor = '#e74c3c';
            } else {
                this.style.borderColor = '#ddd';
            }
        });

        document.getElementById('edit_phone').addEventListener('input', function() {
            const phone = this.value;
            if (phone && !/^[6-9]\d{9}$/.test(phone)) {
                this.style.borderColor = '#e74c3c';
            } else {
                this.style.borderColor = '#ddd';
            }
        });

        document.getElementById('edit_email').addEventListener('input', function() {
            const email = this.value;
            if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
                this.style.borderColor = '#e74c3c';
            } else {
                this.style.borderColor = '#ddd';
            }
        });
    </script>
</body>
</html>
