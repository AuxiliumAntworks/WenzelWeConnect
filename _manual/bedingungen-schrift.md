# Schriftgröße der Offert- und Übernahmebedingungen im Mandanten-PDF (10.11.2026)

Nutzermeldung 10.11.2026: Im PDF von Angebot 917 (WeCombi, Mandant 3) haben die Offert- und Übernahmebedingungen die falsche Schriftgröße. Normalerweise passen sie auf eine Seite.

## Ursache (belegt, nur lesend geprüft)

- Der Bausteininhalt von 917 (Instanz 13041, `terms.conditions`) ist byte-gleich mit dem der Wenzel-Angebote (z. B. 949, 944).
- Das Wenzel-PDF setzt die Bedingungen mit `offer_settings.pdf_font_size_offer_terms` = 7 pt und Listenpunkt `pdf_terms_list_icon_size_mm` = 2 mm.
- Das Mandanten-PDF (`TenantOfferPdfSettings::termsFontSize()`/`listIconSize()`) lieferte für alle Mandanten außer Wenzel `null` bzw. 3,2 mm. Die Bedingungen erschienen dann in der Grundschrift von 10 pt.
- Im Mandanten-Design sind die passenden Werte bereits hinterlegt (`tenant_design_parameter_profiles`: Grundwert und Mandant 3 jeweils 7 pt / 2 mm). Sie waren aber für das PDF nicht angebunden.

## Entscheidungen (Nutzer, 10.11.2026)

- Mandanten-PDF liest genau diese zwei Werte aus dem Mandanten-Design (Grundwert/eigene Werte).
- Gilt für alle PDF-Vorlagen des Mandanten (Jahres- und Tagespreisofferte), wie bei Wenzel.

## Umsetzung

- `TenantOfferPdfSettings::capture()` erfasst für Mandanten außer Wenzel `terms_typography` (`font_size_pt`, `list_icon_size_mm`), sofern `TENANT_DESIGN_PARAMETERS=1` und das Profil vorhanden ist. Das ist eine Abfrage innerhalb der bestehenden Lesetransaktion. Die Werte werden mit `TenantDesignParameterCatalog::validate()` geprüft.
- `termsFontSize()`/`listIconSize(…, true)` nutzen den erfassten Wert. Fehlt ein Wert oder handelt es sich um einen älteren Stand ohne `terms_typography`, bleibt die bisherige Typografie. Manipulierte oder fremde Stände werden abgelehnt.
- Wenzel-PDF, andere Bausteine, allgemeine Listenpunkte und archivierte PDFs sind unverändert. Die übrigen Designparameter bleiben weiterhin nicht operativ.
- Wirkung: WeCombi und GlobalMind (GlobalMind hat derzeit 0 Angebote) setzen die Bedingungen in neuen PDFs mit 7 pt / 2 mm. Die Werte sind in den Mandanten-Designeinstellungen änderbar.

## Prüfungen (lokal, isolierte Arbeitskopie)

- Neuer Test `tests/tenant_offer_pdf_terms_tenant_design_test.php`: Erfassung (Grundwert, eigener Wert, fehlender Wert, Wertebereich, Schalter aus, fehlende Tabelle) und Ausgabe über `TenantOfferPdfDocument` (Altstand unverändert, 7 pt angewendet, andere Bausteine unverändert, keine Live-Abfragen, ungültige oder fremde Stände abgelehnt, echtes PDF). Mit dem alten Code ist der Test rot.
- Echter Bedingungstext von 917 (lesend geholt, nur im Scratchpad verwendet) im Mandanten-PDF: vorher 10 pt auf 2 Seiten, nachher 7 pt auf 1 Seite. Siehe `nachweise/bedingungen-schrift-20261110/`.
- Regressionsvergleich über 210 Tests (Kontakt, PDF, Mandanten-PDF, Bedingungen, Design, Listenpunkte): vorher und nachher dieselben 45 roten Tests aus dem Ausgangsstand. Einziger Unterschied ist der neue Test (grün).

Nicht geprüft: das produktive PDF von 917 nach dem Upload.

## Upload

- Uploadliste `bedingungen-schrift-upload.json` (2 Dateien). Keine Migration, keine `.env`-Änderung.
- Danach das PDF von 917 neu erzeugen und prüfen, dass die Bedingungen in 7 pt auf einer Seite stehen.
- Sicherung: `../WeConnect-Sicherungen/20261110-bedingungen-schrift/`.
