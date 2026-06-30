-- v1278: Angebote nicht hart löschen, sondern in Papierkorb verschieben.
-- Ausgeblendete Angebote bleiben technisch vollständig erhalten und können wiederhergestellt werden.

ALTER TABLE offers
  ADD COLUMN IF NOT EXISTS hidden_at DATETIME NULL AFTER updated_at,
  ADD COLUMN IF NOT EXISTS hidden_by INT UNSIGNED NULL AFTER hidden_at,
  ADD COLUMN IF NOT EXISTS hidden_reason VARCHAR(255) NULL AFTER hidden_by,
  ADD COLUMN IF NOT EXISTS restored_at DATETIME NULL AFTER hidden_reason,
  ADD COLUMN IF NOT EXISTS restored_by INT UNSIGNED NULL AFTER restored_at;

CREATE INDEX IF NOT EXISTS idx_offers_hidden_at ON offers (hidden_at);
