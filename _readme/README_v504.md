# v504 – Frachtkostentabelle immer im Angebot speichern

## Problem

Beim Öffnen von `/admin/offers/freight/` konnte die Frachtkostentabelle fehlen, obwohl eine Stammmatrix ausgewählt bzw. dem Frachtkostenbaustein zugeordnet war.

## Korrektur

Die Frachtkostentabelle wird jetzt beim Öffnen der Frachtseite automatisch im Angebot gespeichert, wenn:

- ein konkreter Frachtkostenbaustein geöffnet wird,
- eine Matrix ausgewählt/zugeordnet ist,
- noch keine Angebots-Frachtzeilen für diesen Baustein vorhanden sind.

## Wichtig

Die PDF-Ausgabe und Bearbeitung arbeiten weiterhin ausschließlich mit gespeicherten Angebotsdaten aus `offer_freight_tariff_lines`.

## Neue technische Logik

- `wenzel_offer_freight_line_count(...)`
- `wenzel_offer_freight_matrix_materialize(...)`

Diese Logik übernimmt alle Matrixzellen aus der Stammmatrix in die Angebotsmatrix.

## Verhalten

- Kein bloßer Verweis auf die Stammmatrix.
- Die Tabelle ist im Angebot persistent vorhanden.
- Der Frachtkostenbaustein behält seine eigene Matrix.
- Mehrere Logistik-/Frachtbausteine bleiben getrennt.
