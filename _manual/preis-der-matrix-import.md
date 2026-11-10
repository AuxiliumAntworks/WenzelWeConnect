# „Preis der Matrix“ aus der Importpreisbasis, PDF auch in der Tagespreisofferte

Stand 09.11.2026: lokal geprüft, im Projektordner bereitgestellt, nicht hochgeladen. Keine produktive Abnahme.

## Nutzerentscheidungen 09.11.2026

- Die Preisart wird beim Excel-/KI-Import bereits über „Preisbasis der Importdaten“ erfasst. Sie füllt das bestehende Feld **„Preis der Matrix“** in Angebot → Frachtkosten → Grunddaten. Es gibt keine zweite Angabe.
- Die Zuordnung richtet sich nach den gespeicherten Preisen:
  - Palettenpreise (FP) → je Lademittel
  - Sendungspreise (VP) → je Lademittel, weil der Import durch die Staffelmenge teilt
  - Paketpreise (PP) → je Paket
  - Gewichtsabhängige Frachtmatrix (GW) → je Sendung
- Die Bezeichnung kommt aus dem Katalog „Preiseinheiten“. Ist die zugeordnete Einheit deaktiviert, bleibt das Feld leer („Keine Angabe“), damit keine Bezeichnung einer ersetzten Matrix stehen bleibt.
- Ein neuer Import ersetzt die Matrix und damit auch eine zuvor manuell gewählte Einheit. Danach ist das Feld in der Bearbeitung wie bisher änderbar. Das Ändern ist reine Beschriftung, es rechnet keine Preise um.
- **PDF:** Die Zeile „Preis der Matrix: …“ erscheint jetzt in der **Jahres- und der Tagespreisofferte** (bisher nur Jahresofferte, Entscheidung 20.10.2026 damit abgelöst). Unbekannte Vorlagenarten bleiben unverändert.
- **Bestand:** nur neue Importe. Bereits importierte Angebote erhalten keinen nachträglich abgeleiteten Wert, Archive und versendete PDFs bleiben unverändert. Hinweis: Bestehende 7 Bausteine mit gesetztem Wert zeigen die Zeile künftig bei neu erzeugten Tagespreisofferte-PDFs.

## Technik

- `OfferFreightPriceUnit::applyImport()` läuft in der bestehenden Importtransaktion (`import_offer_excel_matrix`, auch KI-Import), sperrt die Bausteinzeile, schreibt `data_json.freight_matrix_price_unit` und protokolliert `offer.freight_price_unit.changed` mit `source=import` atomar. Bei unverändertem Wert gibt es weder Schreibvorgang noch Audit. Ein fehlgeschlagener Import rollt auch die Einheit zurück.
- `OfferFreightPriceUnit::pdfLabel()` erlaubt jetzt `annual` und `daily`. Wenzel-PDF (native Engine und mPDF), Gruppen-/Einzelmatrix und der erfasste Mandantenstand nutzen dieselbe Funktion.
- Keine Migration, keine Schemaänderung, keine View-/Layoutänderung an der Weboberfläche. Je Import kommen eine kleine Katalogabfrage, ein `SELECT … FOR UPDATE` und höchstens ein UPDATE und ein Audit-INSERT hinzu, unabhängig von der Matrixgröße.
- Rechte unverändert: Der Import läuft weiter über die bestehende Route `offers.edit` mit Angebots-/Bausteinprüfung. Die neue Methode verlangt eine offene Transaktion und schreibt nur bei passender `offer_id` und Baustein-ID.

## Prüfungen (lokal, isolierte MariaDB 10.11 über Socket, synthetische Daten)

- Neu `tests/freight_price_unit_import_mariadb_test.php`: echter Importrequest FP/VP, Zuordnung PP/GW, Vorauswahl im Bearbeitungsformular, Audit genau einmal, manuelle Wahl durch Neuimport ersetzt, fehlgeschlagener Import ohne Änderung, Katalogbezeichnung und deaktivierte Einheit, Transaktionspflicht, fremdes Angebot/anderer Baustein unverändert, Preise unverändert. Gegenprobe: Mit dem alten Code schlägt der Test fehl.
- `tests/freight_price_units_pdf_test.php` auf die neue Regel umgestellt (annual + daily, unbekannte Vorlage ohne Zeile, erfasster Mandantenstand ohne Live-Abfrage). Tagespreisofferte-PDF (native Engine und mPDF) gerendert und visuell geprüft: Die Zeile steht wie in der Jahresofferte über der Matrix, Preise unverändert.
- In `offer_freight_basis_weight_mariadb_test.php` und `offer_freight_loading_units_mariadb_test.php` die in der Produktion vorhandene Tabelle `offer_settings` zur Fixture ergänzt, weil der Import jetzt den Katalog liest. Beide sind grün.
- 309 Fracht-/PDF-Tests in Baseline- und Änderungskopie verglichen: keine neue Abweichung. 84 Tests sind schon in der Baseline rot.
- `freight_price_units_mariadb_test.php` ist bereits in der Baseline rot (fehlende Tabelle `app_tenants` in der Fixture), daher nicht als Nachweis verwendet.
- Beobachtung ohne Änderung: In der synthetischen nativen PDF-Ausgabe fluchten Preiswerte und Zonenköpfe nicht. Das ist im Ausgangsstand identisch.

## Offen

Upload durch den Nutzer, danach im Zielsystem: Import mit je einer Preisbasis an einem ausdrücklich freigegebenen Testangebot, Feld in der Bearbeitung und Jahres-/Tages-PDF. Kein produktiver Test durch den Agenten.

## Rückweg

Sicherung `../WeConnect-Sicherungen/20261109-preis-der-matrix-import/` (SHA256SUMS, LIESMICH). Beide Dateien zusammen zurückspielen, keine Datenbankrücksicherung. Bereits gesetzte Einheiten bleiben gültig.
