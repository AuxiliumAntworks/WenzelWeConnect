-- 515_budget_sub_departments_national.sql
-- Nutzerauftrag 18.11.2026: Subkonten (Kostenstellen) der Nationalverkehre als Sub-Abteilungen importieren.
-- Nutzerentscheidungen 18.11.2026: 1023 „Nationalverkehre WERNDORF“ und 1024 „Nationalverkehre ST. MICHAEL“ werden
-- Summen-Abteilungen (Migration 514); die 15 Kostenstellen der Liste werden Erfassungs-Abteilungen darunter mit
-- Bereichsnummer = Kostenstelle und Bezeichnung laut Liste; Leitung „Pink Michael“; Bearbeiter Michael Pink
-- (Benutzer 3, nur bei passendem Namen, aktivem Konto und aktiver Wenzel-Mitgliedschaft); er bleibt Bearbeiter der Summen.
-- Voraussetzung: Migration 514 (Spalten kind/parent_id).
-- Auswirkung auf Bestandsdaten (Produktivstand 18.11.2026 lesend geprüft): ändert ausschließlich die Abteilungen 1023 und
-- 1024 (kind 'entry' -> 'sum', revision +1; Nummer, Name, Leitung, KST und Bearbeiter bleiben) – nur solange für sie kein
-- Budget erfasst ist (beide 0 Pläne). Legt nur fehlende Abteilungen an (weder Nummer noch Name beim Mandanten vorhanden)
-- und ergänzt fehlende Zuordnungen. Wiederholbar.

UPDATE budget_departments bd
JOIN tenant_operation_primary p ON p.tenant_id=bd.tenant_id
JOIN app_tenants t ON t.id=p.tenant_id AND t.code='wenzel'
SET bd.kind='sum', bd.parent_id=NULL, bd.revision=bd.revision+1, bd.updated_at=NOW()
WHERE bd.number IN ('1023','1024') AND bd.kind='entry'
  AND NOT EXISTS (SELECT 1 FROM budget_plans x WHERE x.department_id=bd.id);

INSERT INTO budget_departments (tenant_id,number,name,manager_name,cost_center,kind,parent_id,is_active,sort_order,revision,created_by,created_at,updated_by,updated_at)
SELECT p.tenant_id, d.number, d.name, 'Pink Michael', d.number, 'entry', s.id, 1, 100, 1, NULL, NOW(), NULL, NOW()
FROM tenant_operation_primary p
JOIN app_tenants t ON t.id=p.tenant_id AND t.code='wenzel'
JOIN (
    SELECT '2204' AS number,'WE Sammelverkehre Italien' AS name,'1023' AS parent_number
    UNION ALL SELECT '2205','WE Charter National','1023'
    UNION ALL SELECT '2500','WE Rollfuhr','1023'
    UNION ALL SELECT '2600','WE Systemverkehre (Systempo)','1023'
    UNION ALL SELECT '2850','Projekt: L&S Westösterreich','1023'
    UNION ALL SELECT '2860','Projekt: DHL Henkel/Schwarzkopf','1023'
    UNION ALL SELECT '2900','WE VW National','1023'
    UNION ALL SELECT '2905','WE Schäden National','1023'
    UNION ALL SELECT '2910','WE Lademittel National','1023'
    UNION ALL SELECT '4500','SM Charter National','1024'
    UNION ALL SELECT '4505','SM Shuttle B&B','1024'
    UNION ALL SELECT '4600','SM Rollfuhr','1024'
    UNION ALL SELECT '4700','SM Systemverkehre (Systempo)','1024'
    UNION ALL SELECT '4800','SM Umschlag','1024'
    UNION ALL SELECT '4900','SM VW National','1024'
) d
JOIN budget_departments s ON s.tenant_id=p.tenant_id AND s.number=d.parent_number AND s.kind='sum'
WHERE NOT EXISTS (SELECT 1 FROM budget_departments x WHERE x.tenant_id=p.tenant_id AND (x.number=d.number OR x.name=d.name));

INSERT IGNORE INTO budget_department_users (department_id,user_id,created_by,created_at)
SELECT bd.id, 3, NULL, NOW()
FROM tenant_operation_primary p
JOIN app_tenants t ON t.id=p.tenant_id AND t.code='wenzel'
JOIN budget_departments s ON s.tenant_id=p.tenant_id AND s.number IN ('1023','1024') AND s.kind='sum'
JOIN budget_departments bd ON bd.tenant_id=p.tenant_id AND bd.parent_id=s.id AND bd.created_by IS NULL
    AND bd.number IN ('2204','2205','2500','2600','2850','2860','2900','2905','2910','4500','4505','4600','4700','4800','4900')
JOIN users u ON u.id=3 AND u.name='Michael Pink' AND u.status='active'
JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=p.tenant_id AND m.status='active';
