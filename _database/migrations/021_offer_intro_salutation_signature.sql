-- Einleitungsbaustein: Kundenanrede und Wenzel-Ansprechpartner/Signatur
-- Idempotent: kann gefahrlos mehrfach ausgeführt werden.

INSERT IGNORE INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('default_wenzel_contact_id', '0', 'number', 'Standard-Wenzel-Ansprechpartner', 'Standard-Ansprechpartner für Einleitung und Signatur im Angebots-PDF', 1, NOW(), NOW());

-- Neuer Standardtext mit dynamischen Platzhaltern.
-- {{customer_salutation}} wird z.B. zu "Sehr geehrte Frau Muster,".
-- {{wenzel_signature}} wird zu Grußformel und Kontaktdaten des gewählten Wenzel-Ansprechpartners.
UPDATE offer_blocks
SET default_content = '{{customer_salutation}}

vielen Dank für Ihre Anfrage. Gerne legen wir unser Angebot wie folgt:

{{wenzel_signature}}',
    updated_at = NOW()
WHERE code = 'intro.signature'
  AND (
        default_content IS NULL
        OR TRIM(default_content) = ''
        OR TRIM(default_content) = 'Vielen Dank für Ihre Anfrage. Gerne legen wir unser Angebot wie folgt:'
      );

-- Bereits geladene Einleitungsbausteine nur dann nachziehen, wenn sie noch den alten technischen Standardtext enthalten.
UPDATE offer_block_instances
SET content = '{{customer_salutation}}

vielen Dank für Ihre Anfrage. Gerne legen wir unser Angebot wie folgt:

{{wenzel_signature}}',
    updated_at = NOW()
WHERE block_code = 'intro.signature'
  AND (
        content IS NULL
        OR TRIM(content) = ''
        OR TRIM(content) = 'Vielen Dank für Ihre Anfrage. Gerne legen wir unser Angebot wie folgt:'
      );
