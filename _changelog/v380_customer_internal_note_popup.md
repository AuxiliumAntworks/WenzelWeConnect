# v380 – Interne Kundennotiz als Popup bei Angebotserstellung

## Geändert
- Bei Erstellung eines neuen Angebots wird die interne Kundennotiz des gewählten Kunden automatisch als Popup angezeigt.
- Das Popup erscheint auch beim Wechsel des Kunden im Angebotsformular, sofern für den Kunden eine interne Notiz hinterlegt ist.
- Editor.js-/JSON-Inhalte werden vor der Ausgabe in lesbaren Klartext umgewandelt.
- Kundennotizen werden nicht extern ausgegeben, sondern nur intern im Adminbereich angezeigt.

## Betroffene Datei
- `public/index.php`
