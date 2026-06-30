-- v316: Microsoft Graph OAuth2 für Systemmail-Adresse
-- Voraussetzung in Microsoft Entra: Web Redirect URI /admin/settings/mail/oauth/callback

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('offer_mail_m365_client_secret', '', 'text', 'Microsoft 365 Client Secret', 'Client Secret aus Microsoft Entra für Graph OAuth.', 1, NOW(), NOW()),
('offer_mail_m365_access_token', '', 'text', 'Microsoft Graph Access Token', 'Kurzlebiges Access Token.', 1, NOW(), NOW()),
('offer_mail_m365_refresh_token', '', 'text', 'Microsoft Graph Refresh Token', 'Refresh Token für die Systemmail-Adresse.', 1, NOW(), NOW()),
('offer_mail_m365_token_expires_at', '0', 'number', 'Microsoft Graph Token läuft ab', 'Unix timestamp.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type=VALUES(setting_type),
    label=VALUES(label),
    description=VALUES(description),
    is_active=1,
    updated_at=NOW();
