# v1320 – Outlook Resync bestehender Termin-Leads

## Neu

- Neuer manueller Resync für bestehende Lead-Termine.
- Route: `/admin/leads/calendar/resync-appointments`.
- Button unter **System → Microsoft Login → Kalender-Synchronisierung**: **Termine nach WeConnect resyncen**.

## Verhalten

- Betrifft ausschließlich Leads mit Leadtyp `appointment` / Termin.
- Zielkalender ist immer **Wenzel WeConnect**.
- Nicht-Termin-Leads bleiben in **Wenzel WeLead**.
- Wenn ein Termin bisher in einem alten Kalender wie **Wenzel Offer** oder in **Wenzel WeLead** liegt, wird zuerst der neue Eintrag in **Wenzel WeConnect** angelegt/aktualisiert.
- Erst nach erfolgreichem neuen Sync wird der alte Outlook-Eintrag aus dem falschen Kalender gelöscht.
- Falls der alte Outlook-Eintrag nicht mehr existiert, wird das nicht als Fehler gewertet.

## Rückmeldung

Nach dem Resync zeigt der Adminbereich:

- geprüfte Termine
- nach WeConnect verschobene Termine
- aktualisierte Termine
- neu angelegte Termine
- entfernte alte Outlook-Einträge
- übersprungene / fehlerhafte Datensätze

## Technisch

- Neue Hilfsfunktion `wenzel_lead_calendar_resync_existing_appointments()`.
- Neue sichere Löschfunktion `wenzel_lead_calendar_delete_event_if_exists()`.
- Audit-Logging für Resync und nicht löschbare Alttermine ergänzt.
