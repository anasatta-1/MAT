-- Run once in the Matt Carbon database selected in phpMyAdmin.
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
