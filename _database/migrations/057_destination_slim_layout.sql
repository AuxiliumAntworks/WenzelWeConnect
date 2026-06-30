-- v243: Baustein Destinationen verschlanken
-- Rampe, Stapler und Ladebordwand werden aus dem Destinationen-Baustein entfernt.
-- Bestehende JSON-Daten werden bereinigt, damit die Felder nicht mehr weitergetragen werden.

UPDATE offer_blocks
SET description = 'Schlanker strukturierter Baustein für Abholadresse und Lieferadresse.',
    default_data_json = JSON_REMOVE(
        default_data_json,
        '$.destinations.pickup.has_ramp',
        '$.destinations.pickup.has_forklift',
        '$.destinations.pickup.needs_tail_lift',
        '$.destinations.delivery.has_ramp',
        '$.destinations.delivery.has_forklift',
        '$.destinations.delivery.needs_tail_lift'
    ),
    updated_at = NOW()
WHERE code = 'route.destinations'
  AND default_data_json IS NOT NULL
  AND JSON_VALID(default_data_json);

UPDATE offer_block_instances obi
JOIN offer_blocks ob ON ob.id = obi.block_id
SET obi.data_json = JSON_REMOVE(
        obi.data_json,
        '$.destinations.pickup.has_ramp',
        '$.destinations.pickup.has_forklift',
        '$.destinations.pickup.needs_tail_lift',
        '$.destinations.delivery.has_ramp',
        '$.destinations.delivery.has_forklift',
        '$.destinations.delivery.needs_tail_lift'
    ),
    obi.updated_at = NOW()
WHERE ob.code = 'route.destinations'
  AND obi.data_json IS NOT NULL
  AND JSON_VALID(obi.data_json);
