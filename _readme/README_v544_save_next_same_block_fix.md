# v544 – Speichern und weiter springt nicht weiter

## Problem

Der Button:

```text
Speichern und weiter
```

blieb immer im gleichen Baustein.

## Ursache

Die bisherige Ermittlung des nächsten Bausteins arbeitete mit der komplexen Struktur-/Unit-Logik. Dabei konnte der aktuelle Baustein erneut als nächster Treffer zurückkommen.

## Lösung

Die Ermittlung des nächsten Bausteins wurde vereinfacht und stabilisiert:

- Reihenfolge basiert jetzt direkt auf:
  - `document_sort_order`
  - `sort_order`
  - `id`
- nächster Datensatz mit höherer Reihenfolge wird geladen
- Sicherheitsprüfung verhindert Rücksprung auf denselben Baustein

## Verhalten

- Speichern → nächster Baustein
- letzter Baustein → zurück zur Angebotsübersicht
