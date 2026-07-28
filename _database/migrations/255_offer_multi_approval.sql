ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS approval_mode ENUM('all','any') NOT NULL DEFAULT 'all' AFTER approval_status;

CREATE TABLE IF NOT EXISTS offer_approvals (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    approver_contact_id INT UNSIGNED NOT NULL,
    status ENUM('pending','approved','rejected','not_required') NOT NULL DEFAULT 'pending',
    decided_by_user_id INT UNSIGNED NULL,
    comment TEXT NULL,
    decided_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_offer_approver (offer_id, approver_contact_id),
    KEY idx_offer_approvals_contact (approver_contact_id, status),
    KEY idx_offer_approvals_offer (offer_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO offer_approvals
    (offer_id, approver_contact_id, status, decided_by_user_id, comment, decided_at, created_at, updated_at)
SELECT
    id,
    approval_responsible_contact_id,
    CASE approval_status
        WHEN 'approved' THEN 'approved'
        WHEN 'rejected' THEN 'rejected'
        ELSE 'pending'
    END,
    approval_decided_by,
    approval_note,
    approval_decided_at,
    COALESCE(approval_requested_at, created_at, NOW()),
    COALESCE(approval_decided_at, approval_requested_at, updated_at, NOW())
FROM offers
WHERE approval_responsible_contact_id IS NOT NULL
  AND approval_responsible_contact_id > 0
  AND approval_status IN ('requested','approved','rejected');
