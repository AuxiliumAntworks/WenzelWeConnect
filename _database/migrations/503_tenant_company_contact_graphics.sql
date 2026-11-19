-- Nutzerauftrag 12.11.2026: Grafiken (.svg und .pdf) am Ende des Angebotsbausteins „Unternehmen“
-- einfügen können. Entscheidungen: zentral je Mandant in den Firmendaten
-- (/system/settings/tenant-company-contact), mehrere Grafiken mit Breite in % der Inhaltsbreite,
-- linksbündig untereinander, von PDF-Dateien nur Seite 1, höchstens 5 MB je Datei, alle PDF-Vorlagen.
-- Zweck: geprüfte Grafikdateien (SVG bereinigt, PDF einseitig) samt SHA-256 je Mandant speichern;
-- Änderungen laufen über das bestehende Speichern der Firmendaten (Revision und Audit).
-- Auswirkung auf Bestandsdaten: rein additiv, neue leere Tabelle. Keine bestehende Zeile wird
-- geändert; Angebots-PDFs bleiben unverändert, bis für einen Mandanten Grafiken gespeichert werden.
-- Verträglich mit dem bisherigen Code (der die Tabelle nicht kennt). Wiederholbar.

CREATE TABLE IF NOT EXISTS tenant_company_contact_graphics (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tenant_id INT UNSIGNED NOT NULL,
 file_name VARCHAR(255) NOT NULL,
 mime_type VARCHAR(40) NOT NULL,
 file_size INT UNSIGNED NOT NULL,
 sha256 CHAR(64) NOT NULL,
 content MEDIUMBLOB NOT NULL,
 width_percent TINYINT UNSIGNED NOT NULL DEFAULT 100,
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 created_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_tenant_company_contact_graphics_order (tenant_id, sort_order, id),
 CONSTRAINT fk_tenant_company_contact_graphics_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT,
 CONSTRAINT fk_tenant_company_contact_graphics_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
