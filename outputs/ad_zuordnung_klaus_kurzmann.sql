-- Kurzmann.csv: 20 Firmenzeilen mit 20 unterschiedlichen UIDs.
-- Ziel: Klaus Kurzmann, wenzel_contacts.id = 14.
-- Komplett in EINER Verbindung zur WeConnect-Datenbank ausführen.
-- Überschreibt auch bereits belegte Unternehmens-Außendienstzuordnungen.
-- Keine Änderungen an Angeboten oder anderen Unternehmensfeldern.
-- Abgleich ausschließlich CSV-Registernummer gegen customers.uid_number.
-- Groß-/Kleinschreibung, Trennzeichen und HTML-codierte Leerzeichen
-- (z. B. &#x20;, &#32;, &nbsp;) werden auf BEIDEN Seiten normalisiert.
-- REGEXP_REPLACE benoetigt MariaDB 10.x oder MySQL 8.x.
-- ALLE Kunden mit passender UID werden zugeordnet, auch UID-Mehrfachtreffer.
-- Leere UIDs werden niemals abgeglichen.
-- Die SELECT-Ausgaben enthalten Vorschau, Ausnahmen und Abschlusskontrolle.
SET NAMES utf8mb4;
DROP TEMPORARY TABLE IF EXISTS tmp_ad_source;
DROP TEMPORARY TABLE IF EXISTS tmp_ad_match;
CREATE TEMPORARY TABLE tmp_ad_source (
    row_no INT PRIMARY KEY,
    company VARCHAR(255), registry VARCHAR(100)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
INSERT INTO tmp_ad_source (row_no, company, registry) VALUES
(1, CONVERT(X'416c7465737365205a69676172657474656e68c3bc6c6c656e65727a657567756e6720756e6420506170696572766572617262656974756e6720476573656c6c736368616674206d2e622e482e' USING utf8mb4), CONVERT(X'4154553336383335343033' USING utf8mb4)),
(2, CONVERT(X'426f686e656e204c6f67697374696b20476d6248202620436f2e204b47' USING utf8mb4), CONVERT(X'4445313139313134343539' USING utf8mb4)),
(3, CONVERT(X'4272656974656e66656c64204564656c737461686c204147' USING utf8mb4), CONVERT(X'4154553330313831333038' USING utf8mb4)),
(4, CONVERT(X'43617267696c6c20506f6c616e642053702e7a206f2e6f' USING utf8mb4), CONVERT(X'504c35323532333933333332' USING utf8mb4)),
(5, CONVERT(X'4372697374616c6c6f20476c617320476d6248' USING utf8mb4), CONVERT(X'4154553632333139363138' USING utf8mb4)),
(6, CONVERT(X'4772696c6c6f2d5765726b65204147' USING utf8mb4), CONVERT(X'4445383131313636383430' USING utf8mb4)),
(7, CONVERT(X'4d41474e4120535445595220466168727a657567746563686e696b20476d6248202620436f204b47' USING utf8mb4), CONVERT(X'4154553438313933333036' USING utf8mb4)),
(8, CONVERT(X'4e6f726963612054696d62657220566572747269656220476d6248' USING utf8mb4), CONVERT(X'4154553437363131323034' USING utf8mb4)),
(9, CONVERT(X'4e6f76656c697320446575747363686c616e6420476d6248' USING utf8mb4), CONVERT(X'4445313133383235373633' USING utf8mb4)),
(10, CONVERT(X'4e6f76656c6973204974616c696120537061' USING utf8mb4), CONVERT(X'49543034353938343630393634' USING utf8mb4)),
(11, CONVERT(X'4f57494d20476d6248202620436f2e204b47' USING utf8mb4), CONVERT(X'4445383134353238363132' USING utf8mb4)),
(12, CONVERT(X'5041535441205a41524120532e502e412e' USING utf8mb4), CONVERT(X'49543033333638373030323630' USING utf8mb4)),
(13, CONVERT(X'50656e6767204175737472696120476d6248' USING utf8mb4), CONVERT(X'4154553633353435313539' USING utf8mb4)),
(14, CONVERT(X'526162656e204c6f67697374696373204175737472696120476d6248' USING utf8mb4), CONVERT(X'4154553734393638343033' USING utf8mb4)),
(15, CONVERT(X'5341535520427261737365726965204368616d7069676e65756c6c6573' USING utf8mb4), CONVERT(X'46523135343932393538323639' USING utf8mb4)),
(16, CONVERT(X'546563686e6f436172676f204c6f67697374696b20476d6248202620436f204b47' USING utf8mb4), CONVERT(X'4445383131313432333338' USING utf8mb4)),
(17, CONVERT(X'56434c20526f6164205472616e73706f727420422e562e' USING utf8mb4), CONVERT(X'4e4c383230303839393136423031' USING utf8mb4)),
(18, CONVERT(X'5745434f4d424920494e5445524d4f44414c20476d6248' USING utf8mb4), CONVERT(X'4154553638313437333338' USING utf8mb4)),
(19, CONVERT(X'576f6c6672616d204265726762617520262048c3bc7474656e204147' USING utf8mb4), CONVERT(X'4154553436323534313030' USING utf8mb4)),
(20, CONVERT(X'5a656c6c73746f66662050c3b66c73204147' USING utf8mb4), CONVERT(X'4154553530363638303034' USING utf8mb4));

CREATE TEMPORARY TABLE tmp_ad_match (
    row_no INT, customer_id INT UNSIGNED,
    PRIMARY KEY (row_no, customer_id)
);

START TRANSACTION;
-- Sperrt Zielkontakt; die UPDATE-Abfrage prüft Name und aktiven Außendienst.
SELECT id, name, is_active, is_sales FROM wenzel_contacts WHERE id = 14 FOR UPDATE;

-- Klaus Kurzmann ist aktiv, bislang aber nicht fuer Aussendienst freigegeben.
-- Nur die zusaetzliche Kontaktfreigabe setzen; Bereichsleitung bleibt erhalten.
UPDATE wenzel_contacts
SET is_sales = 1
WHERE id = 14 AND is_active = 1
    AND BINARY TRIM(name) = BINARY 'Klaus Kurzmann'
    AND (is_sales IS NULL OR is_sales <> 1);


INSERT IGNORE INTO tmp_ad_match
SELECT s.row_no, c.id
FROM tmp_ad_source s JOIN customers c
    ON REGEXP_REPLACE(REGEXP_REPLACE(REPLACE(UPPER(COALESCE(c.uid_number, '')), '&AMP;', '&'), '&(#X0*(20|A0|9|A|D)|#0*(32|160|9|10|13)|NBSP);', ''), '[^A-Z0-9]', '') <> ''
    AND REGEXP_REPLACE(REGEXP_REPLACE(REPLACE(UPPER(COALESCE(c.uid_number, '')), '&AMP;', '&'), '&(#X0*(20|A0|9|A|D)|#0*(32|160|9|10|13)|NBSP);', ''), '[^A-Z0-9]', '') = REGEXP_REPLACE(REGEXP_REPLACE(REPLACE(UPPER(COALESCE(s.registry, '')), '&AMP;', '&'), '&(#X0*(20|A0|9|A|D)|#0*(32|160|9|10|13)|NBSP);', ''), '[^A-Z0-9]', '');

-- Vorschau: ALLE UID-Treffer einschließlich bisherigem Außendienst.
SELECT s.row_no, s.company AS csv_firma, c.id, c.name,
    c.default_sales_contact_id AS bisheriger_aussendienst, 14 AS neuer_aussendienst
FROM tmp_ad_source s JOIN tmp_ad_match m ON m.row_no = s.row_no
JOIN customers c ON c.id = m.customer_id
ORDER BY s.row_no, c.id;

-- Ausnahmen müssen separat geklärt werden; keine automatische Neuanlage.
SELECT s.row_no, s.company, s.registry AS uid,
    CASE WHEN REGEXP_REPLACE(REGEXP_REPLACE(REPLACE(UPPER(COALESCE(s.registry, '')), '&AMP;', '&'), '&(#X0*(20|A0|9|A|D)|#0*(32|160|9|10|13)|NBSP);', ''), '[^A-Z0-9]', '') = '' THEN 'UID fehlt in CSV'
         ELSE 'UID nicht gefunden' END AS status
FROM tmp_ad_source s LEFT JOIN tmp_ad_match m ON m.row_no = s.row_no
WHERE m.row_no IS NULL ORDER BY s.row_no;

UPDATE customers c
JOIN tmp_ad_match m ON m.customer_id = c.id
JOIN tmp_ad_source s ON s.row_no = m.row_no
JOIN wenzel_contacts w ON w.id = 14 AND w.is_active = 1 AND w.is_sales = 1
    AND BINARY TRIM(w.name) = BINARY 'Klaus Kurzmann'
SET c.default_sales_contact_id = w.id
WHERE (c.default_sales_contact_id IS NULL OR c.default_sales_contact_id <> w.id)
    AND REGEXP_REPLACE(REGEXP_REPLACE(REPLACE(UPPER(COALESCE(c.uid_number, '')), '&AMP;', '&'), '&(#X0*(20|A0|9|A|D)|#0*(32|160|9|10|13)|NBSP);', ''), '[^A-Z0-9]', '') <> ''
    AND REGEXP_REPLACE(REGEXP_REPLACE(REPLACE(UPPER(COALESCE(c.uid_number, '')), '&AMP;', '&'), '&(#X0*(20|A0|9|A|D)|#0*(32|160|9|10|13)|NBSP);', ''), '[^A-Z0-9]', '') = REGEXP_REPLACE(REGEXP_REPLACE(REPLACE(UPPER(COALESCE(s.registry, '')), '&AMP;', '&'), '&(#X0*(20|A0|9|A|D)|#0*(32|160|9|10|13)|NBSP);', ''), '[^A-Z0-9]', '');
SELECT ROW_COUNT() AS geaenderte_unternehmen;

SELECT COUNT(DISTINCT c.id) AS gefundene_unternehmen,
    COUNT(DISTINCT CASE WHEN c.default_sales_contact_id = 14 THEN c.id END) AS zugeordnet,
    COUNT(DISTINCT CASE WHEN c.default_sales_contact_id IS NULL
        OR c.default_sales_contact_id <> 14 THEN c.id END) AS nicht_zugeordnet
FROM tmp_ad_match m JOIN customers c ON c.id = m.customer_id;
COMMIT;

DROP TEMPORARY TABLE tmp_ad_match;
DROP TEMPORARY TABLE tmp_ad_source;
