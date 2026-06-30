ALTER TABLE offers
    ADD COLUMN IF NOT EXISTS customer_contact_id INT UNSIGNED NULL AFTER customer_id;

-- Index/FK bewusst nicht erzwungen, damit bestehende MariaDB-/Plesk-Installationen robust bleiben.
