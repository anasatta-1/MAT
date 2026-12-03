-- Matt Carbon fresh-install schema
-- Select this database in phpMyAdmin, then import this file once.
CREATE DATABASE IF NOT EXISTS matt_carbon_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE matt_carbon_db;

CREATE TABLE IF NOT EXISTS companies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_code VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  user_code VARCHAR(50) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(150) DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','general_manager','manager','department_lead','member') NOT NULL DEFAULT 'member',
  supervisor_id INT DEFAULT NULL,
  department_id INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_company_user (company_id,user_code),
  KEY idx_users_company_role (company_id,role),
  KEY idx_users_company_supervisor (company_id,supervisor_id),
  KEY idx_users_company_department (company_id,department_id),
  CONSTRAINT fk_users_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_users_supervisor FOREIGN KEY (supervisor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS departments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  lead_user_id INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_department_company_slug (company_id,slug),
  KEY idx_departments_company (company_id),
  CONSTRAINT fk_departments_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_departments_lead FOREIGN KEY (lead_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS projects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  department_id INT DEFAULT NULL,
  name VARCHAR(200) NOT NULL,
  description TEXT,
  goals TEXT,
  bottlenecks TEXT,
  status ENUM('Active','On Hold','Completed') NOT NULL DEFAULT 'Active',
  created_by INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_projects_company_created (company_id,created_at,id),
  KEY idx_projects_company_department (company_id,department_id),
  CONSTRAINT fk_projects_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_projects_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
  CONSTRAINT fk_projects_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tickets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT,
  expected_outcome TEXT,
  expected_submit_date DATE DEFAULT NULL,
  expected_close_at DATETIME DEFAULT NULL,
  priority ENUM('urgent','important','normal') NOT NULL DEFAULT 'normal',
  assigned_to INT DEFAULT NULL,
  status ENUM('Open','In Progress','Closed') NOT NULL DEFAULT 'Open',
  created_by INT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_at TIMESTAMP NULL,
  KEY idx_tickets_project_status_created (project_id,status,created_at,id),
  KEY idx_tickets_assigned_status (assigned_to,status),
  KEY idx_tickets_project_assignee (project_id,assigned_to),
  CONSTRAINT fk_tickets_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_tickets_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_tickets_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS subtasks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT NOT NULL,
  title VARCHAR(200) NOT NULL,
  is_closed TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  closed_at TIMESTAMP NULL,
  KEY idx_subtasks_ticket_created (ticket_id,created_at),
  CONSTRAINT fk_subtasks_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS audio_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  project_id INT DEFAULT NULL,
  user_id INT DEFAULT NULL,
  filename VARCHAR(255) NOT NULL,
  label VARCHAR(200) DEFAULT NULL,
  duration_sec INT DEFAULT NULL,
  language_code VARCHAR(8) DEFAULT NULL,
  transcript LONGTEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audio_company_created (company_id,created_at,id),
  KEY idx_audio_company_user_created (company_id,user_id,created_at,id),
  KEY idx_audio_project (project_id),
  CONSTRAINT fk_audio_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_audio_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL,
  CONSTRAINT fk_audio_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ai_task_suggestions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  audio_id INT NOT NULL,
  company_id INT NOT NULL,
  title VARCHAR(200) NOT NULL,
  description TEXT,
  priority ENUM('urgent','important','normal') NOT NULL DEFAULT 'normal',
  expected_submit_date DATE DEFAULT NULL,
  assigned_to INT DEFAULT NULL,
  status ENUM('pending','accepted','dismissed') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_suggestions_audio_created (audio_id,created_at),
  KEY idx_suggestions_company_status (company_id,status),
  CONSTRAINT fk_suggestions_audio FOREIGN KEY (audio_id) REFERENCES audio_logs(id) ON DELETE CASCADE,
  CONSTRAINT fk_suggestions_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_suggestions_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS project_members (
  project_id INT NOT NULL,
  user_id INT NOT NULL,
  enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (project_id,user_id),
  KEY idx_project_members_user (user_id,project_id),
  CONSTRAINT fk_project_members_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT fk_project_members_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS quick_notes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  user_id INT NOT NULL,
  project_id INT DEFAULT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_quick_notes_user (company_id,user_id,created_at),
  CONSTRAINT fk_quick_notes_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_quick_notes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_quick_notes_project FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_interaction_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  user_id INT DEFAULT NULL,
  user_code VARCHAR(50) NOT NULL,
  account_name VARCHAR(150) NOT NULL,
  interaction_type VARCHAR(32) NOT NULL,
  page_path VARCHAR(255) NOT NULL,
  element_type VARCHAR(32) DEFAULT NULL,
  element_id VARCHAR(120) DEFAULT NULL,
  element_name VARCHAR(120) DEFAULT NULL,
  element_label VARCHAR(255) DEFAULT NULL,
  device_id CHAR(36) DEFAULT NULL,
  ip_address VARCHAR(45) DEFAULT NULL,
  user_agent VARCHAR(512) DEFAULT NULL,
  device_platform VARCHAR(100) DEFAULT NULL,
  viewport VARCHAR(32) DEFAULT NULL,
  language VARCHAR(32) DEFAULT NULL,
  timezone VARCHAR(80) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_interaction_company_time (company_id,created_at),
  KEY idx_interaction_company_user_time (company_id,user_id,created_at),
  KEY idx_interaction_company_type_time (company_id,interaction_type,created_at),
  CONSTRAINT fk_interaction_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_interaction_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pin_login_attempts (
  ip_hash CHAR(64) PRIMARY KEY,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  window_started_at DATETIME NOT NULL,
  blocked_until DATETIME DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS security_audit_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  actor_user_id INT DEFAULT NULL,
  target_user_id INT DEFAULT NULL,
  action VARCHAR(48) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_security_audit_company_time (company_id,created_at,id),
  KEY idx_security_audit_target (company_id,target_user_id,created_at),
  CONSTRAINT fk_security_audit_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_security_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_security_audit_target FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS chat_conversations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  user_one_id INT NOT NULL,
  user_two_id INT NOT NULL,
  last_message_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_chat_direct_pair (company_id,user_one_id,user_two_id),
  KEY idx_chat_company_last_message (company_id,last_message_at,id),
  KEY idx_chat_user_two (company_id,user_two_id,last_message_at),
  CONSTRAINT fk_chat_conversation_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_conversation_user_one FOREIGN KEY (user_one_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_conversation_user_two FOREIGN KEY (user_two_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS chat_messages (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  conversation_id INT NOT NULL,
  sender_user_id INT DEFAULT NULL,
  message_type ENUM('text','voice','document') NOT NULL,
  body TEXT DEFAULT NULL,
  file_key VARCHAR(100) DEFAULT NULL,
  original_filename VARCHAR(255) DEFAULT NULL,
  mime_type VARCHAR(120) DEFAULT NULL,
  file_size INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_chat_messages_conversation (conversation_id,id),
  KEY idx_chat_messages_sender (sender_user_id,created_at),
  CONSTRAINT fk_chat_message_conversation FOREIGN KEY (conversation_id) REFERENCES chat_conversations(id) ON DELETE CASCADE,
  CONSTRAINT fk_chat_message_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS ticket_comments (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, ticket_id INT NOT NULL, user_id INT DEFAULT NULL, body TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ticket_comments_ticket_time (ticket_id,created_at,id),
  CONSTRAINT fk_ticket_comment_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_ticket_comment_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS ticket_activity (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, ticket_id INT NOT NULL, actor_user_id INT DEFAULT NULL,
  event_type VARCHAR(40) NOT NULL, event_text VARCHAR(500) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ticket_activity_ticket_time (ticket_id,created_at,id),
  CONSTRAINT fk_ticket_activity_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_ticket_activity_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS user_notifications (
  id BIGINT AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL, user_id INT NOT NULL, actor_user_id INT DEFAULT NULL,
  notification_type VARCHAR(40) NOT NULL, entity_type VARCHAR(40) NOT NULL, entity_id BIGINT NOT NULL,
  message VARCHAR(500) NOT NULL, is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notifications_user_unread (company_id,user_id,is_read,created_at,id),
  CONSTRAINT fk_notification_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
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
  search_text MEDIUMTEXT,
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
  assigned_to INT DEFAULT NULL,
  status ENUM('pending','accepted','dismissed') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ai_content_company_status (company_id,status,created_at),
  KEY idx_ai_content_source (company_id,source_type,source_id,created_at),
  CONSTRAINT fk_ai_content_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_ai_content_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS google_connections (
  user_id INT NOT NULL PRIMARY KEY,
  company_id INT NOT NULL,
  google_email VARCHAR(190) NOT NULL,
  refresh_token_encrypted TEXT NOT NULL,
  calendar_opt_in TINYINT(1) NOT NULL DEFAULT 0,
  gmail_deadline_opt_in TINYINT(1) NOT NULL DEFAULT 0,
  gmail_chat_opt_in TINYINT(1) NOT NULL DEFAULT 0,
  connected_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_google_connections_company (company_id),
  CONSTRAINT fk_google_connections_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_google_connections_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS google_ticket_events (
  ticket_id INT NOT NULL,
  user_id INT NOT NULL,
  calendar_event_id VARCHAR(255) NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (ticket_id,user_id),
  CONSTRAINT fk_google_ticket_events_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_google_ticket_events_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
INSERT INTO companies(company_code,name)
SELECT 'MTCARBON','Matt Carbon'
WHERE NOT EXISTS (SELECT 1 FROM companies WHERE company_code='MTCARBON');

INSERT INTO departments(company_id,name,slug)
SELECT c.id,'Software','software' FROM companies c
WHERE c.company_code='MTCARBON' AND NOT EXISTS (SELECT 1 FROM departments d WHERE d.company_id=c.id AND d.slug='software');
INSERT INTO departments(company_id,name,slug)
SELECT c.id,'Accounting','accounting' FROM companies c
WHERE c.company_code='MTCARBON' AND NOT EXISTS (SELECT 1 FROM departments d WHERE d.company_id=c.id AND d.slug='accounting');
INSERT INTO departments(company_id,name,slug)
SELECT c.id,'Sales','sales' FROM companies c
WHERE c.company_code='MTCARBON' AND NOT EXISTS (SELECT 1 FROM departments d WHERE d.company_id=c.id AND d.slug='sales');

INSERT INTO users(company_id,user_code,full_name,password_hash,role)
SELECT c.id,'adnan','Adnan','$2y$10$asWnfZnyBvLrTqtWoO09wuFNheu.qSt7M.9IXOIW1ckNIGDuoxIwi','general_manager'
FROM companies c WHERE c.company_code='MTCARBON' AND NOT EXISTS (SELECT 1 FROM users u WHERE u.company_id=c.id AND u.user_code='adnan');
INSERT INTO users(company_id,user_code,full_name,password_hash,role,supervisor_id,department_id)
SELECT c.id,'anas','Anas','$2y$10$lSCvUzkowH3UhpBxHgbjQOxiN1.dLGuCBmuJelxl2kMt19/dr.rYq','department_lead',
 (SELECT id FROM users WHERE company_id=c.id AND user_code='adnan'),
 (SELECT id FROM departments WHERE company_id=c.id AND slug='software')
FROM companies c WHERE c.company_code='MTCARBON' AND NOT EXISTS (SELECT 1 FROM users u WHERE u.company_id=c.id AND u.user_code='anas');
INSERT INTO users(company_id,user_code,full_name,password_hash,role,supervisor_id,department_id)
SELECT c.id,'software-engineer-1','Software Engineer 1','$2y$10$zng7Zy.zdsLqhN1mmJ7laOSlaAO34ePfHqRmmFXTLDqsD7GSTBmdm','member',
 (SELECT id FROM users WHERE company_id=c.id AND user_code='anas'),
 (SELECT id FROM departments WHERE company_id=c.id AND slug='software')
FROM companies c WHERE c.company_code='MTCARBON' AND NOT EXISTS (SELECT 1 FROM users u WHERE u.company_id=c.id AND u.user_code='software-engineer-1');
INSERT INTO users(company_id,user_code,full_name,password_hash,role,supervisor_id,department_id)
SELECT c.id,'software-engineer-2','Software Engineer 2','$2y$10$5.dIi8xN99jcDWZl3heXfOqwqnpB4zBfM0dIeFpf959xjotI20QVe','member',
 (SELECT id FROM users WHERE company_id=c.id AND user_code='anas'),
 (SELECT id FROM departments WHERE company_id=c.id AND slug='software')
FROM companies c WHERE c.company_code='MTCARBON' AND NOT EXISTS (SELECT 1 FROM users u WHERE u.company_id=c.id AND u.user_code='software-engineer-2');
INSERT INTO users(company_id,user_code,full_name,password_hash,role,supervisor_id,department_id)
SELECT c.id,'accountant-1','Accountant 1','$2y$10$PNBMa75XFeCQHT.0uLanEOesBpRk7FBTW0PwsO6W4tKCWSmPcI3ea','member',
 (SELECT id FROM users WHERE company_id=c.id AND user_code='adnan'),
 (SELECT id FROM departments WHERE company_id=c.id AND slug='accounting')
FROM companies c WHERE c.company_code='MTCARBON' AND NOT EXISTS (SELECT 1 FROM users u WHERE u.company_id=c.id AND u.user_code='accountant-1');
INSERT INTO users(company_id,user_code,full_name,password_hash,role,supervisor_id,department_id)
SELECT c.id,'sales-1','Sales 1','$2y$10$sA76.lt/iYVmnFrNdNtTZe0RED/5hTDmLomSGq0TfP5JNix5JFndO','member',
 (SELECT id FROM users WHERE company_id=c.id AND user_code='adnan'),
 (SELECT id FROM departments WHERE company_id=c.id AND slug='sales')
FROM companies c WHERE c.company_code='MTCARBON' AND NOT EXISTS (SELECT 1 FROM users u WHERE u.company_id=c.id AND u.user_code='sales-1');

UPDATE departments d JOIN companies c ON c.id=d.company_id JOIN users u ON u.company_id=c.id AND u.user_code='anas'
SET d.lead_user_id=u.id WHERE c.company_code='MTCARBON' AND d.slug='software';

-- Developer-managed RAG knowledge base; separate from Archive uploads.
CREATE TABLE IF NOT EXISTS company_knowledge_sources (
  id INT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  title VARCHAR(200) NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  storage_key CHAR(48) NOT NULL,
  mime_type VARCHAR(120) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  sha256 CHAR(64) NOT NULL,
  visibility ENUM('company','managers') NOT NULL DEFAULT 'company',
  embedding_model VARCHAR(100) NOT NULL,
  status ENUM('indexing','ready','failed') NOT NULL DEFAULT 'indexing',
  chunk_count INT UNSIGNED NOT NULL DEFAULT 0,
  indexed_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_company_knowledge_storage (storage_key),
  UNIQUE KEY uq_company_knowledge_title (company_id,title),
  KEY idx_company_knowledge_lookup (company_id,status,visibility),
  CONSTRAINT fk_company_knowledge_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS company_knowledge_chunks (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  source_id INT NOT NULL,
  chunk_index INT UNSIGNED NOT NULL,
  chunk_text MEDIUMTEXT NOT NULL,
  embedding MEDIUMBLOB NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_company_knowledge_chunk (source_id,chunk_index),
  KEY idx_company_knowledge_chunks_company (company_id,source_id),
  CONSTRAINT fk_company_knowledge_chunks_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_company_knowledge_chunks_source FOREIGN KEY (source_id) REFERENCES company_knowledge_sources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assistant_conversations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT NOT NULL,
  user_id INT NOT NULL,
  title VARCHAR(200) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_assistant_conversations_user (company_id,user_id,updated_at,id),
  CONSTRAINT fk_assistant_conversations_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT fk_assistant_conversations_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assistant_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  conversation_id BIGINT UNSIGNED NOT NULL,
  role ENUM('user','assistant') NOT NULL,
  content MEDIUMTEXT NOT NULL,
  metadata_json MEDIUMTEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_assistant_messages_conversation (conversation_id,id),
  CONSTRAINT fk_assistant_messages_conversation FOREIGN KEY (conversation_id) REFERENCES assistant_conversations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
