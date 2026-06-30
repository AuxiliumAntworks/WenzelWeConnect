# v1273 – Spot-Preisanfragen: Land & LTL-Positionen

## Änderungen
- Schnell-Preisanfragen und Baustein `freight.spot` erhalten bei LTL und FTL eigene Felder für Land Absender und Land Empfänger.
- LTL-Preisanfragen unterstützen mehrere Positionen.
- LTL-Lademittel werden aus den Stammdaten geladen.
- Höhe wird bei LTL als eigenes Feld geführt.
- Zusammenfassungen, Mails und Detailansichten zeigen Route inklusive Land und PLZ.
- Übernahme aus Preisanfragen in den Baustein Frachtpreise SPOT erzeugt bei mehreren LTL-Positionen mehrere Spot-Zeilen.

## Datenbank
- Keine neue Migration notwendig. Die erweiterten Daten werden im bestehenden `data_json` der Tabelle `spot_price_requests` gespeichert.

## Build
- `v1273_spot_country_ltl_positions`
