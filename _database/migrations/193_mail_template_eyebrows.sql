INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('user_invitation_mail_eyebrow', 'WENZEL WeConnect', 'text', 'Badge Benutzer-Einladung', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW()),
('offer_mail_default_eyebrow', 'Angebot', 'text', 'Badge PDF senden', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW()),
('offer_mail_link_eyebrow', 'Angebotslink', 'text', 'Badge Link senden', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW()),
('offer_mail_internal_eyebrow', 'Interne Prüfung', 'text', 'Badge Intern senden', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW()),
('lead_mail_internal_eyebrow', 'Lead', 'text', 'Badge Lead intern senden', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW()),
('lead_responsible_update_eyebrow', 'Lead Update', 'text', 'Badge Lead-Neuerung', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW()),
('lead_introduction_eyebrow', 'Vorstellung', 'text', 'Badge Vorstellung Kundenkontakt', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW()),
('spot_price_request_mail_eyebrow', 'Preisanfrage', 'text', 'Badge Tagespreis-Preisanfrage', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW()),
('public_request_internal_mail_eyebrow', '{request.token}', 'text', 'Badge Formular intern', 'Badge im Mailkopf für diese Vorlage.', 1, NOW(), NOW()),
('public_request_customer_mail_eyebrow', 'Referenz {request.token}', 'text', 'Badge Formular Kundenbestätigung', 'Badge im Mailkopf für diese Vorlage.', 1, NOW(), NOW()),
('offer_customer_reminder_eyebrow', 'Reminder', 'text', 'Badge Kunden-Reminder', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW()),
('offer_sales_reminder_eyebrow', 'Außendienst', 'text', 'Badge Außendienst-Reminder', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW()),
('offer_approval_request_eyebrow', 'Freigabe', 'text', 'Badge Freigabeanforderung', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW()),
('offer_approval_granted_eyebrow', 'Freigabe erteilt', 'text', 'Badge Freigabe erteilt', 'Badge im allgemeinen Mailrahmen für diese Vorlage.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
