-- Wartbare Vorlageneinstellung. NULL bewahrt den bisherigen Bausteinmodus.
SET @pdf_layout_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offer_templates
    ADD COLUMN IF NOT EXISTS pdf_cover_intro_mode VARCHAR(20) NULL,
    ALGORITHM=INPLACE, LOCK=NONE;
-- Einmalige Nutzerkonfiguration, kein Renderer-Sonderfall. Gespeicherte Änderungen
-- (einschließlich 'inherit') werden bei Wiederholung nicht überschrieben.
UPDATE offer_templates SET pdf_cover_intro_mode='separate'
WHERE pdf_layout_key='annual' AND pdf_cover_intro_mode IS NULL;
SET SESSION lock_wait_timeout = @pdf_layout_lock_wait;
