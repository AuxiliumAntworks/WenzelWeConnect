# Installation v1380

1. Paket vollständig über den bestehenden Systemstand einspielen.
2. Keine Datenbankmigration erforderlich.
3. Browser-Cache leeren, damit `revenue-charts.js?v=1380` geladen wird.
4. Folgende Auswertung öffnen:
   `/admin/revenue?period=year&from=2025-01-01&to=2025-12-31&customer_id=121&scope=company&group_customer_id=0`
5. Prüfen:
   - Liniendiagramm **Umsatz und Deckungsbeitrag · 2025** mit Jänner bis Dezember,
   - Tooltip an jedem Knoten,
   - Tortendiagramm **Umsatz nach Teams · 2025**,
   - Legende unterhalb des Tortendiagramms,
   - Reaktion auf Quelle, Zeitraum, Unternehmen und Konzern.
