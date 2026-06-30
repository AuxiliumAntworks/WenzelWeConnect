# v485 – Frachtmatrix-Grunddaten

## Behoben
Die Beschreibung in den Grunddaten der kundenspezifischen Matrix wird jetzt korrekt aus den Angebots-/Bausteindaten wieder geladen.

Bisher wurde die Beschreibung zwar im Baustein gespeichert, die Maske hat nach dem Redirect aber wieder den Wert der allgemeinen Stammmatrix angezeigt.

## Neu
Neues Feld in den Matrix-Grunddaten:

- **Palettenhöhe cm**

## Speicherung
- Angebotsindividuelle Grunddaten werden im `data_json` des Frachtkosten-Bausteins gespeichert.
- Bei „Als neue allgemeine Matrix speichern“ wird die Beschreibung in die neue Stammmatrix übernommen.
- Die Palettenhöhe wird als `freight_tariff_sets.pallet_height_cm` gespeichert.

## Migration
Neue Migration:

```sql
110_freight_matrix_pallet_height_and_basis_description_fix.sql
```
