<?php
require_once 'auth.php';

// Redirect if not logged in or not admin
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: index.php");
    exit();
}

// Get all schools with basic information
function getAllSchools() {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT 
                s.*,
                COUNT(st.id) as total_teachers,
                (SELECT COUNT(*) FROM school_registrations sr WHERE sr.school_id = s.school_id) as total_registrations
            FROM schools s
            LEFT JOIN school_teachers st ON s.school_id = st.school_id AND st.is_active = 1
            GROUP BY s.school_id
            ORDER BY s.created_at DESC
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        return [];
    }
}

// Get school details with teachers and admins
function getSchoolDetails($school_id) {
    global $pdo;
    try {
        // Get school basic info
        $stmt = $pdo->prepare("SELECT * FROM schools WHERE school_id = ?");
        $stmt->execute([$school_id]);
        $school = $stmt->fetch();
        
        if (!$school) return null;
        
        // Get teachers and admins
        $stmt = $pdo->prepare("
            SELECT 
                u.user_id, u.username, u.email, u.full_name, u.phone, u.user_type, u.status, u.last_login,
                st.designation, st.joining_date, st.is_active
            FROM school_teachers st
            JOIN users u ON st.user_id = u.user_id
            WHERE st.school_id = ? AND u.user_type IN ('teacher', 'school_admin')
            ORDER BY u.user_type, u.full_name
        ");
        $stmt->execute([$school_id]);
        $school['staff'] = $stmt->fetchAll();
        
        return $school;
    } catch(PDOException $e) {
        return null;
    }
}

$schools = getAllSchools();
$selected_school = null;

// Handle AJAX request for school details
if (isset($_GET['action']) && $_GET['action'] === 'get_details' && isset($_GET['school_id'])) {
    $school_id = (int)$_GET['school_id'];
    $selected_school = getSchoolDetails($school_id);
    
    if ($selected_school) {
        header('Content-Type: application/json');
        echo json_encode($selected_school);
        exit();
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Management - CSI Chennai</title>
    <link rel="stylesheet" href="css/dashboard.css">
    <style>
        .main-content {
            max-width: 1200px;
            margin: 20px auto;
            padding: 0 20px;
        }

        .page-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            text-align: center;
        }

        .schools-grid {
            display: grid;
            gap: 20px;
            margin-bottom: 20px;
        }

        .school-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 4px solid #667eea;
        }

        .school-header {
            display: flex;
            justify-content: between;
            align-items: flex-start;
            margin-bottom: 15px;
        }

        .school-title {
            flex: 1;
        }

        .school-name {
            font-size: 18px;
            font-weight: bold;
            color: #333;
            margin-bottom: 5px;
        }

        .school-code {
            background: #667eea;
            color: white;
            padding: 4px 8px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: bold;
        }

        .school-status {
            padding: 4px 8px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: bold;
            margin-left: 10px;
        }

        .status-active {
            background: #d4edda;
            color: #155724;
        }

        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }

        .school-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .info-group {
            background: #f8f9fa;
            padding: 12px;
            border-radius: 5px;
        }

        .info-label {
            font-size: 12px;
            color: #666;
            margin-bottom: 5px;
            font-weight: 500;
        }

        .info-value {
            color: #333;
            font-weight: 500;
        }

        .school-stats {
            display: flex;
            gap: 15px;
            margin-bottom: 15px;
        }

        .stat-item {
            background: #e3f2fd;
            padding: 10px 15px;
            border-radius: 5px;
            text-align: center;
            flex: 1;
        }

        .stat-number {
            font-size: 18px;
            font-weight: bold;
            color: #1976d2;
        }

        .stat-label {
            font-size: 12px;
            color: #666;
            margin-top: 3px;
        }

        .school-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }

        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s;
        }

        .btn-primary {
            background: #667eea;
            color: white;
        }

        .btn-primary:hover {
            background: #5a6fd8;
            color: white;
        }

        .btn-info {
            background: #17a2b8;
            color: white;
        }

        .btn-info:hover {
            background: #138496;
            color: white;
        }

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
            border-radius: 10px;
            width: 90%;
            max-width: 800px;
            max-height: 80vh;
            overflow-y: auto;
        }

        .modal-header {
            background: #667eea;
            color: white;
            padding: 20px;
            border-radius: 10px 10px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-title {
            margin: 0;
            font-size: 20px;
        }

        .close {
            color: white;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            line-height: 1;
        }

        .close:hover {
            opacity: 0.7;
        }

        .modal-body {
            padding: 20px;
        }

        .detail-section {
            margin-bottom: 25px;
        }

        .section-title {
            font-size: 16px;
            font-weight: bold;
            color: #333;
            margin-bottom: 15px;
            padding-bottom: 5px;
            border-bottom: 2px solid #667eea;
        }

        .staff-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        .staff-table th,
        .staff-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }

        .staff-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #333;
        }

        .staff-table tr:hover {
            background: #f8f9fa;
        }

        .user-type-badge {
            padding: 4px 8px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: bold;
        }

        .type-admin {
            background: #dc3545;
            color: white;
        }

        .type-teacher {
            background: #28a745;
            color: white;
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: #666;
        }

        @media (max-width: 768px) {
            .school-info {
                grid-template-columns: 1fr;
            }
            
            .school-stats {
                flex-direction: column;
            }
            
            .school-actions {
                flex-direction: column;
            }
            
            .modal-content {
                margin: 20px auto;
                width: 95%;
            }
        }
    </style>
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="main-content">
        <div class="page-header">
            <h1>🏫 School Management System</h1>
            <p>Manage all registered schools and their staff members</p>
        </div>

        <div class="schools-grid">
            <?php if (empty($schools)): ?>
                <div class="school-card">
                    <div style="text-align: center; padding: 40px; color: #666;">
                        <h3>No Schools Found</h3>
                        <p>There are no registered schools in the system yet.</p>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($schools as $school): ?>
                    <div class="school-card">
                        <div class="school-header">
                            <div class="school-title">
                                <div class="school-name"><?php echo htmlspecialchars($school['school_name']); ?></div>
                                <div style="margin-top: 5px;">
                                    <span class="school-code"><?php echo htmlspecialchars($school['school_code']); ?></span>
                                    <span class="school-status <?php echo $school['status'] === 'active' ? 'status-active' : 'status-inactive'; ?>">
                                        <?php echo ucfirst($school['status']); ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="school-info">
                            <div class="info-group">
                                <div class="info-label">Contact Person</div>
                                <div class="info-value"><?php echo htmlspecialchars($school['contact_person']); ?></div>
                            </div>
                            <div class="info-group">
                                <div class="info-label">Phone</div>
                                <div class="info-value"><?php echo htmlspecialchars($school['phone']); ?></div>
                            </div>
                            <div class="info-group">
                                <div class="info-label">Email</div>
                                <div class="info-value"><?php echo htmlspecialchars($school['email']); ?></div>
                            </div>
                            <div class="info-group">
                                <div class="info-label">Board Type</div>
                                <div class="info-value"><?php echo htmlspecialchars($school['board_type']); ?></div>
                            </div>
                            <div class="info-group">
                                <div class="info-label">District</div>
                                <div class="info-value"><?php echo htmlspecialchars($school['district']); ?></div>
                            </div>
                            <div class="info-group">
                                <div class="info-label">Pincode</div>
                                <div class="info-value"><?php echo htmlspecialchars($school['pincode']); ?></div>
                            </div>
                        </div>

                        <div class="school-stats">
                            <div class="stat-item">
                                <div class="stat-number"><?php echo $school['total_teachers']; ?></div>
                                <div class="stat-label">Staff Members</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-number"><?php echo $school['total_registrations']; ?></div>
                                <div class="stat-label">Exam Registrations</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-number"><?php echo date('M Y', strtotime($school['created_at'])); ?></div>
                                <div class="stat-label">Registered</div>
                            </div>
                        </div>

                        <div class="school-actions">
                            <button class="btn btn-info" onclick="viewSchoolDetails(<?php echo $school['school_id']; ?>)">
                                👁️ View Details
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- School Details Modal -->
    <div id="schoolModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">School Details</h2>
                <span class="close" onclick="closeModal()">&times;</span>
            </div>
            <div class="modal-body">
                <div class="loading" id="modalLoading">
                    Loading school details...
                </div>
                <div id="modalContent" style="display: none;">
                    <!-- Content will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <script>
        function viewSchoolDetails(schoolId) {
            const modal = document.getElementById('schoolModal');
            const loading = document.getElementById('modalLoading');
            const content = document.getElementById('modalContent');
            
            modal.style.display = 'block';
            loading.style.display = 'block';
            content.style.display = 'none';
            
            fetch(`?action=get_details&school_id=${schoolId}`)
                .then(response => response.json())
                .then(data => {
                    loading.style.display = 'none';
                    content.style.display = 'block';
                    content.innerHTML = generateSchoolDetailsHTML(data);
                })
                .catch(error => {
                    loading.style.display = 'none';
                    content.style.display = 'block';
                    content.innerHTML = '<div style="text-align: center; color: red;">Error loading school details</div>';
                });
        }

        function generateSchoolDetailsHTML(school) {
            let html = `
                <div class="detail-section">
                    <div class="section-title">School Information</div>
                    <div class="school-info">
                        <div class="info-group">
                            <div class="info-label">School Name</div>
                            <div class="info-value">${school.school_name}</div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">School Code</div>
                            <div class="info-value">${school.school_code}</div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Board Type</div>
                            <div class="info-value">${school.board_type}</div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Status</div>
                            <div class="info-value">
                                <span class="school-status ${school.status === 'active' ? 'status-active' : 'status-inactive'}">
                                    ${school.status.charAt(0).toUpperCase() + school.status.slice(1)}
                                </span>
                            </div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Contact Person</div>
                            <div class="info-value">${school.contact_person}</div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Phone</div>
                            <div class="info-value">${school.phone}</div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Email</div>
                            <div class="info-value">${school.email}</div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">District</div>
                            <div class="info-value">${school.district}</div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Pincode</div>
                            <div class="info-value">${school.pincode}</div>
                        </div>
                        <div class="info-group">
                            <div class="info-label">Address</div>
                            <div class="info-value">${school.address}</div>
                        </div>
                    </div>
                </div>

                <div class="detail-section">
                    <div class="section-title">Staff Members (${school.staff.length})</div>
            `;

            if (school.staff.length > 0) {
                html += `
                    <table class="staff-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Username</th>
                                <th>Email</th>
                                <th>User Type</th>
                                <th>Designation</th>
                                <th>Phone</th>
                                <th>Status</th>
                                <th>Last Login</th>
                            </tr>
                        </thead>
                        <tbody>
                `;

                school.staff.forEach(staff => {
                    const userTypeClass = staff.user_type === 'school_admin' ? 'type-admin' : 'type-teacher';
                    const lastLogin = staff.last_login ? new Date(staff.last_login).toLocaleDateString() : 'Never';
                    
                    html += `
                        <tr>
                            <td>${staff.full_name}</td>
                            <td>${staff.username}</td>
                            <td>${staff.email}</td>
                            <td>
                                <span class="user-type-badge ${userTypeClass}">
                                    ${staff.user_type.replace('_', ' ').toUpperCase()}
                                </span>
                            </td>
                            <td>${staff.designation || '-'}</td>
                            <td>${staff.phone || '-'}</td>
                            <td>
                                <span class="school-status ${staff.status === 'active' ? 'status-active' : 'status-inactive'}">
                                    ${staff.status.charAt(0).toUpperCase() + staff.status.slice(1)}
                                </span>
                            </td>
                            <td>${lastLogin}</td>
                        </tr>
                    `;
                });

                html += `
                        </tbody>
                    </table>
                `;
            } else {
                html += '<div style="text-align: center; padding: 20px; color: #666;">No staff members found for this school.</div>';
            }

            html += '</div>';
            return html;
        }

        function closeModal() {
            document.getElementById('schoolModal').style.display = 'none';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('schoolModal');
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        }
    </script>
</body>
</html>