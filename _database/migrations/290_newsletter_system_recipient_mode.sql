-- Systemdatensätze als eigenständige Newsletter-Empfängerquelle.

ALTER TABLE newsletter_campaigns
    MODIFY COLUMN recipient_mode ENUM('list','direct','system') NOT NULL DEFAULT 'list';
