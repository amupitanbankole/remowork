USE remote_jobs_platform;

INSERT INTO categories (name, slug, description) VALUES
('Software Development','software-development','Software engineering and application development roles.'),
('Web Development','web-development','Frontend, backend and full-stack web roles.'),
('Customer Support','customer-support','Customer service and technical support roles.'),
('Virtual Assistant','virtual-assistant','Remote administrative and executive assistance.'),
('Data Entry','data-entry','Data processing, data entry and records roles.'),
('Digital Marketing','digital-marketing','SEO, paid advertising and digital growth roles.'),
('Sales','sales','Business development and remote sales roles.'),
('Graphic Design','graphic-design','Visual design and creative production roles.'),
('Content Writing','content-writing','Writing, editing and content strategy roles.'),
('Translation','translation','Translation, localisation and language roles.'),
('Finance and Accounting','finance-accounting','Accounting, bookkeeping and finance roles.'),
('Human Resources','human-resources','Recruitment and people operations roles.'),
('Project Management','project-management','Project coordination and delivery roles.'),
('Data Analytics','data-analytics','Business intelligence and analytics roles.'),
('Cybersecurity','cybersecurity','Information security and risk roles.'),
('IT Support','it-support','Help desk, systems and infrastructure support.'),
('Education','education','Online teaching, tutoring and instructional design.'),
('Operations','operations','Business operations and process roles.'),
('Product Management','product-management','Product strategy and product operations.'),
('Artificial Intelligence','artificial-intelligence','AI, machine learning and automation roles.')
ON DUPLICATE KEY UPDATE description = VALUES(description);
