<?php
// Generate sample CSV file for student upload

// Set headers to force download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="student_upload_template.csv"');

// Create file pointer connected to output stream
$output = fopen('php://output', 'w');

// Add BOM to fix UTF-8 in Excel
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Add CSV header
fputcsv($output, ['Full Name', 'Email', 'Class', 'Subject']);

// Add sample data rows showing different subject formats
fputcsv($output, ['John Doe', 'john.doe@example.com', '12', 'CS']);  // Short form
fputcsv($output, ['Jane Smith', 'jane.smith@example.com', '12', '02']); // Code
fputcsv($output, ['Robert Johnson', 'robert.j@example.com', '11', 'CBSE Computer Science']); // Full name
fputcsv($output, ['Maria Garcia', 'maria.g@example.com', '11', 'Informatics Practices']); // Full name

fclose($output);
exit();
?>
