-- Eingangsbestätigung an den Benutzer, der einen Verbesserungsvorschlag einreicht.
-- Versand und Fehler werden unabhängig von der Sysadmin-Benachrichtigung protokolliert.

ALTER TABLE improvement_suggestions
    ADD COLUMN IF NOT EXISTS confirmation_recipient VARCHAR(190) NULL AFTER notification_error,
    ADD COLUMN IF NOT EXISTS confirmation_sent_at DATETIME NULL AFTER confirmation_recipient,
    ADD COLUMN IF NOT EXISTS confirmation_error TEXT NULL AFTER confirmation_sent_at;
