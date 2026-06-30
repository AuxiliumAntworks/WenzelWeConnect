# v463 Cron Außendienst-Reminder Fix

- Physischer Cron-Endpunkt `public/cron/sales-reminders/index.php` normalisiert jetzt sauber auf `/cron/sales-reminders`.
- CLI-Aufruf des Cron-Endpunkts wird unterstützt: `php public/cron/sales-reminders/index.php CRON_KEY` oder `key=CRON_KEY`.
- Cron und Admin-Button verwenden weiterhin dieselbe Reminder-Versandlogik.
- JSON-Antwort des Cron enthält nun `source=cron` und bei falschem Schlüssel einen klaren Hinweis.
