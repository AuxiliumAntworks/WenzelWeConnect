-- 520_translogica_vies_queue.sql
-- Nutzerauftrag 19.11.2026 (Translogica-Abgleich, Entscheidungen Nr. 24–27 in _docs/translogica-datenmodell.md):
-- Die Hauptadresse wird in Ländern, deren VIES-Abfrage eine Adresse liefert, gegen VIES geprüft. Der Translogica-Worker
-- fragt dazu die UIDs gedrosselt bei VIES ab; nicht erreichbare oder nicht zerlegbare Antworten werden erneut versucht.
-- Neu:
--   translogica_vies_queue   Warteschlange je UID (pending/done, Versuche, nächster Versuch, letzter Fehler)
--   customer_vat_checks.idx_customer_vat_checks_uid  Index für „letzte Prüfung je UID“ (Testlauf liest sie gebündelt)
-- Die Prüfergebnisse selbst werden wie bisher in customer_vat_checks gespeichert (check_source = 'translogica',
-- ohne Kunden-ID, solange das Unternehmen in WeConnect noch nicht existiert).
-- Auswirkung auf Bestandsdaten: keine. Additiv und wiederholbar (IF NOT EXISTS).
CREATE TABLE IF NOT EXISTS translogica_vies_queue (
    uid VARCHAR(20) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    attempts INT UNSIGNED NOT NULL DEFAULT 0,
    next_attempt_at DATETIME NOT NULL,
    last_attempt_at DATETIME NULL,
    last_error VARCHAR(500) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (uid),
    KEY idx_translogica_vies_queue_due (status, next_attempt_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX IF NOT EXISTS idx_customer_vat_checks_uid ON customer_vat_checks (uid_checked, id);
