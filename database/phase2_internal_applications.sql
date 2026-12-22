-- RemoWork Phase 2 Module 5: internal applications and employer recruitment workflow.
-- Run this migration ONCE against remote_jobs_platform after the earlier Phase 2 migrations.
USE remote_jobs_platform;

-- Saved vacancies are already stored in saved_jobs; they are not applications.
DELETE FROM applications WHERE application_status = 'saved';

-- Temporarily allow both legacy and new values while converting existing records.
ALTER TABLE applications
  MODIFY application_status ENUM(
    'applied','assessment','interview','offer','rejected','withdrawn','reviewing','offered'
  ) NOT NULL DEFAULT 'applied';

UPDATE applications SET application_status = 'reviewing' WHERE application_status = 'assessment';
UPDATE applications SET application_status = 'offered' WHERE application_status = 'offer';

ALTER TABLE jobs
  MODIFY application_url VARCHAR(1000) NULL;

ALTER TABLE applications
  MODIFY application_status ENUM(
    'applied','reviewing','shortlisted','interview','offered','hired','rejected','withdrawn'
  ) NOT NULL DEFAULT 'applied',
  ADD COLUMN cover_letter TEXT NULL AFTER applied_at,
  ADD COLUMN cv_path VARCHAR(500) NULL AFTER cover_letter,
  ADD COLUMN employer_notes TEXT NULL AFTER cv_path,
  ADD COLUMN interview_at DATETIME NULL AFTER employer_notes,
  ADD COLUMN interview_location VARCHAR(255) NULL AFTER interview_at,
  ADD COLUMN interview_message TEXT NULL AFTER interview_location,
  ADD COLUMN reviewed_at DATETIME NULL AFTER interview_message;

CREATE INDEX idx_applications_job_status ON applications(job_id, application_status, applied_at);
CREATE INDEX idx_applications_user_date ON applications(user_id, applied_at);
