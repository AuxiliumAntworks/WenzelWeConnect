-- 511_budget_help_document.sql
-- Nutzerauftrag 18.11.2026: eigenes Hilfedokument für den Bereich Controlling → Budgetplanung, das der
-- Controller selbst mit Editor (Jodit, Text und Bilder, Variablenauswahl) pflegt und das in die
-- Hilfeseiten einfließt. Nutzerentscheidungen 18.11.2026: ein Dokument je Mandant für den ganzen
-- Budgetbereich, Bearbeiten mit budget.manage, sichtbar für alle mit Budgetzugriff, Startinhalt leer.
-- Neue Tabellen: budget_help_documents (ein Dokument je Mandant) und budget_help_images (hochgeladene
-- Bilder je Mandant; Dateien unter storage/budget-help-images/<Mandant>/).
-- Auswirkung auf Bestandsdaten: keine. Rein additiv, es wird kein Datensatz angelegt oder geändert.
-- Verträglich mit dem bisherigen Code (kennt die Tabellen nicht). Wiederholbar (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS budget_help_documents (
    tenant_id INT UNSIGNED NOT NULL,
    body_html MEDIUMTEXT NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 0,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (tenant_id),
    CONSTRAINT fk_budget_help_documents_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS budget_help_images (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    uploaded_by INT UNSIGNED NOT NULL,
    draft_key CHAR(32) NOT NULL,
    storage_name VARCHAR(80) NOT NULL,
    mime_type VARCHAR(40) NOT NULL,
    size_bytes INT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    attached_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_budget_help_images_storage (storage_name),
    KEY idx_budget_help_images_draft (tenant_id, uploaded_by, draft_key),
    CONSTRAINT fk_budget_help_images_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
