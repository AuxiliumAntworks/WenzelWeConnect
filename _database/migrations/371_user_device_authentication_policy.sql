-- Explicit policy: preserve mandatory external device authentication for every existing account.
-- Historical device_pairing_required=0 is deliberately not imported as an exemption.
ALTER TABLE users ADD COLUMN IF NOT EXISTS device_authentication_required TINYINT(1) NOT NULL DEFAULT 1;
