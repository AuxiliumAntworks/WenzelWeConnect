# v1192 Lead: gelöschten Outlook-Termin neu anlegen

## Änderung

Wenn ein Lead mit einem Outlook-Termin verknüpft war und der Termin in Outlook gelöscht wurde, erscheint in der Lead-Detailansicht ein neuer Button:

- **Neu in Outlook**

## Verhalten

Der Button setzt die alte Outlook-Verknüpfung zurück und legt aus den aktuellen Lead-Daten einen neuen Outlook-Termin an.

## Technisch

- Neuer POST-Endpunkt: `/admin/leads/recreate-outlook`
- CSRF-geschützt
- alte `outlook_event_id` / `outlook_calendar_id` werden geleert
- danach wird die bestehende Synchronisationslogik zur Neuanlage verwendet
- neue Outlook-ID wird wieder am Lead gespeichert
- Audit-Log: `lead.outlook.recreate_requested`
