-- v453: Kunden- und Außendienst-Reminder getrennt steuerbar
ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS customer_reminder_days INT UNSIGNED NULL AFTER valid_until,
    ADD COLUMN IF NOT EXISTS customer_reminder_due_at DATETIME NULL AFTER customer_reminder_days,
    ADD COLUMN IF NOT EXISTS customer_reminder_sent_at DATETIME NULL AFTER customer_reminder_due_at,
    ADD COLUMN IF NOT EXISTS customer_reminder_last_error TEXT NULL AFTER customer_reminder_sent_at,
    ADD INDEX IF NOT EXISTS idx_offers_customer_reminder_due (customer_reminder_due_at, customer_reminder_sent_at);

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('offer_customer_reminder_enabled','0','boolean','Kunden-Reminder aktiv','Steuert, ob offene Angebote automatisch beim Kunden nachgefasst werden.',1,NOW(),NOW()),
('offer_customer_reminder_default_days','5','number','Standard-Reminder Kunde Tage','Wird bei neuen Angeboten übernommen; 0 deaktiviert.',1,NOW(),NOW()),
('offer_customer_reminder_repeat_days','0','number','Wiedererinnerung Kunde Tage','Nach einer gesendeten Kundenerinnerung wird nach dieser Anzahl Tage erneut erinnert. 0 deaktiviert.',1,NOW(),NOW()),
('offer_customer_reminder_subject','Erinnerung: Angebot {offer.number}','text','Kunden-Reminder Betreff','Mailbetreff für automatische Kunden-Erinnerung.',1,NOW(),NOW()),
('offer_customer_reminder_body','Sehr geehrte Damen und Herren,\n\nwir möchten Sie freundlich an unser Angebot {offer.number} erinnern.\n\nSie können das Angebot hier abrufen und bearbeiten: {offer.url}\n\nFür Rückfragen stehen wir gerne zur Verfügung.\n\nFreundliche Grüße\nWenzel Logistics','textarea','Kunden-Reminder Text','Mailtext für automatische Kunden-Erinnerung.',1,NOW(),NOW()),
('offer_sales_reminder_enabled','1','boolean','Außendienst-Reminder aktiv','Steuert, ob offene Angebote automatisch beim Außendienst nachgefasst werden.',1,NOW(),NOW())
ON DUPLICATE KEY UPDATE updated_at=NOW();
