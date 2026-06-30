# v1245 – Ausschreibungen: mehrere allgemeine Reminder

## Neu
- Eigener Bereich „Allgemeine Reminder“ auf der Ausschreibungsdetailseite.
- Beliebig mehrere Reminder je Ausschreibung möglich.
- Unterstützte Reminder-Typen:
  - x Tage/Monate vor Abgabe
  - Folgereminder für rechtzeitige Abgabe
  - Folgejahr-Reminder, z. B. 10 Monate nach Abgabefrist
- Reminder können aktiviert/deaktiviert, bearbeitet und gelöscht werden.
- Empfängerlogik:
  - Verantwortlicher User
  - Innendienst
  - Außendienst
  - alle Zuständigen
- Fälligkeitsdatum wird aus der Abgabefrist berechnet und direkt angezeigt.

## Versand
- Cron `/cron/tender-reminders` berücksichtigt jetzt die neuen allgemeinen Reminder.
- Manuelle Prüfung über `/admin/tenders?send_reminders=1` berücksichtigt ebenfalls die neuen Reminder.
- Versand wird in `tender_reminders` protokolliert.
- Reminder werden nach erfolgreichem Versand mit `last_sent_at` und `sent_count` aktualisiert.

## Datenbank
- Neue Tabelle `tender_general_reminders`.
- Zusätzliche optionale Log-Spalten in `tender_reminders`: `rule_id`, `title`, `scheduled_for`.
- Migration: `_database/migrations/147_tender_general_reminders.sql`.
- Defensive Runtime-Schema-Reparatur ergänzt fehlende Spalten bei Teilständen.

## Build
- `WENZEL_BUILD_ID = v1245_tender_general_reminders`
