# v1319 – Outlook: zwei Lead-Kalender WeConnect / WeLead

## Neu

- Outlook-Synchronisierung trennt Lead-Typen jetzt in zwei Kalender:
  - `Wenzel WeConnect` für Leads vom Typ `Termin`.
  - `Wenzel WeLead` für alle anderen Leadarten.
- Der alte Kalender `Wenzel Offer` wird automatisch zu `Wenzel WeLead` umbenannt, wenn `Wenzel WeLead` noch nicht existiert.
- Ein vorhandener Altname `Wenzel Leads` wird ebenfalls auf `Wenzel WeLead` migriert.
- Wenn einer der Zielkalender nicht existiert, wird er automatisch über Microsoft Graph angelegt.

## Verhalten

- Termine werden in `Wenzel WeConnect` synchronisiert.
- Telefonate, Mails, Anfragen, Kommentare, Vorstellungen und Angebotsversände werden in `Wenzel WeLead` synchronisiert.
- Bestehende Lead-Verknüpfungen bleiben erhalten; wenn ein Lead durch die neue Zwei-Kalender-Logik in einen anderen Kalender gehört, wird im richtigen Zielkalender ein neues Outlook-Ereignis angelegt.
- Outlook-Rücksynchronisierung / Outlook-Eingang bleibt auf den Termin-Kalender `Wenzel WeConnect` fokussiert.

## Datenbank

- `user_m365_calendar_connections` erhält zusätzliche Felder:
  - `appointment_calendar_id`
  - `appointment_calendar_name`
  - `lead_calendar_id`
  - `lead_calendar_name`
- Alte Felder `calendar_id` und `calendar_name` bleiben aus Kompatibilitätsgründen erhalten und zeigen künftig auf `Wenzel WeLead`.

## Admin-Oberfläche

- Microsoft-/Kalendereinstellungen zeigen beide Kalendernamen an.
- Beschreibungstexte wurden von `Wenzel Offer` auf die neue WeConnect-/WeLead-Logik umgestellt.
- Standardmäßig sind alle Leadarten für die Synchronisierung aktiviert: Telefonat, Termin, Mail, Anfrage, Kommentar und Vorstellung.

## Technische Prüfung

- `php -l public/index.php`: keine Syntaxfehler.
