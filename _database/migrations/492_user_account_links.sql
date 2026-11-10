-- Nutzerauftrag 09.11.2026: Verknüpfte Mandantenkonten.
-- Zweck: Eine Person mit eigenen Benutzerkonten in mehreren Mandanten (z. B. Wenzel und WeCombi)
-- verknüpft diese Konten selbst und wechselt über die Kopfzeile zwischen den Mandantendomains.
-- Die Verknüpfung gewährt keinen Zugang: Jedes Konto meldet sich auf seiner Domain eigenständig an
-- (Kennwort/Microsoft, MFA, Geräteprüfung). Abmelden beendet auch die Sitzungen der verknüpften Konten
-- (users.account_link_logout_at, Vergleich mit dem Anmeldezeitpunkt der Sitzung).
-- Auswirkung auf Bestandsdaten: keine. Nur neue Tabellen und eine neue, leere (NULL) Spalte in users.
-- Wiederholbar: CREATE TABLE IF NOT EXISTS / ADD COLUMN IF NOT EXISTS.

CREATE TABLE IF NOT EXISTS user_account_link_groups (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ein Konto gehört höchstens einer Gruppe an; je Gruppe höchstens ein Konto je Mandant.
CREATE TABLE IF NOT EXISTS user_account_link_members (
    user_id INT UNSIGNED NOT NULL,
    group_id INT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    linked_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_account_link_group_tenant (group_id, tenant_id),
    KEY idx_account_link_tenant (tenant_id),
    CONSTRAINT fk_account_link_member_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_account_link_member_group FOREIGN KEY (group_id) REFERENCES user_account_link_groups(id) ON DELETE CASCADE,
    CONSTRAINT fk_account_link_member_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Einmalige, kurzlebige Bestätigungsanfragen. Gespeichert wird nur der SHA-256-Hash des Codes.
CREATE TABLE IF NOT EXISTS user_account_link_requests (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    source_user_id INT UNSIGNED NOT NULL,
    source_tenant_id INT UNSIGNED NOT NULL,
    target_tenant_id INT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    expires_at DATETIME(6) NOT NULL,
    used_at DATETIME(6) NULL DEFAULT NULL,
    used_by_user_id INT UNSIGNED NULL DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_account_link_request_token (token_hash),
    KEY idx_account_link_request_source (source_user_id, created_at),
    CONSTRAINT fk_account_link_request_source FOREIGN KEY (source_user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_account_link_request_source_tenant FOREIGN KEY (source_tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    CONSTRAINT fk_account_link_request_target_tenant FOREIGN KEY (target_tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
    CONSTRAINT fk_account_link_request_used_by FOREIGN KEY (used_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Unix-Zeitstempel (Sekunden, 6 Nachkommastellen) der letzten Abmeldung über ein verknüpftes Konto.
-- Sitzungen dieses Kontos, die vorher angemeldet wurden, gelten danach als beendet.
ALTER TABLE users ADD COLUMN IF NOT EXISTS account_link_logout_at DECIMAL(17,6) NULL DEFAULT NULL;
