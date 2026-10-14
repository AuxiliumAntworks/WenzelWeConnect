-- Nutzerauftrag 13.10.2026: ausgeschriebene Transportarten, alle PDF-Vorlagen eingeschlossen.
-- Nur aktuelle Kataloganzeigen; keine Angebotsinstanzen, Tarife, Freitexte/JSON, Archive oder Auditdaten.
-- IDs, technische Codes, Zuordnungen und Rechte bleiben unverändert.
-- Vorher Metadaten sichern. Transaktional und wiederholbar; Kollisionen nicht ignorieren.
-- STRICT_ALL_TABLES verhindert Abschneiden längerer Namen, auch bei nicht strengem Servermodus.
SET @load_labels_previous_sql_mode = @@SESSION.sql_mode;
SET SESSION sql_mode = CONCAT_WS(',', @@SESSION.sql_mode, 'STRICT_ALL_TABLES');
START TRANSACTION;

UPDATE offer_service_categories
SET name = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(name, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung'),
    description = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(description, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung')
WHERE name REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])' OR description REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])';

UPDATE offer_block_categories
SET name = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(name, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung'),
    description = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(description, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung')
WHERE name REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])' OR description REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])';

UPDATE offer_blocks
SET name = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(name, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung'),
    description = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(description, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung'),
    default_title = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(default_title, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung')
WHERE name REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])' OR description REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])' OR default_title REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])';

UPDATE offer_block_groups
SET name = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(name, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung')
WHERE name REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])';

UPDATE offer_block_sectors
SET name = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(name, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung')
WHERE name REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])';

UPDATE wenzel_contact_areas
SET name = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(name, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung')
WHERE name REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])';

UPDATE wenzel_contact_departments
SET name = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(name, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung')
WHERE name REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])';

UPDATE offer_settings
SET label = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(label, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung'),
    description = REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(REGEXP_REPLACE(description, '(?-i)(?<![[:alnum:]_])(?:FTL[[:space:]]*/[[:space:]]*Komplettladung|FTL-Komplettladung|FTL-Ladung)(?![[:alnum:]_])', 'Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*Teilladung)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:LTL[[:space:]]*/[[:space:]]*FTL)(?![[:alnum:]_])', 'Teil- und Komplettladung'), '(?-i)(?<![[:alnum:]_])(?:LTL)(?![[:alnum:]_])', 'Teilladung'), '(?-i)(?<![[:alnum:]_])(?:FTL)(?![[:alnum:]_])', 'Komplettladung')
WHERE label REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])' OR description REGEXP '(?-i)(?<![[:alnum:]_])(?:LTL|FTL)(?![[:alnum:]_])';

COMMIT;
SET SESSION sql_mode = @load_labels_previous_sql_mode;
