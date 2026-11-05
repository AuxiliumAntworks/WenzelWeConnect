-- Intermodal-Baustein: gemeinsamer Katalog „Enthaltene Leistungen“ (Nutzerauftrag 05.11.2026).
-- Additiv und wiederholbar. Gepflegt unter Einstellungen → Intermodal; Einträge mit is_default=1
-- werden neuen Relationen vorbelegt. Gespeicherte Angebote enthalten eine eigene Kopie (Anzahl/Text)
-- und werden durch spätere Katalogänderungen nicht verändert.
SET @wc_intermodal_services_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

CREATE TABLE IF NOT EXISTS offer_intermodal_included_services (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    label VARCHAR(190) NOT NULL,
    default_quantity VARCHAR(20) NOT NULL DEFAULT '',
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 100,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    INDEX idx_intermodal_included_active (is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET SESSION lock_wait_timeout=@wc_intermodal_services_lock_wait;
