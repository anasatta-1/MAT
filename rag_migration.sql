-- Import into the existing matt_carbon_db to add Madar's developer-managed
-- knowledge base. This is separate from the user-facing Archive.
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
