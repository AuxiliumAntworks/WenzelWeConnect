-- v488: Angebotsfreigabe vor Kundenversand

ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS approval_status VARCHAR(40) NOT NULL DEFAULT 'not_requested' AFTER status,
    ADD COLUMN IF NOT EXISTS approval_responsible_contact_id INT UNSIGNED NULL AFTER approval_status,
    ADD COLUMN IF NOT EXISTS approval_requested_by INT UNSIGNED NULL AFTER approval_responsible_contact_id,
    ADD COLUMN IF NOT EXISTS approval_requested_at DATETIME NULL AFTER approval_requested_by,
    ADD COLUMN IF NOT EXISTS approval_decided_by INT UNSIGNED NULL AFTER approval_requested_at,
    ADD COLUMN IF NOT EXISTS approval_decided_at DATETIME NULL AFTER approval_decided_by,
    ADD COLUMN IF NOT EXISTS approval_note TEXT NULL AFTER approval_decided_at;

CREATE TABLE IF NOT EXISTS offer_approval_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    action VARCHAR(60) NOT NULL,
    responsible_contact_id INT UNSIGNED NULL,
    user_id INT UNSIGNED NULL,
    note TEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_offer_approval_log_offer (offer_id),
    INDEX idx_offer_approval_log_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
