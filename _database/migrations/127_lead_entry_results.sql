-- v1090: Ergebnis und Wiedervorlage je Bearbeitungsverlaufseintrag
ALTER TABLE lead_entries
    ADD COLUMN IF NOT EXISTS result_code VARCHAR(40) NULL AFTER entry_text,
    ADD COLUMN IF NOT EXISTS follow_up_at DATETIME NULL AFTER result_code;
