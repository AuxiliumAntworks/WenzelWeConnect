INSERT INTO offer_service_categories (code, name, description, sort_order, is_active, created_at, updated_at)
VALUES ('warehouse', 'Lager', 'Lager-, Umschlag- und Kommissionierleistungen', 40, 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    description = VALUES(description),
    sort_order = VALUES(sort_order),
    is_active = VALUES(is_active),
    updated_at = NOW();
