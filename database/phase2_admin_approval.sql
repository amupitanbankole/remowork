-- Phase 2: employer approval workflow.
-- Run once against remote_jobs_platform. Safe when the activity log already exists.
USE remote_jobs_platform;

CREATE TABLE IF NOT EXISTS admin_activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_user_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(120) NOT NULL,
  entity_type VARCHAR(80) NULL,
  entity_id BIGINT UNSIGNED NULL,
  details JSON NULL,
  ip_address VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_admin_log_user FOREIGN KEY (admin_user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- employer_profiles already contains verification_status
-- (unverified, pending, verified, rejected) in the Phase 1 schema.
-- No ALTER TABLE is required for this approval module.
