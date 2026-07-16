-- Zusatzfelder der Verbesserungsvorschläge wiederholbar nachziehen.
-- Das Basisschema stammt aus Migration 215; fehlende Einzelspalten aus
-- Migration 217/218 dürfen den Formularinhalt nicht unbrauchbar machen.

ALTER TABLE improvement_suggestions
    ADD COLUMN IF NOT EXISTS referrer_url VARCHAR(2000) NULL AFTER page_path,
    ADD COLUMN IF NOT EXISTS referrer_path VARCHAR(1000) NULL AFTER referrer_url,
    ADD COLUMN IF NOT EXISTS notification_recipients VARCHAR(2000) NULL AFTER status,
    ADD COLUMN IF NOT EXISTS notification_sent_at DATETIME NULL AFTER notification_recipients,
    ADD COLUMN IF NOT EXISTS notification_error TEXT NULL AFTER notification_sent_at;
