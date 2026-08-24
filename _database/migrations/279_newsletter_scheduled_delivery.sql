-- Newsletter-Kampagnen zeitgesteuert für die Versandqueue freigeben.

ALTER TABLE newsletter_campaigns
    ADD COLUMN IF NOT EXISTS scheduled_at DATETIME NULL AFTER queued_at,
    ADD INDEX IF NOT EXISTS idx_newsletter_campaign_schedule (status, scheduled_at, queued_at);
