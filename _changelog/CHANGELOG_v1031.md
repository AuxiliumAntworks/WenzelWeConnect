# v1031 – Automatische Outlook-/Lead-Synchronisierung

- Microsoft-Graph-Webhook für Änderungen im Kalender „Wenzel Offer“
- Delta-Abgleich als Sicherheitsnetz, Standard alle 10 Minuten
- täglicher Vollabgleich des relevanten Kalenderfensters
- automatische Anlage und Erneuerung von Graph-Subscriptions
- geschützter Cron-Endpunkt `/cron/lead-calendar-sync?key=...`
- globale Einstellungen für Aktivierung, Delta-Intervall, Konfliktfenster und Cron-Schlüssel
- Status-/Delta-/Subscription-Tabellen werden automatisch angelegt
- Änderungen an Datum und Uhrzeit werden automatisch in Leads übernommen
- Outlook-Löschungen bleiben als Status am Lead erhalten
