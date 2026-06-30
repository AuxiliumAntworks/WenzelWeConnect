-- v1266: Angebotsnotizen im Bereich "Kommentare / Leads zum Angebot"
CREATE TABLE IF NOT EXISTS offer_notes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  offer_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  note_text LONGTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_offer_notes_offer (offer_id),
  INDEX idx_offer_notes_user (user_id),
  INDEX idx_offer_notes_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
