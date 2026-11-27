-- Migration 535: Kennzeichen für den Kundenlistenfilter „Adressabgleich“ (Adresspool Paket 4b)
-- Nutzerauftrag 23.11.2026 (Konzept _docs/adresspool-konzept.md, Entscheidung 16, Designfreigabe Filter 23.11.2026, alle Mandanten):
-- Die Abweichungen „Hauptadresse weicht von Translogica ab“ (je Mandant und TL-Nummer) und „… von VIES ab“ werden mit
-- ausgeglichener Schreibweise berechnet; für eine schnelle Liste werden sie täglich vorberechnet (Stand letzter Abgleich).
-- Zweck: Tabelle customer_source_flags (Unternehmen, Art tl/vies, Mandant; 0 = mandantenunabhängig).
-- Auswirkung auf Bestandsdaten: keine; nur neue, leere Tabelle.
-- Wiederholbar (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS customer_source_flags (
    customer_id INT UNSIGNED NOT NULL,
    kind VARCHAR(10) NOT NULL,
    tenant_id INT UNSIGNED NOT NULL DEFAULT 0,
    computed_at DATETIME NOT NULL,
    PRIMARY KEY (customer_id, kind, tenant_id),
    KEY idx_customer_source_flags_kind (kind, tenant_id, customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
