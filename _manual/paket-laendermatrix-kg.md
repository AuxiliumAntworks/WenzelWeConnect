# Paket-Ländermatrix: Gewichtsüberschriften „5 kg“, Rückholer optional

Stand: 09.11.2026. Lokal geprüft, im Projektordner bereitgestellt, **nicht hochgeladen**. Produktive Abnahme offen.

## Anlass

Der Excel-Import einer Paketmatrix (Länder in Zeilen, Gewichte in Spalten) scheiterte mit „Tabellenkopf nicht erkannt …“. Ursache (am Code belegt; Kopferkennung lokal und auf dem Server identisch): Der Paket-Länderparser `FreightMatrixCountryParcelParser` erkannte nur Überschriften „bis X kg“ und verlangte zwingend eine letzte Spalte „Rückholer“. Die Tabelle hat „5 kg … 40 kg“, keine Rückholer-Spalte, eine zusätzliche Kopfzeile „Paket“ und Ländernamen wie „Belgien (Belgien)“. Deshalb griff kein Paketparser, und der allgemeine Parser lieferte die Meldung.

## Nutzerentscheidungen 09.11.2026

- „5 kg“ ohne „bis“ ist die Obergrenze (= „bis 5 kg“). Anzeige und PDF sind identisch mit einem „bis“-Import.
- Die Rückholer-Spalte ist optional. Ist sie vorhanden, muss sie wie bisher die letzte Spalte sein.
- Die Kopfzeile „Paket“ wird ignoriert. Die Preisbasis kommt wie bisher aus der Importauswahl („Paketpreise“).
- „England“ wird als GB gespeichert. Der Originaltext bleibt als Quellbezeichnung erhalten.

## Änderung

- `app/Services/FreightMatrixCountryParcelParser.php`: Kopfzeilen ohne „bis“ werden nur streng erkannt: erste Zelle leer, alle weiteren Zellen Gewichtsangaben, mindestens zwei Spalten. Datenzeilen wie „1/2 Pal. | 100 kg | 10,36“ (Regionen-Gewichtstarife) bleiben bei ihrem Parser. Rückholer optional. Ländernamen „Name (Name)“ werden aufgelöst; zeigt die Klammer auf ein anderes Land, wird die Zeile abgelehnt. Alias `England → GB`.
- `app/Services/ParcelCountryMatrixPresentation.php` (Angebot/PDF): Layouts ohne Rückholer-Spalte zulässig. Rückholer nur als letzte Spalte.
- Keine Migration, kein Speicherformat-, Layout-, CSS- oder JavaScript-Wechsel, keine neuen Routen oder Rechte.

## Prüfung

- Neuer Test `tests/freight_matrix_country_parcel_plain_weights_test.php` mit Testdaten aus dem Screenshot (`tests/fixtures/freight_matrix_country_parcel_plain_weights.tsv`, 28 Länder, 196 Preise): erkannt mit und ohne Preisbasis; Gewichte 5–40 kg; keine erfundene Rückholer-Spalte; „bis“-Variante identisch; Varianten ohne Kopfzeile „Paket“, als Markdown, mit CRLF und mit einfachen Ländernamen; Darstellung ohne Rückholer; Ablehnung bei absteigenden Gewichten, unbekanntem oder widersprüchlichem Land, doppeltem Land, fehlendem Preis, Basis FP/VP und nur einer Gewichtsspalte; Rückholer weiterhin nur als letzte Spalte; Regionen-Gewichtstarif wird nicht übernommen.
- Bestandstests unverändert grün (u. a. `freight_matrix_country_parcel`, `freight_matrix_parcel_country`, `offer_freight_country_parcel`, `tenant_offer_pdf_country_parcel`, `parcel_country_simple_pdf`, `freight_matrix_import_selection`, `freight_matrix_weight_regions`, Paket-, Paletten-, LDM-, Europaletten-, Hinweis- und KI-Importtests). Schon im Ausgangsstand rot und unabhängig von dieser Änderung (Umgebung: fehlende temporäre Vorbereitungsdateien, lokale MariaDB-Instanz bzw. Autoloader): `freight_matrix_parcel_country_pdf`, `offer_freight_parcel_country`, `offer_freight_parcel_import`, `freight_matrix_ldm_import`.
- SimplePdf mit dem echten Renderer erzeugt und angesehen: `nachweise/paket-laendermatrix-kg-20261109/pdf-ohne-rueckholer.png`. Zum Vergleich der Bestand mit Rückholer: `pdf-bestand-mit-rueckholer.png`. Kopfzeilen „Zone bis … kg“, rechtsbündige Preisspalten und Fußnote wie im Bestand.

**Offen / nicht geprüft:** echter Speicherweg gegen MariaDB mit diesem Layout (der Speicherpfad hat keine Abhängigkeit von der Rückholer-Spalte; `offer_freight_country_parcel` ist grün); mPDF-Ausgabe; Frachtseite im Browser. Die echte Excel-Datei lag nicht vor: Die Testdaten sind aus dem Screenshot nachgebaut, die vollständigen Ländertexte (dort abgeschnitten) wurden als „Name (Name)“ angenommen. Nach dem Upload: Seite normal neu laden, dieselbe Tabelle mit Preisbasis „Paketpreise“ importieren, Speichern/Neuladen und PDF prüfen.

## Bereitstellung

Uploadliste `paket-laendermatrix-kg-upload.json` (2 PHP-Dateien, Reihenfolge beliebig, möglichst gemeinsam). Sicherung des Vorher-Stands: `../WeConnect-Sicherungen/20261109-paket-laendermatrix-kg/` (SHA-256, Herkunft HEAD = Server, Rücksicherungsanleitung). Rückweg siehe dort: Nach Importen ohne Rückholer-Spalte Vorwärtskorrektur statt Rücksicherung.

## Sicherheit / NIS2

Strenge Kopferkennung, eindeutige Länderzuordnung mit Widerspruchsprüfung, Dublettenprüfung und unveränderte Preis- und Größenprüfungen verhindern stille Fehlzuordnungen von Tarifen. Keine neuen Routen, Rechte, Abhängigkeiten, Secrets, externen URLs oder Jobs. Keine Konformitätsaussage.
