-- Department leadership (UI: Bereichsleitung).
-- FK names are schema-wide unique, including alongside the former area/department tables.
-- The scope row preserves an intentionally empty leadership selection.
CREATE TABLE IF NOT EXISTS wenzel_department_lead_scopes (
    department_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (department_id),
    CONSTRAINT fk_wenzel_department_lead_scopes_department FOREIGN KEY (department_id) REFERENCES wenzel_contact_departments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wenzel_department_leads (
    department_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (department_id, contact_id),
    KEY idx_wadl_contact (contact_id),
    CONSTRAINT fk_wenzel_department_leads_scope FOREIGN KEY (department_id) REFERENCES wenzel_department_lead_scopes(department_id) ON DELETE CASCADE,
    CONSTRAINT fk_wenzel_department_leads_contact FOREIGN KEY (contact_id) REFERENCES wenzel_contacts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
