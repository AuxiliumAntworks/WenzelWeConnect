-- v1336: Automatische Benachrichtigung nach erteilter Angebotsfreigabe
-- Idempotent: bestehende individuell gepflegte Vorlagen werden nicht überschrieben.

INSERT INTO offer_settings
    (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
    (
        'offer_approval_granted_subject',
        'Freigabe erteilt: Angebot {offer.number}',
        'text',
        'Freigabe erteilt Betreff',
        'Mailbetreff nach erteilter Angebotsfreigabe.',
        1,
        NOW(),
        NOW()
    ),
    (
        'offer_approval_granted_body',
        'Hallo,\n\ndas Angebot {offer.number} wurde freigegeben und kann nun an den Kunden versendet werden.\n\nKunde: {customer.name}\nAngebot: {offer.title}\nFreigegeben von: {approval.approved_by.name}\n\nFreigabekommentar:\n{approval.note}\n\nAngebot und Freigabe öffnen:\n{approval.url}\n\nFreundliche Grüße\nWenzel WeConnect',
        'textarea',
        'Freigabe erteilt Text',
        'Automatische Mail an Anforderer und zugeordneten Außendienst.',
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
