-- Optional manager subscriptions for in-app Madar weekly reports.
CREATE TABLE IF NOT EXISTS assistant_weekly_report_subscriptions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  user_id INT NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL DEFAULT 1,
  language CHAR(2) NOT NULL DEFAULT 'en',
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  last_generated_at DATE DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_assistant_weekly_report_user (company_id,user_id),
  KEY idx_assistant_weekly_report_due (enabled,weekday,last_generated_at),
  CONSTRAINT fk_assistant_weekly_report_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_assistant_weekly_report_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
