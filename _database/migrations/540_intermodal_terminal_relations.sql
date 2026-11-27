-- Migration 540: Katalog der angebotenen Intermodal-Relationen (Terminal → Terminal)
-- Nutzerauftrag 25.11.2026 (_manual/intermodal-terminal-relationen.md): Die Seite
-- Einstellungen → Intermodal-Umschlagplätze wird um die angebotenen Strecken ergänzt,
-- z. B. Terminal Batajnica → Terminal Duisburg, Auswahl aus den angelegten Umschlagplätzen.
-- Zweck: gemeinsamer Katalog für alle Mandanten (wie die Umschlagplätze, ohne tenant_id),
-- reine Übersicht ohne Wirkung auf den Intermodal-Baustein im Angebot.
-- vice_versa=1: die Relation wird in beiden Richtungen angeboten (Anzeige ↔).
-- Ein Terminalpaar gibt es nur einmal (Eindeutigkeit A→B per Index; die Sperre der Gegenrichtung
-- bei vice versa prüft die Anwendung). Fremdschlüssel verhindern das Löschen verwendeter Umschlagplätze.
-- Auswirkung auf Bestandsdaten: keine; nur neue, leere Tabelle.
-- Wiederholbar (CREATE TABLE IF NOT EXISTS).
SET @wc_intermodal_relations_lock_wait=@@SESSION.lock_wait_timeout;
SET SESSION lock_wait_timeout=5;

CREATE TABLE IF NOT EXISTS offer_intermodal_terminal_relations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    from_terminal_id INT UNSIGNED NOT NULL,
    to_terminal_id INT UNSIGNED NOT NULL,
    vice_versa TINYINT(1) NOT NULL DEFAULT 0,
    departures VARCHAR(190) NOT NULL DEFAULT '',
    transit_time VARCHAR(190) NOT NULL DEFAULT '',
    notes MEDIUMTEXT NULL,
    sort_order INT NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_intermodal_terminal_relation_pair (from_terminal_id, to_terminal_id),
    KEY idx_intermodal_terminal_relation_to (to_terminal_id),
    KEY idx_intermodal_terminal_relation_active (is_active, sort_order),
    CONSTRAINT fk_intermodal_terminal_relation_from FOREIGN KEY (from_terminal_id)
        REFERENCES offer_intermodal_terminals (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_intermodal_terminal_relation_to FOREIGN KEY (to_terminal_id)
        REFERENCES offer_intermodal_terminals (id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET SESSION lock_wait_timeout=@wc_intermodal_relations_lock_wait;
