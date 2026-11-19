-- 508_budget_departments_wenzel.sql
-- Nutzerauftrag 18.11.2026: Budget-Abteilungen laut Liste „WENZEL logistics GmbH“ für den Mandanten
-- Wenzel anlegen. Bereichsnummer = Kostenstelle, fortlaufend ab 1000 in Listenreihenfolge; 1000
-- (Strassenverkehre WIEN WEST) wurde bereits am 18.11.2026 in der Oberfläche angelegt und wird hier
-- weder angelegt noch verändert. Bearbeiter = Abteilungsleitung, sofern aktiver Benutzer mit aktiver
-- Wenzel-Mitgliedschaft (Klaus Kurzmann: Benutzer 21 laut Nutzerentscheidung). Ohne Benutzerkonto
-- (Ambrus, Kos, Walaszek, Stiller) nur die Leitung als Text, kein Bearbeiter.
-- Auswirkung auf Bestandsdaten: keine. Nur Ergänzung fehlender Abteilungen (weder Nummer noch Name
-- beim Mandanten vorhanden) und fehlender Zuordnungen; Benutzer werden nur zugeordnet, wenn ID und
-- Name übereinstimmen und Konto/Mitgliedschaft aktiv sind. Wiederholbar.

INSERT INTO budget_departments (tenant_id,number,name,manager_name,cost_center,is_active,sort_order,revision,created_by,created_at,updated_by,updated_at)
SELECT p.tenant_id, d.number, d.name, d.manager_name, d.number, 1, 100, 1, NULL, NOW(), NULL, NOW()
FROM tenant_operation_primary p
JOIN app_tenants t ON t.id=p.tenant_id AND t.code='wenzel'
JOIN (
    SELECT '1001' AS number,'Strassenverkehre, UNGARN/RUMÄNIEN/BULGARIEN' AS name,'Ambrus Katalin' AS manager_name
    UNION ALL SELECT '1002','Strassenverkehre Süd- & Osteuropa','Platzer Stephan'
    UNION ALL SELECT '1003','Strassenverkehre POLEN','Platzer Stephan'
    UNION ALL SELECT '1004','Strassenverkehre WESTBALKAN & EXJUGOSLAWIEN','Platzer Stephan'
    UNION ALL SELECT '1005','Strassenverkehre SLOWAKEI & TSCHECHIEN','Platzer Stephan'
    UNION ALL SELECT '1006','Strassenverkehre WEST','Kurzmann Klaus'
    UNION ALL SELECT '1007','Strassenverkehre ITALIEN','Kurzmann Klaus'
    UNION ALL SELECT '1008','Strassen- & Fährverkehre SKANDINAVIEN','Kurzmann Klaus'
    UNION ALL SELECT '1009','Tankstelle ST. MICHAEL','Kurzmann Klaus'
    UNION ALL SELECT '1010','Tankstelle PREMSTÄTTEN','Kurzmann Klaus'
    UNION ALL SELECT '1011','Facility Management - HAUSTECHNIK','Kurzmann Klaus'
    UNION ALL SELECT '1012','Strassenverkehre SPEZIALTRANSPORTE','Kos Robert'
    UNION ALL SELECT '1013','SEEFRACHT- und ÜBERSEE-Transporte','Hofer Daniel'
    UNION ALL SELECT '1014','Lager PREMSTÄTTEN','Pink Michael'
    UNION ALL SELECT '1015','Lager ZIEGELWERK','Pink Michael'
    UNION ALL SELECT '1016','Lager WUNDSCHUH','Pink Michael'
    UNION ALL SELECT '1017','Lager GRAZ','Pink Michael'
    UNION ALL SELECT '1018','Lager ST. MICHAEL','Pink Michael'
    UNION ALL SELECT '1019','Lager PULPER (B&B)','Pink Michael'
    UNION ALL SELECT '1020','Lager PEGGAU','Pink Michael'
    UNION ALL SELECT '1021','Lager WERNDORF','Pink Michael'
    UNION ALL SELECT '1022','Lager PERSONALPOOL','Pink Michael'
    UNION ALL SELECT '1023','Nationalverkehre WERNDORF','Pink Michael'
    UNION ALL SELECT '1024','Nationalverkehre ST. MICHAEL','Pink Michael'
    UNION ALL SELECT '1025','Strassenverkehre WIEN OST','Walaszek Damian'
    UNION ALL SELECT '1026','Strassenverkehre SPOT-VERKAUF','Walaszek Damian'
    UNION ALL SELECT '1027','Sondertransporte & Projektlogistik','Stiller Bernhard'
) d
WHERE NOT EXISTS (
    SELECT 1 FROM budget_departments x
    WHERE x.tenant_id=p.tenant_id AND (x.number=d.number OR x.name=d.name)
);

INSERT IGNORE INTO budget_department_users (department_id,user_id,created_by,created_at)
SELECT bd.id, a.user_id, NULL, NOW()
FROM tenant_operation_primary p
JOIN app_tenants t ON t.id=p.tenant_id AND t.code='wenzel'
JOIN (
    SELECT '1002' AS number,16 AS user_id,'Stefan Platzer' AS user_name
    UNION ALL SELECT '1003',16,'Stefan Platzer'
    UNION ALL SELECT '1004',16,'Stefan Platzer'
    UNION ALL SELECT '1005',16,'Stefan Platzer'
    UNION ALL SELECT '1006',21,'Klaus Kurzmann'
    UNION ALL SELECT '1007',21,'Klaus Kurzmann'
    UNION ALL SELECT '1008',21,'Klaus Kurzmann'
    UNION ALL SELECT '1009',21,'Klaus Kurzmann'
    UNION ALL SELECT '1010',21,'Klaus Kurzmann'
    UNION ALL SELECT '1011',21,'Klaus Kurzmann'
    UNION ALL SELECT '1013',22,'Daniel Hofer'
    UNION ALL SELECT '1014',3,'Michael Pink'
    UNION ALL SELECT '1015',3,'Michael Pink'
    UNION ALL SELECT '1016',3,'Michael Pink'
    UNION ALL SELECT '1017',3,'Michael Pink'
    UNION ALL SELECT '1018',3,'Michael Pink'
    UNION ALL SELECT '1019',3,'Michael Pink'
    UNION ALL SELECT '1020',3,'Michael Pink'
    UNION ALL SELECT '1021',3,'Michael Pink'
    UNION ALL SELECT '1022',3,'Michael Pink'
    UNION ALL SELECT '1023',3,'Michael Pink'
    UNION ALL SELECT '1024',3,'Michael Pink'
) a
JOIN budget_departments bd ON bd.tenant_id=p.tenant_id AND bd.number=a.number AND bd.created_by IS NULL
JOIN users u ON u.id=a.user_id AND u.name=a.user_name AND u.status='active'
JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=p.tenant_id AND m.status='active';
