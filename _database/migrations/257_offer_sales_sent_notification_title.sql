-- Angebotstitel in der automatischen Information an den Außendienst ergänzen.
-- Individuell angepasste Vorlagen bleiben unverändert.

UPDATE offer_settings
SET setting_value='Angebot versendet: {offer.number} · {offer.title} · {customer.name}',
    updated_at=NOW()
WHERE setting_key='offer_sales_sent_notice_subject'
  AND setting_value='Angebot versendet: {offer.number} · {customer.name}';

UPDATE offer_settings
SET setting_value='Hallo {sales.name},\n\ndas Angebot {offer.number} – {offer.title} wurde soeben an den Kunden versendet.\n\nAngebotstitel: {offer.title}\nKunde: {customer.name}\nEmpfänger: {mail.to}\nVersendet von: {user.name}\n\nAngebot öffnen:\n{offer.admin_url}\n\nFreundliche Grüße\nWenzel WeConnect',
    updated_at=NOW()
WHERE setting_key='offer_sales_sent_notice_body'
  AND setting_value='Hallo {sales.name},\n\ndas Angebot {offer.number} wurde soeben an den Kunden versendet.\n\nKunde: {customer.name}\nEmpfänger: {mail.to}\nVersendet von: {user.name}\n\nAngebot öffnen:\n{offer.admin_url}\n\nFreundliche Grüße\nWenzel WeConnect';
