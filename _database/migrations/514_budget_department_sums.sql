-- 514_budget_department_sums.sql
-- Nutzerauftrag 18.11.2026: Budgetplanung – Summen-Abteilungen mit Sub-Abteilungen (eine Ebene).
-- budget_departments.kind: 'entry' = Erfassungs-Abteilung (bisheriges Verhalten), 'sum' = Summen-Abteilung ohne eigene
-- Erfassung, die die Werte ihrer Sub-Abteilungen summiert. budget_departments.parent_id: Summen-Abteilung, zu der eine
-- Erfassungs-Abteilung gehört (optional). Pflege in den Budget-Einstellungen (budget.manage).
-- Auswirkung auf Bestandsdaten: keine. Rein additiv; alle bestehenden Abteilungen erhalten kind='entry' ohne Zuordnung
-- und verhalten sich unverändert. Wiederholbar (IF NOT EXISTS).

ALTER TABLE budget_departments
    ADD COLUMN IF NOT EXISTS kind VARCHAR(10) NOT NULL DEFAULT 'entry' AFTER cost_center,
    ADD COLUMN IF NOT EXISTS parent_id INT UNSIGNED NULL AFTER kind;

ALTER TABLE budget_departments
    ADD INDEX IF NOT EXISTS idx_budget_departments_parent (parent_id);

ALTER TABLE budget_departments
    ADD FOREIGN KEY IF NOT EXISTS fk_budget_departments_parent (parent_id) REFERENCES budget_departments (id);

ALTER TABLE budget_departments
    ADD CONSTRAINT IF NOT EXISTS chk_budget_departments_kind CHECK (kind IN ('entry','sum'));
