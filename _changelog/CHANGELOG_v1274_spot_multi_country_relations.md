# v1274_spot_multi_country_relations

## Änderung
- Spot-/Tagespreis-Preisanfragen unterstützen jetzt mehrere Länder je Relation.
- LTL und FTL haben statt einzelner Land-Felder jetzt Felder „Land/Länder Absender“ und „Land/Länder Empfänger“.
- Mehrere Länder können kommasepariert erfasst werden, z. B. `AT, DE, SI`.
- Die Anzeige, Mail-Zusammenfassung und Spot-Übernahme verwenden die neue mehrwertige Länderlogik.
- Bestehende Preisanfragen mit einzelnen Land-Feldern bleiben kompatibel.

## Betroffene Bereiche
- Schnell-Preisanfrage unter Angebote → Preisanfragen
- Preisanfrage aus Baustein `freight.spot`
- Zusammenfassung der Preisanfrage
- Mail an Disponenten
- Übernahme in den Baustein Frachtpreise SPOT

## Datenbank
- Keine Migration notwendig. Speicherung erfolgt weiterhin in `spot_price_requests.data_json`.
