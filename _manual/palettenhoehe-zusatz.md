# Zusatz Palettenhöhe „(maximal)“ (25.11.2026)

## Auftrag und Entscheidungen
- Matrix-Grunddaten (Angebot → Frachtkosten): neues Freitextfeld „Zusatz Palettenhöhe“, im Formular mit „(maximal)“ vorbelegt. Der Text steht im PDF hinter der Höhe: „Palettenhöhe: 200 cm (maximal)“.
- Gilt für alle Mandanten und alle PDF-Vorlagen (Wenzel- und Mandantenpfad, auch Maut- und Paketländer-Matrizen über `basisMeta`).
- Bestand: Matrizen, deren Zusatz noch nie gespeichert wurde, bleiben im PDF unverändert. Der Zusatz erscheint erst nach dem Speichern der Grunddaten. Ein bewusst geleertes Feld bleibt leer, dann gibt es keinen Zusatz.
- Beim Löschen der Matrix wird der Zusatz zurückgesetzt, das Formular ist danach wieder vorbelegt.
- Layout (Nutzerentscheidung): Länge | Breite | Palettenhöhe | Zusatz als vier Viertel in einer Zeile. Dafür gibt es die neue Rasterklasse `wc-form-grid__quarter` (ab 800 px span 3, darunter eine Spalte). Gewicht von/bis bleiben halb.

## Technik
- Bausteinwert `freight_matrix_basis_pallet_height_note` in `offer_block_instances.data_json`. Fehlt der Wert oder ist er `null`, gilt er als nicht gespeichert. Keine Migration.
- `FreightMatrixFormatService`: `palletHeightNote()` (einzeilig, max. 100 Zeichen), `palletHeightNoteFormValue()`, `basisPalletHeightLabel()`. Die PDF-Ausgabe wird wie bisher maskiert.
- Kopieren/Versionieren übernehmen den Wert mit `data_json`. Der Mandanten-PDF-Pfad (`TenantOfferPdfMatrices`) übernimmt alle `freight_matrix_basis_*`-Werte.

## Prüfung
Lokal geprüft:
- Unit- und MariaDB-Tests: Speichern, Laden, Vorbelegung, leerer Wert, Löschen.
- Mandanten-PDF.
- Browser-Sichtprüfung bei 1440, 820 und 390 px.
- mPDF-Ausgabe.

Nicht geprüft: produktive Darstellung nach dem Upload.
