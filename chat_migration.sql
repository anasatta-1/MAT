-- Run once in an existing Matt Carbon database selected in phpMyAdmin.
-- Safe to re-run: tables use IF NOT EXISTS.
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
