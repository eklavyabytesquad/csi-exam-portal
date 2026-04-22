-- Update payments table to support cheque/DD reference numbers and verification proofs
-- Date: September 14, 2025

-- Add new columns for cheque/DD reference and verification proof
ALTER TABLE `payments` 
ADD COLUMN `cheque_dd_number` VARCHAR(100) NULL AFTER `gateway_payment_id`,
ADD COLUMN `cheque_dd_date` DATE NULL AFTER `cheque_dd_number`,
ADD COLUMN `bank_name` VARCHAR(100) NULL AFTER `cheque_dd_date`,
ADD COLUMN `verification_proof` LONGTEXT NULL AFTER `bank_name`,
ADD COLUMN `proof_filename` VARCHAR(255) NULL AFTER `verification_proof`,
ADD COLUMN `proof_filetype` VARCHAR(50) NULL AFTER `proof_filename`,
ADD COLUMN `verification_status` ENUM('pending', 'verified', 'rejected') DEFAULT 'pending' AFTER `proof_filetype`,
ADD COLUMN `verified_by` INT(11) NULL AFTER `verification_status`,
ADD COLUMN `verified_at` TIMESTAMP NULL AFTER `verified_by`,
ADD COLUMN `verification_notes` TEXT NULL AFTER `verified_at`;

-- Add foreign key for verified_by
ALTER TABLE `payments` 
ADD KEY `fk_payments_verified_by` (`verified_by`),
ADD FOREIGN KEY (`verified_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

-- Add index for better performance
ALTER TABLE `payments` 
ADD INDEX `idx_payment_status` (`payment_status`),
ADD INDEX `idx_verification_status` (`verification_status`),
ADD INDEX `idx_payment_method` (`payment_method`);

-- Update gateway_type enum to include more options
ALTER TABLE `payments` 
MODIFY COLUMN `gateway_type` ENUM('razorpay', 'bank_transfer', 'cash', 'cheque', 'demand_draft', 'upi') DEFAULT 'razorpay';
