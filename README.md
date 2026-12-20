# RemoWork

A Nigeria-focused remote jobs platform built with PHP 8.4, MySQL 8 and Bootstrap 5.

## Project goals
- Help job seekers in Nigeria discover genuine paid remote vacancies.
- Clearly show whether employers accept applicants from Nigeria.
- Link applicants to the original employer application page.
- Add job verification, saved jobs, application tracking and AI career tools in later phases.

## Development requirements
- PHP 8.4+
- MySQL 8+
- Apache with mod_rewrite enabled (recommended)
- Git

## Local setup
1. Clone this repository into your local web development directory.
2. Copy `.env.example` to `.env` and update the local database settings.
3. Create a MySQL database named `remote_jobs_platform`.
4. Import `database/schema.sql`.
5. Import `database/seed_categories.sql`.
6. Configure Apache so the document root points to the `public/` directory.
7. Open the local site in your browser.

## Security
Never commit `.env`, database passwords, API keys, private CV files or other secrets. The `public/` directory should be the only web-accessible directory.

## Project status
Phase 1 foundation is being established. Authentication, admin access and job management will be added in subsequent commits.
