-- Nutzerauftrag 14.10.2026: ausschließlich Jahresofferte. Andere Vorlagen bleiben NULL.
SET @cover_layout_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offer_templates
    ADD COLUMN IF NOT EXISTS pdf_cover_layout_json LONGTEXT NULL,
    ALGORITHM=INPLACE, LOCK=NONE;
-- Nur bislang nicht konfigurierte Jahresprofile initialisieren. Eigene Werte erhalten.
UPDATE offer_templates
SET pdf_cover_layout_json='{"layout":"stacked","left_mm":20,"top_mm":15,"title_gap_mm":50,"recipient_gap_mm":50}'
WHERE pdf_layout_key='annual' AND pdf_cover_layout_json IS NULL;
SET SESSION lock_wait_timeout = @cover_layout_lock_wait;
