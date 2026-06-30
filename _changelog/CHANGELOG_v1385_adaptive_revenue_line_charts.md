# v1385 – Adaptive Liniendiagramme für Umsatzzeiträume

## Änderung

Liniendiagramme für Umsatz und Deckungsbeitrag passen ihre Zeitachse jetzt automatisch an die gewählte Zeitspanne an:

- bis 18 Monate: monatliche Werte,
- 19 bis 48 Monate: Quartalswerte,
- mehr als 48 Monate: Jahreswerte.

Die Logik gilt einheitlich für:

- den Kundenakt unter **Umsätze**,
- die zentrale Umsatzübersicht unter `/admin/revenue`.

## Details

- Quartals- und Jahreswerte werden aus den vorhandenen Monatsaggregaten korrekt summiert.
- Fehlende Zeitabschnitte bleiben als Nullwerte sichtbar, damit die Zeitachse lückenlos ist.
- Beschriftungen und Untertitel wechseln passend zwischen monatlich, quartalsweise und jährlich.
- Tooltips an den Knoten zeigen weiterhin den vollständigen Umsatz bzw. Deckungsbeitrag.
- Die Punktabstände des SVG-Diagramms werden je Granularität angepasst.
- Keine Datenbankmigration erforderlich.

## Build

`v1385_adaptive_revenue_line_charts`
