# OP-008: Mandantengebundene Brief-PDF-Erzeugung mit Anlagen

**Stand 16.10.2026: lokal geprüft und zum Nutzerupload im Projektordner bereitgestellt. Kein Upload, keine Route, keine Aktivierung und keine produktive PDF-Abnahme.**

**Fortschreibung 16.10.2026:** HTTP-Abruf und bedingter Dokumentenlistenlink inzwischen lokal geprüft und im Folgepaket bereitgestellt. Kumulative aktuelle Uploadliste: [Brief-PDF-HTTP](angebotsdetail-brief-pdf-http.md). Kein Upload/keine Aktivierung; die untenstehende Darstellung beschreibt den Stand dieses Backendpakets.

## Abgegrenztes Verhalten

`CustomerDocumentService::offerLetterPdfBinary()` verbindet die bestehende Brief-/Anlagenmomentaufnahme mit dem unveränderten PDF-Renderer. Aktueller Akteur, Angebot, Mandant sowie `view` und `documents.download` werden vor der Erzeugung geprüft. Empfänger-/Kontaktfelder werden innerhalb derselben READ-ONLY-Transaktion mit erneut explizitem Angebots-/Mandantenbezug ergänzt. Alle ursprünglichen Briefspalten müssen mit der ersten Momentaufnahme übereinstimmen. Der Renderer erhält diese Daten und die bereits geprüfte Anlagenliste; er lädt die Anlagen nicht nochmals ungebunden aus der Datenbank.

`TenantCustomerDocumentFileSnapshot` erlaubt ausschließlich die zum geprüften Uploaddatensatz gehörende Datei unter `storage/customer_documents/<customer_id>/<stored_name>`. Fremder Mandant, falscher Dokumenttyp, abweichender Pfad/Eigentümer, Symlinks, fehlende Datei und abweichende Größe sperren den Abruf. Geöffneter Dateityp und Inode werden geprüft. Private temporäre Kopien (0600) halten die erfassten Bytes während des Renderns fest und werden bei Erfolg und Fehler geschlossen/entfernt. PDF-Anlagen bleiben angehängte Seiten und eingebettete Originaldateien; andere Anlagen bleiben eingebettete Dateien. Reihenfolge und historische Anlagen desselben Mandanten mit inzwischen abweichendem Kundenbezug bleiben erhalten.

Die echte Integration deckte eine zusätzliche Leseschreibwirkung auf: `UserSignatureSchemaService::ensure()` wird im bisherigen Signaturweg auch bei bestehender Tabelle aufgerufen; `CREATE TABLE IF NOT EXISTS` kann die Lesetransaktion beenden. `UserSignatureService::values()` und `effectiveValues()` haben deshalb einen optionalen Parameter `prepareSchema`, standardmäßig **true**. Nur der neue PDF-Einstieg verwendet **false** und liest vorhandene Signaturwerte ohne Schemaanlage. Fehlende optionale AD-Verwaltungsspalten sind für diese Ausgabe nicht erforderlich. Bestehende Aufrufer und ihr Verhalten bleiben erhalten. Fehler der neuen Signaturauflösung werden weitergegeben, nicht als leere Signatur verschluckt.

Kein PDF-Layout, keine Vorlage, Formularansicht, Navigation, Rücksprungposition, Beschriftung oder Assetdatei geändert. Es gibt keine neue externe URL, Abhängigkeit, Einstellung, Migration, Queue oder Nachricht. Das ist eine Backendvorbereitung für den vollständigen Dokumentenablauf; die bestehende `/system/documents/pdf`-Route wird dadurch nicht mandantengebunden.

## Prüfungen

- Frischer SFTP-Abgleich vor Bearbeitung und vor Übergabe: sieben Serverdateien identisch zum jeweiligen Projekt-Ausgangsstand, einschließlich Routendatei und Signaturdienst; Hostschlüsselprüfung aktiv. Das bestätigt Dateien, keine Betriebsschalter oder produktive Funktionsabnahme.
- Native, ausschließlich per lokalem Socket erreichbare synthetische MariaDB: Brief mit/ohne PDF- und Textanlage; ausgewählter Ansprechpartner und gespeicherte Signaturüberschreibung; unveränderte Fachdaten; keine offene Transaktion nach Erfolg/Fehler. Sämtliche erfassten SQL-Anweisungen des neuen PDF-Wegs sind SELECT/SHOW/SET TRANSACTION.
- Eigene/fremde Angebots- und Mandantenbezüge, verstecktes Angebot, Lese-/Downloadrechtsentzug, Kontosperre, Mitgliedschaftsentzug sowie Sysadmin ohne Grant/Mitgliedschaft und anschließender Rollenentzug geprüft. Manipulierte Datei-Metadaten, Datei-/Verzeichnissymlinks, Größenabweichung, defekte PDF-Anlage und Fehlerbereinigung geprüft. Private Kopie bleibt bei Änderung der Quelldatei unverändert.
- PDF gegen den frisch heruntergeladenen ursprünglichen `CustomerDocumentService` verglichen (isolierte Referenzklasse, nur Klassenname ersetzt): gleicher Text, Dateiname und MIME-Typ. Drei gerenderte Seiten pixelgleich; beide eingebetteten Originaldateien bytegleich; bestehender PDF-Schutz erhalten. Ganze PDF-Seiten visuell gelesen. Das knappe Aneinanderstehen von „Anlagen“ und erstem Dateinamen ist bereits in der Referenz vorhanden und wurde nicht verändert; eine Korrektur wäre eine gesondert freizugebende Layoutänderung.
- Bestehender Kontakt-/Dokumententest einschließlich tatsächlichem Controller-Speichern/Wiederladen, Versionen, Signaturen und mPDF bestanden. Versandaktions- und Briefpapierauswahltest sowie sechs PHP-Syntaxprüfungen bestanden.
- Der bisherige Brief-Capture-Test besteht einschließlich Mandanten-/Rechtegrenzen. Sein anschließend mitlaufender breiter Angebotsworkflow scheitert im Testaufbau an fehlendem `recipient_contact_id` für Freigabebenachrichtigungen. `customer_document_tool_test.php` scheitert an der alten Navigationserwartung `['/system/documents', 'Dokumente', 'file-text']`. Beide Fehler mit unveränderten Ausgangsdateien identisch reproduziert; nicht als bestandene Gesamtregression ausgegeben und nicht außerhalb des Auftrags korrigiert.

Nachweise: `_docs/pruefnachweise/angebots-brief-pdf-snapshot/`. Isolierte Arbeitskopie: `/private/tmp/weconnect-offer-letter-snapshot-20261016`. Wiederholbar mit `php tests/tenant_offer_customer_letter_pdf_mariadb_test.php` in einer isolierten Kopie ohne vorhandenen Kundendokument-Dateibestand. `WECONNECT_LETTER_PDF_EVIDENCE` kann auf einen vorhandenen privaten Prüfpfad zeigen; danach `python3 tests/tenant_offer_customer_letter_pdf_compare.py <Prüfpfad>` (Poppler/Pillow). Die gespeicherte Referenzvergleichsauswertung benennt die ursprünglichen Serverhashes. Keine operativen Dokumente als Test verwendet.

## Nutzerupload und Rückweg

Exakte Liste und SHA-256: `angebotsdetail-brief-pdf-snapshot-upload.json`. Drei Dateien in dieser Reihenfolge:

1. `app/Services/UserSignatureService.php`
2. `app/Tenancy/TenantCustomerDocumentFileSnapshot.php`
3. `app/Services/CustomerDocumentService.php`

Die vorhandene Brief-/Anlagen-Captureklasse ist Voraussetzung und wurde auf dem Server identisch bestätigt. Dieses Paket ersetzt für dieselben Dateipfade die älteren Zwischenstände; kein Gesamtordnerupload erforderlich. Vor Nutzerupload die beiden bestehenden Dateien sichern und das vorherige Nichtvorhandensein der neuen Klasse festhalten. Tests, PDF-Prüfmuster und Dokumentation sind keine Web-Laufzeitvoraussetzungen. Keine Migration oder Aktivierung ausführen.

Vor späterer Aktivierung lässt sich ausschließlich dieses Dateipaket zurücknehmen: gesicherte Servicefassungen wiederherstellen, ungenutzte neue Klasse entfernen. Keine Datenbankrücksicherung. Nach Anschluss eines HTTP-Wegs nur einen gemeinsam geprüften Rückweg verwenden; ein ungeprüfter Legacy-Dokumentabruf darf die Mandantentrennung nicht umgehen.

## Offene Abschlusskriterien

Angebotsgebundener HTTP-Controller und deklarative PDF-Route einschließlich Session-/Header-/Fehlerprüfung, sichere Links aus der vollständigen Dokumentenliste und Detailansicht, Upload/Mail-Inbox/Briefbearbeitung sowie gesamte Angebotsparität bleiben offen. Die vom Brief verwendeten Firmen-/Briefpapier-/Signaturkonfigurationen und ihre zulässigen Rückfälle müssen vor allgemeiner Zweitmandantenaktivierung zusammenhängend geprüft werden; dieser Test belegt den Wenzel-Referenzfall und Zugriffssperren, keine vollständige Global-Mind-Ausgabe. Es bleiben 67 Angebotsroutendeklarationen ohne `tenantReady`; keine Routendatei wurde durch dieses Paket geändert.

Desktop-/Mobil- und Header-Rücksprungabnahme sind für den späteren HTTP-/Listenanschluss nachzuholen; hier wurde keine Weboberfläche bearbeitet. Die tatsächliche Zielsystemausgabe und der vollständige Wenzel-/Global-Mind-Ablauf sind nicht produktiv abgenommen. Die vollständige Angebotsansicht bleibt noch unangeschlossen.

## Sicherheit und NIS2

Technischer Beitrag: aktuelle Mandanten-/Objekt-/Kontoprüfung, konsistente Leseverarbeitung ohne DDL, private temporäre Dateien, unveränderte PDF-Inhalte und Anlagenintegrität, reproduzierbare negative Prüfungen und begrenzter Dateirückweg. Vorhandene MFA-/Geräteregeln werden nicht geändert; der spätere HTTP-Einstieg muss die gemeinsame Anmeldung verwenden. Keine neuen Secrets oder Lieferkettenabhängigkeiten. Fehlersicht, Vorfallbehandlung, Sicherung/Wiederherstellung und betriebliche Zuständigkeiten bleiben nach `07-sicherheit-und-notfall.md` zu führen.

Offizielle Grundlage: [NIS2-Richtlinie, insbesondere Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [NISG 2026, RIS-Fassung 16.10.2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), einschließlich Anwendungsbereich §§ 24–28, Risikomanagement § 32 und Inkrafttretens-/Übergangsregel § 51. Betreiberbetroffenheit und organisatorische Pflichten sind gesondert zu klären; dieses unverändert risikobegrenzte Entwicklungspaket behauptet keine NIS2-Konformität.
