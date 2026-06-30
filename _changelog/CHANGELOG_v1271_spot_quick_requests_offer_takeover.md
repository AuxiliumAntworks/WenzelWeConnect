# v1271_spot_quick_requests_offer_takeover

## Fachliche Änderung
- Tagespreis-/Spot-Preisanfragen können jetzt ohne Angebotsmaske und ohne zwingenden Kunden erstellt werden.
- Kunde, Ansprechpartner, Angebot und Spot-Baustein sind optional und können später zugeordnet werden.
- Die LTL-/FTL-Eingabemasken enthalten dieselben Kernfelder wie der Baustein `freight.spot`.
- Im Spot-Baustein können vorhandene Preisanfragen einfach als neue Spot-Preiszeile übernommen werden.

## Neue/angepasste Routen
- `/admin/offers/price-requests/create`
- `/admin/offers/price-requests/create-save`
- `/admin/offers/price-requests/apply-to-spot-block`

## Datenbank
- `spot_price_requests.offer_id` und `block_instance_id` werden nullable.
- Neue optionale Felder: `customer_id`, `customer_contact_id`, `source_code`.

## Build
- `v1271_spot_quick_requests_offer_takeover`
