-- v484: Auftragsbaustein als Editorial-/Corporate-Operations-Design.
-- Texte bleiben im Baustein wartbar, QR-Ziel in Buchungskontakten.

UPDATE offer_blocks
SET default_data_json=JSON_OBJECT(
        'editor','contact_placeholder',
        'is_locked',true,
        'placeholder_source','booking_contact',
        'loaded_from_block',true,
        'booking_headline','Auftragsabwicklung',
        'booking_intro_text','Für Abrufe, Transportaufträge und Sendungsanmeldungen verwenden Sie bitte ausschließlich folgende Kontaktdaten.',
        'booking_footer_text','Diese Angaben dienen der eindeutigen und schnellen Zuordnung Ihrer Aufträge.'
    ),
    config_json=JSON_OBJECT(
        'editor','contact_placeholder',
        'locked',true,
        'source','booking_contact',
        'placeholder_source','booking_contact',
        'texts_from_block',true,
        'qr_prepared',true,
        'design','editorial_corporate_operations'
    ),
    updated_at=NOW()
WHERE code='wenzel.booking_contact_placeholder';
