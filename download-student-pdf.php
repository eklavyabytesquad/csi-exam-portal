<?php
require_once 'auth.php';
require_once 'fpdf/fpdf.php';

// Redirect if not logged in or not school admin
if (!isLoggedIn() || $_SESSION['user_type'] !== 'school_admin') {
    header("Location: dashboard.php");
    exit();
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

// Get subject full name from code
function getSubjectName($subject) {
    $subject_names = [
        'CS' => 'Computer Science (State Board)',
        'CA' => 'Computer Applications (State Board)',
        'CBSE-CS' => 'CBSE Computer Science',
        'IP' => 'Informatics Practices (CBSE)'
    ];
    return $subject_names[$subject] ?? $subject;
}

$school = getUserSchool($_SESSION['user_id']);
if (!$school) {
    die('Error: No school associated with your account');
}

// Get download type (single or all)
$type = isset($_GET['type']) ? $_GET['type'] : 'all';
$student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;
$subject_filter = isset($_GET['subject']) ? $_GET['subject'] : '';

// Fetch students
try {
    if ($type === 'single' && $student_id > 0) {
        $stmt = $pdo->prepare("
            SELECT u.user_id, u.username, u.email, u.full_name, u.phone, u.status as user_status,
                   s.roll_number, s.class, s.exam_year, s.subject, s.is_active
            FROM users u
            JOIN students s ON u.user_id = s.user_id
            WHERE s.school_id = ? AND u.user_id = ? AND s.is_active = 1
        ");
        $stmt->execute([$school['school_id'], $student_id]);
        $students = $stmt->fetchAll();
    } elseif (!empty($subject_filter)) {
        // Subject-wise filtering
        $stmt = $pdo->prepare("
            SELECT u.user_id, u.username, u.email, u.full_name, u.phone, u.status as user_status,
                   s.roll_number, s.class, s.exam_year, s.subject, s.is_active
            FROM users u
            JOIN students s ON u.user_id = s.user_id
            WHERE s.school_id = ? AND s.is_active = 1 AND s.subject = ?
            ORDER BY s.roll_number ASC
        ");
        $stmt->execute([$school['school_id'], $subject_filter]);
        $students = $stmt->fetchAll();
    } else {
        $stmt = $pdo->prepare("
            SELECT u.user_id, u.username, u.email, u.full_name, u.phone, u.status as user_status,
                   s.roll_number, s.class, s.exam_year, s.subject, s.is_active
            FROM users u
            JOIN students s ON u.user_id = s.user_id
            WHERE s.school_id = ? AND s.is_active = 1
            ORDER BY s.roll_number ASC
        ");
        $stmt->execute([$school['school_id']]);
        $students = $stmt->fetchAll();
    }
} catch(PDOException $e) {
    die('Error fetching students: ' . $e->getMessage());
}

if (empty($students)) {
    die('No students found');
}

// Create PDF
class AttendancePDF extends FPDF
{
    protected $schoolName;
    protected $examYear;
    
    function __construct($schoolName, $examYear) {
        parent::__construct('P', 'mm', 'A4'); // Portrait orientation
        $this->schoolName = $schoolName;
        $this->examYear = $examYear;
    }
    
    function Header() {
        // Logo/Title
        $this->SetFont('Arial', 'B', 16);
        $this->SetTextColor(102, 126, 234);
        $this->Cell(0, 10, 'CSI Chennai Chapter - Student Attendance Sheet', 0, 1, 'C');
        
        // School name
        $this->SetFont('Arial', 'B', 12);
        $this->SetTextColor(0, 0, 0);
        $this->Cell(0, 8, $this->schoolName, 0, 1, 'C');
        
        // Exam Year
        $this->SetFont('Arial', '', 10);
        $this->SetTextColor(100, 100, 100);
        $this->Cell(0, 6, 'Exam Year: ' . $this->examYear, 0, 1, 'C');
        
        $this->Ln(5);
    }
    
    function Footer() {
        $this->SetY(-15);
        $this->SetFont('Arial', 'I', 8);
        $this->SetTextColor(128, 128, 128);
        $this->Cell(0, 10, 'Generated on ' . date('d-M-Y H:i:s') . ' | Page ' . $this->PageNo() . '/{nb}', 0, 0, 'C');
    }
    
    function AttendanceTable($students) {
        // Colors
        $headerBg = array(102, 126, 234);
        $headerText = array(255, 255, 255);
        $rowBg1 = array(255, 255, 255);
        $rowBg2 = array(250, 250, 250);
        
        // Column widths for portrait A4 (total = 180mm usable width for full page)
        $w = array(12, 30, 48, 35, 12, 30, 13);
        
        // Header
        $this->SetFillColor($headerBg[0], $headerBg[1], $headerBg[2]);
        $this->SetTextColor($headerText[0], $headerText[1], $headerText[2]);
        $this->SetFont('Arial', 'B', 9);
        
        $headers = array('S.No', 'GRNO', 'Student Name', 'Email', 'Class', 'Subject', 'Sign');
        for($i = 0; $i < count($headers); $i++) {
            $this->Cell($w[$i], 8, $headers[$i], 1, 0, 'C', true);
        }
        $this->Ln();
        
        // Data rows
        $this->SetFont('Arial', '', 8);
        $sno = 1;
        
        foreach($students as $student) {
            // Alternate row colors
            if($sno % 2 == 0) {
                $this->SetFillColor($rowBg2[0], $rowBg2[1], $rowBg2[2]);
            } else {
                $this->SetFillColor($rowBg1[0], $rowBg1[1], $rowBg1[2]);
            }
            $this->SetTextColor(0, 0, 0);
            
            // Format GRNO with dashes
            $grno = $student['roll_number'];
            $grno_formatted = substr($grno, 0, 3) . '-' . substr($grno, 3, 2) . '-' . substr($grno, 5, 3);
            
            // Get subject full name
            $subject_name = $this->getSubjectShortName($student['subject']);
            
            // Row data
            $this->Cell($w[0], 10, $sno, 1, 0, 'C', true);
            
            $this->SetFont('Arial', 'B', 9);
            $this->SetTextColor(102, 126, 234);
            $this->Cell($w[1], 10, $grno_formatted, 1, 0, 'C', true);
            
            $this->SetFont('Arial', '', 7);
            $this->SetTextColor(0, 0, 0);
            $this->Cell($w[2], 10, substr($student['full_name'], 0, 30), 1, 0, 'L', true);
            $this->SetFont('Arial', '', 6);
            $this->Cell($w[3], 10, substr($student['email'], 0, 25), 1, 0, 'L', true);
            
            $this->SetFont('Arial', 'B', 7);
            $this->Cell($w[4], 10, $student['class'], 1, 0, 'C', true);
            
            $this->SetFont('Arial', '', 7);
            $this->Cell($w[5], 10, $subject_name, 1, 0, 'L', true);
            
            // Empty cell for signature
            $this->Cell($w[6], 10, '', 1, 0, 'C', true);
            
            $this->Ln();
            $sno++;
        }
        
        // Summary
        $this->Ln(5);
        $this->SetFont('Arial', 'B', 10);
        $this->SetTextColor(0, 0, 0);
        $this->Cell(0, 8, 'Total Students: ' . count($students), 0, 1, 'L');
        
        $this->Ln(8);
        $this->SetFont('Arial', '', 9);
        $this->Cell(0, 8, 'Instructor Name: ___________________________________', 0, 1, 'L');
        $this->Ln(2);
        $this->Cell(85, 8, 'Signature: _____________________', 0, 0, 'L');
        $this->Cell(85, 8, 'Date: _____________________', 0, 1, 'L');
    }
    
    function getSubjectShortName($subject) {
        $names = array(
            'CS' => 'Computer Science',
            'CA' => 'Computer Applications',
            'CBSE-CS' => 'Computer Science',
            'IP' => 'Informatics Practices'
        );
        return isset($names[$subject]) ? $names[$subject] : $subject;
    }
}

// Generate PDF
$pdf = new AttendancePDF($school['school_name'], $students[0]['exam_year']);
$pdf->AliasNbPages('{nb}');
$pdf->AddPage();
$pdf->SetFont('Arial', '', 10);

$pdf->AttendanceTable($students);

// Output PDF
$filename = 'Attendance_' . str_replace(' ', '_', $school['school_name']) . '_' . date('Y-m-d') . '.pdf';
$pdf->Output('I', $filename); // 'I' for inline preview in browser
?>