-- 525_translogica_match_code.sql
-- Nutzerauftrag 19.11.2026 (Translogica-Abgleich, Regel „Schreibweise VIES + Auffüllen“, Nachtrag „Matchcode auch
-- übernehmen“): Der Translogica-Matchcode (Address.MatchCode, je Adresse, firmenübergreifend, max. 150 Zeichen belegt,
-- Feldlänge 150) wird in WeConnect je Adresse gespeichert – an der Hauptadresse (customers) und an jeder Niederlassung
-- (customer_addresses). Für alle Mandanten. Nur lesend angezeigt; befüllt ausschließlich der Translogica-Abgleich.
-- Auswirkung auf Bestandsdaten: keine. Neue Spalten sind leer (NULL). Additiv, wiederholbar (IF NOT EXISTS),
-- ohne Tabellenkopie (ALGORITHM=INSTANT, Spalte am Tabellenende).
SET @wc_tl_match_code_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;
ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS tl_match_code VARCHAR(150) NULL,
    ALGORITHM=INSTANT;
ALTER TABLE customer_addresses
    ADD COLUMN IF NOT EXISTS tl_match_code VARCHAR(150) NULL,
    ALGORITHM=INSTANT;
SET SESSION lock_wait_timeout=@wc_tl_match_code_lock_wait;
