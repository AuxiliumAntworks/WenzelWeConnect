-- 521_customer_contact_additional_fields.sql
-- Nutzerauftrag 19.11.2026 (Translogica-Ansprechpartner, Entscheidungen in _docs/translogica-datenmodell.md, Abschnitt
-- „Ansprechpartner-Felder“): neue Felder der Kunden-Ansprechpartner für alle Mandanten.
-- Neu in customer_contacts:
--   email_2                    zweite E-Mail-Adresse (Translogica-Abweichung beim Auffüllen, manuell pflegbar)
--   phone_2                    zweite Telefonnummer (abweichendes Telefon/Mobil/Privat aus Translogica, manuell pflegbar)
--   phone_private              Privattelefon
--   language_code              Kontaktsprache als ISO-639-1-Code (z. B. de, en, pl)
--   is_dunning_contact         Zuständigkeit „Mahnung“
--   is_cmr_contact             Zuständigkeit „CMR-Anfrage“
--   is_payment_advice_contact  Zuständigkeit „Zahlungsavis“
-- Die Zuordnung zur Niederlassung nutzt die vorhandene Spalte customer_address_id (NULL = Hauptadresse).
-- Auswirkung auf Bestandsdaten: keine. Neue Spalten sind leer bzw. 0. Additiv, wiederholbar (IF NOT EXISTS),
-- ohne Tabellenkopie (ALGORITHM=INSTANT, Spalten am Tabellenende).
SET @wc_contact_fields_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;
ALTER TABLE customer_contacts
    ADD COLUMN IF NOT EXISTS email_2 VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS phone_2 VARCHAR(80) NULL,
    ADD COLUMN IF NOT EXISTS phone_private VARCHAR(80) NULL,
    ADD COLUMN IF NOT EXISTS language_code VARCHAR(8) NULL,
    ADD COLUMN IF NOT EXISTS is_dunning_contact TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS is_cmr_contact TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS is_payment_advice_contact TINYINT(1) NOT NULL DEFAULT 0,
    ALGORITHM=INSTANT;
SET SESSION lock_wait_timeout=@wc_contact_fields_lock_wait;
