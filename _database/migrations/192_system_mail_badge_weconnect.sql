UPDATE offer_settings
SET setting_value = 'WENZEL WeConnect',
    updated_at = NOW()
WHERE setting_key = 'system_mail_template_eyebrow'
  AND (setting_value = '' OR setting_value = 'Wenzel Logistics');
