# v1275_spot_relation_blocks_ltl_ftl

## Änderung

- Korrektur der Länder-/Relationslogik für Tagespreis-Preisanfragen.
- FTL und LTL verwenden jetzt nicht mehr nur ein mehrwertiges Länderfeld, sondern vollständige Relation-/Bereichsblöcke.
- Der komplette Bereich „LTL-Daten“ kann dupliziert werden.
- Jeder LTL-Bereich enthält eigene Länder/PLZ sowie weiterhin mehrere Lademittelpositionen.
- FTL kann ebenfalls mehrere vollständige FTL-Relationen führen.
- Die Übernahme in den Baustein `freight.spot` berücksichtigt mehrere Relationen und erzeugt passende Spot-Zeilen.

## Technisch

- Speicherung weiterhin in `spot_price_requests.data_json`.
- Keine Datenbankmigration notwendig.
- Bestehende Preisanfragen aus v1273/v1274 bleiben lesbar und übernehmbar.
