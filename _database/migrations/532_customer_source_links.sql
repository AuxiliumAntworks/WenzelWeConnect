-- Migration 532: Verknüpfung der Systemadressen/-ansprechpartner mit WeConnect-Adressen und -Ansprechpartnern
-- Nutzerauftrag 23.11.2026 (Konzept _docs/adresspool-konzept.md, Designfreigabe Paket 3, P3-2 bis P3-4, alle Mandanten):
-- „Übernehmen“ legt über das bestehende Formular eine Adresse bzw. einen Ansprechpartner an und verknüpft den Pooleintrag,
-- „Zuordnen“ verknüpft mit einer vorhandenen Adresse. Der tägliche Pool-Lauf verknüpft automatisch, wenn UID und Adresse
-- (Systemadressen) bzw. die E-Mail (Systemansprechpartner) eindeutig übereinstimmen; dabei wird nichts geändert oder angelegt.
-- Zweck: Ziel der Verknüpfung (Hauptadresse oder Adresse), Herkunft (automatisch/manuell) und Inhaltsstand bei der Verknüpfung,
-- damit spätere Änderungen in der Quelle als „Geändert“ erkennbar sind.
-- Auswirkung auf Bestandsdaten: keine. Nur neue, leere Spalten; bestehende Werte bleiben unverändert.
-- Wiederholbar (IF NOT EXISTS).

ALTER TABLE customer_source_addresses
    ADD COLUMN IF NOT EXISTS link_target VARCHAR(10) NULL AFTER customer_address_id,
    ADD COLUMN IF NOT EXISTS link_source VARCHAR(10) NULL AFTER link_target,
    ADD COLUMN IF NOT EXISTS linked_hash CHAR(64) NULL AFTER link_source,
    ADD COLUMN IF NOT EXISTS linked_at DATETIME NULL AFTER linked_hash,
    ADD COLUMN IF NOT EXISTS linked_by INT UNSIGNED NULL AFTER linked_at;

ALTER TABLE customer_source_contacts
    ADD COLUMN IF NOT EXISTS link_source VARCHAR(10) NULL AFTER customer_contact_id,
    ADD COLUMN IF NOT EXISTS linked_hash CHAR(64) NULL AFTER link_source,
    ADD COLUMN IF NOT EXISTS linked_at DATETIME NULL AFTER linked_hash,
    ADD COLUMN IF NOT EXISTS linked_by INT UNSIGNED NULL AFTER linked_at;

CREATE INDEX IF NOT EXISTS idx_customer_source_address_link ON customer_source_addresses (customer_address_id);
CREATE INDEX IF NOT EXISTS idx_customer_source_contact_link ON customer_source_contacts (customer_contact_id);
