ALTER TABLE offer_blocks
    ADD COLUMN IF NOT EXISTS default_page_break_before TINYINT(1) NOT NULL DEFAULT 0 AFTER default_display_number,
    ADD COLUMN IF NOT EXISTS default_page_break_after TINYINT(1) NOT NULL DEFAULT 0 AFTER default_page_break_before;

ALTER TABLE offer_block_instances
    ADD COLUMN IF NOT EXISTS page_break_before TINYINT(1) NOT NULL DEFAULT 0 AFTER page_hint,
    ADD COLUMN IF NOT EXISTS page_break_after TINYINT(1) NOT NULL DEFAULT 0 AFTER page_break_before;

UPDATE offer_blocks
SET default_page_break_before = COALESCE(default_page_break_before, 0),
    default_page_break_after = COALESCE(default_page_break_after, 0);

UPDATE offer_block_instances
SET page_break_before = COALESCE(page_break_before, 0),
    page_break_after = COALESCE(page_break_after, 0);
