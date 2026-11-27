-- Migration 533: Mandant der Shipping.net-Systemadressen (Adresspool Paket 2)
-- Nutzerauftrag 23.11.2026 (Konzept _docs/adresspool-konzept.md): Shipping.net-Adressen werden automatisch als Systemadressen
-- übernommen. Die CSV enthält keinen Mandanten; Nutzerentscheidung: Einstellung „Mandant der Systemadressen“ in den
-- Shipping.net-Einstellungen, Startwert Wenzel (Mandant mit Code „wenzel“).
-- Zweck: Startwert der Einstellung shippingnet_pool_tenant_id in offer_settings.
-- Auswirkung auf Bestandsdaten: eine neue Einstellungszeile; ist der Schlüssel bereits vorhanden, bleibt er unverändert.
-- Ohne Mandant „wenzel“ wird nichts angelegt (Einstellung bleibt leer, keine Übernahme in den Pool).
-- Wiederholbar (INSERT … SELECT … WHERE NOT EXISTS).

INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
SELECT 'shippingnet_pool_tenant_id', CAST(t.id AS CHAR), 'number', 'Shipping.net: Mandant der Systemadressen',
       'Mandant, dem die Shipping.net-Systemadressen zugeordnet werden (0 = keine Übernahme in den Adresspool).', 1, NOW(), NOW()
FROM app_tenants t
WHERE t.code = 'wenzel'
  AND NOT EXISTS (SELECT 1 FROM offer_settings s WHERE s.setting_key = 'shippingnet_pool_tenant_id')
LIMIT 1;
