# Kundenübersicht – Umsatz aktuelles Jahr und Gesamt

## Darstellung

Die Kundenliste zeigt berechtigten Benutzern zwei zusätzliche Spalten:

1. `Umsatz <aktuelles Jahr>`
2. `Umsatz insgesamt`

Die Werte umfassen alle einem Unternehmen zugeordneten Umsatzdatensätze aus Shipping.net und Translogica. Umsätze von Hauptadresse und Sub-/Projektadressen werden über `revenue_facts.customer_id` dem Unternehmen zugerechnet.

## Voraussetzung

- Berechtigung `revenue.view`
- vollständiges Umsatzschema aus Migration 164/165
- zugeordnete Umsatzdatensätze in `revenue_facts`

## Lastverhalten

Die Kundenliste führt keine N+1-Abfragen aus. Nur fehlende Cachewerte der aktuell geladenen Seite werden in einer gemeinsamen `GROUP BY customer_id`-Abfrage berechnet. Der Sitzungscache läuft nach fünf Minuten ab, sodass neue Imports zeitnah sichtbar werden.

## Installation

Keine Datenbankmigration erforderlich. Dateien des Pakets über den vorherigen Programmstand kopieren.
