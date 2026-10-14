-- Additive optional date, no historical backfill. Deploy complete files before running.
SET @intro_layout_lock_wait = @@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout = 5;
ALTER TABLE offers ADD COLUMN IF NOT EXISTS valid_from DATE NULL, ALGORITHM=INPLACE, LOCK=NONE;
ALTER TABLE offer_templates ADD COLUMN IF NOT EXISTS pdf_intro_layout_json LONGTEXT NULL, ALGORITHM=INPLACE, LOCK=NONE;
-- Initial user configuration only. Daily and existing saved choices remain unchanged.
UPDATE offer_templates SET pdf_intro_layout_json='{"layout":"metadata","text_gap_mm":50}'
WHERE pdf_layout_key='annual' AND pdf_intro_layout_json IS NULL;
SET SESSION lock_wait_timeout = @intro_layout_lock_wait;
