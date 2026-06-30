ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS delivered_at DATETIME NULL AFTER sent_at,
    ADD INDEX IF NOT EXISTS idx_offers_delivered_at (delivered_at);

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('offer_sales_reminder_repeat_days','0','number','Wiedererinnerung Außendienst Tage','Nach einer gesendeten Erinnerung wird nach dieser Anzahl Tage erneut erinnert. 0 deaktiviert.',1,NOW(),NOW())
ON DUPLICATE KEY UPDATE label=VALUES(label), description=VALUES(description), updated_at=NOW();
