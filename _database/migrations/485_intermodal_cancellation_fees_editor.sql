-- „Stornogebühren Intermodal“: Standard-Editor statt Editortyp „Tabelle“ (Nutzerentscheidung 05.11.2026).
-- Zeilen mit „|“ werden im PDF automatisch als Tabelle ausgegeben (OfferMiniTableRenderer).
-- Übernahme der bereits gepflegten Tabellenzeilen als Editor-Absätze „Zelle | Zelle“, angehängt an den
-- vorhandenen Editor-Inhalt: in der Bausteinvorbelegung und in allen Instanzen dieses Bausteins
-- (Freigabe für Angebot 702 / Baustein 12349 am 05.11.2026). Tabellenwerte in data_json bleiben für einen
-- Rückweg erhalten. Wiederholbar: wirkt nur, solange der Baustein noch den Editortyp „table“ hat.
SET @wc_storno_editor_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

-- 1) Instanzen (vor dem Baustein, da die Bedingung am Editortyp des Bausteins hängt).
UPDATE offer_block_instances i
JOIN offer_blocks b ON b.id=i.block_id
JOIN (
    SELECT x.id, JSON_ARRAYAGG(JSON_OBJECT('type','paragraph','data',JSON_OBJECT('text',x.line)) ORDER BY x.ord) AS paras
    FROM (
        SELECT i2.id, r.ord,
               GROUP_CONCAT(REPLACE(REPLACE(REPLACE(TRIM(c.cell),'&','&amp;'),'<','&lt;'),'>','&gt;') ORDER BY c.cord SEPARATOR ' | ') AS line
        FROM offer_block_instances i2
        JOIN offer_blocks b2 ON b2.id=i2.block_id AND b2.code='intermodal.cancellation_fees'
             AND JSON_VALUE(b2.config_json,'$.editor')='table',
        JSON_TABLE(i2.data_json,'$.table_rows[*]' COLUMNS(ord FOR ORDINALITY, rowdoc JSON PATH '$')) r,
        JSON_TABLE(r.rowdoc,'$[*]' COLUMNS(cord FOR ORDINALITY, cell VARCHAR(4000) PATH '$')) c
        GROUP BY i2.id, r.ord
    ) x
    -- Leere Zeilen auslassen, ohne die Zeile selbst zu verändern (REPLACE würde von MariaDB in die
    -- Unterabfrage verschoben und entfernte dort die Trennzeichen).
    WHERE x.line REGEXP '[^[:space:]|]'
    GROUP BY x.id
) t ON t.id=i.id
SET i.content=CONCAT('{"time":',COALESCE(JSON_VALUE(i.content,'$.time'),'0'),
                     ',"blocks":',JSON_MERGE_PRESERVE(COALESCE(JSON_QUERY(i.content,'$.blocks'),IF(TRIM(COALESCE(i.content,''))='','[]',JSON_ARRAY(JSON_OBJECT('type','paragraph','data',JSON_OBJECT('text',i.content))))),t.paras),
                     ',"version":"2.31.6"}'),
    i.data_json=JSON_SET(i.data_json,'$.editor','free_text'),
    i.updated_at=NOW()
WHERE b.code='intermodal.cancellation_fees' AND JSON_VALUE(b.config_json,'$.editor')='table';

-- 2) Bausteinvorbelegung und Editortyp.
UPDATE offer_blocks b
LEFT JOIN (
    SELECT x.id, JSON_ARRAYAGG(JSON_OBJECT('type','paragraph','data',JSON_OBJECT('text',x.line)) ORDER BY x.ord) AS paras
    FROM (
        SELECT b2.id, r.ord,
               GROUP_CONCAT(REPLACE(REPLACE(REPLACE(TRIM(c.cell),'&','&amp;'),'<','&lt;'),'>','&gt;') ORDER BY c.cord SEPARATOR ' | ') AS line
        FROM offer_blocks b2,
        JSON_TABLE(b2.default_data_json,'$.table_rows[*]' COLUMNS(ord FOR ORDINALITY, rowdoc JSON PATH '$')) r,
        JSON_TABLE(r.rowdoc,'$[*]' COLUMNS(cord FOR ORDINALITY, cell VARCHAR(4000) PATH '$')) c
        WHERE b2.code='intermodal.cancellation_fees' AND JSON_VALUE(b2.config_json,'$.editor')='table'
        GROUP BY b2.id, r.ord
    ) x
    -- Leere Zeilen auslassen, ohne die Zeile selbst zu verändern (REPLACE würde von MariaDB in die
    -- Unterabfrage verschoben und entfernte dort die Trennzeichen).
    WHERE x.line REGEXP '[^[:space:]|]'
    GROUP BY x.id
) t ON t.id=b.id
SET b.default_content=IF(t.paras IS NULL, b.default_content,
        CONCAT('{"time":',COALESCE(JSON_VALUE(b.default_content,'$.time'),'0'),
               ',"blocks":',JSON_MERGE_PRESERVE(COALESCE(JSON_QUERY(b.default_content,'$.blocks'),IF(TRIM(COALESCE(b.default_content,''))='','[]',JSON_ARRAY(JSON_OBJECT('type','paragraph','data',JSON_OBJECT('text',b.default_content))))),t.paras),
               ',"version":"2.31.6"}')),
    b.config_json='{"editor":"free_text"}',
    b.description='Stornogebühren für Intermodal-Leistungen: Text mit Editor und Variablen; Zeilen mit „|“ werden im PDF als Tabelle ausgegeben. Nur in der Leistungsgruppe Intermodal.',
    b.updated_at=NOW()
WHERE b.code='intermodal.cancellation_fees' AND JSON_VALUE(b.config_json,'$.editor')='table';

SET SESSION lock_wait_timeout=@wc_storno_editor_lock_wait;
