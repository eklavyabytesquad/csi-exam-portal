<?php
require_once 'auth.php';

// Redirect if not logged in or not admin
if (!isLoggedIn() || getUserRole() !== 'admin') {
    header("Location: index.php");
    exit();
}

// Get registration statistics
function getRegistrationStats() {
    global $pdo;
    try {
        $stats = [];
        
        // Total registrations
        $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM school_registrations");
        $stmt->execute();
        $stats['total_registrations'] = $stmt->fetchColumn();
        
        // Pending registrations
        $stmt = $pdo->prepare("SELECT COUNT(*) as pending FROM school_registrations WHERE status = 'registered'");
        $stmt->execute();
        $stats['pending_registrations'] = $stmt->fetchColumn();
        
        // Approved registrations
        $stmt = $pdo->prepare("SELECT COUNT(*) as approved FROM school_registrations WHERE status = 'approved'");
        $stmt->execute();
        $stats['approved_registrations'] = $stmt->fetchColumn();
        
        // Total amount
        $stmt = $pdo->prepare("SELECT SUM(total_amount) as total_amount FROM school_registrations");
        $stmt->execute();
        $stats['total_amount'] = $stmt->fetchColumn() ?: 0;
        
        // Completed payments
        $stmt = $pdo->prepare("SELECT COUNT(*) as completed FROM school_registrations WHERE payment_status = 'completed'");
        $stmt->execute();
        $stats['completed_payments'] = $stmt->fetchColumn();
        
        return $stats;
    } catch(PDOException $e) {
        return [
            'total_registrations' => 0,
            'pending_registrations' => 0,
            'approved_registrations' => 0,
            'total_amount' => 0,
            'completed_payments' => 0
        ];
    }
}

// Get all registrations with school details and payment info
function getAllRegistrations($filters = []) {
    global $pdo;
    try {
        $where_conditions = [];
        $params = [];
        
        // Build WHERE clause based on filters
        if (!empty($filters['status'])) {
            $where_conditions[] = "sr.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['payment_status'])) {
            $where_conditions[] = "sr.payment_status = ?";
            $params[] = $filters['payment_status'];
        }
        
        if (!empty($filters['exam_year'])) {
            $where_conditions[] = "sr.exam_year = ?";
            $params[] = $filters['exam_year'];
        }
        
        if (!empty($filters['board_type'])) {
            $where_conditions[] = "s.board_type = ?";
            $params[] = $filters['board_type'];
        }
        
        if (!empty($filters['district'])) {
            $where_conditions[] = "s.district LIKE ?";
            $params[] = '%' . $filters['district'] . '%';
        }
        
        $where_clause = '';
        if (!empty($where_conditions)) {
            $where_clause = 'WHERE ' . implode(' AND ', $where_conditions);
        }
        
        $sql = "
            SELECT 
                sr.*,
                s.school_name, s.school_code, s.district, s.board_type, s.contact_person, 
                s.phone, s.email, s.address, s.pincode,
                u.full_name as registered_by_name,
                COUNT(p.payment_id) as payment_count,
                MAX(p.payment_date) as last_payment_date
            FROM school_registrations sr
            JOIN schools s ON sr.school_id = s.school_id
            JOIN users u ON sr.registered_by = u.user_id
            LEFT JOIN payments p ON sr.registration_id = p.registration_id
            $where_clause
            GROUP BY sr.registration_id
            ORDER BY sr.registration_date DESC
        ";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        return [];
    }
}

// Get registration details with payments
function getRegistrationDetails($registration_id) {
    global $pdo;
    try {
        // Get registration with school details and documents
        $stmt = $pdo->prepare("
            SELECT 
                sr.*,
                s.school_name, s.school_code, s.district, s.board_type, s.contact_person, 
                s.phone, s.email, s.address, s.pincode, s.status as school_status,
                u.full_name as registered_by_name, u.email as registered_by_email,
                approver.full_name as approved_by_name
            FROM school_registrations sr
            JOIN schools s ON sr.school_id = s.school_id
            JOIN users u ON sr.registered_by = u.user_id
            LEFT JOIN users approver ON sr.approved_by = approver.user_id
            WHERE sr.registration_id = ?
        ");
        $stmt->execute([$registration_id]);
        $registration = $stmt->fetch();
        
        if (!$registration) return null;
        
        // Get payment history
        $stmt = $pdo->prepare("
            SELECT 
                p.*,
                verifier.full_name as verified_by_name
            FROM payments p
            LEFT JOIN users verifier ON p.verified_by = verifier.user_id
            WHERE p.registration_id = ?
            ORDER BY p.payment_date DESC
        ");
        $stmt->execute([$registration_id]);
        $registration['payments'] = $stmt->fetchAll();
        
        return $registration;
    } catch(PDOException $e) {
        return null;
    }
}

// Handle AJAX requests
if (isset($_GET['action'])) {
    switch ($_GET['action']) {
        case 'get_details':
            if (isset($_GET['registration_id'])) {
                $registration_id = (int)$_GET['registration_id'];
                $details = getRegistrationDetails($registration_id);
                
                if ($details) {
                    header('Content-Type: application/json');
                    echo json_encode($details);
                    exit();
                }
            }
            break;
            
        case 'update_status':
            if (isset($_POST['registration_id']) && isset($_POST['status'])) {
                $registration_id = (int)$_POST['registration_id'];
                $status = $_POST['status'];
                $notes = $_POST['notes'] ?? '';
                
                try {
                    if ($status === 'approved') {
                        $stmt = $pdo->prepare("
                            UPDATE school_registrations 
                            SET status = ?, approved_by = ?, approved_at = CURRENT_TIMESTAMP 
                            WHERE registration_id = ?
                        ");
                        $stmt->execute([$status, $_SESSION['user_id'], $registration_id]);
                    } else {
                        $stmt = $pdo->prepare("
                            UPDATE school_registrations 
                            SET status = ?, approved_by = NULL, approved_at = NULL 
                            WHERE registration_id = ?
                        ");
                        $stmt->execute([$status, $registration_id]);
                    }
                    
                    echo json_encode(['success' => true]);
                    exit();
                } catch(PDOException $e) {
                    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
                    exit();
                }
            }
            break;
    }
}

// Get filters from request
$filters = [
    'status' => $_GET['status'] ?? '',
    'payment_status' => $_GET['payment_status'] ?? '',
    'exam_year' => $_GET['exam_year'] ?? '',
    'board_type' => $_GET['board_type'] ?? '',
    'district' => $_GET['district'] ?? ''
];

// Get data
$stats = getRegistrationStats();
$registrations = getAllRegistrations($filters);

// Get distinct values for filters
$years = [];
$districts = [];
foreach ($registrations as $reg) {
    if (!in_array($reg['exam_year'], $years)) {
        $years[] = $reg['exam_year'];
    }
    if (!in_array($reg['district'], $districts)) {
        $districts[] = $reg['district'];
    }
}
sort($years);
sort($districts);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration Management - CSI Chennai</title>
    <link rel="stylesheet" href="css/dashboard.css">
    <link rel="stylesheet" href="css/registration-management.css">
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="main-content">
        <div class="page-header">
            <h1>📝 School Registration Management</h1>
            <p>Manage exam registrations, payments, and approvals</p>
        </div>

        <!-- Statistics Overview -->
        <div class="stats-overview">
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total_registrations']; ?></div>
                <div class="stat-label">Total Registrations</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['pending_registrations']; ?></div>
                <div class="stat-label">Pending Approval</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['approved_registrations']; ?></div>
                <div class="stat-label">Approved</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">₹<?php echo number_format($stats['total_amount'], 2); ?></div>
                <div class="stat-label">Total Amount</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['completed_payments']; ?></div>
                <div class="stat-label">Paid Registrations</div>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="filters-section">
            <form method="GET" id="filtersForm">
                <div class="filters-grid">
                    <div class="filter-group">
                        <label for="status">Registration Status</label>
                        <select name="status" id="status">
                            <option value="">All Statuses</option>
                            <option value="registered" <?php echo ($filters['status'] === 'registered') ? 'selected' : ''; ?>>Registered</option>
                            <option value="approved" <?php echo ($filters['status'] === 'approved') ? 'selected' : ''; ?>>Approved</option>
                            <option value="rejected" <?php echo ($filters['status'] === 'rejected') ? 'selected' : ''; ?>>Rejected</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="payment_status">Payment Status</label>
                        <select name="payment_status" id="payment_status">
                            <option value="">All Payment Status</option>
                            <option value="pending" <?php echo ($filters['payment_status'] === 'pending') ? 'selected' : ''; ?>>Pending</option>
                            <option value="completed" <?php echo ($filters['payment_status'] === 'completed') ? 'selected' : ''; ?>>Completed</option>
                            <option value="failed" <?php echo ($filters['payment_status'] === 'failed') ? 'selected' : ''; ?>>Failed</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="exam_year">Exam Year</label>
                        <select name="exam_year" id="exam_year">
                            <option value="">All Years</option>
                            <?php foreach ($years as $year): ?>
                                <option value="<?php echo $year; ?>" <?php echo ($filters['exam_year'] == $year) ? 'selected' : ''; ?>><?php echo $year; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="board_type">Board Type</label>
                        <select name="board_type" id="board_type">
                            <option value="">All Boards</option>
                            <option value="CBSE" <?php echo ($filters['board_type'] === 'CBSE') ? 'selected' : ''; ?>>CBSE</option>
                            <option value="TNSC" <?php echo ($filters['board_type'] === 'TNSC') ? 'selected' : ''; ?>>State</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="district">District</label>
                        <input type="text" name="district" id="district" placeholder="Search district..." value="<?php echo htmlspecialchars($filters['district']); ?>">
                    </div>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">🔍 Apply Filters</button>
                    <a href="registration-management.php" class="btn btn-secondary">🔄 Clear Filters</a>
                </div>
            </form>
        </div>

        <!-- Registrations Table -->
        <div class="registrations-table-container">
            <div class="table-header">
                <h3 class="table-title">School Registrations (<?php echo count($registrations); ?>)</h3>
                <div class="table-actions">
                    <button class="btn btn-primary" onclick="exportData()">📊 Export Data</button>
                </div>
            </div>

            <?php if (empty($registrations)): ?>
                <div class="no-data">
                    <h3>No Registrations Found</h3>
                    <p>No registrations match the selected filters.</p>
                </div>
            <?php else: ?>
                <table class="registrations-table">
                    <thead>
                        <tr>
                            <th>School Details</th>
                            <th>Registration Info</th>
                            <th>Subjects & Students</th>
                            <th>Amount</th>
                            <th>Payment Status</th>
                            <th>Registration Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($registrations as $reg): ?>
                            <tr>
                                <td>
                                    <div class="school-info">
                                        <div class="school-name"><?php echo htmlspecialchars($reg['school_name']); ?></div>
                                        <span class="school-code"><?php echo htmlspecialchars($reg['school_code']); ?></span>
                                        <div style="font-size: 12px; color: #666; margin-top: 3px;">
                                            <?php echo htmlspecialchars($reg['district']); ?> • <?php echo htmlspecialchars($reg['board_type']); ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="registration-details">
                                        <div><strong>Year:</strong> <?php echo $reg['exam_year']; ?></div>
                                        <div><strong>Registered:</strong> <?php echo date('d/m/Y', strtotime($reg['registration_date'])); ?></div>
                                        <div><strong>By:</strong> <?php echo htmlspecialchars($reg['registered_by_name']); ?></div>
                                    </div>
                                </td>
                                <td>
                                    <div class="subject-breakdown">
                                        <?php if ($reg['cs_total'] > 0): ?>
                                            <span class="subject-count">CS: <?php echo $reg['cs_total']; ?></span>
                                        <?php endif; ?>
                                        <?php if ($reg['ca_total'] > 0): ?>
                                            <span class="subject-count">CA: <?php echo $reg['ca_total']; ?></span>
                                        <?php endif; ?>
                                        <?php if ($reg['cbse_cs_total'] > 0): ?>
                                            <span class="subject-count">CBSE CS: <?php echo $reg['cbse_cs_total']; ?></span>
                                        <?php endif; ?>
                                        <?php if ($reg['ip_total'] > 0): ?>
                                            <span class="subject-count">IP: <?php echo $reg['ip_total']; ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="total-info">Total: <?php echo $reg['total_students']; ?> students</div>
                                </td>
                                <td>
                                    <div class="amount-info">₹<?php echo number_format($reg['total_amount'], 2); ?></div>
                                    <div style="font-size: 12px; color: #666;">
                                        @ ₹<?php echo number_format($reg['fee_per_student'], 2); ?>/student
                                    </div>
                                </td>
                                <td>
                                    <span class="payment-status payment-<?php echo $reg['payment_status']; ?>">
                                        <?php echo ucfirst($reg['payment_status']); ?>
                                    </span>
                                    <?php if ($reg['payment_count'] > 0): ?>
                                        <div style="font-size: 11px; color: #666; margin-top: 3px;">
                                            <?php echo $reg['payment_count']; ?> payment(s)
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo $reg['status']; ?>">
                                        <?php echo ucfirst($reg['status']); ?>
                                    </span>
                                    <?php if ($reg['approved_at']): ?>
                                        <div style="font-size: 11px; color: #666; margin-top: 3px;">
                                            <?php echo date('d/m/Y', strtotime($reg['approved_at'])); ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <button class="btn btn-info btn-sm" onclick="viewDetails(<?php echo $reg['registration_id']; ?>)">
                                            👁️ View
                                        </button>
                                        <?php if ($reg['status'] === 'registered'): ?>
                                            <button class="btn btn-success btn-sm" onclick="updateStatus(<?php echo $reg['registration_id']; ?>, 'approved')">
                                                ✅ Approve
                                            </button>
                                            <button class="btn btn-danger btn-sm" onclick="updateStatus(<?php echo $reg['registration_id']; ?>, 'rejected')">
                                                ❌ Reject
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Registration Details Modal -->
    <div id="detailsModal" class="modal">
        <div class="modal-content" style="max-width: 1400px; width: 98%; max-height: 95vh;">
            <div class="modal-header">
                <h2 class="modal-title">Registration Details</h2>
                <span class="close" onclick="closeModal()">&times;</span>
            </div>
            <div class="modal-body" style="max-height: calc(95vh - 80px); overflow-y: auto;">
                <div class="loading" id="modalLoading">
                    Loading registration details...
                </div>
                <div id="modalContent" style="display: none;">
                    <!-- Content will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <script>
        function viewDetails(registrationId) {
            const modal = document.getElementById('detailsModal');
            const loading = document.getElementById('modalLoading');
            const content = document.getElementById('modalContent');
            
            modal.style.display = 'block';
            loading.style.display = 'block';
            content.style.display = 'none';
            
            fetch(`?action=get_details&registration_id=${registrationId}`)
                .then(response => response.json())
                .then(data => {
                    loading.style.display = 'none';
                    content.style.display = 'block';
                    content.innerHTML = generateDetailsHTML(data);
                })
                .catch(error => {
                    loading.style.display = 'none';
                    content.style.display = 'block';
                    content.innerHTML = '<div style="text-align: center; color: red;">Error loading details</div>';
                });
        }

        function generateDetailsHTML(data) {
            let html = `
                <div class="detail-section">
                    <div class="section-title">School Information</div>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-label">School Name</div>
                            <div class="detail-value">${data.school_name}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">School Code</div>
                            <div class="detail-value">${data.school_code}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Board Type</div>
                            <div class="detail-value">${data.board_type}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">District</div>
                            <div class="detail-value">${data.district}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Contact Person</div>
                            <div class="detail-value">${data.contact_person}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Phone</div>
                            <div class="detail-value">${data.phone}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Email</div>
                            <div class="detail-value">${data.email}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Address</div>
                            <div class="detail-value">${data.address}</div>
                        </div>
                    </div>
                </div>

                <div class="detail-section">
                    <div class="section-title">Registration Details</div>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <div class="detail-label">Registration ID</div>
                            <div class="detail-value">#${data.registration_id}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Exam Year</div>
                            <div class="detail-value">${data.exam_year}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Registration Date</div>
                            <div class="detail-value">${new Date(data.registration_date).toLocaleDateString()}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Registered By</div>
                            <div class="detail-value">${data.registered_by_name}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">CS Students</div>
                            <div class="detail-value">${data.cs_total}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">CA Students</div>
                            <div class="detail-value">${data.ca_total}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">CBSE CS Students</div>
                            <div class="detail-value">${data.cbse_cs_total}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">IP Students</div>
                            <div class="detail-value">${data.ip_total}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Total Students</div>
                            <div class="detail-value"><strong>${data.total_students}</strong></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Fee per Student</div>
                            <div class="detail-value">₹${parseFloat(data.fee_per_student).toFixed(2)}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Total Amount</div>
                            <div class="detail-value"><strong>₹${parseFloat(data.total_amount).toFixed(2)}</strong></div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Status</div>
                            <div class="detail-value">
                                <span class="status-badge status-${data.status}">${data.status.charAt(0).toUpperCase() + data.status.slice(1)}</span>
                            </div>
                        </div>
            `;

            if (data.approved_by_name && data.approved_at) {
                html += `
                        <div class="detail-item">
                            <div class="detail-label">Approved By</div>
                            <div class="detail-value">${data.approved_by_name}</div>
                        </div>
                        <div class="detail-item">
                            <div class="detail-label">Approved At</div>
                            <div class="detail-value">${new Date(data.approved_at).toLocaleString()}</div>
                        </div>
                `;
            }

            html += `
                    </div>
                </div>
            `;

            // Documents Section
            let hasDocuments = false;
            let documentsHTML = '';
            
            // Check for common document field names
            const docFields = [
                {key: 'payment_proof', label: 'Payment Proof'},
                {key: 'registration_document', label: 'Registration Document'},
                {key: 'school_certificate', label: 'School Certificate'},
                {key: 'affiliation_certificate', label: 'Affiliation Certificate'},
                {key: 'id_proof', label: 'ID Proof'},
                {key: 'document', label: 'Document'},
                {key: 'attachment', label: 'Attachment'},
                {key: 'file_path', label: 'Uploaded File'}
            ];
            
            docFields.forEach(field => {
                if (data[field.key] && data[field.key] !== null && data[field.key] !== '') {
                    hasDocuments = true;
                    const filePath = data[field.key];
                    const fileName = filePath.split('/').pop().split('\\').pop();
                    const fileExt = fileName.split('.').pop().toLowerCase();
                    
                    // Check if it's an image
                    if (['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'].includes(fileExt)) {
                        documentsHTML += `
                            <div style="margin-bottom: 20px;">
                                <div style="font-weight: 600; color: #333; margin-bottom: 8px;">${field.label}:</div>
                                <div style="border: 2px solid #e0e0e0; border-radius: 8px; padding: 10px; background: #f9f9f9;">
                                    <img src="${filePath}" alt="${field.label}" style="max-width: 100%; height: auto; border-radius: 4px; display: block; margin-bottom: 10px;" 
                                         onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                                    <div style="display: none; color: #f44336; padding: 10px; background: #ffebee; border-radius: 4px;">
                                        ⚠️ Image failed to load
                                    </div>
                                    <a href="${filePath}" target="_blank" download style="display: inline-block; background: #667eea; color: white; padding: 8px 16px; border-radius: 5px; text-decoration: none; font-size: 13px; margin-top: 5px;">
                                        📥 Download Image
                                    </a>
                                </div>
                            </div>
                        `;
                    }
                    // Check if it's a PDF
                    else if (fileExt === 'pdf') {
                        documentsHTML += `
                            <div style="margin-bottom: 20px;">
                                <div style="font-weight: 600; color: #333; margin-bottom: 8px;">${field.label}:</div>
                                <div style="border: 2px solid #e0e0e0; border-radius: 8px; padding: 15px; background: #f9f9f9;">
                                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                                        <span style="font-size: 32px;">📄</span>
                                        <div>
                                            <div style="font-weight: 500; color: #333;">${fileName}</div>
                                            <div style="font-size: 12px; color: #666;">PDF Document</div>
                                        </div>
                                    </div>
                                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                        <a href="${filePath}" target="_blank" style="display: inline-block; background: #667eea; color: white; padding: 8px 16px; border-radius: 5px; text-decoration: none; font-size: 13px;">
                                            👁️ View PDF
                                        </a>
                                        <a href="${filePath}" download style="display: inline-block; background: #4caf50; color: white; padding: 8px 16px; border-radius: 5px; text-decoration: none; font-size: 13px;">
                                            📥 Download PDF
                                        </a>
                                    </div>
                                    <iframe src="${filePath}" style="width: 100%; height: 500px; border: 1px solid #ddd; border-radius: 4px; margin-top: 15px;"
                                            onerror="this.style.display='none';"></iframe>
                                </div>
                            </div>
                        `;
                    }
                    // Other document types
                    else {
                        documentsHTML += `
                            <div style="margin-bottom: 20px;">
                                <div style="font-weight: 600; color: #333; margin-bottom: 8px;">${field.label}:</div>
                                <div style="border: 2px solid #e0e0e0; border-radius: 8px; padding: 15px; background: #f9f9f9;">
                                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 10px;">
                                        <span style="font-size: 32px;">📎</span>
                                        <div>
                                            <div style="font-weight: 500; color: #333;">${fileName}</div>
                                            <div style="font-size: 12px; color: #666; text-transform: uppercase;">${fileExt} File</div>
                                        </div>
                                    </div>
                                    <a href="${filePath}" target="_blank" download style="display: inline-block; background: #667eea; color: white; padding: 8px 16px; border-radius: 5px; text-decoration: none; font-size: 13px;">
                                        📥 Download File
                                    </a>
                                </div>
                            </div>
                        `;
                    }
                }
            });
            
            if (hasDocuments) {
                html += `
                    <div class="detail-section">
                        <div class="section-title">📎 Uploaded Documents</div>
                        ${documentsHTML}
                    </div>
                `;
            }

            // Payment History
            if (data.payments && data.payments.length > 0) {
                html += `
                    <div class="detail-section">
                        <div class="section-title">Payment History (${data.payments.length})</div>
                        <table class="payment-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Method</th>
                                    <th>Gateway</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Verification</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody>
                `;

                data.payments.forEach((payment, index) => {
                    const hasProof = payment.verification_proof && payment.verification_proof !== null && payment.verification_proof !== '';
                    
                    html += `
                        <tr>
                            <td>${payment.payment_reference}</td>
                            <td>${payment.payment_method.charAt(0).toUpperCase() + payment.payment_method.slice(1)}</td>
                            <td>${payment.gateway_type}</td>
                            <td>₹${parseFloat(payment.amount).toFixed(2)}</td>
                            <td>
                                <span class="payment-status payment-${payment.payment_status}">
                                    ${payment.payment_status.charAt(0).toUpperCase() + payment.payment_status.slice(1)}
                                </span>
                            </td>
                            <td>
                                <span class="verification-status verification-${payment.verification_status}">
                                    ${payment.verification_status.charAt(0).toUpperCase() + payment.verification_status.slice(1)}
                                </span>
                                ${hasProof ? `<br><button onclick="viewPaymentProof(${index})" style="margin-top: 5px; background: #667eea; color: white; border: none; padding: 4px 10px; border-radius: 4px; cursor: pointer; font-size: 11px;">📄 View Proof</button>` : ''}
                            </td>
                            <td>${new Date(payment.payment_date).toLocaleDateString()}</td>
                        </tr>
                    `;
                });

                html += `
                            </tbody>
                        </table>
                        
                        <!-- Payment Proof Viewer -->
                        <div id="paymentProofContainer" style="display: none; margin-top: 20px; padding: 20px; background: #f9f9f9; border-radius: 8px; border: 2px solid #667eea;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                                <h4 style="margin: 0; color: #333;">📄 Payment Verification Proof</h4>
                                <button onclick="closePaymentProof()" style="background: #f44336; color: white; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; font-size: 13px;">✕ Close</button>
                            </div>
                            <div id="paymentProofContent" style="text-align: center;"></div>
                        </div>
                    </div>
                `;
                
                // Store payments data globally for proof viewing
                window.currentPayments = data.payments;
            } else {
                html += `
                    <div class="detail-section">
                        <div class="section-title">Payment History</div>
                        <div style="text-align: center; padding: 20px; color: #666;">
                            No payments found for this registration.
                        </div>
                    </div>
                `;
            }

            return html;
        }

        function updateStatus(registrationId, status) {
            const message = status === 'approved' ? 'approve' : 'reject';
            if (!confirm(`Are you sure you want to ${message} this registration?`)) {
                return;
            }

            const formData = new FormData();
            formData.append('registration_id', registrationId);
            formData.append('status', status);

            fetch('?action=update_status', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Error updating status: ' + (data.error || 'Unknown error'));
                }
            })
            .catch(error => {
                alert('Error updating status');
            });
        }

        function closeModal() {
            document.getElementById('detailsModal').style.display = 'none';
        }
        
        function viewPaymentProof(paymentIndex) {
            const payment = window.currentPayments[paymentIndex];
            const container = document.getElementById('paymentProofContainer');
            const content = document.getElementById('paymentProofContent');
            
            if (!payment.verification_proof) {
                alert('No verification proof available');
                return;
            }
            
            // Get file type and name
            const fileType = payment.proof_filetype || 'image/jpeg';
            const fileName = payment.proof_filename || 'verification_proof';
            
            let proofHTML = '';
            
            // Check if it's base64 encoded (starts with data: or is raw base64)
            let base64Data = payment.verification_proof;
            
            // If it's raw base64 (no data: prefix), add the prefix
            if (!base64Data.startsWith('data:')) {
                base64Data = `data:${fileType};base64,${base64Data}`;
            }
            
            // Check file type
            if (fileType.includes('image') || fileType.includes('png') || fileType.includes('jpg') || fileType.includes('jpeg') || fileType.includes('gif')) {
                proofHTML = `
                    <div style="margin-bottom: 15px;">
                        <p style="color: #666; margin-bottom: 10px;">Filename: <strong>${fileName}</strong></p>
                        <img src="${base64Data}" alt="Verification Proof" 
                             style="max-width: 100%; max-height: 700px; border: 2px solid #ddd; border-radius: 8px; box-shadow: 0 4px 8px rgba(0,0,0,0.1);" 
                             onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                        <div style="display: none; color: #f44336; padding: 20px; background: #ffebee; border-radius: 4px;">
                            ⚠️ Failed to display image. The file may be corrupted or in an unsupported format.
                        </div>
                    </div>
                    <a href="${base64Data}" download="${fileName}" 
                       style="display: inline-block; background: #4caf50; color: white; padding: 10px 20px; border-radius: 5px; text-decoration: none; font-size: 14px; margin-top: 10px;">
                        💾 Download Proof
                    </a>
                `;
            } else if (fileType.includes('pdf')) {
                proofHTML = `
                    <div style="margin-bottom: 15px;">
                        <p style="color: #666; margin-bottom: 10px;">Filename: <strong>${fileName}</strong></p>
                        <iframe src="${base64Data}" 
                                style="width: 100%; height: 700px; border: 2px solid #ddd; border-radius: 8px;"
                                onerror="this.style.display='none'; this.nextElementSibling.style.display='block';"></iframe>
                        <div style="display: none; color: #f44336; padding: 20px; background: #ffebee; border-radius: 4px;">
                            ⚠️ Failed to display PDF. Please download to view.
                        </div>
                    </div>
                    <div style="display: flex; gap: 10px; margin-top: 10px;">
                        <a href="${base64Data}" target="_blank" 
                           style="display: inline-block; background: #667eea; color: white; padding: 10px 20px; border-radius: 5px; text-decoration: none; font-size: 14px;">
                            👁️ Open PDF in New Tab
                        </a>
                        <a href="${base64Data}" download="${fileName}" 
                           style="display: inline-block; background: #4caf50; color: white; padding: 10px 20px; border-radius: 5px; text-decoration: none; font-size: 14px;">
                            💾 Download PDF
                        </a>
                    </div>
                `;
            } else {
                proofHTML = `
                    <div style="padding: 30px; background: #fff3cd; border-radius: 8px; border: 2px dashed #ffc107;">
                        <p style="color: #856404; margin-bottom: 15px; font-size: 16px;">📎 <strong>${fileName}</strong></p>
                        <p style="color: #666; margin-bottom: 15px;">File type: ${fileType}</p>
                        <a href="${base64Data}" download="${fileName}" 
                           style="display: inline-block; background: #667eea; color: white; padding: 10px 20px; border-radius: 5px; text-decoration: none; font-size: 14px;">
                            💾 Download File
                        </a>
                    </div>
                `;
            }
            
            content.innerHTML = proofHTML;
            container.style.display = 'block';
            
            // Scroll to proof viewer
            container.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        
        function closePaymentProof() {
            const container = document.getElementById('paymentProofContainer');
            container.style.display = 'none';
        }

        function exportData() {
            alert('Export functionality will be implemented soon!');
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('detailsModal');
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        }
    </script>
</body>
</html>