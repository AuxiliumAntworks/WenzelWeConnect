-- Angebotsgültigkeit „bis auf Widerruf“ (Nutzerauftrag 06.11.2026): Widerrufsvorbehalt innerhalb der Gültigkeit.
-- Das Datum „Gültig bis“ bleibt maßgeblich; der Vorbehalt wird zusätzlich je Angebot gespeichert und je anbietendem
-- Unternehmen freigeschaltet (Checkbox anbieten, Vorbelegung, PDF-Bezeichnung und -Text). Additiv: neue Spalten mit
-- neutralen Standardwerten (0 / NULL = bisheriges Verhalten). Kein bestehender Datensatz wird inhaltlich verändert.
-- Wiederholbar.
ALTER TABLE offers ADD COLUMN IF NOT EXISTS valid_until_revocable TINYINT(1) NOT NULL DEFAULT 0 AFTER valid_until;

ALTER TABLE offer_companies ADD COLUMN IF NOT EXISTS validity_revocable_enabled TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE offer_companies ADD COLUMN IF NOT EXISTS validity_revocable_default TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE offer_companies ADD COLUMN IF NOT EXISTS validity_revocable_label VARCHAR(100) NULL;
ALTER TABLE offer_companies ADD COLUMN IF NOT EXISTS validity_revocable_text VARCHAR(255) NULL;
