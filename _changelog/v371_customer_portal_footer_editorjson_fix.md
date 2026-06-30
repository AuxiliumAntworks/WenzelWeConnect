# v371 – Kundenportal Footer: Editor.js JSON-Ausgabe korrigiert

## Änderung
- Die Fußzeile des Kundenportals gibt keine technischen Editor.js-Rohdaten mehr aus.
- Leere Editor.js-Werte wie `{"time":...,"blocks":[],"version":"..."}` werden als leer erkannt und unterdrückt.
- Beim Speichern der Kundenportal-Fußzeile wird der Footer-Text bereinigt.
- Falls ältere Daten bereits als Editor.js-JSON gespeichert wurden, wird daraus sauberer Plaintext erzeugt oder bei leerem Inhalt nichts angezeigt.

## Betroffene Datei
- `public/index.php`
