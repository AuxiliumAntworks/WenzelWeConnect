-- v366: Kundenportal-Header: Logo rechts und sichtbarere Standardgröße
UPDATE offer_settings
SET setting_value = '76', updated_at = NOW()
WHERE setting_key = 'customer_portal_logo_height'
  AND (setting_value IS NULL OR setting_value = '' OR setting_value = '52');
