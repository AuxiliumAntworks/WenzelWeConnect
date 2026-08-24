-- Der Abschluss wird kampagnenbezogen im festen Signaturbaustein gepflegt.

ALTER TABLE newsletter_campaigns
    ADD COLUMN IF NOT EXISTS sender_mode ENUM('user','contact','weconnect') NOT NULL DEFAULT 'weconnect' AFTER reply_to,
    ADD COLUMN IF NOT EXISTS sender_user_id INT UNSIGNED NULL AFTER sender_mode,
    ADD COLUMN IF NOT EXISTS sender_contact_id INT UNSIGNED NULL AFTER sender_user_id,
    ADD COLUMN IF NOT EXISTS sender_snapshot_json LONGTEXT NULL AFTER sender_contact_id;

UPDATE offer_settings
SET setting_value='',
    description='Optionaler zentraler Zusatz unterhalb des kampagnenbezogenen Signaturbausteins.',
    updated_at=NOW()
WHERE setting_key='newsletter_info_footer_text'
  AND setting_value='Freundliche Grüße\nWenzel Logistics';
