# Outlook-Automatik v1031

## Server-Cron
Den folgenden Endpunkt alle 5 Minuten aufrufen:

`https://weconnect.wenzel-logistics.com/cron/lead-calendar-sync?key=CRON_SCHLUESSEL`

Der Schlüssel wird unter **System → Microsoft Login → Lead-Kalender** definiert.

Alternativ per CLI:

`php public/cron/lead-calendar-sync/index.php key=CRON_SCHLUESSEL`

## Ablauf
- Webhook: sofortiger Änderungsimpuls von Microsoft Graph
- Delta Query: standardmäßig alle 10 Minuten
- Vollabgleich: einmal täglich
- Subscription-Erneuerung: automatisch, sobald weniger als 24 Stunden Restlaufzeit bestehen

## Microsoft Entra
Die bestehende delegierte Berechtigung `Calendars.ReadWrite` und `offline_access` wird verwendet. Die Webhook-URL muss öffentlich über HTTPS erreichbar sein:

`https://weconnect.wenzel-logistics.com/webhooks/microsoft/lead-calendar`
