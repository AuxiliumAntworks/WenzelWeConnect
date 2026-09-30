-- Separate assistant analysis from the established internal-note workflow.
-- Existing internal notes are deliberately retained for manual review.
ALTER TABLE offers ADD COLUMN IF NOT EXISTS ai_assistant_note LONGTEXT NULL;
