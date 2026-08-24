-- Offene Newsletter-Queues kontrolliert abbrechen, Versandhistorie erhalten.

ALTER TABLE newsletter_campaigns
    MODIFY COLUMN status ENUM('draft','queued','sending','sent','failed','cancelled') NOT NULL DEFAULT 'draft',
    ADD COLUMN cancelled_at DATETIME NULL AFTER sent_at,
    ADD COLUMN cancelled_by INT UNSIGNED NULL AFTER cancelled_at;

ALTER TABLE newsletter_deliveries
    MODIFY COLUMN status ENUM('pending','sending','sent','failed','suppressed','cancelled') NOT NULL DEFAULT 'pending';
