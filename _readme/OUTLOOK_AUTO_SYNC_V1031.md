# Outlook-Automatik v1031

## Server-Cron
Den folgenden Endpunkt alle 5 Minuten aufrufen:

`https://weconnect.wenzel-logistics.com/cron/lead-calendar-sync?key=CRON_SCHLUESSEL`

Der Schlüssel wird unter **System → Microsoft Login → Lead-Kalender** definiert.

Alternativ per CLI:

`php public/cron/lead-calendar-sync/index.php key=CRON_SCHLUESSEL`

## Ansprechpartner-Adressbuch

Die Adressbuch-Synchronisierung verwendet eine Datenbank-Queue. Den folgenden Endpunkt jede Minute aufrufen:

`https://weconnect.wenzel-logistics.com/cron/customer-contact-address-book-sync?key=CRON_SCHLUESSEL`

Alternativ per CLI:

`php public/cron/customer-contact-address-book-sync/index.php key=CRON_SCHLUESSEL`

Der Cronjob verarbeitet standardmäßig bis zu 25 Kontakte je Lauf. Gleichzeitige Läufe werden durch eine Datenbanksperre verhindert. Fehlgeschlagene Jobs werden bis zu viermal nach 1, 5, 15 und 60 Minuten wiederholt; nach insgesamt fünf Versuchen wird der Job als fehlgeschlagen markiert. Eine erneute manuelle Einreihung setzt die Versuche zurück.

## Ablauf
- Webhook: sofortiger Änderungsimpuls von Microsoft Graph
- Delta Query: standardmäßig alle 10 Minuten
- Vollabgleich: einmal täglich
- Subscription-Erneuerung: automatisch, sobald weniger als 24 Stunden Restlaufzeit bestehen

## Microsoft Entra
Die bestehende delegierte Berechtigung `Calendars.ReadWrite` und `offline_access` wird verwendet. Die Webhook-URL muss öffentlich über HTTPS erreichbar sein:

`https://weconnect.wenzel-logistics.com/webhooks/microsoft/lead-calendar`
