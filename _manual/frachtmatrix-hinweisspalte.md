# Frachtmatrix: Spalte „Hinweis“ (09.11.2026)

## Anlass

Palettenstaffeln wie

| | Zone 1 | Hinweis |
|---|---|---|
| | Österreich | |
| bis 12 Pal. | € 721,00 | 1/4 LKW |
| bis 24 Pal. | € 1.081,50 | 1/2 LKW |
| bis 48 Pal. | € 1.802,50 | Komplett LKW |

sollen einen Freitext je Zeile mitführen, der im Angebots-PDF erscheint.

## Nutzerentscheidungen 09.11.2026

- Der Hinweis erscheint in der Matrix und im Angebots-PDF.
- Eigenes Feld „Hinweis“ (`hint_text`), getrennt vom bestehenden Feld „Info“. „Info“ enthält produktiv automatische Importtexte („Pauschalpreis bis zur angegebenen Menge“ …) und Quellhinweise und bleibt intern.
- PDF: alle Vorlagen (Jahresofferte, Tagespreisofferte), Spalte nur, wenn die Frachttabelle mindestens einen Hinweis enthält. Position rechts nach den Preisen.
- Import: alle Formate mit Mengen-/Gewichtszeilen.

## Umsetzung

- Migration `491_freight_matrix_row_hints.sql`: `hint_text VARCHAR(500) NULL` in `freight_tariff_price_rows` und `offer_freight_matrix_rows`. Additiv, mit altem Code verträglich. **Vom Nutzer am 09.11.2026 ausgeführt**, Spalten produktiv lesend bestätigt.
- Import: Kopfzelle „Hinweis“ (auch „Hinweise“) direkt rechts der letzten Zone; danach keine weiteren Spalten. Unterstützt in Palettenstaffel, Paketpreisen, Gewichtsmatrix, EWP-Gewichtsstaffel, Einzelpreis, Europaletten-Tabelle und im allgemeinen Länder-/LDM-Parser. Im allgemeinen Parser wird „Hinweis“ damit nicht mehr als „Info“ gelesen; „Info“, „Information“, „Bemerkung“ bleiben „Info“. Max. 500 Zeichen, keine spitzen Klammern. Hinweise in Zonen-/PLZ-Zeilen sind Fehler.
- Ein Import ohne Hinweisspalte lässt vorhandene Hinweise unverändert (auch bei erneutem Import). Ein Import mit Hinweisen ohne Migration 491 bricht mit Hinweis auf die Migration ab, ohne Daten zu ändern.
- Matrix-Editor (`/system/settings/tariff-matrix`): neues Feld „Hinweis (PDF)“ je Zeile unter „Info“, volle Breite (gleiches Muster wie „Info“). Erscheint erst, wenn Migration 491 ausgeführt ist.
- Angebot: Beim Übernehmen/Speichern der Matrix ins Angebot wird der Hinweis in den Angebotsstand (`offer_freight_matrix_rows`) kopiert. Das PDF liest ihn **nur** aus dem Angebotsstand, nie live aus der Stammmatrix. Bestehende Angebote ändern sich erst, wenn ihre Matrix im Angebot neu übernommen wird.
- PDF: mPDF-Template `offers/freight/matrix-pdf.php` und SimplePdf-Fallback (`OfferPdfService`) erhalten die letzte Spalte „Hinweis“ (linksbündig, umbrechend; 20 % Breite, ab 6 Zonen 14 %). Preisspalten bleiben rechtsbündig.
- Matrix kopieren übernimmt Hinweise.

## Nicht abgedeckt

Länder-Paket-Tabelle (Gewichte sind dort Spalten), Bündel, Palettenmaut, IBC-Ortsmatrix, Zonenblöcke („Zone 1: …“) und der KI-Import haben eigene Strukturen und keine Hinweisspalte. Die Webansicht der Frachttabelle im Angebot zeigt den Hinweis nicht (nicht beauftragt).

## Bekannter Altbefund (nicht geändert)

Im allgemeinen Parser („AT | Zone 1 | Info“) hält die PLZ-Erkennung eine Preiszeile mit Info-Text fälschlich für eine PLZ-Zeile („Keine Preiszeilen erkannt“). Das besteht schon im Ausgangsstand. Für die neue Hinweisspalte ist es behoben (Hinweisspalte wird bei der PLZ-Erkennung ausgenommen), für „Info“ bewusst nicht.

## Prüfung (lokal)

- `tests/freight_matrix_row_hint_test.php`: 8 Importformate, ungültige Layouts, Trennung Info/Hinweis, Kette Stammzeile → Angebotsstand → PDF-Gruppen → gerendertes PDF, kein Live-Lesen aus der Stammmatrix, Info nicht im PDF, PDF unverändert ohne Hinweise.
- `tests/freight_matrix_zone_text_storage_test.php` (isolierte MariaDB): Migration 491 zweimal ausgeführt, Bestandsdaten unverändert; Fehlermeldung ohne Migration ohne Datenänderung; Speicherung; erneuter Import ohne Hinweisspalte behält Hinweise; Info bleibt.
- Vorher/Nachher-Vergleich von 388 Fracht-, Zonen-, PDF- und Einstellungstests: keine neue Regression.
- PDF-Sichtprüfung mit mPDF und echten PDF-Styles: `nachweise/frachtmatrix-hinweisspalte-20261109/pdf-frachttabelle-hinweis.png`.
- Nicht durchgeführt: Sichtprüfung des Matrix-Editors (Desktop/Mobil), SimplePdf-Fallback, `tools/migrate.php --dry-run` (lädt die Produktions-`.env`), produktive Abnahme.

## Upload

`_manual/frachtmatrix-hinweisspalte-upload.json` – 16 Dateien, `FreightMatrixRowHint.php` zuerst. Setzt Paket 1 „Zonen als Freitext“ voraus (hochgeladen, Hash bestätigt).
Sicherung: `../WeConnect-Sicherungen/20261109-frachtmatrix-hinweisspalte/`.
