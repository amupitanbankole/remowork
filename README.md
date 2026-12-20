# RemoWork

A Nigeria-focused remote jobs platform built with PHP 8.4, MySQL 8 and Bootstrap 5.

## Account roles
- Employee: job seeker who will browse jobs, save vacancies and track applications.
- Employer: company/recruiter account. New employer accounts are pending administrator review.
- Admin: platform administrator created only through the command-line setup script. Admin registration is not public.

## Requirements
- PHP 8.4+ with PDO MySQL and mbstring extensions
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

## Security notes
Never commit .env, database passwords, API keys, private CV files or other secrets. Configure the web server document root to public/ for production. Phase 1 includes prepared statements, password hashing, CSRF-protected forms, session ID regeneration and role checks. Email verification, password reset delivery, rate limiting and full employer verification workflow remain follow-up work.

## Project status
Phase 1 foundation: public employee/employer registration, login/logout, role-specific dashboards and CLI-only admin creation.
