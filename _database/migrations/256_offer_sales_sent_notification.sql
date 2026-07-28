-- Automatische Information des zugeordneten Außendienstes nach Kundenversand.
-- Idempotent: individuell gepflegte Texte werden nicht überschrieben.

INSERT INTO offer_settings
    (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
    (
        'offer_sales_sent_notice_subject',
        'Angebot versendet: {offer.number} · {customer.name}',
        'text',
        'Außendienst nach Versand Betreff',
        'Betreff der automatischen Information an den zugeordneten Außendienst.',
        1,
        NOW(),
        NOW()
    ),
    (
        'offer_sales_sent_notice_body',
        'Hallo {sales.name},\n\ndas Angebot {offer.number} wurde soeben an den Kunden versendet.\n\nKunde: {customer.name}\nEmpfänger: {mail.to}\nVersendet von: {user.name}\n\nAngebot öffnen:\n{offer.admin_url}\n\nFreundliche Grüße\nWenzel WeConnect',
        'textarea',
        'Außendienst nach Versand Nachricht',
        'Automatische Information nach erfolgreichem PDF- oder Linkversand an den Kunden.',
        1,
        NOW(),
        NOW()
    ),
    (
        'offer_sales_sent_notice_eyebrow',
        'Angebot versendet',
        'text',
        'Badge Außendienst nach Versand',
        'Kopfzeile der automatischen Außendienst-Information.',
        1,
        NOW(),
        NOW()
    )
ON DUPLICATE KEY UPDATE
    setting_type=VALUES(setting_type),
    label=VALUES(label),
    description=VALUES(description),
    is_active=1,
    updated_at=NOW();
