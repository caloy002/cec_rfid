-- Add course column to users table
-- This script adds a course column to the users table to store course information for Course Secretary role

USE cec_attendance;

-- Add course column to users table (optional field)
ALTER TABLE `users` ADD COLUMN `course` VARCHAR(50) NULL AFTER `role`;

-- Verify the column was added
DESCRIBE users;
