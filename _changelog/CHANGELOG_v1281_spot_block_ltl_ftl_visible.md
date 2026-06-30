# v1281_spot_block_ltl_ftl_visible

## Änderung

- Baustein `freight.spot` sichtbar an neue Tagespreislogik angepasst.
- In der direkten Spot-Werteingabe ist jetzt je Angebotszeile eine Tagespreisart auswählbar:
  - LTL
  - FTL
  - Sonstige
- Je Spot-Zeile gibt es jetzt eine eigene Relation:
  - Von Land
  - Von PLZ
  - Nach Land
  - Nach PLZ
- Länder kommen aus den vorhandenen Länder-Stammdaten.
- Lademittel/Trailer bleibt in der Angebotszeile auswählbar.
- Übernommene Schnell-Preisanfragen speichern LTL/FTL und Relation ebenfalls in der Spot-Zeile.
- PDF-/Plain-Ausgabe zeigt Tagespreisart und Relation in der Beschreibung an.

## Keine Änderung

- Keine neue Preisanfrage aus dem Angebot heraus.
- Keine Datenbankmigration notwendig.
- Übernahme aus beantworteten Schnell-Preisanfragen bleibt bestehen.
