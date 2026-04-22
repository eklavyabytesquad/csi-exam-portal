<?php
// Helper functions for evaluator management

// Get all active schools
function getAllSchools() {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT s.school_id, s.school_name, s.school_code, s.district
            FROM schools s
            INNER JOIN school_registrations sr ON s.school_id = sr.school_id
            WHERE s.status = 'active' 
            AND (sr.status IN ('registered', 'approved') OR sr.payment_status IN ('pending', 'completed'))
            ORDER BY s.school_name
        ");
        $stmt->execute();
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        error_log("Error in getAllSchools: " . $e->getMessage());
        return [];
    }
}

// Get subjects registered by a school for a specific year
function getSchoolSubjects($school_id, $exam_year) {
    global $pdo;
    try {
        // Get all subjects where the count is greater than 0, regardless of payment or approval status
        $stmt = $pdo->prepare("
            SELECT 
                'CS' as subject_type, cs_total as count
            FROM school_registrations
            WHERE school_id = ? AND exam_year = ? AND cs_total > 0
            UNION ALL
            SELECT 
                'CA' as subject_type, ca_total as count
            FROM school_registrations
            WHERE school_id = ? AND exam_year = ? AND ca_total > 0
            UNION ALL
            SELECT 
                'CBSE_CS' as subject_type, cbse_cs_total as count
            FROM school_registrations
            WHERE school_id = ? AND exam_year = ? AND cbse_cs_total > 0
            UNION ALL
            SELECT 
                'IP' as subject_type, ip_total as count
            FROM school_registrations
            WHERE school_id = ? AND exam_year = ? AND ip_total > 0
        ");
        $stmt->execute([
            $school_id, $exam_year,
            $school_id, $exam_year,
            $school_id, $exam_year,
            $school_id, $exam_year
        ]);
        
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        error_log("Error in getSchoolSubjects: " . $e->getMessage());
        return [];
    }
}

// Get students for a school by subject and year
function getSchoolStudents($school_id, $subject, $exam_year) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT 
                s.student_id,
                s.roll_number,
                u.full_name,
                s.class,
                s.subject
            FROM students s
            JOIN users u ON s.user_id = u.user_id
            WHERE s.school_id = ? AND s.subject = ? AND s.exam_year = ? AND s.is_active = 1
            ORDER BY s.roll_number
        ");
        $stmt->execute([$school_id, $subject, $exam_year]);
        return $stmt->fetchAll();
    } catch(PDOException $e) {
        return [];
    }
}

// Get roll number range from students
function getRollNumberRange($school_id, $subject, $exam_year) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT 
                MIN(CAST(roll_number AS UNSIGNED)) as min_roll,
                MAX(CAST(roll_number AS UNSIGNED)) as max_roll,
                COUNT(*) as total_students
            FROM students
            WHERE school_id = ? AND subject = ? AND exam_year = ? AND is_active = 1
        ");
        $stmt->execute([$school_id, $subject, $exam_year]);
        return $stmt->fetch();
    } catch(PDOException $e) {
        return null;
    }
}

// Build roll numbers JSON array
function buildRollNumbersJSON($school_id, $subject, $exam_year) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            SELECT roll_number
            FROM students
            WHERE school_id = ? AND subject = ? AND exam_year = ? AND is_active = 1
            ORDER BY CAST(roll_number AS UNSIGNED)
        ");
        $stmt->execute([$school_id, $subject, $exam_year]);
        $rolls = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return json_encode($rolls);
    } catch(PDOException $e) {
        return '[]';
    }
}
?>
