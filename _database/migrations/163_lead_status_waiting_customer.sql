-- v1360: Neuer offener Lead-Status „Warte auf Kunde“.
INSERT INTO lead_statuses (
    code,
    name,
    sort_order,
    is_closed,
    is_active,
    created_at,
    updated_at
) VALUES (
    'waiting_customer',
    'Warte auf Kunde',
    25,
    0,
    1,
    NOW(),
    NOW()
)
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    sort_order = VALUES(sort_order),
    is_closed = VALUES(is_closed),
    is_active = VALUES(is_active),
    updated_at = NOW();
