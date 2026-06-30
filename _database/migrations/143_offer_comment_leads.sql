-- v1228: Angebotskommentare als eigener Lead-Typ.
-- Die eigentlichen Kommentare werden in `leads` + `lead_entries` gespeichert.

INSERT INTO lead_types (code, name, icon, sort_order, is_active, created_at, updated_at)
VALUES ('comment', 'Kommentar', 'comment', 45, 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    icon = VALUES(icon),
    sort_order = VALUES(sort_order),
    is_active = 1,
    updated_at = NOW();
