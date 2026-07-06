SET @cooperation_intro_template = 'Sehr geehrte Damen und Herren,\n\nauf Basis des angenommenen Angebots {offer_number} halten wir die nachfolgende Kooperationsvereinbarung fest. Die Leistungen, Konditionen und Rahmenbedingungen ergeben sich aus den folgenden Vereinbarungsbestandteilen.';

UPDATE offer_blocks
SET default_data_json = JSON_SET(COALESCE(default_data_json, JSON_OBJECT()), '$.cooperation_intro_template', @cooperation_intro_template),
    updated_at = NOW()
WHERE code = 'intro.signature'
  AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(default_data_json, '$.cooperation_intro_template')), '') = '';
