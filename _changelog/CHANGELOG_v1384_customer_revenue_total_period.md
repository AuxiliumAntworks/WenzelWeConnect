# v1384 – Kundenumsätze: Gesamtzeitraum

## Zeitraumfilter im Kundenakt

- Vor den dynamisch ermittelten Jahresbuttons steht nun der Button **Gesamt**.
- Die Filterbezeichnung wurde von **Jahr** auf **Zeitraum** geändert.
- `revenue_year=all` aktiviert den Gesamtzeitraum.
- Die Auswahl wird pro Kunde und Benutzersitzung gespeichert.
- Ein bewusster Wechsel zu einem einzelnen Jahr bleibt weiterhin möglich.

## Gesamtlogik

- Der Gesamtzeitraum reicht automatisch vom frühesten bis zum neuesten vorhandenen Umsatzjahr.
- Kennzahlen, Quellenvergleich, Adressauswertung, Buchungslinks sowie Unternehmens- und Konzernauswertung verwenden dieselbe Zeitspanne.
- Überschriften und Leerzustände zeigen eindeutig, ob ein Jahr oder der Gesamtzeitraum aktiv ist.

## Diagramme

- Das Liniendiagramm zeigt im Gesamtmodus alle Monate der gesamten Zeitspanne.
- Monatslabels enthalten zusätzlich das zweistellige Jahr, zum Beispiel `Jän 24`.
- Lange Zeitreihen werden horizontal scrollbar dargestellt.
- Tooltip-Positionen berücksichtigen den horizontalen Scrollstand korrekt.
- Das Tortendiagramm aggregiert die Teamumsätze über den gesamten aktiven Zeitraum.

## Datenbank

Keine Migration erforderlich.

## Build

- Build-ID: `v1384_customer_revenue_total_period`
