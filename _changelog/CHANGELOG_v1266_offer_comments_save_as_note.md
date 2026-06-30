# v1266_offer_comments_save_as_note

## Änderung
- Im Bereich „Kommentare / Leads zum Angebot“ gibt es zusätzlich den Button „Als Notiz speichern“.
- Diese Speicherung erzeugt keinen Lead, sondern speichert die Eingabe nur am Angebot.
- Bestehende Funktion „Kommentar als Lead speichern“ bleibt unverändert.
- Angebotsnotizen werden im Kommentarbereich separat als „Angebotsnotizen“ angezeigt.

## Datenbank
- Neue Tabelle `offer_notes` für reine Angebotsnotizen.
- Runtime-Schema-Ensure legt die Tabelle bei Bedarf automatisch an.

## Betroffene Dateien
- `public/index.php`
- `_database/migrations/150_offer_notes.sql`
