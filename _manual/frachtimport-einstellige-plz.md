# Frachtimport Gewichtsstaffel: einstellige PLZ-Bereiche

Stand 02.11.2026 – lokal geprüft, zum Upload bereitgestellt. Upload und produktive Abnahme offen.

## Anlass

Der Excel-Import einer Gewichtsstaffel im Angebot 855 (`/system/offers/freight/?offer_id=855&block_instance_id=11871`) ist fehlgeschlagen:
„Zeile 2, Zone 1–5: Ungültige Regionsbezeichnung“. Zeile 2 enthält „2, 3 | 4, 5 | 6, 7, 1 | 8 | 9“.

## Ursache (im Code belegt)

`FreightMatrixWeightParser` hat in der Zonenzeile nur zweistellige PLZ („12“, „12-15“) als PLZ erkannt.
Jede andere Angabe hat er als Regionsname behandelt. Ein Regionsname darf nicht mit einer Ziffer beginnen,
deshalb wurde die Zeile abgelehnt. Die nachgelagerte Auswertung `ZoneModelService::parsePostalCodeCell()`
und der Palettenstaffel-Parser verarbeiten einstellige Angaben und Listen bereits.

## Änderung

Nutzerentscheidung 02.11.2026: Die Angaben sind PLZ-Bereiche („2, 3“ = PLZ beginnend mit 2 oder 3).

- Der Parser erkennt jetzt ein- und zweistellige PLZ. Bereiche müssen auf beiden Seiten gleich viele
  Stellen haben. Listen sind mit `,`, `;` oder `/` getrennt.
- Jeder Bereich einer Liste wird darauf geprüft, ob er absteigend ist.
- Unverändert abgelehnt werden: dreistellige Angaben, gemischte Stellenzahl („8-85“), doppelte
  Trennzeichen sowie Text gemischt mit Zahlen.
- Unverändert bleiben Regionsnamen, Preise, Gewichtsstaffeln, Speicherung und PDF.

## Prüfung (lokal)

- Neuer Regressionsfall in `tests/freight_matrix_weight_plz_test.php` mit der gemeldeten Tabelle: Preise,
  Zonenmodell (1: 2-3, 2: 4-5, 3: 1 und 6-7, 4: 8, 5: 9) und fehlerhafte Varianten.
- Bestanden: `freight_matrix_weight_plz`, `freight_matrix_weight_import`, `freight_matrix_weight_regions`,
  `freight_matrix_import_selection`, `freight_weight_header_native`, `offer_freight_import_validation`,
  `offer_freight_import_feedback`, `freight_matrix_weight_additional_pdf`, `freight_matrix_weight_regions_pdf`.
- Gegen isolierte, nur über Socket erreichbare MariaDB-Instanzen bestanden: `offer_freight_weight_plz_storage`,
  `offer_freight_weight_import`, `offer_freight_weight_regions`.
- Nicht ausgeführt: `offer_freight_basis_weight_mariadb_test.php`. Er braucht eine eigene Instanz `-matrixdest`.

## Grenzen

Die Zuordnung echter Sendungs-PLZ zu einstelligen Bereichen wurde nur über den bestehenden Zonenmodell-Weg
geprüft, nicht separat im Produktivablauf. Am operativen Angebot 855 wurde kein Testimport ausgeführt.
