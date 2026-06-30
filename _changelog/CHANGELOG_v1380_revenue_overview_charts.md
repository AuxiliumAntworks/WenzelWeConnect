# v1380 – Diagramme in der zentralen Umsatzübersicht

## Umsätze → Übersicht

- Die zentrale Auswertung unter `/admin/revenue` zeigt nun direkt unter den Kennzahlen ein Liniendiagramm für Umsatz und Deckungsbeitrag.
- Für den Zeitraum **Jahr** werden alle zwölf Monate dargestellt; Monate ohne Buchungen erscheinen mit 0 EUR.
- Die Knoten zeigen bei Mausberührung und Tastaturfokus Monat, Datenreihe und vollständigen Eurobetrag.
- Ein Tortendiagramm zeigt die Umsatzanteile nach Teams.
- Die Legende wird unterhalb des Tortendiagramms über die volle Kartenbreite dargestellt.
- Bei mehr als acht Teams werden kleinere Anteile unter **Sonstige** zusammengefasst.
- Negative Teamumsätze werden nicht als positive Anteile dargestellt und mit einem Hinweis erklärt.

## Filterkopplung

- Beide Diagramme verwenden exakt dieselben Filter wie Kennzahlen und Tabellen: Zeitraum, Jahr, Quelle, Unternehmen und Konzern.
- Der verlinkte Aufruf für Unternehmen 121 und das Kalenderjahr 2025 zeigt damit ausschließlich die gefilterten Daten dieses Unternehmens.
- Die Diagrammüberschriften zeigen den tatsächlich ausgewerteten Zeitraum.

## Design & Technik

- Umsatz-, Deckungsbeitrags- und Teamfarben stammen aus den zentralen Diagrammfarben unter **Einstellungen → Design & PDF**.
- Bestehende native SVG-Diagrammlogik wird wiederverwendet; keine externe Chart-Bibliothek oder CDN-Abhängigkeit.
- Barrierefreie Diagrammbeschriftung wurde auf den jeweils aktiven Zeitraum erweitert.
- Keine Datenbankmigration erforderlich.
- Build-ID: `v1380_revenue_overview_charts`
