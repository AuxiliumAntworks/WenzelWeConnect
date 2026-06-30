# v377 – Leistungen: Staffel-Datenbasis Editor.js-Fix

## Korrigiert
- Die Staffel-Datenbasis der zentralen Leistungen wird nicht mehr durch Editor.js initialisiert.
- Leere Editor.js-JSON-Strukturen wie `{ "time": ..., "blocks": [], "version": "2.31.6" }` werden beim Speichern nicht mehr als Staffelwert interpretiert.
- Bereits übergebene Editor.js-Strukturen werden serverseitig abgefangen; insbesondere wird die Editor.js-Version nicht mehr als Zeile gespeichert.

## Betroffene Datei
- `public/index.php`
