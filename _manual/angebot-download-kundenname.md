# Angebots-Download mit Unternehmensname (26.11.2026)

**Auftrag:** Beim Download eines Angebots (Angebotsseite → „Download“) den Unternehmensnamen des Kunden an den Dateinamen anhängen.
Beispiel: `ANGEBOT-WEL26-01030.pdf` → `ANGEBOT-WEL26-01030_voestalpine-Turnout-Technology-Zeltweg-GmbH.pdf`.

## Entscheidungen (Nutzer, 26.11.2026)
- Alle Mandanten.
- Nur der interne Download. Mailanhang (Angebotsversand, interner Versand), Kundenlink-Download, Freigabe-/Archiv-PDFs und „PDF öffnen“ behalten ihre bisherigen Namen.
- Umlaute umschreiben (ä→ae, ö→oe, ü→ue, ß→ss).

## Umsetzung
- `OfferPdfAttachmentService::downloadFilename()` / `filenameSegment()`: Name = Kunden-Stammname (`customers.name`, ohne Namenszusatz). Akzente (é, č …) werden auf den Grundbuchstaben zurückgeführt, alle übrigen Zeichen zu „-“ zusammengefasst, höchstens 80 Zeichen. Bleibt nichts übrig, gilt der bisherige Name.
- Wenzel (Angebotsbereich nicht im Mandantenpfad freigegeben): `OfferController::pdfDownload`. Weitere Mandanten: `TenantOfferPdfOutput::create` liefert zusätzlich `download_filename`, das nur `TenantOfferPdfController` beim Download verwendet.
- Liegt ein gebundenes Freigabe-/Versanddokument vor (Freigabe angefragt/erteilt bzw. versendet mit vorbereitetem Paket, Mandantenpfad), lädt der Download wie bisher dieses Dokument unter `ANGEBOT-<ID>.pdf` bzw. `FREIGABE-ANGEBOT-<ID>.pdf`.
- Keine Migration, keine Designänderung, Download-Protokoll und Audit führen den neuen Dateinamen.

## Prüfung
- Lokal: `tests/offer_pdf_download_customer_filename_test.php` (neu), bestehende Dateinamen-Tests grün.
- `monolith_growth_guard_test.php` ist im Grundstand rot (`OfferStatusService`, unveränderte Datei); `router_declarative_permissions_test.php` benötigt lokale DB (nicht betroffen, keine Routenänderung).
- Nicht geprüft: echter Browser-Download im Zielsystem (nach Upload: Angebot 1085 → Download).

## Upload
Manifest `angebot-download-kundenname-upload.json` (4 Dateien, keine Migration). Sicherung: `../WeConnect-Sicherungen/20261126-angebot-download-kundenname/`.
