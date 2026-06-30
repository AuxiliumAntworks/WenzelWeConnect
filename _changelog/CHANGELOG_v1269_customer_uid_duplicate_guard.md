# v1269 – Kundenanlage: UID-Duplikate verhindern

## Änderung
- Bei der Kundenanlage wird eine eingegebene UID gegen bestehende Kunden geprüft.
- Wenn die UID bereits vorhanden ist, wird kein neuer Kunde angelegt.
- Beim Bearbeiten eines Kunden darf eine UID nicht auf eine UID geändert werden, die bereits bei einem anderen Kunden gespeichert ist.
- UID-Vergleich erfolgt normalisiert, z. B. mit/ohne Leerzeichen oder Sonderzeichen.
- Im Formular erscheint ein Hinweis mit Link zum bestehenden Kunden.

## Betroffene Datei
- `public/index.php`

## Migration
- Keine Datenbankänderung notwendig.
