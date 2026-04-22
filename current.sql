-- CSI Simple Database System
-- Simplified for 4 subjects only and September exams
-- Date: September 14, 2025

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

-- --------------------------------------------------------

--
-- Table structure for table `users`
-- Central user management for all system users
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL UNIQUE,
  `email` varchar(100) NOT NULL UNIQUE,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `phone` varchar(15),
  `user_type` enum('admin', 'school_admin', 'teacher', 'student') NOT NULL,
  `status` enum('active', 'inactive') DEFAULT 'active',
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `last_login` timestamp NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `schools`
-- School information
--

CREATE TABLE `schools` (
  `school_id` int(11) NOT NULL AUTO_INCREMENT,
  `school_name` varchar(100) NOT NULL,
  `school_code` varchar(20) NOT NULL UNIQUE,
  `address` text NOT NULL,
  `district` varchar(50) NOT NULL,
  `pincode` varchar(10) NOT NULL,
  `board_type` enum('CBSE', 'TNSC') NOT NULL,
  `contact_person` varchar(100) NOT NULL,
  `phone` varchar(15) NOT NULL,
  `email` varchar(100) NOT NULL,
  `status` enum('active', 'inactive') DEFAULT 'active',
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`school_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `school_teachers`
-- Max 3 teachers per school
--

CREATE TABLE `school_teachers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `designation` varchar(50),
  `joining_date` date,
  `is_active` boolean DEFAULT true,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_user_school` (`user_id`, `school_id`),
  KEY `fk_school_teachers_user` (`user_id`),
  KEY `fk_school_teachers_school` (`school_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  FOREIGN KEY (`school_id`) REFERENCES `schools` (`school_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `students`
-- Student information
--

CREATE TABLE `students` (
  `student_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `school_id` int(11) NOT NULL,
  `roll_number` varchar(20) NOT NULL,
  `class` varchar(5) NOT NULL,
  `exam_year` int(4) NOT NULL, -- 2025, 2026 etc
  `is_active` boolean DEFAULT true,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`student_id`),
  UNIQUE KEY `unique_student_school` (`user_id`, `school_id`),
  UNIQUE KEY `unique_roll_school_year` (`roll_number`, `school_id`, `exam_year`),
  KEY `fk_students_user` (`user_id`),
  KEY `fk_students_school` (`school_id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  FOREIGN KEY (`school_id`) REFERENCES `schools` (`school_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `school_registrations`
-- School registration for September exam (yearly)
--

CREATE TABLE `school_registrations` (
  `registration_id` int(11) NOT NULL AUTO_INCREMENT,
  `school_id` int(11) NOT NULL,
  `exam_year` int(4) NOT NULL, -- 2025, 2026 etc
  `registered_by` int(11) NOT NULL,
  `registration_date` timestamp DEFAULT CURRENT_TIMESTAMP,
  `cs_total` int(4) DEFAULT 0, -- Computer Science students (State Board - ₹55)
  `ca_total` int(4) DEFAULT 0, -- Computer Applications students (State Board - ₹55)
  `cbse_cs_total` int(4) DEFAULT 0, -- CBSE Computer Science students (CBSE - ₹20)
  `ip_total` int(4) DEFAULT 0, -- Informatics Practices students (CBSE - ₹20)
  `total_students` int(4) GENERATED ALWAYS AS (cs_total + ca_total + cbse_cs_total + ip_total) STORED,
  `cs_amount` decimal(10,2) GENERATED ALWAYS AS (cs_total * 55) STORED,
  `ca_amount` decimal(10,2) GENERATED ALWAYS AS (ca_total * 55) STORED,
  `cbse_cs_amount` decimal(10,2) GENERATED ALWAYS AS (cbse_cs_total * 20) STORED,
  `ip_amount` decimal(10,2) GENERATED ALWAYS AS (ip_total * 20) STORED,
  `total_amount` decimal(10,2) GENERATED ALWAYS AS (cs_amount + ca_amount + cbse_cs_amount + ip_amount) STORED,
  `payment_status` enum('pending', 'completed', 'failed') DEFAULT 'pending',
  `status` enum('registered', 'approved', 'rejected') DEFAULT 'registered',
  `approved_by` int(11),
  `approved_at` timestamp NULL,
  PRIMARY KEY (`registration_id`),
  UNIQUE KEY `unique_school_year` (`school_id`, `exam_year`),
  KEY `fk_school_reg_school` (`school_id`),
  KEY `fk_school_reg_user` (`registered_by`),
  KEY `fk_school_reg_approved` (`approved_by`),
  FOREIGN KEY (`school_id`) REFERENCES `schools` (`school_id`) ON DELETE CASCADE,
  FOREIGN KEY (`registered_by`) REFERENCES `users` (`user_id`) ON DELETE RESTRICT,
  FOREIGN KEY (`approved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payments`
-- Payment tracking for registrations
--

CREATE TABLE `payments` (
  `payment_id` int(11) NOT NULL AUTO_INCREMENT,
  `registration_id` int(11) NOT NULL,
  `payment_reference` varchar(100) NOT NULL UNIQUE,
  `payment_method` enum('online', 'offline') NOT NULL,
  `gateway_type` enum('razorpay', 'bank_transfer', 'cash', 'cheque') DEFAULT 'razorpay',
  `transaction_id` varchar(100),
  `gateway_payment_id` varchar(100),
  `amount` decimal(10,2) NOT NULL,
  `payment_status` enum('initiated', 'success', 'failed', 'refunded') DEFAULT 'initiated',
  `payment_date` timestamp DEFAULT CURRENT_TIMESTAMP,
  `processed_by` int(11),
  `notes` text,
  PRIMARY KEY (`payment_id`),
  KEY `fk_payments_registration` (`registration_id`),
  KEY `fk_payments_processed_by` (`processed_by`),
  FOREIGN KEY (`registration_id`) REFERENCES `school_registrations` (`registration_id`) ON DELETE CASCADE,
  FOREIGN KEY (`processed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_exam_records`
-- Combined student subject enrollment and marks
--

CREATE TABLE `student_exam_records` (
  `record_id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `registration_id` int(11) NOT NULL,
  `subject_type` enum('CS', 'CA', 'CBSE_CS', 'IP') NOT NULL,
  `exam_roll_number` varchar(20),
  `attendance` enum('present', 'absent') DEFAULT 'present',
  `marks_obtained` decimal(5,2) NULL,
  `max_marks` decimal(5,2) NOT NULL DEFAULT 100.00,
  `result_status` enum('pass', 'fail', 'absent', 'pending') DEFAULT 'pending',
  `entered_by` int(11),
  `entered_at` timestamp NULL,
  `remarks` text,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`record_id`),
  UNIQUE KEY `unique_student_subject` (`student_id`, `subject_type`, `registration_id`),
  KEY `fk_student_records_student` (`student_id`),
  KEY `fk_student_records_registration` (`registration_id`),
  KEY `fk_student_records_entered_by` (`entered_by`),
  FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE,
  FOREIGN KEY (`registration_id`) REFERENCES `school_registrations` (`registration_id`) ON DELETE CASCADE,
  FOREIGN KEY (`entered_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `evaluators`
-- Teacher evaluation assignments
--

CREATE TABLE `evaluators` (
  `evaluator_id` int(11) NOT NULL AUTO_INCREMENT,
  `teacher_user_id` int(11) NOT NULL,
  `exam_year` int(4) NOT NULL,
  `subject_type` enum('CS', 'CA', 'CBSE_CS', 'IP') NOT NULL,
  `assigned_schools` json, -- Array of school IDs
  `scripts_assigned` int(5) DEFAULT 0,
  `scripts_evaluated` int(5) DEFAULT 0,
  `fee_per_script` decimal(6,2) DEFAULT 5.00,
  `total_payment` decimal(10,2) DEFAULT 0.00,
  `payment_status` enum('pending', 'completed') DEFAULT 'pending',
  `assigned_by` int(11),
  `assigned_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`evaluator_id`),
  UNIQUE KEY `unique_teacher_year_subject` (`teacher_user_id`, `exam_year`, `subject_type`),
  KEY `fk_evaluators_teacher` (`teacher_user_id`),
  KEY `fk_evaluators_assigned_by` (`assigned_by`),
  FOREIGN KEY (`teacher_user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  FOREIGN KEY (`assigned_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

COMMIT;
