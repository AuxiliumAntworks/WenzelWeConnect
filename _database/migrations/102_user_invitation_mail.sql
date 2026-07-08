-- v448 Benutzer-Einladungsmail mit Zugang-Link

CREATE TABLE IF NOT EXISTS user_invitation_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    created_by INT UNSIGNED NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_user_invitation_tokens_hash (token_hash),
    KEY idx_user_invitation_tokens_user (user_id),
    KEY idx_user_invitation_tokens_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES
('user_invitation_mail_subject', 'Ihr Zugang zum Wenzel Angebots- und Kalkulationstool', 'text', 'Betreff Benutzer-Einladung', 'Variablen: {user.name}, {user.email}, {user.username}', 1, NOW(), NOW()),
('user_invitation_mail_body', 'Hallo {user.name},\n\nfür Sie wurde ein Zugang zum Wenzel Angebots- und Kalkulationstool angelegt.\n\nBitte öffnen Sie folgenden Link und legen Sie Ihr Passwort fest:\n{invite.link}\n\nDer Link ist {invite.expires_days} Tage gültig.\n\nFreundliche Grüße\nWenzel Logistics', 'textarea', 'Text Benutzer-Einladung', 'Variablen: {user.name}, {user.email}, {user.username}, {invite.link}, {invite.expires_days}', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE label=VALUES(label), description=VALUES(description), is_active=1, updated_at=NOW();
