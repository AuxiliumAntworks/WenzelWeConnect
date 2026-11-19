-- 522_customer_contact_function_mailbox.sql
-- Nutzerauftrag 19.11.2026 (Translogica-Ansprechpartner ohne Namen, Entscheidungen in _docs/translogica-datenmodell.md,
-- Abschnitt „Funktionspostfach“): Kunden-Ansprechpartner können als Funktionspostfach (z. B. „Rechnungen, Mahnung“)
-- gekennzeichnet werden; dann sind Anrede und Name nicht erforderlich, angezeigt wird die Bezeichnung. Alle Mandanten.
-- Neu in customer_contacts:
--   is_function_mailbox  1 = Funktionspostfach (nicht in den Kontaktauswahlen bei Leads und Angeboten, als Mail-Empfänger
--                        mit Anrede „Sehr geehrte Damen und Herren“)
--   function_label       Bezeichnung des Funktionspostfachs
-- Auswirkung auf Bestandsdaten: keine. Alle bestehenden Kontakte bleiben Personen (0, Bezeichnung leer).
-- Additiv, wiederholbar (IF NOT EXISTS), ohne Tabellenkopie (ALGORITHM=INSTANT, Spalten am Tabellenende).
SET @wc_contact_function_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;
ALTER TABLE customer_contacts
    ADD COLUMN IF NOT EXISTS is_function_mailbox TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS function_label VARCHAR(190) NULL,
    ALGORITHM=INSTANT;
SET SESSION lock_wait_timeout=@wc_contact_function_lock_wait;
