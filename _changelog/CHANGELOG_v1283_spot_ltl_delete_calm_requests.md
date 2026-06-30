# v1283_spot_ltl_delete_calm_requests

## Behoben
- LTL-Relationen in den Spot-/Tagespreis-Daten können jetzt vollständig entfernt werden.
- Nach dem Entfernen einer LTL- oder FTL-Relation werden die Formularindizes konsequent neu aufgebaut.
- Neue Relationen nach einem Löschvorgang erzeugen keine doppelten Indizes mehr.
- Positionslöschung innerhalb einer LTL-Relation bleibt stabil; die letzte Position wird sauber geleert statt wirkungslos zu bleiben.

## Verbessert
- Vorhandene Schnell-Preisanfragen im Spot-Baustein werden ruhiger und professioneller als strukturierte Auswahlkarten dargestellt.
- Die Preisanfragen-Übersicht wurde von einer unruhigen, breiten Tabelle auf eine kompakte Kartenliste umgestellt.
- Status, Kunde, Angebot, Disponenten, Datum, Preis und Sperre sind nun klarer gruppiert.

## Technik
- Build-ID: `v1283_spot_ltl_delete_calm_requests`.
- Admin-CSS Cache-Buster auf `admin-pro.css?v=1283` erhöht.
