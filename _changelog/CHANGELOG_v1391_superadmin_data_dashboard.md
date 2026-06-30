# v1391 – Datendashboard für Superadmins

## Neu

Auf dem Admin-Dashboard wird ausschließlich für Superadmins ein systemweites Datendashboard angezeigt.

Gezählt werden:

- Adressen / Unternehmen mit Hauptadresse (`customers`)
- Subadressen (`customer_addresses`)
- Kunden-Ansprechpartner (`customer_contacts`)
- Angebote (`offers`)
- Schnell-/Spot-Preisanfragen (`spot_price_requests`)
- Benutzer (`users`)
- Wenzel-Ansprechpartner (`wenzel_contacts`)
- Umsatzdatensätze (`revenue_facts`)

## Technik

- exakte `COUNT(*)`-Werte
- nur zwei Datenbankabfragen im Normalfall: Tabellenprüfung und gemeinsame Zählung per `UNION ALL`
- fünf Minuten Session-Cache zum Schutz vor wiederholten Vollzählungen großer Umsatzdatenbestände
- manueller Aktualisieren-Button für Superadmins
- fehlende Tabellen werden robust als nicht verfügbar angezeigt
- Umsetzung sowohl im Frontcontroller-Dashboard als auch im direkten `/admin/`-Fallback
- keine Datenbankmigration erforderlich
