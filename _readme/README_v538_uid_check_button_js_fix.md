# v538 – UID-Prüfen Button reagiert

## Problem

Beim Klick auf **UID prüfen** passierte im Kundenformular nichts.

## Ursache

Das erzeugte JavaScript war zu fragil aufgebaut. HTML wurde als String mit komplexen Escapes zusammengesetzt. Dadurch konnte das Script im Browser abbrechen, bevor der Click-Handler registriert wurde.

## Lösung

Das JavaScript wurde ersetzt durch eine robuste Variante:

- Initialisierung erst nach `DOMContentLoaded`
- direkter `onclick`-Handler am Button
- Ergebnisbox wird über DOM-Elemente erzeugt
- `fetch()` mit `credentials: same-origin`
- JSON-Antwort wird geprüft
- Fehler werden sichtbar im Formular ausgegeben

## Betroffene Seite

```text
/admin/customers/edit/
/admin/customers/create/
```

## Endpoint

```text
/admin/customers/check-vat
```
