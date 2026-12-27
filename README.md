# RemoWork

A Nigeria-focused remote jobs platform built with PHP 8.4, MySQL 8 and Bootstrap 5.

## Account roles
- Employee: job seeker who browses vacancies, maintains a professional profile/CV, applies and tracks recruitment progress.
- Employer: company/recruiter account. New employer accounts are pending administrator review.
- Admin: platform administrator created only through the command-line setup script. Admin registration is not public.

## Requirements
- PHP 8.4+ with PDO MySQL, mbstring and fileinfo extensions
- MySQL 8+
- Apache (XAMPP is suitable for local development)
- Git

## Local setup (XAMPP)
1. Clone the repository into C:\\xampp\\htdocs\\remowork.
2. Copy .env.example to .env and confirm DB settings and APP_URL.
3. Start Apache and MySQL in XAMPP.
4. In phpMyAdmin, create/import the database by executing database/schema.sql.
5. Execute database/seed_categories.sql.
6. Browse to http://localhost/remowork/public/.

If you already installed the earlier schema, execute database/phase1_upgrade.sql instead of importing the full schema again. Do not run both against the same database.

## Create the first administrator
Run from the repository root in Command Prompt:
C:\\tools\\php84\\php.exe scripts\\create_admin.php

If PHP is available on PATH, you can use: php scripts/create_admin.php.
The script is CLI-only and does not expose admin creation through the website. Enter a strong unique password; avoid running the command while screen sharing.

## Phase 1 routes
- Public homepage: /public/
- Employee/employer registration: /public/register.php
- Login: /public/login.php
- Employee dashboard: /public/employee/dashboard.php
- Employer dashboard: /public/employer/dashboard.php
- Admin dashboard: /public/admin/index.php

## Phase 2: employer approvals
- Admin review queue: /public/admin/employers.php
- Admins can filter pending, approved, rejected and all employer profiles.
- Approving an employer sets employer_profiles.verification_status to verified and users.status to active.
- Rejecting an employer sets employer_profiles.verification_status to rejected and keeps users.status pending, allowing the account holder to log in and see the rejection notice.
- Each approval/rejection is recorded in admin_activity_logs.
- Run database/phase2_admin_approval.sql against an existing database before using the review queue. It creates the audit table if it does not already exist. Fresh databases created from database/schema.sql already contain this table.

## Phase 2: employer job posting
- Approved and active employers can open /public/employer/job-create.php to submit a vacancy.
- Employers can review their own submissions at /public/employer/jobs.php.
- New employer-submitted jobs are saved with pending status; they are not public until an administrator reviews and publishes them.
- The job form captures title, category, employment type, experience, remote scope and optional salary.
- For an existing database, run database/phase2_job_posting.sql once to add the employer-to-user ownership link. Fresh databases created from the updated database/schema.sql already include this field.

## Phase 2: administrator job moderation
- Admin job review queue: /public/admin/jobs.php.
- Admins can filter pending, published, rejected and all vacancies, open a full job preview, and inspect moderation history.
- Admins can publish eligible pending/rejected/draft vacancies or reject pending/published/draft vacancies. A rejection reason is required and recorded.
- Publishing is blocked unless the linked employer user account is active, the employer profile is verified and the platform employer record is verified.
- Every status change is saved in job_status_history and admin_activity_logs.

## Phase 2: employee job discovery
- Public job directory: /public/jobs.php; supports keyword, category, employment type, experience and eligibility filters.
- Job detail page: /public/job.php?slug=...
- Employees can bookmark vacancies at /public/employee/saved-jobs.php.
- Nigeria eligibility is conservative: worldwide jobs and jobs explicitly marked eligible for Nigeria appear in the default Nigeria filter and can be applied to. Other listings can be viewed with the broader “All published jobs” filter but applications are disabled until eligibility is confirmed.

## Phase 2 Module 5: internal applications and recruitment
- Employees apply directly on RemoWork at /public/apply.php?job_id=... for vacancies posted by a registered RemoWork employer. Third-party/imported listings that are not owned by a RemoWork employer retain their original external application link; RemoWork does not pretend to receive those applications.
- Employees maintain their professional profile and upload a CV at /public/employee/profile.php. PDF, DOC and DOCX files up to 5 MB are accepted.
- CV files are stored under storage/resumes, outside the public web directory. Do not move this folder into public/ or commit uploaded CVs.
- Employers open /public/employer/applications.php to review applicants for their own vacancies, download submitted CVs, read cover letters, shortlist/reject candidates, update recruitment status, schedule interviews and send candidate-facing updates.
- Administrators can view aggregate and recent application activity at /public/admin/applications.php; this is read-only oversight.
- Employers can only access applications attached to vacancies owned by their employer account. Employer-only notes are not shown to employees.
- Employees track application status and interview details at /public/employee/applications.php.
- New application statuses: applied, reviewing, shortlisted, interview, offered, hired, rejected and withdrawn.
- Run database/phase2_internal_applications.sql ONCE against an existing Phase 2 database before using Module 5. It converts legacy external-handoff statuses and makes jobs.application_url nullable. Do not rerun it.
- Fresh database installations should use the current database/schema.sql and do not need the incremental migration scripts.

## Security notes
Never commit .env, database passwords, API keys, private CV files or other secrets. Configure the web server document root to public/ for production. The application uses prepared statements, password hashing, CSRF-protected forms, session ID regeneration and role checks. Private CV downloads are served through an authenticated access-controlled route. Email verification, password reset delivery and login rate limiting remain follow-up work.

## Project status
Phase 1 foundation: public employee/employer registration, login/logout, role-specific dashboards and CLI-only admin creation.
Phase 2: employer approval, employer vacancy submission, admin moderation/publishing, employee job search, saved jobs, internal employee applications, CV upload, employer candidate management and employee recruitment tracking.


## Phase 2 – Notifications

The notifications centre stores account-specific in-app alerts for:
- Successful employee application submissions.
- New applications received by the owning employer.
- Employer recruitment-status changes and interview updates.

After pulling the notifications branch, run `database/phase2_notifications.sql` once against the existing `remote_jobs_platform` database. Fresh installations receive the table from `database/schema.sql`.

Open `/notifications.php` while signed in to view alerts, mark one alert as read, or mark all alerts as read. The navigation bar displays the unread count. Notifications are stored per user and are not visible to other accounts.

Email delivery is not activated in this commit; configure and verify an SMTP provider before enabling email alerts. In-app notifications continue to work independently of email delivery.

## Phase 2 Module 7: employer subscriptions and monetisation

- Employer plans: Free (1 active job), Starter (₦5,000/month; 5 active jobs), Business (₦15,000/month; 20 active jobs), Enterprise (₦35,000/month; unlimited active jobs).
- Approved employers can review their current plan and request a paid plan at `/public/employer/subscriptions.php`.
- Active job slots count draft, pending-review and published employer vacancies. Rejected and expired jobs do not use a slot.
- The server checks the subscription allowance before accepting a job submission; disabling the form in the browser is not the only enforcement.
- Administrators monitor subscription and payment records at `/public/admin/subscriptions.php`. Paid plans are not manually activated; the application activates them only after successful server-side Paystack verification.
- Paid subscriptions run for one month from activation. When a paid subscription expires or is cancelled, the employer receives the Free plan allowance automatically on the next subscription check.
## Phase 2 Module 8: Paystack payments

- Employers start checkout from `/public/employer/subscriptions.php`. The server reads the plan price from the database, stores the amount in kobo and creates a unique payment reference before initializing Paystack.
- The browser callback at `/public/employer/payment-callback.php` and webhook at `/public/webhooks/paystack.php` both use the shared server-side reconciliation service.
- A paid plan is activated only when Paystack's verify API confirms the exact reference, successful transaction status, expected NGN amount and a valid transaction ID.
- The webhook validates Paystack's current `Paystack-Signature` header using `PAYSTACK_WEBHOOK_SECRET` (`whsec_...`), checks the timestamp (300-second tolerance), supports multiple signatures during secret rotation, and temporarily supports the legacy `x-paystack-signature` header while the standard secret key remains configured. It stores event payloads, handles duplicate delivery and leaves transient failures retryable.
- Failed/abandoned payments do not activate a plan. The admin subscription page is monitoring/cancellation only; it cannot manually activate paid subscriptions.
- Configure the Paystack webhook URL as `https://YOUR_PUBLIC_HOST/webhooks/paystack.php`. A local `localhost` URL cannot receive server-to-server webhooks; use a trusted HTTPS tunnel for development testing or deploy to HTTPS.
- Use Paystack test keys while developing. Never commit `.env`, publish the secret key or paste it into source control.
- Configure `PAYSTACK_PUBLIC_KEY`, `PAYSTACK_SECRET_KEY` and the test-mode `PAYSTACK_WEBHOOK_SECRET` (`whsec_...`) in the local `.env` file. Keep all secrets private; never commit `.env` or paste credentials into source control.
- For an existing database, execute `database/phase2_employer_subscriptions.sql` once after the notifications migration. Fresh installations created from the current `database/schema.sql` already include the subscription tables and seeded plans.
