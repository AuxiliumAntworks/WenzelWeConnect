-- Migration 534: Neuanlage von Unternehmen aus dem Adresspool (Paket 4a)
-- Nutzerauftrag 23.11.2026 (Konzept _docs/adresspool-konzept.md, Entscheidungen 2, 3, 8, 13, 14, 19, 20, 22 und P4-1 bis P4-6, alle Mandanten):
-- Systemadressen mit in WeConnect unbekannter UID bzw. ohne UID legen automatisch ein Unternehmen an. Unternehmen ohne UID
-- oder mit laut VIES ungültiger UID sind für neue Angebote gesperrt, bis „Prüfung abgeschlossen“ gesetzt oder eine gültige
-- UID eingetragen ist. Die Neuanlage startet erst nach Prüfung einer Vorschau (P4-3): Schalter mit Startwert aus.
-- Zweck: Prüfkennzeichen am Unternehmen und Schalter customer_source_create_enabled (0 = aus).
-- Auswirkung auf Bestandsdaten: keine Änderung bestehender Werte; neue, leere Spalten und eine neue Einstellungszeile
-- (bleibt unverändert, falls bereits vorhanden).
-- Wiederholbar (IF NOT EXISTS, INSERT … WHERE NOT EXISTS).

ALTER TABLE customers
    ADD COLUMN IF NOT EXISTS source_review_reason VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS source_review_done_at DATETIME NULL,
    ADD COLUMN IF NOT EXISTS source_review_done_by INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS source_match_open TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS source_created_at DATETIME NULL;

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
SELECT 'customer_source_create_enabled', '0', 'number', 'Adresspool: Unternehmen automatisch anlegen',
       'Legt Unternehmen aus Systemadressen mit unbekannter bzw. ohne UID an (1 = ein, 0 = aus).', 1, NOW(), NOW()
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM offer_settings s WHERE s.setting_key = 'customer_source_create_enabled');
