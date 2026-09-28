-- Additional departments for the existing dispatcher/processor roles.
CREATE TABLE IF NOT EXISTS wenzel_contact_department_roles (
    contact_id INT UNSIGNED NOT NULL,
    department_id INT UNSIGNED NOT NULL,
    role_code VARCHAR(30) NOT NULL,
    PRIMARY KEY (contact_id,department_id,role_code),
    CONSTRAINT fk_wcdr_contact FOREIGN KEY (contact_id) REFERENCES wenzel_contacts(id) ON DELETE CASCADE,
    CONSTRAINT fk_wcdr_department FOREIGN KEY (department_id) REFERENCES wenzel_contact_departments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE offer_contact_assignments ADD COLUMN IF NOT EXISTS department_id INT UNSIGNED NULL;
-- Preserve the department used by existing assignments before further master-data edits.
UPDATE offer_contact_assignments a
JOIN wenzel_contacts c ON c.id=a.contact_id
SET a.department_id=COALESCE(c.department_id,0)
WHERE a.department_id IS NULL AND a.assignment_role IN ('dispatcher','processor');
