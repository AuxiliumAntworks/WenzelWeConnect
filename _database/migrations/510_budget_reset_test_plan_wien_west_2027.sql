-- 510_budget_reset_test_plan_wien_west_2027.sql
-- Nutzerauftrag 18.11.2026: Die Erfassung der Budget-Abteilung 1 „Strassenverkehre WIEN WEST“, Jahr 2027,
-- war eine Testeingabe und wird zurückgesetzt (Nutzerentscheidung: Plan ganz löschen, danach „Nicht begonnen“).
-- Produktivstand 18.11.2026 (lesend geprüft): budget_plans id 1 (tenant 1, department 1, year 2027, status open,
-- revision 1), 2 Zeilen in budget_plan_lines (id 1 revenue_domestic slot 1 „XYZ“ m01 100000.00;
-- id 2 cost_sub_domestic slot 0 m01 90000.00), keine Notizen, keine Ereignisse, keine Erinnerungen.
-- Auswirkung auf Bestandsdaten: löscht ausschließlich diesen Plan und seine beiden Testzeilen.
-- Schutzbedingungen: Es wird nur gelöscht, wenn der Plan noch exakt dem geprüften Teststand entspricht
-- (offen, keine Ereignisse, keine Notizen, keine weiteren oder geänderten Zeilen). Wurde inzwischen echt
-- erfasst, ändert die Migration nichts. Wiederholbar: nach dem Lauf existiert der Plan nicht mehr.
SET @budget_reset_plan := (
    SELECT p.id FROM budget_plans p
    WHERE p.id = 1 AND p.tenant_id = 1 AND p.department_id = 1 AND p.year = 2027 AND p.status = 'open'
      AND NOT EXISTS (SELECT 1 FROM budget_plan_events e WHERE e.plan_id = p.id)
      AND NOT EXISTS (SELECT 1 FROM budget_plan_notes n WHERE n.plan_id = p.id)
      AND NOT EXISTS (
          SELECT 1 FROM budget_plan_lines l
          WHERE l.plan_id = p.id
            AND NOT (
                COALESCE(l.m02, l.m03, l.m04, l.m05, l.m06, l.m07, l.m08, l.m09, l.m10, l.m11, l.m12) IS NULL
                AND (
                    (l.id = 1 AND l.position_code = 'revenue_domestic' AND l.slot = 1 AND l.customer_label = 'XYZ' AND l.m01 = 100000.00)
                    OR (l.id = 2 AND l.position_code = 'cost_sub_domestic' AND l.slot = 0 AND l.customer_label = '' AND l.m01 = 90000.00)
                )
            )
      )
);
DELETE FROM budget_plan_lines WHERE @budget_reset_plan IS NOT NULL AND plan_id = @budget_reset_plan;
DELETE FROM budget_plans WHERE @budget_reset_plan IS NOT NULL AND id = @budget_reset_plan;
SET @budget_reset_plan := NULL;
