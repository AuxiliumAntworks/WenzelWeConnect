# v475 Kontakt-Gesamtbaustein sichtbar machen

## Änderung
Der Gesamtbaustein `Kontakt` wird beim Öffnen der Angebotsseite automatisch per Runtime-Upsert in der Bausteinbibliothek sichergestellt.

## Grund
Auf bestehenden Installationen war die Migration für den neuen Baustein nicht zwingend ausgeführt. Dadurch war der Baustein im Angebot nicht auswählbar.

## Wirkung
- `Kontakt` erscheint in der Bausteinauswahl.
- Der Baustein bündelt Unternehmen, Ansprechpartner und Auftragskontakt.
- Die bestehende Kontaktgruppenlogik aus v474 bleibt erhalten.
