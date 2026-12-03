-- Select the existing Matt Carbon database in phpMyAdmin, then import this file.
-- Safe to re-run: tables use IF NOT EXISTS.
CREATE TABLE IF NOT EXISTS archive_documents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  project_id INT NOT NULL,
  user_id INT NOT NULL,
  title VARCHAR(200) NOT NULL,
  file_key VARCHAR(100) NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  mime_type VARCHAR(120) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_archive_documents_company_created (company_id,created_at,id),
  KEY idx_archive_documents_company_user_created (company_id,user_id,created_at,id),
  KEY idx_archive_documents_project (project_id),
  CONSTRAINT fk_archive_documents_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_archive_documents_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_archive_documents_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ai_content_task_suggestions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  source_type ENUM('document','note') NOT NULL,
  source_id INT NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT,
  priority ENUM('urgent','important','normal') NOT NULL DEFAULT 'normal',
  expected_submit_date DATE DEFAULT NULL,
  status ENUM('pending','accepted','dismissed') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ai_content_company_status (company_id,status,created_at),
  KEY idx_ai_content_source (company_id,source_type,source_id,created_at),
  CONSTRAINT fk_ai_content_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB;
