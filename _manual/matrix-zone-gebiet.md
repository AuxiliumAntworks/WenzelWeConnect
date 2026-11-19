# Matrix-PDF: Zonenüberschrift und Gebiets-Freitext (12.11.2026)

Anlass: Angebot 686. Die beiden Frachtmatrizen haben Zonen ohne PLZ. Als Zonenname ist nur Freitext gespeichert („Graz“, „Steiermark, Rest“, …). Im PDF stand deshalb „Zone Graz“ im Kopf, und es gab keine zweite Zeile.

## Entscheidungen des Nutzers (12.11.2026)

- Kopfzeile: „Zone <Nummer>“. Der Gebiets-Freitext steht in der zweiten Zeile und ist formatiert wie die PLZ-Zeile (grau, 8,5 pt, rechtsbündig, Umbruch wie bei PLZ ab 15 Zeichen an Kommas).
- Beschriftung der zweiten Zeile in der ersten Spalte: „Gebiet“. Hat die Matrix nur PLZ: „PLZ“ wie bisher. Haben Zonen Gebiet und PLZ: „Gebiet / PLZ“, beides untereinander in derselben Zelle.
- Gilt für alle PDF-Vorlagen (gemeinsame Vorlage `matrix-pdf.php`, Mandantenpfad, Notfall-PDF).
- Gilt für alle Matrizen mit Freitext-Zonennamen, auch für bestehende Angebote beim nächsten Erzeugen. Archivierte und versendete PDFs sowie gespeicherte Daten bleiben unverändert.

## Regel (`App\Views\FreightMatrixPdfHeaders::zoneArea()`)

Als Gebiets-Freitext gilt ein Zonenname, der
- eine Zonennummer ≥ 1 hat,
- nicht „Zone“ enthält und keine reine Zahl ist, und
- nicht zu einer Länder-Paketmatrix, IBC-Destinationsmatrix, Palettenmaut-Matrix oder Gewichtsspalten-Matrix („bis 50 kg“) gehört.

Alle anderen Fälle bleiben unverändert: „Zone 3“, „Zone 1 Nord“, reine Zahlen → „Zone 4“, Zonen ohne Nummer.

## Geänderte Dateien

| Datei | Änderung |
| --- | --- |
| `app/Views/FreightMatrixPdfHeaders.php` | neue Darstellungsfunktionen `zoneArea()`, `zoneHeading()`, `areaRow()` |
| `app/Views/offers/freight/matrix-pdf.php` | Kopf und zweite Zeile über die gemeinsamen Funktionen |
| `app/Services/OfferPdfService.php` | Notfall-PDF (native) nach derselben Regel |
| `app/Tenancy/TenantOfferPdfMatrices.php` | Zonennummer an die Darstellung weitergeben (Mandantenpfad) |

Keine Migration, keine Einstellung, keine Datenänderung.

## Prüfungen (lokal)

- Neuer Test `tests/freight_matrix_pdf_zone_area_test.php`: Regel inkl. Sonderformen, Gewichtsspalten, Gebiet/PLZ-Mischfall, HTML der Matrix wie in Angebot 686, echtes mPDF- und Notfall-PDF mit Wortpositionen („Zone“ ×5 in einer Zeile, „Gebiet“ am linken Rand, Gebiet zwischen Kopf und Preisen).
- An das neue Verhalten angepasst: `tests/offer_freight_pdf_renderer_test.php` (Zone „Süd <B>“ → Kopf „Zone 2“, Zeile „Gebiet / PLZ“), `tests/freight_matrix_weight_regions_pdf_test.php` (Fixture Graz/Steiermark Rest: 5 zusätzliche rechtsbündige Gebietszellen).
- Grün: die übrigen Matrix-PDF-Tests (Kopf, Abstände, Staffeln, linker Rand, Legende, einzeilige Preise, je Lademittel, Mandantenmatrizen u. a.).
- Schon ohne diese Änderung rot (Basisvergleich in einer Kopie mit HEAD-Ständen): `monolith_growth_guard_test` (bestehende Service-Aufrufe in `matrix-pdf.php`), `freight_matrix_bundle/ibc_destinations/pallet_tiers/parcel_country_pdf_test`, `freight_wp_retirement_test`, `tenant_offer_pdf_composite_parity/matrix_presentation/matrix_labels_test`, `offer_freight_pdf_connection_fallback_test`. Tests, die eine lokale MariaDB brauchen, wurden nicht ausgeführt.
- Sichtprüfung: `_manual/nachweise/matrix-zone-gebiet-20261112/` (mPDF und Notfall-PDF, 5 Zonen × 10 Zeilen).

## Offen

- Upload durch den Nutzer und Abnahme im Zielsystem (PDF von Angebot 686 neu erzeugen).
- Bei Umbruch entfällt das Komma am Zeilenende, wie bei PLZ („Steiermark, Rest“ wird zu „Steiermark“ / „Rest“).
