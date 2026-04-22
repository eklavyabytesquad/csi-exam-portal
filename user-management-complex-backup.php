<?php
require_once 'auth.php';

// Redirect if not logged in or not admin
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: index.php");
    exit();
}

// Get user statistics
function getUserStats() {
    global $pdo;
    try {
        $stats = [];
        
        // Total users
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM users");
        $stmt->execute();
        $stats['total_users'] = $stmt->fetchColumn();
        
        // Active users
        $stmt = $pdo->prepare("SELECT COUNT(*) as active FROM users WHERE status = 'active'");
        $stmt->execute();
        $stats['active_users'] = $stmt->fetchColumn();
        
        // Users by type
        $stmt = $pdo->prepare("SELECT user_type, COUNT(*) as count FROM users GROUP BY user_type");
        $stmt->execute();
        $user_types = $stmt->fetchAll();
        
        foreach ($user_types as $type) {
            $stats[$type['user_type'] . '_count'] = $type['count'];
        }
        
        // Set default values for missing types
        $default_types = ['admin', 'school_admin', 'teacher', 'student'];
        foreach ($default_types as $type) {
            if (!isset($stats[$type . '_count'])) {
                $stats[$type . '_count'] = 0;
            }
        }
        
        return $stats;
    } catch(PDOException $e) {
        return [
            'total_users' => 0,
            'active_users' => 0,
            'admin_count' => 0,
            'school_admin_count' => 0,
            'teacher_count' => 0,
            'student_count' => 0
        ];
    }
}

// Get all users with school and additional details
function getAllUsers($filters = [], $limit = 50, $offset = 0) {
    global $pdo;
    try {
        $where_conditions = [];
        $params = [];
        
        // Build WHERE clause based on filters - only on users table
        if (!empty($filters['user_type'])) {
            $where_conditions[] = "u.user_type = ?";
            $params[] = $filters['user_type'];
        }
        
        if (!empty($filters['status'])) {
            $where_conditions[] = "u.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['search'])) {
            $where_conditions[] = "(u.full_name LIKE ? OR u.username LIKE ? OR u.email LIKE ?)";
            $search_term = '%' . $filters['search'] . '%';
            $params[] = $search_term;
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        // Build base WHERE clause for users table
        $where_clause = '';
        if (!empty($where_conditions)) {
            $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
        }
        
        // Count total records from users table only
        $count_sql = "SELECT COUNT(*) as total FROM users u $where_clause";
        $stmt = $pdo->prepare($count_sql);
        $stmt->execute($params);
        $total_count = $stmt->fetchColumn();
        
        // Get users first
        $sql = "SELECT * FROM users u $where_clause ORDER BY u.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $users = $stmt->fetchAll();
        
        // Now add school information for each user
        foreach ($users as &$user) {
            $user['school_name'] = null;
            $user['school_code'] = null;
            $user['district'] = null;
            $user['pincode'] = null;
            $user['board_type'] = null;
            $user['designation'] = null;
            $user['roll_number'] = null;
            $user['class'] = null;
            
            // Get school info for teachers/school_admins
            if (in_array($user['user_type'], ['teacher', 'school_admin'])) {
                $school_stmt = $pdo->prepare("
                    SELECT s.school_name, s.school_code, s.district, s.pincode, s.board_type, st.designation
                    FROM school_teachers st
                    JOIN schools s ON st.school_id = s.school_id
                    WHERE st.user_id = ? AND st.is_active = 1
                    LIMIT 1
                ");
                $school_stmt->execute([$user['user_id']]);
                $school_info = $school_stmt->fetch();
                
                if ($school_info) {
                    $user['school_name'] = $school_info['school_name'];
                    $user['school_code'] = $school_info['school_code'];
                    $user['district'] = $school_info['district'];
                    $user['pincode'] = $school_info['pincode'];
                    $user['board_type'] = $school_info['board_type'];
                    $user['designation'] = $school_info['designation'];
                }
            }
            
            // Get school info for students
            if ($user['user_type'] === 'student') {
                $student_stmt = $pdo->prepare("
                    SELECT s.school_name, s.school_code, s.district, s.pincode, s.board_type, 
                           st.roll_number, st.class
                    FROM students st
                    JOIN schools s ON st.school_id = s.school_id
                    WHERE st.user_id = ? AND st.is_active = 1
                    LIMIT 1
                ");
                $student_stmt->execute([$user['user_id']]);
                $school_info = $student_stmt->fetch();
                
                if ($school_info) {
                    $user['school_name'] = $school_info['school_name'];
                    $user['school_code'] = $school_info['school_code'];
                    $user['district'] = $school_info['district'];
                    $user['pincode'] = $school_info['pincode'];
                    $user['board_type'] = $school_info['board_type'];
                    $user['roll_number'] = $school_info['roll_number'];
                    $user['class'] = $school_info['class'];
                }
            }
        }
        
        // Apply school filters after getting the data (if any school filters are set)
        if (!empty($filters['school_id']) || !empty($filters['district']) || !empty($filters['pincode'])) {
            $filtered_users = [];
            foreach ($users as $user) {
                $matches = true;
                
                if (!empty($filters['school_id'])) {
                    // Get school_id for this user
                    $user_school_id = null;
                    if (in_array($user['user_type'], ['teacher', 'school_admin'])) {
                        $stmt = $pdo->prepare("SELECT school_id FROM school_teachers WHERE user_id = ? AND is_active = 1 LIMIT 1");
                        $stmt->execute([$user['user_id']]);
                        $user_school_id = $stmt->fetchColumn();
                    } elseif ($user['user_type'] === 'student') {
                        $stmt = $pdo->prepare("SELECT school_id FROM students WHERE user_id = ? AND is_active = 1 LIMIT 1");
                        $stmt->execute([$user['user_id']]);
                        $user_school_id = $stmt->fetchColumn();
                    }
                    if ($user_school_id != $filters['school_id']) {
                        $matches = false;
                    }
                }
                
                if (!empty($filters['district']) && $matches) {
                    if (empty($user['district']) || stripos($user['district'], $filters['district']) === false) {
                        $matches = false;
                    }
                }
                
                if (!empty($filters['pincode']) && $matches) {
                    if (empty($user['pincode']) || $user['pincode'] != $filters['pincode']) {
                        $matches = false;
                    }
                }
                
                if ($matches) {
                    $filtered_users[] = $user;
                }
            }
            
            // Update count and users for school filters
            $total_count = count($filtered_users);
            $users = array_slice($filtered_users, 0, $limit);
        }
        
        return [
            'users' => $users,
            'total_count' => $total_count
        ];
    } catch(PDOException $e) {
        error_log("Database error in getAllUsers: " . $e->getMessage());
        return [
            'users' => [],
            'total_count' => 0
        ];
    }
}

// Get user details
function getUserDetails($user_id) {
    global $pdo;
    try {
        // Get user basic info
        $stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        
        if (!$user) return null;
        
        // Get school association
        $stmt = $pdo->prepare("
            SELECT s.*, st.designation, st.joining_date, 'teacher' as association_type
            FROM school_teachers st
            JOIN schools s ON st.school_id = s.school_id
            WHERE st.user_id = ? AND st.is_active = 1
            UNION
            SELECT s.*, stud.roll_number as designation, stud.created_at as joining_date, 'student' as association_type
            FROM students stud
            JOIN schools s ON stud.school_id = s.school_id
            WHERE stud.user_id = ? AND stud.is_active = 1
        ");
        $stmt->execute([$user_id, $user_id]);
        $user['school_associations'] = $stmt->fetchAll();
        
        return $user;
    } catch(PDOException $e) {
        return null;
    }
}

// Get all schools for filter dropdown
function getAllSchools() {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT school_id, school_name, school_code FROM schools WHERE status = 'active' ORDER BY school_name");
        $stmt->execute();
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        return [];
    }
}

// Handle AJAX requests
if (isset($_GET['action'])) {
    switch ($_GET['action']) {
        case 'test_query':
            // Simple test to see if basic query works
            try {
                $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM users");
                $stmt->execute();
                $total = $stmt->fetchColumn();
                
                $stmt = $pdo->prepare("SELECT user_id, username, full_name, user_type, status FROM users ORDER BY created_at DESC LIMIT 5");
                $stmt->execute();
                $sample_users = $stmt->fetchAll();
                
                // Test the getAllUsers function
                $test_result = getAllUsers([], 5, 0);
                
                header('Content-Type: application/json');
                echo json_encode([
                    'total_users_direct' => $total,
                    'sample_users_direct' => $sample_users,
                    'getAllUsers_result' => $test_result,
                    'success' => true
                ]);
                exit();
            } catch(PDOException $e) {
                header('Content-Type: application/json');
                echo json_encode([
                    'error' => $e->getMessage(),
                    'success' => false
                ]);
                exit();
            }
            break;
            
        case 'get_details':
            if (isset($_GET['user_id'])) {
                $user_id = (int)$_GET['user_id'];
                $details = getUserDetails($user_id);
                
                if ($details) {
                    header('Content-Type: application/json');
                    echo json_encode($details);
                    exit();
                }
            }
            break;
            
        case 'export_csv':
            $filters = [
                'user_type' => $_GET['user_type'] ?? '',
                'status' => $_GET['status'] ?? '',
                'school_id' => $_GET['school_id'] ?? '',
                'district' => $_GET['district'] ?? '',
                'pincode' => $_GET['pincode'] ?? '',
                'search' => $_GET['search'] ?? ''
            ];
            
            $all_users = getAllUsers($filters, 10000, 0); // Get all users for export
            
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="users_export_' . date('Y-m-d_H-i-s') . '.csv"');
            
            $output = fopen('php://output', 'w');
            
            // CSV headers
            fputcsv($output, [
                'User ID', 'Full Name', 'Username', 'Email', 'Phone', 'User Type', 
                'Status', 'School Name', 'School Code', 'District', 'Pincode', 
                'Designation/Roll Number', 'Created At', 'Last Login'
            ]);
            
            // CSV data
            foreach ($all_users['users'] as $user) {
                fputcsv($output, [
                    $user['user_id'],
                    $user['full_name'],
                    $user['username'],
                    $user['email'],
                    $user['phone'] ?: 'N/A',
                    ucwords(str_replace('_', ' ', $user['user_type'])),
                    ucfirst($user['status']),
                    $user['school_name'] ?: 'N/A',
                    $user['school_code'] ?: 'N/A',
                    $user['district'] ?: 'N/A',
                    $user['pincode'] ?: 'N/A',
                    $user['designation'] ?: $user['roll_number'] ?: 'N/A',
                    $user['created_at'],
                    $user['last_login'] ?: 'Never'
                ]);
            }
            
            fclose($output);
            exit();
            break;
            
        case 'export_excel':
            // Similar to CSV but with Excel format (simplified)
            $filters = [
                'user_type' => $_GET['user_type'] ?? '',
                'status' => $_GET['status'] ?? '',
                'school_id' => $_GET['school_id'] ?? '',
                'district' => $_GET['district'] ?? '',
                'pincode' => $_GET['pincode'] ?? '',
                'search' => $_GET['search'] ?? ''
            ];
            
            $all_users = getAllUsers($filters, 10000, 0);
            
            header('Content-Type: application/vnd.ms-excel');
            header('Content-Disposition: attachment; filename="users_export_' . date('Y-m-d_H-i-s') . '.xls"');
            
            echo "<table border='1'>";
            echo "<tr><th>User ID</th><th>Full Name</th><th>Username</th><th>Email</th><th>Phone</th><th>User Type</th><th>Status</th><th>School Name</th><th>School Code</th><th>District</th><th>Pincode</th><th>Designation/Roll Number</th><th>Created At</th><th>Last Login</th></tr>";
            
            foreach ($all_users['users'] as $user) {
                echo "<tr>";
                echo "<td>" . htmlspecialchars($user['user_id']) . "</td>";
                echo "<td>" . htmlspecialchars($user['full_name']) . "</td>";
                echo "<td>" . htmlspecialchars($user['username']) . "</td>";
                echo "<td>" . htmlspecialchars($user['email']) . "</td>";
                echo "<td>" . htmlspecialchars($user['phone'] ?: 'N/A') . "</td>";
                echo "<td>" . htmlspecialchars(ucwords(str_replace('_', ' ', $user['user_type']))) . "</td>";
                echo "<td>" . htmlspecialchars(ucfirst($user['status'])) . "</td>";
                echo "<td>" . htmlspecialchars($user['school_name'] ?: 'N/A') . "</td>";
                echo "<td>" . htmlspecialchars($user['school_code'] ?: 'N/A') . "</td>";
                echo "<td>" . htmlspecialchars($user['district'] ?: 'N/A') . "</td>";
                echo "<td>" . htmlspecialchars($user['pincode'] ?: 'N/A') . "</td>";
                echo "<td>" . htmlspecialchars($user['designation'] ?: $user['roll_number'] ?: 'N/A') . "</td>";
                echo "<td>" . htmlspecialchars($user['created_at']) . "</td>";
                echo "<td>" . htmlspecialchars($user['last_login'] ?: 'Never') . "</td>";
                echo "</tr>";
            }
            echo "</table>";
            exit();
            break;
    }
}

// Get filters from request
$filters = [
    'user_type' => $_GET['user_type'] ?? '',
    'status' => $_GET['status'] ?? '',
    'school_id' => $_GET['school_id'] ?? '',
    'district' => $_GET['district'] ?? '',
    'pincode' => $_GET['pincode'] ?? '',
    'search' => $_GET['search'] ?? ''
];

// Pagination
$page = (int)($_GET['page'] ?? 1);
$limit = 25;
$offset = ($page - 1) * $limit;

// Get data
$stats = getUserStats();
$user_data = getAllUsers($filters, $limit, $offset);
$users = $user_data['users'];
$total_users = $user_data['total_count'];
$total_pages = ceil($total_users / $limit);

// Debug information (remove in production)
if (isset($_GET['debug'])) {
    echo "<pre>";
    echo "Filters: " . print_r($filters, true);
    echo "Total users found: " . $total_users . "\n";
    echo "Users returned: " . count($users) . "\n";
    echo "</pre>";
}

// Get schools for filter
$schools = getAllSchools();

// Get unique districts and pincodes for filters
$districts = [];
$pincodes = [];
foreach ($users as $user) {
    if ($user['district'] && !in_array($user['district'], $districts)) {
        $districts[] = $user['district'];
    }
    if ($user['pincode'] && !in_array($user['pincode'], $pincodes)) {
        $pincodes[] = $user['pincode'];
    }
}
sort($districts);
sort($pincodes);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - CSI Chennai</title>
    <link rel="stylesheet" href="css/dashboard.css">
    <link rel="stylesheet" href="css/user-management.css">
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="main-content">
        <div class="page-header">
            <h1>👥 User Management System</h1>
            <p>Manage all users including admins, teachers, school admins, and students</p>
        </div>

        <!-- Statistics Overview -->
        <div class="stats-overview">
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_users']; ?></div>
                <div class="stat-label">Total Users</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['active_users']; ?></div>
                <div class="stat-label">Active Users</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['admin_count']; ?></div>
                <div class="stat-label">Admins</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['school_admin_count']; ?></div>
                <div class="stat-label">School Admins</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['teacher_count']; ?></div>
                <div class="stat-label">Teachers</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['student_count']; ?></div>
                <div class="stat-label">Students</div>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="filters-section">
            <div class="filters-header">
                <h3 class="filters-title">🔍 Filter Users</h3>
            </div>
            
            <form method="GET" id="filtersForm">
                <input type="hidden" name="page" value="1">
                <div class="filters-grid">
                    <div class="filter-group">
                        <label for="user_type">User Type</label>
                        <select name="user_type" id="user_type">
                            <option value="">All User Types</option>
                            <option value="admin" <?php echo ($filters['user_type'] === 'admin') ? 'selected' : ''; ?>>Admin</option>
                            <option value="school_admin" <?php echo ($filters['user_type'] === 'school_admin') ? 'selected' : ''; ?>>School Admin</option>
                            <option value="teacher" <?php echo ($filters['user_type'] === 'teacher') ? 'selected' : ''; ?>>Teacher</option>
                            <option value="student" <?php echo ($filters['user_type'] === 'student') ? 'selected' : ''; ?>>Student</option>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="status">Status</label>
                        <select name="status" id="status">
                            <option value="">All Status</option>
                            <option value="active" <?php echo ($filters['status'] === 'active') ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo ($filters['status'] === 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="school_id">School</label>
                        <select name="school_id" id="school_id">
                            <option value="">All Schools</option>
                            <?php foreach ($schools as $school): ?>
                                <option value="<?php echo $school['school_id']; ?>" <?php echo ($filters['school_id'] == $school['school_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($school['school_name']); ?> (<?php echo htmlspecialchars($school['school_code']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="district">District</label>
                        <input type="text" name="district" id="district" placeholder="Enter district..." value="<?php echo htmlspecialchars($filters['district']); ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="pincode">Pincode</label>
                        <input type="text" name="pincode" id="pincode" placeholder="Enter pincode..." value="<?php echo htmlspecialchars($filters['pincode']); ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="search">Search</label>
                        <input type="text" name="search" id="search" placeholder="Name, username, email..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                    </div>
                </div>
                
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">🔍 Apply Filters</button>
                    <a href="user-management.php" class="btn btn-secondary">🔄 Clear Filters</a>
                    <button type="button" class="btn btn-info" onclick="testQuery()">🔧 Test Query</button>
                </div>
            </form>
        </div>

        <!-- Users Table -->
        <div class="users-table-container">
            <div class="table-header">
                <h3 class="table-title">Users (<?php echo $total_users; ?> total, showing <?php echo count($users); ?>)</h3>
                <div class="table-actions">
                    <div class="export-options">
                        <button class="btn btn-success" onclick="toggleExportDropdown()">📊 Export</button>
                        <div id="exportDropdown" class="export-dropdown">
                            <a href="?action=export_csv&<?php echo http_build_query($filters); ?>">📄 Export as CSV</a>
                            <a href="?action=export_excel&<?php echo http_build_query($filters); ?>">📊 Export as Excel</a>
                        </div>
                    </div>
                    <button class="btn btn-primary" onclick="addNewUser()">➕ Add New User</button>
                </div>
            </div>

            <?php if (empty($users)): ?>
                <div class="no-data">
                    <h3>No Users Found</h3>
                    <p>No users match the selected filters.</p>
                </div>
            <?php else: ?>
                <table class="users-table">
                    <thead>
                        <tr>
                            <th>User Info</th>
                            <th>Contact</th>
                            <th>User Type</th>
                            <th>School Details</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td>
                                    <div class="user-info">
                                        <div class="user-name"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                        <span class="user-username"><?php echo htmlspecialchars($user['username']); ?></span>
                                    </div>
                                </td>
                                <td>
                                    <div class="user-contact">
                                        <div class="user-email"><?php echo htmlspecialchars($user['email']); ?></div>
                                        <?php if ($user['phone']): ?>
                                            <div class="user-phone"><?php echo htmlspecialchars($user['phone']); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="user-type-badge type-<?php echo $user['user_type']; ?>">
                                        <?php echo ucwords(str_replace('_', ' ', $user['user_type'])); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($user['school_name']): ?>
                                        <div class="school-info">
                                            <div class="school-name"><?php echo htmlspecialchars($user['school_name']); ?></div>
                                            <span class="school-code"><?php echo htmlspecialchars($user['school_code']); ?></span>
                                            <div class="school-details">
                                                <?php echo htmlspecialchars($user['district']); ?> • <?php echo htmlspecialchars($user['pincode']); ?>
                                            </div>
                                            <?php if ($user['designation']): ?>
                                                <div class="school-details"><?php echo htmlspecialchars($user['designation']); ?></div>
                                            <?php elseif ($user['roll_number']): ?>
                                                <div class="school-details">Roll: <?php echo htmlspecialchars($user['roll_number']); ?></div>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span style="color: #666; font-style: italic;">No school assigned</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo $user['status']; ?>">
                                        <?php echo ucfirst($user['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="last-login">
                                        <?php if ($user['last_login']): ?>
                                            <?php echo date('d/m/Y H:i', strtotime($user['last_login'])); ?>
                                        <?php else: ?>
                                            <span class="never-logged">Never</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn btn-info btn-sm" onclick="viewUserDetails(<?php echo $user['user_id']; ?>)">
                                            👁️ View
                                        </button>
                                        <button class="btn btn-warning btn-sm" onclick="editUser(<?php echo $user['user_id']; ?>)">
                                            ✏️ Edit
                                        </button>
                                        <?php if ($user['status'] === 'active'): ?>
                                            <button class="btn btn-danger btn-sm" onclick="toggleUserStatus(<?php echo $user['user_id']; ?>, 'inactive')">
                                                🚫 Deactivate
                                            </button>
                                        <?php else: ?>
                                            <button class="btn btn-success btn-sm" onclick="toggleUserStatus(<?php echo $user['user_id']; ?>, 'active')">
                                                ✅ Activate
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?<?php echo http_build_query(array_merge($filters, ['page' => $page - 1])); ?>" class="btn btn-secondary">Previous</a>
                        <?php endif; ?>
                        
                        <div class="pagination-info">
                            Page <?php echo $page; ?> of <?php echo $total_pages; ?> 
                            (<?php echo $total_users; ?> total users)
                        </div>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="?<?php echo http_build_query(array_merge($filters, ['page' => $page + 1])); ?>" class="btn btn-secondary">Next</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- User Details Modal -->
    <div id="userModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title">User Details</h2>
                <span class="close" onclick="closeModal()">&times;</span>
            </div>
            <div class="modal-body">
                <div class="loading" id="modalLoading">
                    Loading user details...
                </div>
                <div id="modalContent" style="display: none;">
                    <!-- Content will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <script>
        function viewUserDetails(userId) {
            const modal = document.getElementById('userModal');
            const loading = document.getElementById('modalLoading');
            const content = document.getElementById('modalContent');
            
            modal.style.display = 'block';
            loading.style.display = 'block';
            content.style.display = 'none';
            
            fetch(`?action=get_details&user_id=${userId}`)
                .then(response => response.json())
                .then(data => {
                    loading.style.display = 'none';
                    content.style.display = 'block';
                    content.innerHTML = generateUserDetailsHTML(data);
                })
                .catch(error => {
                    loading.style.display = 'none';
                    content.style.display = 'block';
                    content.innerHTML = '<div style="text-align: center; color: red;">Error loading user details</div>';
                });
        }

        function generateUserDetailsHTML(user) {
            let html = `
                <div class="detail-section">
                    <div class="section-title">User Information</div>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-label">Full Name</div>
                            <div class="detail-value">${user.full_name}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Username</div>
                            <div class="detail-value">${user.username}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Email</div>
                            <div class="detail-value">${user.email}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Phone</div>
                            <div class="detail-value">${user.phone || 'Not provided'}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">User Type</div>
                            <div class="detail-value">
                                <span class="user-type-badge type-${user.user_type}">
                                    ${user.user_type.replace('_', ' ').toUpperCase()}
                                </span>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Status</div>
                            <div class="detail-value">
                                <span class="status-badge status-${user.status}">
                                    ${user.status.charAt(0).toUpperCase() + user.status.slice(1)}
                                </span>
                            </div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Created At</div>
                            <div class="detail-value">${new Date(user.created_at).toLocaleString()}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Last Login</div>
                            <div class="detail-value">${user.last_login ? new Date(user.last_login).toLocaleString() : 'Never logged in'}</div>
                        </div>
                    </div>
                </div>
            `;

            if (user.school_associations && user.school_associations.length > 0) {
                html += `
                    <div class="detail-section">
                        <div class="section-title">School Associations</div>
                        <div class="detail-grid">
                `;

                user.school_associations.forEach(school => {
                    html += `
                        <div class="detail-item">
                            <div class="detail-label">School</div>
                            <div class="detail-value">
                                <strong>${school.school_name}</strong><br>
                                <small>Code: ${school.school_code}</small><br>
                                <small>District: ${school.district}</small><br>
                                <small>Board: ${school.board_type}</small>
                                ${school.designation ? `<br><small>Role: ${school.designation}</small>` : ''}
                            </div>
                        </div>
                    `;
                });

                html += `
                        </div>
                    </div>
                `;
            }

            return html;
        }

        function editUser(userId) {
            alert('Edit user functionality will be implemented soon!');
        }

        function toggleUserStatus(userId, newStatus) {
            const action = newStatus === 'active' ? 'activate' : 'deactivate';
            if (!confirm(`Are you sure you want to ${action} this user?`)) {
                return;
            }
            
            alert('User status update functionality will be implemented soon!');
        }

        function addNewUser() {
            alert('Add new user functionality will be implemented soon!');
        }

        function toggleExportDropdown() {
            const dropdown = document.getElementById('exportDropdown');
            dropdown.classList.toggle('show');
        }

        function closeModal() {
            document.getElementById('userModal').style.display = 'none';
        }

        function testQuery() {
            fetch('?action=test_query')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        console.log('Test Results:', data);
                        let message = `Database Test Results:\n`;
                        message += `Total Users (Direct Query): ${data.total_users_direct}\n`;
                        message += `Sample Users (Direct): ${data.sample_users_direct.length}\n`;
                        message += `getAllUsers Function: ${data.getAllUsers_result.total_count} total, ${data.getAllUsers_result.users.length} returned\n\n`;
                        
                        if (data.sample_users_direct.length > 0) {
                            message += `First user: ${data.sample_users_direct[0].full_name} (${data.sample_users_direct[0].user_type})\n`;
                        }
                        
                        if (data.getAllUsers_result.users.length > 0) {
                            message += `First user from function: ${data.getAllUsers_result.users[0].full_name} (${data.getAllUsers_result.users[0].user_type})`;
                        }
                        
                        alert(message);
                    } else {
                        alert('Database Error: ' + data.error);
                    }
                })
                .catch(error => {
                    alert('Test failed: ' + error);
                });
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('userModal');
            const dropdown = document.getElementById('exportDropdown');
            
            if (event.target === modal) {
                modal.style.display = 'none';
            }
            
            if (!event.target.closest('.export-options')) {
                dropdown.classList.remove('show');
            }
        }
    </script>
</body>
</html>