# v1378 – Umsatzkarten und Diagramm-Bedienbarkeit

## Kundenakt → Umsätze

### Deckungsbeitrags-Kennzahlen

- In den Karten **DB Unternehmen** und **DB Konzern** wird der Deckungsbeitragssatz jetzt als Hauptwert dargestellt.
- Der absolute Deckungsbeitrag steht als ergänzender Wert darunter.
- Beispiel: `68,31 %` vor `408.193,34 €`.

### Liniendiagramm

- Jeder Datenknoten besitzt einen sofort sichtbaren, systemeigenen Tooltip.
- Der Tooltip zeigt Monat, Datenreihe und den vollständigen Eurobetrag.
- Bedienung per Maus, Touch-/Pointer-Ereignis und Tastaturfokus.
- Die Positionierung berücksichtigt die horizontal scrollbarere Mobilansicht.
- Für assistive Technologien erhält jeder Knoten eine vollständige ARIA-Beschriftung.

### Tortendiagramm

- Tortendiagramm und Legende werden nicht mehr nebeneinander in die schmale Diagrammkarte gezwängt.
- Das Diagramm steht zentriert oben, die Legende nutzt darunter die vollständige Kartenbreite.
- Die Legende ordnet sich abhängig vom verfügbaren Platz automatisch ein- oder mehrspaltig an.
- Lange Teamnamen, Eurobeträge und Prozentanteile bleiben vollständig lesbar.

## Technik

- Erweiterung `public/assets/admin/revenue-charts.js` um einen barrierearmen benutzerdefinierten Tooltip.
- Anpassung der Diagrammlayouts in `public/assets/design-system/wc-design-system.css`.
- Cache-Buster für Diagramm-JavaScript und Design-System auf Version 1378 erhöht.
- Keine Datenbankmigration erforderlich.
- Build-ID: `v1378_revenue_chart_usability`
