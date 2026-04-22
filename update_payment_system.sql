-- Update script to add payment tracking to existing school_registrations table
-- Run this script if you have existing data

-- First, backup the existing data
CREATE TABLE school_registrations_backup AS SELECT * FROM school_registrations;

-- Add new columns for individual subject amounts
ALTER TABLE school_registrations 
DROP COLUMN fee_per_student,
ADD COLUMN cs_amount decimal(10,2) GENERATED ALWAYS AS (cs_total * 55) STORED AFTER total_students,
ADD COLUMN ca_amount decimal(10,2) GENERATED ALWAYS AS (ca_total * 55) STORED AFTER cs_amount,
ADD COLUMN cbse_cs_amount decimal(10,2) GENERATED ALWAYS AS (cbse_cs_total * 20) STORED AFTER ca_amount,
ADD COLUMN ip_amount decimal(10,2) GENERATED ALWAYS AS (ip_total * 20) STORED AFTER cbse_cs_amount;

-- Update the total_amount calculation
ALTER TABLE school_registrations 
DROP COLUMN total_amount,
ADD COLUMN total_amount decimal(10,2) GENERATED ALWAYS AS (cs_amount + ca_amount + cbse_cs_amount + ip_amount) STORED AFTER ip_amount;

-- Update comments for better documentation
ALTER TABLE school_registrations 
MODIFY COLUMN cs_total int(4) DEFAULT 0 COMMENT 'Computer Science students (State Board - ₹55)',
MODIFY COLUMN ca_total int(4) DEFAULT 0 COMMENT 'Computer Applications students (State Board - ₹55)',
MODIFY COLUMN cbse_cs_total int(4) DEFAULT 0 COMMENT 'CBSE Computer Science students (CBSE - ₹20)',
MODIFY COLUMN ip_total int(4) DEFAULT 0 COMMENT 'Informatics Practices students (CBSE - ₹20)';

-- Verify the changes
SELECT 'Updated school_registrations table with payment tracking' as Status;
