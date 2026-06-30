# v443 – Fix Vorlagen: stabile Namen und Codes

## Änderungen
- Beim Bearbeiten bestehender Vorlagen bleibt der vorhandene `code` unverändert.
- `_2` wird nur noch bei echter Neuanlage erzeugt, niemals beim normalen Speichern einer bestehenden Vorlage.
- Die Duplikatsprüfung für Namen schließt die eigene Template-ID korrekt aus.
- Aktive Vorlagen dürfen keine identischen Namen mehr erhalten.
- Das Code-Feld ist beim Bearbeiten readonly, damit Name und Code nicht mehr unbeabsichtigt gegeneinander verschoben werden.

## Ursache
Die Update-Logik behandelte bestehende Vorlagen teilweise wie Neuanlagen. Dadurch konnte beim Speichern ein neuer Code mit Suffix `_2` entstehen und die Zuordnung von Name/Code wirkte inkonsistent.
