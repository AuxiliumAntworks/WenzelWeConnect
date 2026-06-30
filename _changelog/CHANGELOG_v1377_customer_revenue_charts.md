# v1377 – Unternehmensumsätze: Diagramme und globale Diagrammfarben

## Kundenakt → Umsätze

- Responsives Liniendiagramm für Umsatz und Deckungsbeitrag.
- Monatsdarstellung Jänner bis Dezember für das ausgewählte Umsatzjahr.
- Fehlende Monate werden mit 0 EUR dargestellt, damit der Jahresverlauf vollständig bleibt.
- Responsives Tortendiagramm für Umsatzanteile nach Teams.
- Maximal acht gut lesbare Segmente; bei mehr Teams werden kleinere Anteile unter „Sonstige“ zusammengefasst.
- Teams ohne positiven Nettoumsatz werden nicht als Anteil dargestellt; negative Teamumsätze werden transparent vermerkt.
- Diagramme folgen demselben Jahresfilter und derselben Unternehmenszuordnung wie Kennzahlen und Tabellen.
- Deutsche Euroformatierung, Legenden, Tastaturfokus und SVG-Tooltips.
- Native SVG-Ausgabe ohne externe Chart-CDN oder zusätzliche Bibliothek.

## Einstellungen → Design & PDF

Neue globale Diagrammfarben:

- Umsatz
- Deckungsbeitrag
- Teamfarben 1 bis 8

Die Werte werden in `design_settings` gespeichert und stehen als globale Design-Tokens zur Verfügung. Ungültige Farbwerte werden serverseitig auf definierte Standardwerte zurückgesetzt.

## Datenbank

Migration:

- `_database/migrations/168_revenue_chart_colors.sql`

Die Migration ergänzt ausschließlich globale Designeinstellungen und verändert keine Umsatzbuchungen.

## Technik

- Neues Frontend-Modul: `public/assets/admin/revenue-charts.js`
- Erweiterung des zentralen Design-Systems: `public/assets/design-system/wc-design-system.css`
- Build-ID: `v1377_customer_revenue_charts`
