# v1317 – Frachtkosten Tagespreise: Schnell-Preisanfrage suchen

## Ziel
Der Baustein „Frachtkosten Tagespreise / Frachtkosten SPOT“ soll nicht mehr alle vorhandenen Schnell-Preisanfragen direkt in der Angebotsbearbeitung anzeigen. Stattdessen öffnet ein eigener Button eine Such- und Auswahlseite.

## Änderungen
- Im SPOT-Baustein wurde die eingebettete Liste aller Schnell-Preisanfragen entfernt.
- Neuer Button im Baustein: „Schnell-Preisanfrage suchen“.
- Neue Route: `/admin/offers/price-requests/search-for-spot?offer_id=...&block_instance_id=...`.
- Die neue Seite bietet eine clientseitige Livesuche nach:
  - Kunde
  - Relation / PLZ
  - Anfrageart LTL / Stückgut / FTL
  - Status
  - Preis
  - Angebotsnummer / Angebotstitel
- Pro Suchtreffer gibt es einen direkten Button „Übernehmen“.
- Die Übernahme verwendet weiterhin die bestehende sichere Route `/admin/offers/price-requests/apply-to-spot-block`.
- Nicht übernehmbare Anfragen bleiben sichtbar, können aber nicht übernommen werden.

## Wirkung
- Die Angebotsbearbeitung bleibt deutlich ruhiger und performanter.
- Die Auswahl von Tagespreis-Preisanfragen erfolgt gezielt über eine eigene Arbeitsseite.
- Die bestehende Übernahmelogik bleibt erhalten: Transportdaten, Positionen und vorhandene Positionspreise werden in den SPOT-Baustein übernommen.

## Technische Hinweise
- Neuer Renderer: `wenzel_spot_price_request_search_card_html()`.
- Bestehende Funktion `wenzel_spot_price_request_offer_block_options()` bleibt Datenquelle.
- Bestehende Fallback-/Sicherheitslogik der Übernahme bleibt unverändert.
