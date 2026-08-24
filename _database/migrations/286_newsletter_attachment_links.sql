-- Kampagnenanhaenge wahlweise als nicht erratbare Download-Links versenden.

ALTER TABLE newsletter_campaigns
    ADD COLUMN attachments_as_links TINYINT(1) NOT NULL DEFAULT 0 AFTER content_json;

ALTER TABLE newsletter_campaign_attachments
    ADD COLUMN public_token CHAR(64) NULL AFTER storage_path;

UPDATE newsletter_campaign_attachments
SET public_token=SHA2(CONCAT(UUID(),':',id,':',RAND()),256)
WHERE public_token IS NULL OR public_token='';

ALTER TABLE newsletter_campaign_attachments
    MODIFY public_token CHAR(64) NOT NULL,
    ADD UNIQUE KEY uq_newsletter_attachment_public_token (public_token);
