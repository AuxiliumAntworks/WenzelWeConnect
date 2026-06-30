# v1217 – Hauptmenü Angebote auf Meine Angebote verlinkt

## Änderung
- Der Hauptpunkt **Angebote** in der Desktop-Navigation verlinkt jetzt direkt auf `/admin/offers?scope=mine`.
- Die Unterpunkte bleiben unverändert:
  - Alle Angebote
  - Meine Angebote
  - Meine Freigaben
  - Neues Angebot

## Ziel
- Schnellzugriff für Benutzer auf die eigene Angebotsliste.
- Keine Änderung an Listenlogik, Paginierung, Header-Logo, Fehlerseiten oder Freigabelogik.

## Performance
- Reine Navigationsänderung; keine zusätzlichen SQL-Abfragen, kein zusätzlicher Rendering-Aufwand.
