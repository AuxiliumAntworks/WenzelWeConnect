-- Optionale CC- und BCC-Empfänger je Newsletter-Kampagne.

ALTER TABLE newsletter_campaigns
    ADD COLUMN cc_recipients TEXT NULL AFTER reply_to,
    ADD COLUMN bcc_recipients TEXT NULL AFTER cc_recipients;
