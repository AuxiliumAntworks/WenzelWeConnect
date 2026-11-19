# Baustein „Tauschgebühren“: Zeilen mit Preis, Lademittel und Hinweis

Nutzerauftrag 11.11.2026: Tauschgebühren als eigenes Preisfeld mit Lademittelfeld, beliebig viele Zeilen.
Hintergrund: geplantes Preiserhöhungstool (Konzept: `_docs/preiserhoehungstool-konzept.md`, nicht umgesetzt).

## Nutzerentscheidungen 11.11.2026

| Thema | Entscheidung |
| --- | --- |
| Lademittel | Auswahl aus den Lademittel-Stammdaten (`freight_pallet_types`, aktiv) oder freie Bezeichnung (z. B. Aufsatzrahmen, H1 Palette) |
| Felder | je Zeile Lademittel, Preis (€), einzeiliger Hinweis; zusätzlich bleibt der Freitext („Text / Inhalt“) |
| PDF | wie bisher je Zeile „€ 2,06 pro Europalette (Hinweis)“, danach der Freitext; alle PDF-Vorlagen gleich, keine Layoutänderung |
| Preis | bis 3 Nachkommastellen; Anzeige mindestens 2 (€ 3,00, € 1,114) |
| Bestand | keine Datenmigration der Angebote; beim Öffnen Zeilenvorschlag aus „€ X pro Y“, Rest im Freitext, gespeichert erst durch Nutzer |
| Bausteinstandard | Migration auf eine Zeile Europalette / € 3,00, Freitext leer; in den Bausteineinstellungen als Zeilen pflegbar |
| Preiserhöhungstool | nur Konzept, kein Bau in diesem Paket |

## Umsetzung

- `App\Services\OfferSwapFeeService`: Erkennung (`applies`, Code `surcharge.swap_fees`), Zeilenvorschlag aus
  Bestandstext (`parse`/`editorState`), Prüfung (`rowsFromPost`, Fehler als `OfferSwapFeeValidationException`),
  Inhalt erzeugen (`compose`) und Speichern (`forSave`).
- Daten: `data_json.swap_fees = {rows:[{loading_unit_code, loading_unit, price:"2.06", note}], text, content_sha256}`.
  `content` enthält wie bisher Editor.js-Absätze („€ … pro …“, dann Freitext). Daher bleiben alle PDF-Wege
  (Wenzel-PDF, Mandanten-PDF, Logistikgruppe, Inhaltsverzeichnis, Kopie/Version, „Bausteinstandard laden“)
  unverändert. Stimmt `content` nicht mit `content_sha256` überein (Altbestand oder anderer Schreibweg), werden die
  Zeilen beim Öffnen erneut als Vorschlag gezeigt.
- Editortyp bleibt „Freitext“; die Section „Tauschgebühren“ steht vor „Text / Inhalt“ (`app/Views/offers/swap-fees/form.php`,
  gemeinsame Muster `wc-section`, `wc-table--responsive`, Datalist wie Branche im Kundenstamm, Pflichtfeldfehler mit
  `aria-invalid`/`wc-field__error`). JavaScript `public/assets/admin/offer-swap-fees.js` mit Inhalts-Hash eingebunden.
- Server: ungültige Zeilen → Status 422, Formular mit den Eingaben und Meldung bleibt stehen, nichts gespeichert.
- Bausteineinstellungen (`/system/offers/blocks?edit=…`): dieselbe Section für den Standard; ohne Formularmarker
  bleiben gespeicherte Standardzeilen erhalten.
- Ältere offene Formulare ohne Marker speichern wie bisher nur den Text.

## Migration

`_database/migrations/500_offer_swap_fees_default_rows.sql`: ändert ausschließlich den Bibliothekseintrag
`surcharge.swap_fees` (Produktiv id 11), nur solange `swap_fees` dort fehlt. Kompatibel mit dem alten Code
(zusätzlicher JSON-Schlüssel, gewöhnlicher Absatz). Datensatz vorher gesichert.

## Prüfungen (lokal, Arbeitskopie außerhalb des Projektordners)

- `php tests/offer_swap_fees_test.php` – OK (Produktivvarianten des Bestandstexts, Format, Speichern/Wiederöffnen, Fehlerfälle, Migrationsinhalt = erzeugter Inhalt).
- `php tests/offer_swap_fees_migration_mariadb_test.php` – OK gegen isolierte MariaDB (Produktivstand des Eintrags, zweite Ausführung, spätere Pflege bleibt, anderer Baustein unberührt).
- `node tests/offer_swap_fees_browser_test.js` (Server: `php -S 127.0.0.1:8471 -t public tests/support/offer_swap_fees_page.php`) – OK Desktop 1280 px und Mobil 390 px: Vorschlag, kein horizontales Überlaufen, Zeile hinzufügen/entfernen, Pflichtfeldfehler mit Fokus und ohne Absenden, Speichern mit Editor.js, Reihenfolge Zeilen → Freitext, Katalogcode.
- PDF-HTML alt/neu für „€ 2,06 pro Europalette / € 4,12 pro Aufsatzrahmen“ identisch (`editorjs_html`, mPDF-Ausgabe in den Nachweisen).
- Berichtigung 11.11.2026: Die ursprüngliche Angabe „79 bestehende Tests grün“ war falsch – der Sammellauf hatte die Tests wegen fehlender Worttrennung in zsh nicht einzeln ausgeführt. Nachgeholt: 142 Tests, die die geänderten Bereiche betreffen, im Ausgangsstand (vor diesem Paket) und im neuen Stand einzeln ausgeführt: 104 bzw. 106 grün; die 36 Fehlschläge sind in beiden Ständen identisch (vorbestehend, u. a. fehlende MariaDB-Zusatzinstanzen), zusätzlich grün sind nur die beiden neuen Tests. `composer check` und `tools/graphics-guidelines-check.php` grün.
- `tests/monolith_growth_guard_test.php`: im Ausgangsstand rot (matrix-pdf.php, styles.php, cover.php, fehlende `app/Views/intermodal/pdf-map-diagnostics.php`), durch dieses Paket keine neue Meldung.
- Nicht ausgeführt: `php tools/migrate.php migrate --dry-run` (Runner lädt fest die Produktiv-`.env`); keine Prüfung im Zielsystem; kein mPDF-Lauf über die vollständige Angebotspipeline mit Datenbank.

Nachweise: `_manual/nachweise/tauschgebuehren-zeilen-20261111/`.

## Upload und Aktivierung

Upload laut `_manual/tauschgebuehren-zeilen-upload.json`, danach `php tools/migrate.php status`,
`php tools/migrate.php migrate --dry-run` und `php tools/migrate.php migrate` (nur 500). Keine weiteren Schalter.
`app/Views/offers/block-edit.php` enthält zusätzlich den bereits produktiven Stand des Pakets „Mautkosten je Relation“
(Hash = Server am 11.11.2026).

Abnahme nach Upload: ein Tauschgebühren-Baustein in einem Entwurf öffnen (Vorschlag sichtbar), Bausteineinstellungen
„Tauschgebühren“ öffnen (Zeile Europalette € 3,00), Asset-URL `offer-swap-fees.js?v=…` nach normalem Neuladen prüfen.
Operative Angebote nicht für Tests speichern.

Sicherung: `../WeConnect-Sicherungen/20261111-tauschgebuehren-zeilen/` (Dateien + Bibliothekseintrag, SHA256SUMS, LIESMICH).

## Offen

- Produktive Abnahme der Oberfläche und eines PDFs nach Upload.
- Preiserhöhungstool: Entscheidungsfragen F1–F14 im Konzept.

## Korrektur 11.11.2026 (nach Bereitstellung)

- Befund: Der Paketstand war um 14:32 UTC bereits auf dem Server (Synchronisierung beim Kopieren), Migration 500 wirkte um 14:34 UTC.
  Gespeicherte Zeilen wurden beim Wiederöffnen nicht erkannt, weil `OfferBlockDataService::instanceData()` nur bekannte Schlüssel
  weitergibt; die Zeilen erschienen erneut als „Vorschlag“ (aus dem gespeicherten Text, inhaltlich gleich). Gespeicherte Daten und PDF waren korrekt
  (produktiv geprüft: Baustein 12010, zwei Zeilen, 15:35 UTC).
- Korrektur: `OfferSwapFeeService::editorStateForBlock()` liest `data_json` direkt; `OfferController` verwendet sie. Test ergänzt.
- Bereitgestellt: `app/Services/OfferSwapFeeService.php`, `app/Http/Controller/OfferController.php`. Sicherung `../WeConnect-Sicherungen/20261111-tauschgebuehren-korrektur/`.
