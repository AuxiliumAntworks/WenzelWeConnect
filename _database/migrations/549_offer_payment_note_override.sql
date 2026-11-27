-- Migration 549: Zusatztext der Zahlungsbedingungen je Angebot überschreiben
-- Nutzerauftrag 25.11.2026: Der Mandanten-Zusatztext (Migration 547, Zeile unter „Fakturenlauf“ in der Einleitung der
-- Jahresofferte) ist im Angebot überschreibbar. Eigene Auswahl „Mandantenstandard übernehmen / Abweichend für dieses
-- Angebot“, unabhängig von der Zahlungsübersteuerung (Migration 495). Alle Mandanten. Neue Version übernimmt, Kopie nicht.
-- payment_note_mode: 'tenant' = Mandantenstandard (bisheriges Verhalten), 'custom' = payment_note_text (NULL = keine Zeile).
-- Auswirkung auf Bestandsdaten: keine. Alle Angebote erhalten 'tenant' und geben den Mandantentext unverändert aus.
-- Bereits erzeugte PDFs und erfasste PDF-Stände bleiben unverändert.
-- Wiederholbar: ADD COLUMN IF NOT EXISTS. Nur Spalten mit Standardwert (MariaDB INSTANT), kurze Sperrwartezeit.
SET @wc_payment_note_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS payment_note_mode VARCHAR(20) NOT NULL DEFAULT 'tenant',
    ADD COLUMN IF NOT EXISTS payment_note_text VARCHAR(255) NULL DEFAULT NULL;

SET SESSION lock_wait_timeout=@wc_payment_note_lock_wait;
