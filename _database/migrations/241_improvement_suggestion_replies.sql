-- Antworten der Systemadministration auf Verbesserungsvorschläge.
-- Jeder Versandversuch wird vor dem externen Mailversand angelegt und danach
-- als erfolgreich oder fehlgeschlagen protokolliert.

CREATE TABLE IF NOT EXISTS improvement_suggestion_replies (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    suggestion_id BIGINT UNSIGNED NOT NULL,
    sender_user_id INT UNSIGNED NULL,
    sender_name VARCHAR(190) NULL,
    sender_email VARCHAR(190) NULL,
    recipient_email VARCHAR(190) NOT NULL,
    subject VARCHAR(190) NOT NULL,
    body_text MEDIUMTEXT NOT NULL,
    status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    error_message TEXT NULL,
    sent_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    INDEX idx_improvement_suggestion_replies_suggestion (suggestion_id, created_at),
    INDEX idx_improvement_suggestion_replies_status (status, created_at),
    CONSTRAINT fk_improvement_suggestion_replies_suggestion
        FOREIGN KEY (suggestion_id) REFERENCES improvement_suggestions(id) ON DELETE CASCADE,
    CONSTRAINT fk_improvement_suggestion_replies_sender
        FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
