-- Add reset token columns to users table for forgot password functionality
-- Run this SQL in your database (e.g., via phpMyAdmin or MySQL command line)

ALTER TABLE users ADD COLUMN reset_token VARCHAR(64) NULL;
ALTER TABLE users ADD COLUMN reset_expire DATETIME NULL;
