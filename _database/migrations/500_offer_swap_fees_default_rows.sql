-- Nutzerauftrag 11.11.2026: Baustein „Tauschgebühren“ mit eigenem Preisfeld, Lademittel und Hinweis je Zeile.
-- Zweck: Der Bausteinstandard (offer_blocks, code surcharge.swap_fees) erhält die strukturierte Zeile
--        Europalette / € 3,00 (Nutzerentscheidung 11.11.2026, Freitext leer). default_content wird
--        dazu passend als Absatz „€ 3,00 pro Europalette“ geschrieben (gleicher sichtbarer Text wie bisher)
--        und mit dem Hash in default_data_json.swap_fees verknüpft.
-- Auswirkung auf Bestandsdaten: geändert wird ausschließlich dieser eine Bibliothekseintrag (vorher gesichert).
-- Bestehende Angebotsbausteine, Angebote, PDFs und Archive bleiben unverändert; deren Text wird erst beim
-- Öffnen als Zeilenvorschlag erkannt und nur durch Speichern übernommen.
-- Kompatibel mit dem bisherigen Code: der zusätzliche JSON-Schlüssel wird dort ignoriert, der Inhalt bleibt
-- ein gewöhnlicher Editor.js-Absatz.
-- Wiederholbar: aktualisiert nur, solange swap_fees im Standard noch fehlt; spätere Pflege bleibt erhalten.
UPDATE offer_blocks
SET default_content = '{"blocks":[{"type":"paragraph","data":{"text":"€ 3,00 pro Europalette"}}]}',
    default_data_json = JSON_SET(
        CASE WHEN default_data_json IS NOT NULL AND JSON_VALID(default_data_json) THEN default_data_json ELSE '{}' END,
        '$.swap_fees',
        JSON_OBJECT(
            'rows', JSON_ARRAY(JSON_OBJECT('loading_unit_code', 'EUR_120X80', 'loading_unit', 'Europalette', 'price', '3.00', 'note', '')),
            'text', '',
            'content_sha256', SHA2('{"blocks":[{"type":"paragraph","data":{"text":"€ 3,00 pro Europalette"}}]}', 256)
        )
    ),
    updated_at = NOW()
WHERE code = 'surcharge.swap_fees'
  AND (default_data_json IS NULL OR NOT JSON_VALID(default_data_json) OR JSON_EXTRACT(default_data_json, '$.swap_fees') IS NULL);
