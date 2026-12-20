-- Run this once against an existing database created from the earlier schema.
-- Do not run this file after importing the current database/schema.sql.
USE remote_jobs_platform;

-- Temporarily retain the legacy role so existing records can be converted safely.
ALTER TABLE users
  MODIFY role ENUM('job_seeker','employee','employer','admin') NOT NULL DEFAULT 'employee';

UPDATE users SET role='employee' WHERE role='job_seeker';

ALTER TABLE users
  MODIFY role ENUM('employee','employer','admin') NOT NULL DEFAULT 'employee';

CREATE TABLE IF NOT EXISTS employer_profiles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL UNIQUE,
  company_name VARCHAR(190) NOT NULL,
  company_slug VARCHAR(220) NOT NULL UNIQUE,
  website VARCHAR(500) NULL,
  company_description TEXT NULL,
  verification_status ENUM('unverified','pending','verified','rejected') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_employer_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
