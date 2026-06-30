# v1246 – Ausschreibungen: Reminder speichern 500-Fix

## Behoben

- Fehler 500 beim Speichern allgemeiner Ausschreibungs-Reminder über `/admin/tenders/reminder-save` behoben.
- Ursache: Beim INSERT in `tender_general_reminders` wurde derselbe PDO-Named-Parameter mehrfach verwendet (`:uid`). Je nach PDO-/MariaDB-Konfiguration führt das zu `SQLSTATE[HY093]: Invalid parameter number`.
- INSERT verwendet jetzt getrennte Parameter `:created_by` und `:updated_by`.
- Route akzeptiert zusätzlich `/admin/tenders/reminder-save/`.
- Direkter GET-Aufruf der Speicherroute wird sauber zur Ausschreibungsübersicht umgeleitet.
- Fehler werden abgefangen und als Admin-Fehlerseite mit Fehlerreferenz angezeigt, statt weißem Error 500.
- Leerer Reminder-Titel wird automatisch aus dem Reminder-Typ vorbelegt.

## Build

`v1246_tender_reminder_save_500_fix`
