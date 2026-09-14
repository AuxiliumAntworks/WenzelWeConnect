-- Explicit hierarchy: one area per department. Existing assignments are not guessed.
CREATE TABLE IF NOT EXISTS wenzel_department_area_assignment (
    department_id INT UNSIGNED NOT NULL,
    area_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (department_id),
    CONSTRAINT fk_wdaa_department FOREIGN KEY (department_id) REFERENCES wenzel_contact_departments(id) ON DELETE CASCADE,
    CONSTRAINT fk_wdaa_area FOREIGN KEY (area_id) REFERENCES wenzel_contact_areas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
