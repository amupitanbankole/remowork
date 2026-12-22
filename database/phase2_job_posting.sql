-- Phase 2 module: employer job posting.
-- Run once against remote_jobs_platform before using employer job pages.
USE remote_jobs_platform;

ALTER TABLE employers
  ADD COLUMN owner_user_id BIGINT UNSIGNED NULL AFTER id,
  ADD UNIQUE KEY uq_employers_owner_user (owner_user_id),
  ADD CONSTRAINT fk_employers_owner_user
    FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE SET NULL;

-- Existing employer accounts are linked lazily when they first open the job workspace.
-- Jobs submitted by employers are always pending moderation; only admins should publish them.
