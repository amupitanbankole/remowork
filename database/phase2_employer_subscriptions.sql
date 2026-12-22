CREATE TABLE subscription_plans (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  description VARCHAR(500) NULL,
  price_ngn DECIMAL(12,2) NOT NULL DEFAULT 0,
  interval_months SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  active_job_limit SMALLINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE employer_subscriptions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employer_id BIGINT UNSIGNED NOT NULL,
  plan_id BIGINT UNSIGNED NOT NULL,
  status ENUM('pending','active','cancelled','expired') NOT NULL DEFAULT 'pending',
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  activated_by BIGINT UNSIGNED NULL,
  admin_note VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_subscriptions_employer FOREIGN KEY (employer_id) REFERENCES employers(id) ON DELETE CASCADE,
  CONSTRAINT fk_subscriptions_plan FOREIGN KEY (plan_id) REFERENCES subscription_plans(id),
  CONSTRAINT fk_subscriptions_activated_by FOREIGN KEY (activated_by) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_subscriptions_employer_status (employer_id,status,ends_at),
  INDEX idx_subscriptions_status_created (status,created_at)
) ENGINE=InnoDB;

INSERT INTO subscription_plans (code,name,description,price_ngn,interval_months,active_job_limit,is_active) VALUES
('free','Free','For employers trying RemoWork.',0,0,1,1),
('starter','Starter','For small teams hiring occasionally.',5000,1,5,1),
('business','Business','For growing teams with regular hiring needs.',15000,1,20,1),
('enterprise','Enterprise','For organisations hiring at scale.',35000,1,NULL,1);
