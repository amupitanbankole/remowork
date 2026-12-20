-- Run this once against an existing Phase 1 database.
USE remote_jobs_platform;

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
