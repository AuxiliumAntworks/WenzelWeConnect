-- Nutzerauftrag 17.11.2026: Budgetplanung je Budget-Abteilung (Unterpunkt „Budgetplanung“ unter Umsätze).
-- Zweck: eigene Budget-Abteilungen (unabhängig von den WeConnect-Abteilungen) mit manuell zugeordneten
-- Bearbeitern, Planwerte je Kalenderjahr und Monat (Umsatzerlöse Inland/Drittland/EU mit bis zu 10
-- Kundenzeilen + „restliche Kunden“, Subfrächter Inland/Drittland/EU, CMR Versicherung/Timocom → DB 1),
-- endgültiger Abschluss je Abteilung und Jahr, Wiedereröffnung durch Verwalter (protokolliert),
-- Abgabetermin und Erinnerungen. Positionen, Konten, Kostenstellenbezug und Buchungsart 1001 laut
-- Excel-Vorlage „VORLAGE Budget_2026“ (Blatt Importdatei; EU = 4200, Drittland = 4050 richtig zugeordnet).
-- Mandantenbezug: alle Tabellen tragen tenant_id; die Budgetplanung ist je Mandant schaltbar
-- (budget_settings.is_enabled). Nutzerentscheidung: nur der Mandant Wenzel (hinterlegter Hauptmandant
-- tenant_operation_primary) wird eingeschaltet, mit Mailadresse budgeting@wenzel-logistics.com und
-- Erinnerungen 14/7/1 Tage vorher sowie täglich nach Fristablauf.
-- Rechte: budget.view (ansehen) und budget.manage (verwalten); Nutzerentscheidung: Rolle admin erhält beide.
-- Auswirkung auf Bestandsdaten: rein additiv (neue Tabellen, zwei neue Rechte, zwei Rollenzuordnungen,
-- ein Einstellungsdatensatz); keine bestehende Zeile wird geändert. Verträglich mit dem bisherigen Code
-- (kennt die Tabellen nicht). Wiederholbar (IF NOT EXISTS / NOT EXISTS / INSERT IGNORE).

CREATE TABLE IF NOT EXISTS budget_settings (
    tenant_id INT UNSIGNED NOT NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 0,
    notify_email VARCHAR(190) NOT NULL DEFAULT '',
    reminder_days VARCHAR(100) NOT NULL DEFAULT '',
    remind_after_deadline TINYINT(1) NOT NULL DEFAULT 0,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (tenant_id),
    CONSTRAINT fk_budget_settings_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS budget_years (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    year SMALLINT UNSIGNED NOT NULL,
    deadline DATE NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_budget_years_tenant_year (tenant_id, year),
    CONSTRAINT fk_budget_years_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS budget_departments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    number VARCHAR(20) NOT NULL,
    name VARCHAR(190) NOT NULL,
    manager_name VARCHAR(190) NOT NULL DEFAULT '',
    cost_center VARCHAR(20) NOT NULL DEFAULT '',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 100,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_budget_departments_tenant_number (tenant_id, number),
    KEY idx_budget_departments_tenant_sort (tenant_id, is_active, sort_order),
    CONSTRAINT fk_budget_departments_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS budget_department_users (
    department_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (department_id, user_id),
    KEY idx_budget_department_users_user (user_id),
    CONSTRAINT fk_budget_department_users_department FOREIGN KEY (department_id) REFERENCES budget_departments (id) ON DELETE CASCADE,
    CONSTRAINT fk_budget_department_users_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS budget_plans (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NOT NULL,
    year SMALLINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'open',
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    closed_at DATETIME NULL,
    closed_by INT UNSIGNED NULL,
    reopened_at DATETIME NULL,
    reopened_by INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    updated_by INT UNSIGNED NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_budget_plans_department_year (department_id, year),
    KEY idx_budget_plans_tenant_year (tenant_id, year),
    CONSTRAINT fk_budget_plans_tenant FOREIGN KEY (tenant_id) REFERENCES app_tenants (id),
    CONSTRAINT fk_budget_plans_department FOREIGN KEY (department_id) REFERENCES budget_departments (id),
    CONSTRAINT chk_budget_plans_status CHECK (status IN ('open','closed'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- position_code aus App\Services\Budget\BudgetPositionCatalog; slot 0 = Positionszeile bzw. „restliche Kunden“,
-- slot 1..10 = Kundenzeilen der Umsatzerlöse. Leere Monatswerte bleiben NULL.
CREATE TABLE IF NOT EXISTS budget_plan_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    plan_id BIGINT UNSIGNED NOT NULL,
    position_code VARCHAR(40) NOT NULL,
    slot TINYINT UNSIGNED NOT NULL DEFAULT 0,
    customer_label VARCHAR(190) NOT NULL DEFAULT '',
    m01 DECIMAL(15,2) NULL, m02 DECIMAL(15,2) NULL, m03 DECIMAL(15,2) NULL, m04 DECIMAL(15,2) NULL,
    m05 DECIMAL(15,2) NULL, m06 DECIMAL(15,2) NULL, m07 DECIMAL(15,2) NULL, m08 DECIMAL(15,2) NULL,
    m09 DECIMAL(15,2) NULL, m10 DECIMAL(15,2) NULL, m11 DECIMAL(15,2) NULL, m12 DECIMAL(15,2) NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    PRIMARY KEY (id),
    UNIQUE KEY uq_budget_plan_lines_slot (plan_id, position_code, slot),
    CONSTRAINT fk_budget_plan_lines_plan FOREIGN KEY (plan_id) REFERENCES budget_plans (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS budget_plan_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    plan_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(20) NOT NULL,
    actor_id INT UNSIGNED NULL,
    reason VARCHAR(255) NOT NULL DEFAULT '',
    mail_status VARCHAR(20) NOT NULL DEFAULT '',
    occurred_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_budget_plan_events_plan (plan_id, id),
    CONSTRAINT fk_budget_plan_events_plan FOREIGN KEY (plan_id) REFERENCES budget_plans (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS budget_reminder_deliveries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NOT NULL,
    year SMALLINT UNSIGNED NOT NULL,
    cycle_key VARCHAR(40) NOT NULL,
    status VARCHAR(20) NOT NULL,
    recipients VARCHAR(1000) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_budget_reminder_cycle (department_id, year, cycle_key),
    KEY idx_budget_reminder_tenant (tenant_id, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (code,name,description,category,created_at,updated_at)
SELECT 'budget.view','Budgetplanung ansehen','Alle Budget-Abteilungen und die Gesamtsicht der Budgetplanung ansehen und exportieren.','revenue',NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code='budget.view');

INSERT INTO permissions (code,name,description,category,created_at,updated_at)
SELECT 'budget.manage','Budgetplanung verwalten','Budget-Abteilungen, Bearbeiter, Planungsjahre, Abgabetermine und Erinnerungen pflegen, alle Abteilungen bearbeiten und abgeschlossene Budgets wieder öffnen.','revenue',NOW(),NOW()
WHERE NOT EXISTS (SELECT 1 FROM permissions WHERE code='budget.manage');

INSERT INTO role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p ON p.code IN ('budget.view','budget.manage')
WHERE r.code='admin'
AND NOT EXISTS (SELECT 1 FROM role_permissions rp WHERE rp.role_id=r.id AND rp.permission_id=p.id);

INSERT IGNORE INTO budget_settings (tenant_id,is_enabled,notify_email,reminder_days,remind_after_deadline,revision,updated_by,updated_at)
SELECT p.tenant_id,1,'budgeting@wenzel-logistics.com','14,7,1',1,1,NULL,NOW()
FROM tenant_operation_primary p JOIN app_tenants t ON t.id=p.tenant_id AND t.code='wenzel'
WHERE p.id=1;
