CREATE TABLE IF NOT EXISTS wenzel_contact_area_roles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    area_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NOT NULL,
    role_code VARCHAR(40) NOT NULL,
    source VARCHAR(30) NOT NULL DEFAULT 'area',
    sort_order INT UNSIGNED NOT NULL DEFAULT 100,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    UNIQUE KEY uq_wenzel_contact_area_role (area_id, contact_id, role_code),
    KEY idx_wenzel_contact_area_role_area (area_id, role_code, is_active),
    KEY idx_wenzel_contact_area_role_contact (contact_id, role_code, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO wenzel_contact_area_roles (
    area_id,
    contact_id,
    role_code,
    source,
    sort_order,
    is_active,
    created_at,
    updated_at
)
SELECT
    wc.area_id,
    wc.id,
    CASE
        WHEN cr.code IN ('area_lead', 'department_head') THEN 'area_lead'
        ELSE 'dispatcher'
    END AS role_code,
    'contact' AS source,
    COALESCE(wc.sort_order, 100),
    1,
    NOW(),
    NOW()
FROM wenzel_contacts wc
JOIN wenzel_contact_roles cr ON cr.id = wc.role_id
WHERE wc.is_active = 1
  AND wc.area_id IS NOT NULL
  AND cr.code IN ('area_lead', 'department_head', 'dispatcher');
