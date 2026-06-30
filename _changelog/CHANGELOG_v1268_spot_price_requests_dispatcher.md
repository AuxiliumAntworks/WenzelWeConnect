# v1268 – Tagespreis-Preisanfragen an Disposition

## Neu
- Baustein `freight.spot` erweitert um LTL-/FTL-Erfassungsmasken für Tagespreis-Preisanfragen.
- Mehrfachauswahl von Disponenten beim Senden der Anfrage.
- Neue Rolle `Disponent` / `dispatcher` wird per Migration und Runtime-Ensure angelegt.
- Neues Angebots-Submenü `Preisanfragen` unter `Angebote`.
- Neue Dispo-Tabelle `/admin/offers/price-requests`.
- Detailseite `/admin/offers/price-requests/show?id=...` mit Sperrlogik beim Öffnen.
- Mailversand an ausgewählte Disponenten mit Link zur Anfrage.

## Datenbank
- Neue Tabelle `spot_price_requests`.
- Neue Tabelle `spot_price_request_dispatchers`.
- Neue Migration `_database/migrations/151_spot_price_requests_dispatcher.sql`.

## Hinweise
- Beim Öffnen eines Datensatzes wird dieser für 30 Minuten beziehungsweise bis zur nächsten Bearbeitung durch denselben User gesperrt.
- LTL-Defaults: ADR/B2C/Aviso/Ladeboardwand = Nein.
- FTL-Defaults: Standard-Planentrailer, seitliche Beladung, ADR/B2C/Aviso/Lademitteltausch = Nein.
