<?php
// Get user's school information if applicable
function getUserSchoolInfo($user_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT s.school_name, s.school_code, st.designation 
            FROM schools s 
            JOIN school_teachers st ON s.school_id = st.school_id 
            WHERE st.user_id = ? AND st.is_active = 1
            LIMIT 1
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetch();
    } catch(PDOException $e) {
        return null;
    }
}

$school_info = null;
if (isset($_SESSION['user_id']) && ($_SESSION['user_type'] === 'school_admin' || $_SESSION['user_type'] === 'teacher')) {
    $school_info = getUserSchoolInfo($_SESSION['user_id']);
}
?>
<style>
.navbar {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 12px 0;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    position: sticky;
    top: 0;
    z-index: 1000;
    width: 100%;
}

.navbar-content {
    max-width: 100%;
    margin: 0;
    padding: 0 15px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.navbar-left {
    display: flex;
    align-items: center;
    gap: 25px;
}

.logo {
    display: flex;
    align-items: center;
    gap: 10px;
    text-decoration: none;
    color: white;
}

.logo img {
    width: 40px;
    height: 40px;
    border: 1px solid rgba(255,255,255,0.3);
}

.logo-text h1 {
    font-size: 16px;
    margin: 0;
    line-height: 1.2;
}

.logo-text p {
    font-size: 10px;
    margin: 0;
    opacity: 0.9;
    line-height: 1.1;
}

.nav-menu {
    display: flex;
    gap: 20px;
    align-items: center;
}

.nav-item {
    color: white;
    text-decoration: none;
    padding: 6px 12px;
    border-radius: 5px;
    font-weight: 500;
    font-size: 13px;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    gap: 6px;
}

.nav-item:hover {
    background: rgba(255,255,255,0.2);
    color: white;
    text-decoration: none;
}

.nav-item.active {
    background: rgba(255,255,255,0.3);
}

.navbar-right {
    display: flex;
    align-items: center;
    gap: 15px;
}

.school-info {
    text-align: right;
    padding: 6px 10px;
    background: rgba(255,255,255,0.1);
    border-radius: 6px;
    border: 1px solid rgba(255,255,255,0.2);
}

.school-name {
    font-weight: 600;
    font-size: 12px;
    margin-bottom: 1px;
}

.school-code {
    font-size: 10px;
    opacity: 0.8;
}

.user-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.user-details {
    text-align: right;
}

.user-name {
    font-weight: 600;
    font-size: 13px;
}

.user-role {
    font-size: 11px;
    opacity: 0.9;
    text-transform: capitalize;
}

.logout-btn {
    background: rgba(255,255,255,0.2);
    color: white;
    border: 1px solid rgba(255,255,255,0.3);
    padding: 6px 12px;
    border-radius: 5px;
    text-decoration: none;
    font-size: 12px;
    transition: all 0.3s;
}

.logout-btn:hover {
    background: rgba(255,255,255,0.3);
    color: white;
    text-decoration: none;
}

@media (max-width: 768px) {
    .navbar-content {
        flex-direction: column;
        gap: 10px;
        padding: 0 10px;
    }
    
    .navbar-left {
        flex-direction: column;
        gap: 10px;
    }
    
    .nav-menu {
        gap: 10px;
        flex-wrap: wrap;
        justify-content: center;
    }
    
    .navbar-right {
        flex-direction: column;
        gap: 8px;
    }
    
    .logo-text h1 {
        font-size: 14px;
    }
    
    .logo-text p {
        font-size: 9px;
    }
}
</style>

<div class="navbar">
    <div class="navbar-content">
        <div class="navbar-left">
            <a href="dashboard.php" class="logo">
                <img src="csi.jpg" alt="CSI Logo">
                <div class="logo-text">
                    <h1>COMPUTER SOCIETY OF INDIA</h1>
                    <p>CHENNAI CHAPTER - MODEL EXAM MANAGEMENT SYSTEM</p>
                </div>
            </a>
            
            <div class="nav-menu">
                <a href="dashboard.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'dashboard.php') ? 'active' : ''; ?>">
                    🏠 Dashboard
                </a>
                
                <?php if ($_SESSION['user_type'] === 'admin'): ?>
                    <a href="user-management.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'user-management.php') ? 'active' : ''; ?>">
                        👥 User Management
                    </a>
                    <a href="school-management.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'school-management.php') ? 'active' : ''; ?>">
                        🏫 School Management
                    </a>
                    <a href="registration-management.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'registration-management.php') ? 'active' : ''; ?>">
                        📝 Registration Management
                    </a>
                    <a href="evaluation-manager.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'evaluation-manager.php') ? 'active' : ''; ?>">
                        📊 Evaluation Manager
                    </a>
                    <a href="exam-analytics.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'exam-analytics.php') ? 'active' : ''; ?>">
                        📈 Analytics
                    </a>
                    
                <?php elseif ($_SESSION['user_type'] === 'school_admin'): ?>
                    <a href="teacher-menu.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'teacher-menu.php') ? 'active' : ''; ?>">
                        👨‍🏫 Teachers
                    </a>
                    <a href="students.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'students.php') ? 'active' : ''; ?>">
                        👨‍🎓 Students
                    </a>
                    <a href="exam-registration.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'exam-registration.php') ? 'active' : ''; ?>">
                        📝 Exam Registration
                    </a>
                    <a href="exam-evaluation.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'exam-evaluation.php') ? 'active' : ''; ?>">
                        📝 Exam Evaluation
                    </a>
                    
                <?php elseif ($_SESSION['user_type'] === 'teacher'): ?>
                    <a href="exam-evaluation.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'exam-evaluation.php') ? 'active' : ''; ?>">
                        📝 Exam Evaluation
                    </a>
                    <a href="evaluation.php" class="nav-item <?php echo (basename($_SERVER['PHP_SELF']) == 'evaluation.php') ? 'active' : ''; ?>">
                        📋 My Evaluations
                    </a>
                    
                <?php elseif ($_SESSION['user_type'] === 'student'): ?>
                    <a href="#" class="nav-item">📚 My Exams</a>
                    <a href="#" class="nav-item">🎓 Results</a>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="navbar-right">
            <?php if ($school_info): ?>
            <div class="school-info">
                <div class="school-name"><?php echo htmlspecialchars($school_info['school_name']); ?></div>
                <div class="school-code">Code: <?php echo htmlspecialchars($school_info['school_code']); ?></div>
            </div>
            <?php endif; ?>
            
            <div class="user-info">
                <div class="user-details">
                    <div class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></div>
                    <div class="user-role"><?php echo ucwords(str_replace('_', ' ', $_SESSION['user_type'])); ?></div>
                </div>
                <a href="?action=logout" class="logout-btn">Logout</a>
            </div>
        </div>
    </div>
</div>
