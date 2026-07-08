INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
VALUES
('user_invitation_mail_subject', 'Ihr Zugang zum Wenzel Angebots- und Kalkulationstool', 'text', 'Betreff Benutzer-Einladung', 'Variablen: {user.name}, {user.email}, {user.username}, {invite.expires_days}.', 1, NOW(), NOW()),
('user_invitation_mail_body', 'Hallo {user.name},\n\nfür Sie wurde ein Zugang zum Wenzel Angebots- und Kalkulationstool angelegt.\n\nBitte öffnen Sie folgenden Link und legen Sie Ihr Passwort fest:\n{invite.link}\n\nDer Link ist {invite.expires_days} Tage gültig.\n\nFreundliche Grüße\nWenzel Logistics', 'textarea', 'Text Benutzer-Einladung', 'Variablen: {user.name}, {user.email}, {user.username}, {invite.link}, {invite.expires_days}, {system.name}.', 1, NOW(), NOW()),
('user_invitation_expires_days', '3', 'number', 'Benutzer-Einladung gültig Tage', 'Anzahl Tage, die ein Einladungslink gültig bleibt.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    setting_type = VALUES(setting_type),
    label = VALUES(label),
    description = VALUES(description),
    is_active = 1,
    updated_at = NOW();
