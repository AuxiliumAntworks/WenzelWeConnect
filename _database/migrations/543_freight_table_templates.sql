-- Migration 543: Vorlagen des Frachttabellen-Generators je Mandant
-- Nutzerauftrag 25.11.2026 (_manual/frachttabelle-generator.md): Generator für leere Frachttabellen als
-- Excel-Datei (Menü Preisanfragen → Frachttabelle erzeugen). Entscheidung: Einstellungen und Notiz (Editor.js)
-- werden als benannte Vorlagen je Mandant gespeichert, für alle Benutzer des Mandanten ladbar, änderbar, löschbar.
-- Zweck: neue Tabelle freight_table_templates (Mandant, Name, Einstellungen als JSON, Notiz als Editor.js-JSON).
-- Ein Name je Mandant eindeutig (Speichern unter vorhandenem Namen aktualisiert diese Vorlage).
-- Auswirkung auf Bestandsdaten: keine; rein additiv, neue leere Tabelle. Verträglich mit dem bisherigen Code.
-- Wiederholbar (CREATE TABLE IF NOT EXISTS).
SET @wc_freight_table_templates_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

CREATE TABLE IF NOT EXISTS freight_table_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    settings_json TEXT NOT NULL,
    note_json MEDIUMTEXT NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_freight_table_templates_name (tenant_id, name),
    CONSTRAINT fk_freight_table_templates_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET SESSION lock_wait_timeout=@wc_freight_table_templates_lock_wait;
