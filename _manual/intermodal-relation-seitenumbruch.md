# Intermodal: Seitenumbruch je Relation und Kopflinie im PDF (10.11.2026)

## Entscheidungen (Nutzer, 10.11.2026)
- Seitenumbruch je Relation **wie im SPOT-Baustein**: „Kein Umbruch“ (Standard), „Vor der Relation“, „Nach der Relation“, „Vor und nach der Relation“.
- Feld „Seitenumbruch im PDF“ **oben im Relationsinhalt** (Drittelbreite, vor dem Terminalpaar), nicht im Akkordeonkopf.
- Gilt in **allen PDF-Vorlagen** (Wenzel und Mandanten, gemeinsamer Renderer).
- Linie unter den Tabellenköpfen „Preisvariante … Preis“ und „Fixplätze je Werktag … Fr“: **mittelgrau `#c3cad3`**, alle Vorlagen. Die Linien unter den Datenzeilen bleiben unverändert.

## Umsetzung
- `IntermodalRelationData`: neues Relationsfeld `relation_page_break` (Normalisierung über `OfferFreightSpotService::relationPageBreak`; fehlend oder ungültig = `none`). Bestandsdaten und vor dem Upload geöffnete Formulare verhalten sich wie bisher (kein Umbruch).
- `IntermodalRelationPdfRenderer`: setzt den gemeinsamen Umbruch-Marker vor bzw. nach der Relation. „Nach“ und direkt folgendes „Vor“ erzeugen nur einen Umbruch. Beide PDF-Wege teilen den Inhalt am Marker in geschlossene Abschnitte (Logistikgruppe und Dokumentebene). Auf einer neuen Seite beginnt eine Relation mit dem Abstand der ersten Relation (3 mm statt 8 mm).
- `intermodal/relation.php` und `intermodal-relations.css`: Auswahlfeld (`wc-form-grid`/`wc-field`). Das Duplizieren übernimmt die Auswahl, neue Relationen starten mit „Kein Umbruch“. Die CSS-Version folgt über den Inhalts-Hash.
- Keine Migration, keine `.env`-Änderung, keine Rechteänderung.

## Prüfungen (lokal)
- `php tests/intermodal_relation_page_break_test.php`: Normalisierung, Markeranzahl/-position je Modus, echte mPDF-Seitenzahl, geschlossene Abschnitte, Editorfeld, kompletter Mandanten-PDF-Weg (+1 Seite, keine Live-DB).
- `node tests/intermodal_relation_page_break_browser_test.js`: Feldposition, Optionen, neue/duplizierte Relation, Speichern im Rundlauf mit PDF-Markern, 1440/390 px ohne Überlauf, keine JS-Fehler.
- Weiter grün: `intermodal_relation_extension_test`, `intermodal_quick_entry_test`, `intermodal_service_surcharge_test`, `intermodal_ftl_test`, `intermodal_controller_structure_test`, `tenant_offer_pdf_intermodal_test`, `offer_relation_page_break_test`.
- `monolith_growth_guard_test.php` ist rot wegen `app/Views/offers/pdf/styles.php`. Das war schon vorher so (Baseline 09.11.2026) und ist von dieser Änderung nicht berührt.
- Nachweise: `nachweise/intermodal-relation-seitenumbruch-20261110/` (Editor 1440/390, PDF mit Umbruch vor Relation 2), `nachweise/intermodal-pdf-kopflinie-20261110/`.
- Nicht geprüft: der Wenzel-Gesamt-PDF-Weg mit echter Datenbank (nur Renderer und Teilungslogik, die gemeinsam mit SPOT genutzt wird) sowie der ausgelieferte Produktivstand.

## Upload
Dateien laut `intermodal-relation-seitenumbruch-upload.json`, ohne Migration. Danach in einem Intermodal-Baustein das Feld prüfen und ein PDF mit „Vor der Relation“ erzeugen. Nur ein Testangebot verwenden, kein operatives Angebot ändern.

## Rückweg
Sicherung `/Users/wernermoritz/WeConnect-Sicherungen/intermodal-relation-seitenumbruch-20261110/` zurückkopieren und hochladen. Gespeicherte Werte bleiben in den Daten und werden vom alten Code ignoriert.

**Status:** Paket am 10.11.2026 um 07:39 UTC auf dem Server (Hashabgleich). Seitenumbruch: produktiv noch nicht abgenommen.

## Korrektur Kopflinie (10.11.2026)
- Befund aus dem Produktiv-PDF (Nutzer-Screenshot, WEC-Angebot): keine Linie unter den Tabellenköpfen. Lokal nachgestellt über den kompletten Mandanten-PDF-Weg.
- Ursache: Beide PDF-Wege rendern mit mPDF `simpleTables` (`TenantOfferPdfRenderer`, `OfferPdfGenerationService`). Dieser Modus ignoriert Zellrahmen (`border-bottom` an `th`/`td`). Die erste Prüfung lief nur über den Renderer ohne diese Einstellung und war deshalb nicht aussagekräftig.
- Korrektur: Die Linie ist jetzt eine HR-Zeile im Tabellenkopf, wie im bestehenden Muster aus Lager- und Zusatzleistungs-PDF (`#c3cad3`, 0,35 mm). Der Zellrahmen ist entfernt. Bei einem Seitenumbruch innerhalb der Tabelle wird die Linie mit dem Kopf wiederholt.
- Die Linien unter den Datenzeilen sind aus demselben Grund ebenfalls unsichtbar. Sie bleiben unverändert, wie vereinbart.
- Prüfung: Mandanten-PDF-Weg und `simpleTables`-Konfiguration des Wenzel-Wegs visuell (`nachweise/intermodal-pdf-kopflinie-simpletables-20261110/`), Regressionstest ergänzt.
- Upload: `intermodal-pdf-kopflinie-simpletables-upload.json` (nur der Renderer). Status: lokal geprüft, bereitgestellt, nicht hochgeladen.
