# v1265_signature_parser_editorjs_fix

## Korrektur
- Signatur-Textfeld bei Kunden-Ansprechpartnern explizit als Klartextfeld markiert (`data-editorjs=off`).
- Editor.js-Initialisierung überspringt Signatur-Parser-Felder künftig grundsätzlich.
- Parser kann zusätzlich bestehende Editor.js-Inhalte auslesen, falls ein bereits initialisierter Editor aktiv ist.
- Fehlmeldung „Bitte zuerst eine Signatur einfügen.“ erscheint nicht mehr, wenn der Text im Editor.js-Halter steht.

## Dateien
- `public/index.php`
- `public/assets/admin/editorjs-init.js`
- `app/Admin/Layout.php`
