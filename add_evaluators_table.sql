-- Add evaluators table to database
CREATE TABLE `evaluators` (
  `evaluator_id` int(11) NOT NULL AUTO_INCREMENT,
  `teacher_user_id` int(11) NOT NULL,
  `exam_year` int(4) NOT NULL,
  `subject_type` enum('CS','CA','CBSE_CS','IP') NOT NULL,
  `assigned_schools` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`assigned_schools`)),
  `scripts_assigned` int(5) DEFAULT 0,
  `scripts_evaluated` int(5) DEFAULT 0,
  `fee_per_script` decimal(6,2) DEFAULT 5.00,
  `total_payment` decimal(10,2) DEFAULT 0.00,
  `payment_status` enum('pending','completed') DEFAULT 'pending',
  `assigned_by` int(11) DEFAULT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`evaluator_id`),
  KEY `teacher_user_id` (`teacher_user_id`),
  KEY `assigned_by` (`assigned_by`),
  CONSTRAINT `evaluators_ibfk_1` FOREIGN KEY (`teacher_user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `evaluators_ibfk_2` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Insert some sample data for testing
INSERT INTO `evaluators` (`teacher_user_id`, `exam_year`, `subject_type`, `scripts_assigned`, `scripts_evaluated`, `fee_per_script`, `total_payment`, `assigned_by`) VALUES
(
  (SELECT user_id FROM users WHERE user_type = 'teacher' LIMIT 1),
  2025,
  'CS',
  100,
  25,
  5.00,
  125.00,
  (SELECT user_id FROM users WHERE user_type = 'school_admin' LIMIT 1)
);