# v497 – Angebotsfreigabe: Rückmeldung sauber anzeigen

## Problem
In der Freigabeseite wurde bei leerer Editor.js-Rückmeldung rohes JSON angezeigt, z. B.:

```json
{"time":1780413804162,"blocks":[],"version":"2.31.6"}
```

## Lösung
- Freigabe-Rückmeldungen werden beim Speichern und Anzeigen normalisiert.
- Editor.js-JSON mit leeren `blocks` wird als leer behandelt.
- Editor.js-Inhalte mit Text werden als Klartext angezeigt.
- Leere Protokoll-Rückmeldungen werden als `—` dargestellt.

## Betroffene Bereiche
- Letzte Rückmeldung auf der Freigabeseite
- Freigabeprotokoll
- Speichern von Freigabe-Anforderung, Freigabe und Änderungsanforderung
