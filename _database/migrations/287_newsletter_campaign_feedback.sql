-- Rueckmeldungen je Empfaenger und Kampagne dokumentieren.

ALTER TABLE newsletter_deliveries
    ADD COLUMN feedback_status VARCHAR(40) NULL AFTER error_message,
    ADD COLUMN feedback_note TEXT NULL AFTER feedback_status,
    ADD COLUMN feedback_updated_at DATETIME NULL AFTER feedback_note,
    ADD COLUMN feedback_updated_by INT UNSIGNED NULL AFTER feedback_updated_at,
    ADD KEY idx_newsletter_delivery_feedback (campaign_id,feedback_status,feedback_updated_at);
