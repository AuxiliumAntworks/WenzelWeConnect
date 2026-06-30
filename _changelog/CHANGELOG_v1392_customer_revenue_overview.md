# v1392 – Umsatzkennzahlen in der Kundenübersicht

## Neu

In `/admin/customers/` werden für Benutzer mit der Berechtigung `revenue.view` zwei zusätzliche Kennzahlen je Unternehmen angezeigt:

- Umsatz des aktuellen Kalenderjahres
- Umsatz insgesamt über alle vorhandenen Jahre

Beide Werte sind die kumulierte Summe aus Shipping.net und Translogica. Ein Klick auf den Wert öffnet die passende Umsatzansicht des Kunden mit dem aktuellen Jahr beziehungsweise dem Zeitraum „Gesamt“.

## Berechtigung und Datenschutz

- Spalten und Werte sind nur mit `revenue.view` sichtbar.
- Ohne Berechtigung wird keine Umsatzabfrage ausgeführt.
- Die bestehende Kundenberechtigung `customers.view` bleibt Voraussetzung für die Kundenübersicht.

## Performance

- keine Einzelabfrage je Kunde
- genau eine gruppierte Umsatzabfrage für die Unternehmen der aktuell sichtbaren Seite
- Filter auf `source IN (shippingnet, translogica)`
- Nutzung des vorhandenen Index `idx_revenue_fact_customer (customer_id, period_month)`
- fünf Minuten Sitzungscache je Benutzer und Unternehmen
- maximal 500 Cacheeinträge je Sitzung
- keine Datenbankmigration erforderlich
