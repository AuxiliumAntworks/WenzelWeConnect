# v406 – Frachtkosten: Zeile löschen und Angebotsvorschau entfernen

## Geändert
- Auf `/admin/offers/freight/` wurde in der kundenspezifischen Matrix pro Zeile die Funktion **Zeile löschen** ergänzt.
- Beim Löschen werden alle Angebots-Frachtpositionen dieser Matrixzeile für das aktuelle Angebot bzw. den aktuellen Frachtkosten-Baustein entfernt.
- Die Stammmatrix-Zeile bleibt erhalten; gelöscht wird nur die kundenspezifische Angebotszeile.
- Die Vorschau **„Ausgabe im Angebot“** wurde von der Frachtkosten-Bearbeitungsseite entfernt.

## Technisch
- Neue POST-Aktion `delete_offer_matrix_row` in `/admin/offers/freight`.
- Löschung erfolgt anhand von `offer_id`, `tariff_set_id`, `price_row_id` und optional `block_instance_id`.
- Nach dem Löschen wird die Angebotsmatrix-Sortierung neu aufgebaut.
