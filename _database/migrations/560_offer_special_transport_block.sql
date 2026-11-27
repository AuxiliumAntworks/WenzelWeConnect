-- 560_offer_special_transport_block.sql
-- Nutzerauftrag 26.11.2026: neuer Angebotsbaustein „Projekt- u. Sondertransporte“ (Vorlage „Angebot Sonder.docx“).
-- Entscheidungen 26.11.2026: für alle Mandanten (Bausteine und Strukturregeln sind global), eigener nummerierter
-- Strukturbereich unter „Logistik-Bausteine“ (direkt nach Seefracht: deren tatsächliche Sortierung + 5, ohne
-- Seefracht-Regel 165; unter Einstellungen → Angebotsstruktur änderbar), Katalog „In der Frachtpauschale inkludiert / nicht inkludiert“ global in der Bausteinvorlage mit den
-- Grundwerten aus „Angebot Sonder.docx“ (Tippfehler korrigiert).
-- Auswirkung auf Bestandsdaten: keine. Es werden nur fehlende Einträge angelegt (Kategorie, Strukturregel, Baustein,
-- Sparte Straße); vorhandene Einträge mit gleichem Code bleiben unverändert. Wiederholbar.
SET @wc_special_transport_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

INSERT IGNORE INTO offer_block_categories
    (code, name, description, sort_order, is_active, created_at, updated_at)
VALUES
    ('special_transport', 'Projekt- u. Sondertransporte', 'Schwer- und Sondertransporte mit Eckdaten, Transportgut, Preis und Leistungsumfang.', 39, 1, NOW(), NOW());

INSERT INTO offer_structure_rules
    (area_key, label, parent_key, sort_order, numbering_enabled, is_superblock, is_active, created_at, updated_at)
SELECT 'special_transport', 'Projekt- u. Sondertransporte', 'logistics_container',
       COALESCE((SELECT r.sort_order + 5 FROM offer_structure_rules r WHERE r.area_key='sea' LIMIT 1), 165), 1, 0, 1, NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM offer_structure_rules WHERE area_key='special_transport');

INSERT INTO offer_blocks
    (category_id, code, name, description, block_type, group_code, structure_area_key, sector_code,
     default_display_number, default_title, default_content, default_text_align, default_data_json, config_json,
     is_required, is_repeatable, sort_order, is_active, created_at, updated_at)
SELECT
    c.id,
    'special.transport',
    'Projekt- u. Sondertransporte',
    'Schwer- und Sondertransporte: je Transport Lade-/Entladestelle, Daten, Genehmigungsdauer, Transportgut und Preis; Punkte „In der Frachtpauschale inkludiert / nicht inkludiert“.',
    'custom', 'logistics_services', 'special_transport', 'road',
    '', 'Projekt- u. Sondertransporte', '', 'left',
    '{"editor":"special_transport","text_align":"left","page_break_mode":"none","keep_together":false,"special_transport":{"catalog":{"included":[{"code":"special_trailer","text":"Transporte auf Spezialaufliegern","has_value":false,"value":"","enabled":true},{"code":"cmr_liability","text":"Versicherungstransporthaftung bis zu einem Wert von 8,33 SZR/kg nach den Bedingungen der CMR-Konvention","has_value":false,"value":"","enabled":true},{"code":"load_securing","text":"Sicherung (Befestigung) der Ware auf dem Auflieger (mit Ketten, Spanngurten usw.)","has_value":false,"value":"","enabled":true},{"code":"permits","text":"Genehmigungen","has_value":false,"value":"","enabled":true},{"code":"civil_escort","text":"Zivilbegleitung","has_value":false,"value":"","enabled":true},{"code":"waiting_time","text":"Standzeiten an der Lade-/Entladestelle sowie an der Grenze bis zu 2 Std. frei","has_value":false,"value":"","enabled":true}],"excluded":[{"code":"vat","text":"MwSt.","has_value":false,"value":"","enabled":true},{"code":"loading","text":"Verladung / Entladung","has_value":false,"value":"","enabled":true},{"code":"delay","text":"Verspätung bei der Be-/Entladung, die nicht in unserem Ermessen lag","has_value":false,"value":"","enabled":true},{"code":"demurrage","text":"Standgeld","has_value":true,"value":"je angefangene Stunde € …,-- bzw. max. € …,-- je Tag und Fahrzeug","enabled":true},{"code":"cargo_insurance","text":"Zusätzliche Versicherung der Ware bis zum Gesamtwert der Ware (Cargo-Versicherung)","has_value":false,"value":"","enabled":true},{"code":"transport_insurance","text":"Transportversicherung, falls von Ihnen gewünscht","has_value":false,"value":"","enabled":true},{"code":"packaging","text":"Vorbereitung und Verpackung der Ware für den Transport (inkl. zusätzlicher Unterleghölzer, Metallkonstruktionen, Schutz der scharfen Kanten der Ware)","has_value":false,"value":"","enabled":true},{"code":"weather_protection","text":"Für den 100%igen Schutz der Ware vor jeglichen Wetterverhältnissen und Verschmutzungen ist es notwendig, die Ware vorher komplett in PVC-Folie einzuwickeln und erst danach mit einer Überwurfplane zu bedecken.","has_value":false,"value":"","enabled":true},{"code":"tarpaulin","text":"Bedeckung einer Überwurfplane","has_value":true,"value":"€ …","enabled":true},{"code":"route_change","text":"Änderung der Route durch den Besteller (wie z. B. Entladeort, Verzollung usw.)","has_value":false,"value":"","enabled":true},{"code":"traffic_measures","text":"Verkehrslenkende Maßnahmen (zusätzliche Arbeiten auf den Trassen, Anhebungen von Drähten, Änderung bzw. Erweiterung der Route wegen Straßenarbeiten, Sperrung, Stau), Statik, Streckenprüfung, TÜV","has_value":false,"value":"","enabled":true},{"code":"police_escort","text":"Polizeibegleitung und zusätzlich BF4-, BF3-, BF2-Begleitung in Deutschland, insofern es durch die Genehmigung verlangt wird (Polizeikosten werden mit + 5 % Gebühr abgerechnet)","has_value":false,"value":"","enabled":true},{"code":"customs","text":"Kosten Einfuhr/Ausfuhr, Verzollung, T1, T2, ATA-Dokument, Garantiebezahlung an den Grenzen im Falle eines hohen Warenwertes","has_value":false,"value":"","enabled":true},{"code":"port_costs","text":"Hafenkosten (Kosten des Hafens, Speditionskosten und Manipulationskosten im Hafen)","has_value":false,"value":"","enabled":true}]}}}',
    '{"editor":"special_transport"}',
    0, 1, 165, 1, NOW(), NOW()
FROM offer_block_categories c
WHERE c.code='special_transport'
  AND NOT EXISTS (SELECT 1 FROM offer_blocks WHERE code='special.transport')
LIMIT 1;

INSERT IGNORE INTO offer_block_sector_map
    (block_id, sector_code, sort_order, created_at, updated_at)
SELECT id, 'road', 10, NOW(), NOW()
FROM offer_blocks
WHERE code='special.transport';

SET SESSION lock_wait_timeout=@wc_special_transport_lock_wait;
