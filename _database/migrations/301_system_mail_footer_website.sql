UPDATE offer_settings
SET setting_value = 'wenzel-logistics.com',
    updated_at = NOW()
WHERE setting_key = 'system_mail_template_footer'
  AND setting_value = 'Diese Nachricht wurde automatisch über Wenzel WeConnect versendet.';
