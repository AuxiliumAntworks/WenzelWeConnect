# B2C-Zustellung: telefonisches Aviso

Stand 08.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Änderung; Zielsystemabnahme offen.

## Ursache und Korrektur

Der Zusatzleistungseditor unterdrückte Preisreferenzen ausdrücklich im PHP-Akkordeonkopf und in der Katalogauswahl. JavaScript erzeugte die Preiszeile ebenfalls ohne Referenz neu. Beide Darstellungswege verwenden jetzt den vorhandenen aufgelösten Verweis, z. B. „25,00 % je Lieferung zzgl. Telefonisches Aviso“. Der Hinweis bleibt bei Preisänderung, Sortierung und Katalogübernahme sichtbar; freie Preishinweise bleiben ebenfalls sichtbar. Anfrage-/Leerpreis-Verhalten entspricht weiterhin dem vorhandenen PDF-Preisrenderer.

Der bereits vorhandene Speicherweg erhält `linked_service_option_id` und `price_note` in versteckten Formularwerten. Die neue Anzeige nutzt nur DOM-Metadaten; keine neuen gespeicherten Daten, keine Datenbankmigration, keine neuen Felder oder fachlichen Bedingungen. Katalogfilter, Rechte, Preise und PDF-Layout bleiben unverändert. Die bestehenden PDF-Renderer geben einen gespeicherten Verweis korrekt aus; das ist durch einen vollständigen Formular-/Speicher-/PDF-Roundtrip abgesichert.

## Bestehende Angebotskopien

Angebot 666 / Baustein 9123 wurde ausschließlich lesend aufgenommen. Bei B2C fehlen dort bereits beide gespeicherten Hinweisfelder; im Katalog ist der Verweis vorhanden. Ein Dateiupload rekonstruiert solche verlorenen Angebotsdaten ausdrücklich nicht. Nutzerentscheidung in diesem Auftrag: **nur technische Korrektur bereitstellen**, keine Reparatur von Angebot 666. Keine Angebote, historischen PDFs, Freigaben, Status oder Versanddaten geändert. Eine spätere gezielte Bestandskorrektur wäre ein gesonderter Auftrag; Katalog-Neuübernahme kann heutige Konditionen enthalten und ist kein pauschaler Reparaturschritt.

## Upload und Rückweg

Genau die drei Laufzeitdateien aus `zusatzleistungen-b2c-aviso-upload.json` in der dortigen Reihenfolge übertragen. Vorher Serverfassungen sichern und zwischenzeitliche Änderungen abgleichen. Keine Migration oder Aktivierung nötig. Der vorhandene SHA-256-Assetparameter lädt die neue JavaScript-Fassung bei normalem Neuladen. Alte geöffnete Formulare bleiben kompatibel.

Rückweg: die drei gesicherten Dateien gemeinsam wiederherstellen. Kein Datenbankrestore. Tests, Vorschauseiten und temporäre PDF-Dateien nicht hochladen.

## Nachweise und Grenzen

- Isolierte Arbeitskopie `/private/tmp/weconnect-b2c-aviso-20261008`, synthetische SQLite-Daten. Betroffene Serverdateien vor Umsetzung und direkt vor Bereitstellung per SFTP ausschließlich lesend verglichen; jeweiliger lokaler Ausgangsstand identisch. Parallele Änderungen im Projektordner erhalten.
- `offer_b2c_aviso_test.php`: verknüpfter Aviso-Hinweis im Akkordeon und der Katalogauswahl, HTML-Escaping freier Hinweise, identische Formularserialisierung, SQLite-Speichern/Wiederladen, mPDF-HTML und nativer PDF-Text; historische Kopien ohne Referenz werden nicht aus dem Titel rekonstruiert.
- Bestanden: `offer_service_catalog_takeover_test.php`, `offer_service_options_renderer_test.php`, `offer_service_options_reorder_test.php`, `offer_block_header_back_test.php`, `tenant_offer_pdf_service_scales_test.php` samt abhängigen PDF-Tests; PHP-/JavaScript-Syntax bestanden.
- Desktop 1440 px und Mobil 390 px: bestehendes `wc-accordion` und vorhandene Katalogauswahl ohne CSS-/Layoutänderung. Hinweis sichtbar und mobil umgebrochen; gesamte betroffene mobile Formularfläche geprüft, Desktop-Feldpaare fluchten bei 44 px Höhe. Rücksprung über `page_back_action()` im gemeinsamen Kopf unverändert genau einmal. Keine neuen Textareas oder Editoränderungen.
- Browser: Preisänderung von 25 auf 26, neue B2C-Katalogkopie daneben mit 25, Speichern und normales Neuladen; beide Hinweise und unabhängige Preise erhalten. Neues Hash-Asset `2c6f8c072b11708e` geladen, Komponenten initialisiert, keine Browserwarnungen/-fehler und kein horizontaler Überlauf. Der Vorschau-Speicherweg verwendet SQLite und Session-Wiederladen, keinen produktiven Controller.
- Synthetisches mPDF und SimplePdf gerendert und als PNG visuell geprüft: vollständiger Aviso-Hinweis, unveränderte kompakte Tabelle bzw. native Textausgabe. Bestehende PHP-8.5-Deprecation in `SimplePdf::text()` unverändert; kein Bestandteil dieses Auftrags.
- Referenzen: `_docs/grafik-und-designregeln.md`, Seitenstruktur, Akkordeons, PDF-/Grafikregeln, Barrierearmut. Grafikcheck: 459 Bestandsrisikosignale im isolierten Prüfstand, keine Fundstelle in den drei geänderten Laufzeitdateien. Keine pauschale Konformitätsbehauptung für den Gesamtbestand.

## Offene Arbeitsliste

- **Nutzerupload ausstehend.** Abschlusskriterium: drei bereitgestellte Laufzeitdateien gemeinsam übertragen.
- **Zielsystemabnahme ausstehend.** Nach Upload tatsächliche B2C-Anzeige für eine Kopie mit vorhandenem Verweis, Katalogauswahl und neues Hash-Asset bei normalem Neuladen auf Desktop/Mobil prüfen. Produktive Speicherprüfung nur mit konkret autorisiertem Testfall. Lokale Prüfung ersetzt keine produktive Abnahme.
- **Angebot 666 bewusst unverändert.** Keine automatische Datenreparatur beauftragt; der dort fehlende PDF-Hinweis bleibt ohne gesonderte Bestandskorrektur bestehen.
