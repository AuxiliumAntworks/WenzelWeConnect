-- Additive and repeatable; does not alter existing data or grants.
CREATE TABLE IF NOT EXISTS system_news (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NULL,
 title VARCHAR(200) NOT NULL,
 body_html MEDIUMTEXT NOT NULL,
 author_id INT UNSIGNED NOT NULL,
 author_name VARCHAR(200) NOT NULL,
 news_at DATETIME NOT NULL,
 status VARCHAR(16) NOT NULL DEFAULT 'draft',
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME(6) NOT NULL,
 updated_at DATETIME(6) NOT NULL,
 INDEX news_feed (status,tenant_id,news_at,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS system_news_images (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 news_id BIGINT UNSIGNED NULL,
 uploaded_by INT UNSIGNED NOT NULL,
 draft_key CHAR(32) NOT NULL,
 storage_name VARCHAR(48) NOT NULL,
 mime_type VARCHAR(32) NOT NULL,
 size_bytes INT UNSIGNED NOT NULL,
 sha256 CHAR(64) NOT NULL,
 created_at DATETIME(6) NOT NULL,
 INDEX news_image_parent (news_id),
 INDEX news_image_draft (uploaded_by,draft_key),
 UNIQUE KEY news_image_storage (storage_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS system_news_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 news_id BIGINT UNSIGNED NULL,
 actor_id INT UNSIGNED NOT NULL,
 request_key CHAR(32) NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 event_type VARCHAR(32) NOT NULL,
 metadata_json TEXT NOT NULL,
 created_at DATETIME(6) NOT NULL,
 UNIQUE KEY news_event_request (request_key),
 INDEX news_event_parent (news_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
