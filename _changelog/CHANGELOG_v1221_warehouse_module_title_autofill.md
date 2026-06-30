# v1221 – Lagerlogistik: Modulart als Angebotsbezeichnung vorbelegen

## Änderung
- Im Lagermodul wird die ausgewählte Modulart jetzt automatisch als Standardwert für „Bezeichnung im Angebot“ übernommen.
- Beim Wechsel der Modulart wird die Bezeichnung automatisch aktualisiert, solange sie noch ein Standardtitel ist oder leer ist.
- Manuell geänderte Bezeichnungen bleiben erhalten und werden beim Wechsel der Modulart nicht überschrieben.
- Serverseitige Normalisierung ergänzt: Wenn eine gespeicherte Bezeichnung noch eine Standardbezeichnung einer anderen Modulart ist, wird sie auf die aktuell ausgewählte Modulart korrigiert.

## Prüfung
- PHP-Syntaxprüfung für alle PHP-Dateien erfolgreich durchgeführt.
