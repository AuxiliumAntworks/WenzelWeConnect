# Lagerangaben im PDF ohne Rahmenlinien

09.10.2026: lokal geprüft und zum Nutzerupload bereitgestellt. Upload und produktive Abnahme offen.

## Umfang

In `app/Views/offers/warehouse/pdf.php` beide Zellrahmen des Metadatenblocks auf `border:0` gesetzt. Damit entfallen äußere und innere Linien bei Lagerstandort, Auftragsmail, optionalem Verfügbarkeitsdatum und Hinweis. Bestehendes gemeinsames `pdf.meta`-/`pdf.label-value`-Muster, Beschriftungen, Inhalte, zweispaltige Anordnung, Innenabstände und 16-px-Abstand zur Leistungstabelle erhalten. Linien der Leistungstabelle bleiben erhalten. Grundlage: ausdrücklicher Nutzerauftrag und `_docs/grafik-und-designregeln.md`, „PDF-Elementnamen“/„Tabellen und Seitenumbrüche“. Keine Webansicht oder Navigation geändert; Rücksprungprüfung Desktop/Mobil nicht anwendbar.

## Prüfung

Produktives geöffnetes Angebots-PDF lesend auf Seite 6 visuell aufgenommen. Aktuelle Serverview vor Umsetzung und vor Bereitstellung per SFTP GET mit strikter Hostschlüsselprüfung gelesen: bytegleich zum lokalen Ausgangsstand. Keine produktiven Schreibtests oder PDF-Neuerzeugung ausgelöst.

Isolierte Arbeitskopie und Sicherung: `/private/tmp/weconnect-warehouse-no-lines-pu50576r`. PHP-Syntax sowie `offer_warehouse_renderer_test.php`, `offer_warehouse_service_test.php` und `tenant_offer_pdf_warehouse_test.php` bestanden. Mandantenprüfung bestätigt keine Live-Datenbankabfragen. Beide mPDF-Pfade verwenden dieselbe View. Vierseitige synthetische Vorher-/Nachher-Probe: extrahierter Text und Seitenzahl identisch. Alle vier Nachherseiten und schmale 390-px-A4-Ansicht visuell geprüft: Rahmen entfallen, lange Angaben, mehrzeiliger Hinweis, Datum, Folgeseiten und Leerzustand lesbar. Grafikcheck Exit 0 mit 459 vorbestehenden Risikosignalen.

Prüfgrenzen: produktive Design-Musterseite nicht erneut geprüft; Zielsystemabnahme nach Upload offen. Eigenständiger nativer SimplePdf-Textweg verwendet diese HTML-View nicht; seine bereits dokumentierte fehlende strukturierte Lagerlogistik-Ausgabe bleibt unverändert und ist nicht als vollständig abgenommen bewertet.

## Upload und Abschluss

Nur `app/Views/offers/warehouse/pdf.php` hochladen; aktueller Nachweis in `lagerlogistik-pdf-ohne-rahmen-upload.json`. Keine Migration, Assetversion oder Aktivierung. PDF anschließend regulär neu erzeugen; archivierte und versendete PDFs bleiben unverändert. Tests und lokale PDF-Proben nicht hochladen.

Offener Abschluss: Nutzerupload und lesende Prüfung des neu erzeugten Zielsystem-PDFs. Abschlusskriterium: Lagerangaben ohne äußere/innere Rahmenlinien, bestehende Inhalte/Anordnung und Leistungstabellenlinien erhalten. Rückweg: ausschließlich den Zwei-Zeilen-Diff nach Abgleich paralleler Änderungen zurücknehmen; Sicherung unter `baseline/` der Arbeitskopie, kein Datenbankrestore.
