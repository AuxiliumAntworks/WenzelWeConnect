# v410 – Frachtkosten: Zeile hinzufügen FK-Fix

## Fehlerbild
Beim Hinzufügen einer neuen Zeile in Schritt 3 der kundenspezifischen Frachtmatrix konnte ein SQL-Fehler auftreten:

`SQLSTATE[23000]: Integrity constraint violation: 1452 ... fk_offer_freight_lines_row ... price_row_id`

## Ursache
Nach dem Insert in `freight_tariff_price_rows` wurde `lastInsertId()` verwendet. Durch den globalen Audit-Layer kann nach dem Insert ein zusätzlicher Audit-Datensatz geschrieben werden. Dadurch konnte in Einzelfällen die Audit-ID statt der neuen Matrixzeilen-ID als `price_row_id` verwendet werden.

## Änderung
- Insert der neuen Preiszeile in `freight_tariff_price_rows` wird beim Ermitteln der neuen ID ohne Audit ausgeführt.
- Die ID wird dadurch korrekt und stabil aus der eigentlichen Matrixzeilen-Tabelle gelesen.
- Vor manuellen Inserts/Updates in `offer_freight_tariff_lines` wird `price_row_id` zusätzlich serverseitig gegen `freight_tariff_price_rows` validiert.
- Ungültige `price_row_id` wird auf `NULL` gesetzt, statt einen FK-Fehler auszulösen.

## Betroffene Seite
- `/admin/offers/freight/`
- Schritt 3: Kundenspezifische Matrix bearbeiten → Zeile anlegen
