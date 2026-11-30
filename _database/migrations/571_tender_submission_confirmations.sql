-- 571_tender_submission_confirmations.sql
-- Nutzerauftrag 30.11.2026: Bestätigungsdokument (PDF mit Briefpapier) für die Abgabe von Ausschreibungen (Schritt 7).
--   Je WeConnect-Versand (tenant_tender_deliveries, Status „Versendet“) bzw. je manuell erfasster Abgabe
--   (tenant_tender_submissions ohne WeConnect-Versand) wird höchstens eine unveränderliche Bestätigung archiviert.
--   Die PDF-Datei liegt unter storage/tender_submission_confirmations/, hier stehen Bezug, Prüfsumme und Ersteller.
-- Auswirkung auf Bestandsdaten: keine. Zwei neue, leere Tabellen; bestehende Versände und Abgaben bleiben unverändert.
--   Bestätigungen für Altversände entstehen nur auf ausdrückliche Anforderung in der Oberfläche. Wiederholbar.

CREATE TABLE IF NOT EXISTS tenant_tender_submission_confirmations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    tender_id BIGINT UNSIGNED NOT NULL,
    source_type VARCHAR(10) NOT NULL,
    source_id BIGINT UNSIGNED NOT NULL,
    storage_path VARCHAR(255) NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    size_bytes INT UNSIGNED NOT NULL,
    sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    retroactive TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    UNIQUE KEY uq_tender_confirmation_source (tenant_id, source_type, source_id),
    KEY idx_tender_confirmation_parent (tenant_id, tender_id),
    CONSTRAINT chk_tender_confirmation_source CHECK (source_type IN ('delivery','submission'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nutzerentscheidung 30.11.2026: Absenderpostfach jedes WeConnect-Versands generell erfassen (auch für spätere,
--   nachträglich erzeugte Bestätigungen). Eigene Tabelle, damit tenant_tender_deliveries (Schema-Signatur des
--   Ausschreibungs-Rollouts) unverändert bleibt. Bisherige Versände haben keinen Eintrag (Absender nicht belegt).
CREATE TABLE IF NOT EXISTS tenant_tender_delivery_senders (
    delivery_id BIGINT UNSIGNED NOT NULL,
    tenant_id INT UNSIGNED NOT NULL,
    sender VARCHAR(254) NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (delivery_id),
    KEY idx_tender_delivery_sender_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
