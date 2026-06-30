# v1181 – Outlook-Eingang: „Als Lead übernehmen“ Lead-ID-Fix

## Behoben

Beim Übernehmen eines Outlook-Eintrags als Lead konnte der Redirect auf eine falsche ID zeigen, z. B. `/admin/leads/show?id=1675662&saved=1`, wodurch „Lead nicht gefunden“ erschien.

## Ursache

Nach dem INSERT in `leads` wurde `lastInsertId()` verwendet. Durch den Audit-/PDO-Wrapper kann diese ID nicht mehr die echte `leads.id`, sondern eine andere zuletzt erzeugte ID sein.

## Änderung

- Die echte Lead-ID wird nach dem INSERT verbindlich über `source = outlook_import` und `source_reference` ermittelt.
- Wenn `outlook_event_id` fehlt, wird `source_reference = outlook_inbox:{id}` verwendet.
- Bereits fehlerhaft gespeicherte `converted_lead_id`-Werte werden beim Aufruf der falschen Lead-URL automatisch auf die echte Lead-ID umgebogen, sofern der zugehörige Outlook-Inbox-Eintrag gefunden wird.
- `lead_outlook_inbox.converted_lead_id` wird dabei auf die echte Lead-ID korrigiert.

## Prüfung

- `php -l public/index.php` erfolgreich.
