-- Entwurfskampagnen kontrolliert und nachvollziehbar ausblenden.

ALTER TABLE newsletter_campaigns
    ADD COLUMN deleted_at DATETIME NULL AFTER cancelled_by,
    ADD COLUMN deleted_by INT UNSIGNED NULL AFTER deleted_at,
    ADD KEY idx_newsletter_campaign_deleted (deleted_at),
    ADD CONSTRAINT fk_newsletter_campaign_deleted_by FOREIGN KEY (deleted_by) REFERENCES users(id) ON DELETE SET NULL;
