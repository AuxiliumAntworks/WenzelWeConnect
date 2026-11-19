-- 509_budget_plan_notes.sql
-- Nutzerauftrag 18.11.2026: Budgetplanung – die Notiz je Zeile entfällt; stattdessen je eine Notiz
-- (Editor.js, ohne Variablenauswahl) für Umsatzerlöse Inland, Drittland, EU und für Aufwendungen.
-- Neue Tabelle budget_plan_notes (eine Zeile je Budget und Bereich, Editor.js-JSON).
-- Auswirkung auf Bestandsdaten: keine. Rein additiv; die bisherige Spalte budget_plan_lines.note bleibt
-- unverändert bestehen und wird nicht mehr beschrieben (produktiv am 18.11.2026 ohne erfasste Budgets).
-- Wiederholbar (IF NOT EXISTS).

CREATE TABLE IF NOT EXISTS budget_plan_notes (
    plan_id BIGINT UNSIGNED NOT NULL,
    area VARCHAR(40) NOT NULL,
    body MEDIUMTEXT NOT NULL,
    PRIMARY KEY (plan_id, area),
    CONSTRAINT fk_budget_plan_notes_plan FOREIGN KEY (plan_id) REFERENCES budget_plans (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
