-- v343: Reminder fuer Aussendienst nach Angebotsversand
ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS sales_reminder_days INT UNSIGNED NULL AFTER valid_until,
    ADD COLUMN IF NOT EXISTS sales_reminder_due_at DATETIME NULL AFTER sales_reminder_days,
    ADD COLUMN IF NOT EXISTS sales_reminder_sent_at DATETIME NULL AFTER sales_reminder_due_at,
    ADD COLUMN IF NOT EXISTS sales_reminder_last_error TEXT NULL AFTER sales_reminder_sent_at,
    ADD INDEX IF NOT EXISTS idx_offers_sales_reminder_due (sales_reminder_due_at, sales_reminder_sent_at);

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('offer_sales_reminder_default_days','7','number','Standard-Reminder Außendienst Tage','Wird bei neuen Angeboten übernommen; 0 deaktiviert.',1,NOW(),NOW()),
('offer_sales_reminder_subject','Reminder: Angebot {offer.number} nachfassen','text','Außendienst-Reminder Betreff','Mailbetreff für automatische Nachfass-Erinnerung.',1,NOW(),NOW()),
('offer_sales_reminder_body','Hallo {sales.name},\n\nbitte das Angebot {offer.number} für {customer.name} nachfassen.\n\nAngebot: {offer.url}\n\nFreundliche Grüße\nWenzel Kalkulation','text','Außendienst-Reminder Text','Mailtext für automatische Nachfass-Erinnerung.',1,NOW(),NOW()),
('offer_sales_reminder_cron_key','','text','Außendienst-Reminder Cron-Schlüssel','Optionaler Schlüssel für externen Cron-Aufruf /cron/sales-reminders?key=...',1,NOW(),NOW())
ON DUPLICATE KEY UPDATE updated_at=NOW();
