# v1183 Lagerlogistik Modul hinzufügen Fix

## Behoben
- Button `Modul hinzufügen` im Lagerlogistik-Baustein reagiert wieder.
- Fehlerhafte Inline-JavaScript-Escapinglogik ersetzt.
- Modul-Erzeugung robuster gemacht.
- Entfernen-Button und Modulart-Wechsel bleiben funktionsfähig.

## Ursache
Das dynamische Warehouse-Modul-Script konnte durch fehlerhaft escapte Zeichen in der JavaScript-Ausgabe abbrechen. Dadurch wurde der Klickhandler für `data-add-warehouse-module` nicht registriert.

## Prüfung
- `public/index.php`: PHP-Syntaxprüfung erfolgreich
- Warehouse-JavaScript: Syntaxprüfung erfolgreich
