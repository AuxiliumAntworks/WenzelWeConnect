-- Existing tenders remain unclassified until explicitly assigned.
ALTER TABLE tenders ADD COLUMN IF NOT EXISTS category_code VARCHAR(30) NULL AFTER status_code;
