-- v320 Microsoft 365 OAuth Login fuer Benutzer
-- Login ist nur fuer bereits angelegte aktive Benutzer moeglich.

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('auth_m365_enabled', '0', 'bool', 'Microsoft 365 Login aktiv', 'Aktiviert Microsoft OAuth als Loginmethode fuer bestehende Benutzer.', 1, NOW(), NOW()),
('auth_m365_client_id', '', 'text', 'Microsoft Login Client ID', 'App-Registrierung in Microsoft Entra.', 1, NOW(), NOW()),
('auth_m365_client_secret', '', 'text', 'Microsoft Login Client Secret', 'Client Secret Value, nicht Secret-ID.', 1, NOW(), NOW()),
('auth_m365_tenant_id', 'common', 'text', 'Microsoft Login Tenant ID', 'Tenant ID oder common.', 1, NOW(), NOW()),
('auth_m365_allowed_domains', '', 'text', 'Erlaubte Microsoft Login Domains', 'Kommagetrennte Domains. Leer = alle Domains, sofern User existiert.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE label=VALUES(label), description=VALUES(description), is_active=1, updated_at=NOW();

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS m365_email varchar(190) NULL AFTER email,
    ADD COLUMN IF NOT EXISTS m365_display_name varchar(190) NULL AFTER m365_email,
    ADD COLUMN IF NOT EXISTS m365_last_login_at datetime NULL AFTER last_login_at;

CREATE INDEX IF NOT EXISTS idx_users_m365_email ON users (m365_email);
