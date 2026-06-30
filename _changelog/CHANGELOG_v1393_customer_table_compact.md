# v1393 – Kundenübersicht kompakt

## Geändert

In `/admin/customers/` wurden die Tabellenspalten **Kontakte** und **Adressen** entfernt.

Die zweite Umsatzspalte heißt nun kurz **Umsatz** statt **Umsatz insgesamt**. Inhalt und Verlinkung bleiben unverändert: Sie zeigt den kumulierten Gesamtumsatz aus Shipping.net und Translogica über alle vorhandenen Jahre.

## Performance

Die für die entfernten Spalten verwendeten Joins und Zählungen auf `customer_contacts` und `customer_addresses` wurden ebenfalls aus Haupt- und Count-Abfrage entfernt. Damit entstehen für die ausgeblendeten Daten keine unnötigen Datenbankoperationen mehr.

## Technik

- alte Sortierparameter `contact_count` und `address_count` fallen automatisch auf Sortierung nach Kundenname zurück
- Livesuche, Alphabetfilter, Statusfilter und Pagination bleiben unverändert
- keine Datenbankmigration erforderlich
