# v1288 – Preisanfrage: Preisantwort aus Positionspreisen

## Fachliche Änderung

Die Preisantwort einer Spot-/Tagespreis-Preisanfrage wird nicht mehr als frei eingegebener Gesamtpreis verstanden. Der Gesamtwert ergibt sich automatisch aus den Einzelpreisen der Positionen:

- LTL: Summe der Preise aller LTL-Positionen
- FTL: Summe der Preise aller FTL-Relationen

## Umsetzung

- Feld „Gesamtpreis / Kondition“ aus der Bearbeitung entfernt.
- Anzeige „Berechnete Preisantwort“ ergänzt.
- Detailseite zeigt die berechnete Preisantwort readonly an.
- Einzelpreise werden weiterhin direkt in den LTL-/FTL-Zeilen gepflegt.
- Beim Speichern wird `dispatcher_price` automatisch aus den Positionspreisen abgeleitet.
- Preisanfrage gilt nur als übernehmbar, wenn alle erwarteten Positions-/Relationspreise erfasst sind.
- Bei unvollständiger Preisantwort zeigt das System z. B. „1 von 3 Positionspreisen erfasst“.
- Übernahme in den SPOT-Baustein verwendet ausschließlich Positions-/Relationspreise; ein berechneter Gesamtpreis wird nicht mehr als Einzelzeilenpreis missbraucht.

## Technische Hinweise

Neue Hilfsfunktionen:

- `wenzel_spot_price_request_payload_price_items()`
- `wenzel_spot_price_request_expected_price_count()`
- `wenzel_spot_price_request_payload_prices_complete()`
- `wenzel_spot_price_request_parse_money_amount()`
- `wenzel_spot_price_request_price_currency()`
- `wenzel_spot_price_request_calculated_price_summary()`

Geändert:

- `wenzel_spot_price_request_price_summary()`
- `wenzel_spot_price_request_has_price()`
- `wenzel_spot_price_request_to_spot_rows()`
- `/admin/offers/price-requests/edit`
- `/admin/offers/price-requests/update`
- `/admin/offers/price-requests/show`
- `/admin/offers/price-requests/respond`
