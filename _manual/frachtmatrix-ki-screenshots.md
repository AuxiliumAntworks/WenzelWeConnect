# Frachtmatrix: Schema-Korrektur und Screenshots – 14.10.2026

Aktueller Folgeumfang: [vereinfachter Prompt, freie Collibezeichnungen und getrennte Bildabschrift](frachtmatrix-ki-zuordnung.md). Dessen Aufrufgrenzen und Prüfstatus ersetzen die Ablaufangaben dieses historischen Pakets.

Status: dieses Screenshot-Paket ist vollständig auf dem Server nachgewiesen (lesender Dateivergleich). Die weitergehende [Korrektur für flexible Zuordnung und Schlüsselquelle](frachtmatrix-ki-flexibel.md) ist separat bereitgestellt. Desktop-/Mobil- und Zielsystemabnahme bleiben offen.

## Ursache der gemeldeten Störung

Lesender SFTP-Abgleich: Die ausgelieferten PHP-Dateien und die Prompt-Textdatei stimmten mit dem vorigen Paket überein. `app/Resources/ai/freight-matrix-schema.json` fehlte auf dem Server. Der Aufruf von `json_decode(false)` nach fehlgeschlagenem Dateilesen erzeugte einen `TypeError`; der Controller zeigte deshalb „Die KI-Erkennung ist derzeit nicht verfügbar“. Das ist vor dem Provideraufruf reproduzierbar.

Beim abschließenden Serververgleich war die zuvor fehlende JSON-Datei inzwischen ebenfalls vorhanden und inhaltsgleich zum Grundpaket. Die folgende Korrektur entfernt diese zusätzliche Laufzeitabhängigkeit trotzdem dauerhaft; die Screenshot-Erweiterung wurde beim späteren Vergleich vollständig auf dem Server nachgewiesen.

Das unveränderte Grundschema liegt nun direkt in `FreightMatrixAiSchema.php`. Die separate JSON-Datei ist nur noch lokale Vertragsreferenz für Tests, keine Laufzeit- oder Uploadvoraussetzung. Ein Subprozesstest lädt die Klasse außerhalb des Projekts ohne jede JSON-Ressource und vergleicht das resultierende Schema vollständig mit dem bisherigen Vertrag. Fehlende Standard-Promptdateien erzeugen jetzt einen konkreten Uploadhinweis.

## Screenshot verwenden

Im bestehenden Bereich **Excel-Tabelle einfügen** über **CSV-Datei oder Screenshot für KI-Erkennung** eine PNG-, JPG-/JPEG- oder WebP-Datei auswählen und **Mit KI erkennen** anklicken. Die gesamte Tabelle einschließlich Zonen-/Staffelköpfen muss sichtbar sein. Entweder Text einfügen oder eine Datei wählen. Keine PDFs, GIFs oder Excel-Dateien. Der normale Direktimport bleibt unverändert.

Die KI erhält den Screenshot in einem einzigen Aufruf und liefert sowohl die Zellabschrift als auch deren Zuordnung. Danach laufen die bisherigen deterministischen Struktur-/Preisprüfungen. In der Vorschau steht der Screenshot offen in einem gemeinsamen `wc-accordion` über den Preisen, in Originalauflösung mit seitlichem Scrollen bei großen Bildern. Jede Zahl und Zuordnung mit dem Screenshot vergleichen; erst **Geprüfte Matrix importieren** speichert. Ein Screenshot-Lesefehler kann trotz intern konsistenter Abschrift bestehen. Die Vorschau weist ausdrücklich auf diese Grenze hin. Abgeschnittene oder unsichere Bilder sollen abgebrochen werden; das ist ohne echten Modelltest noch keine belegte Erkennungsleistung.

Die vorhandenen Einstellungen unter **KI-Einstellungen → Frachtmatrizenimport** gelten auch für Screenshots: Modell, fachlicher Prompt, Zusatzregeln, Versionen, Aktivierung, gemeinsamer Zugang und globale/EU-Verarbeitungsregion. Ein bildfähiges Modell mit Structured Outputs muss im OpenAI-Projekt freigegeben sein. Die technischen Bild-/JSON-Vertragsregeln ergänzen den bearbeitbaren Prompt und können nicht durch Bildtext ersetzt werden. Kein neuer Menüeintrag; vorhandener gemeinsamer Einstellungsweg bleibt bestehen.

## Grenzen und Datenverarbeitung

- Bild bis 8 MB, maximal 6.000 Pixel je Seite und 12 Millionen Pixel insgesamt. Zusätzlich gelten die tatsächlichen PHP-/Webserver-Uploadgrenzen und der verfügbare Speicher. Bilder werden nicht stillschweigend verkleinert. Bei zu großen Bildern auf die Matrix zuschneiden.
- PHP-GD mit PNG/JPEG/WebP-Lesefähigkeit erforderlich. Fehlendes GD oder nicht lesbare Bilder erzeugen einen verständlichen Fehler; Text-/CSV-Import bleibt verfügbar. Bestehende PHP-Version beibehalten; keine Installation in diesem Paket.
- Tatsächlichen Dateityp prüfen, Bild dekodieren und als PNG neu kodieren. Dadurch werden Original-Dateimetadaten und angehängte Fremddaten nicht an OpenAI oder die Vorschau weitergereicht. Sichtbare Kopftexte bleiben Bildinhalt: nur erforderlichen Ausschnitt verwenden.
- Kein öffentlicher Bildspeicher und keine vom Nutzer gelieferte Bild-URL. Das vorbereitete PNG wird als `input_image` an den bestehenden ausgewählten Responses-Endpunkt gesendet. `store: false`, keine Werkzeuge, keine zusätzlichen Kundenabfragen; dieselben 180-Sekunden-/Antwort-/Ratenlimits wie beim Textimport. Providerabrechnung kann Bildtokens enthalten; kein tatsächlicher Provideraufruf während dieser Prüfung.
- Vorbereiteter Screenshot und Abschrift liegen mit dem sitzungsgebundenen Vorschautoken vorübergehend im serverseitigen Sitzungsspeicher, höchstens drei Vorschauen mit 30 Minuten Gültigkeit. Die Bildvorschau enthält eine lokale PNG-Daten-URL; das Bestätigungsformular überträgt nur Token und Objektbezug, keine neuen Bild-/Preisdaten. Nach Erfolg wird der Token entfernt. Nach einem Fehler muss die Datei erneut gewählt werden.
- Beim Import bleibt der atomare Audit inhaltsfrei: `source_type=screenshot` und `image_sha256` zusätzlich zum Abschrifthash und Objektbezug. Keine Bilder, Quellpreise oder Schlüssel in Logs/Audit. Rechte-, Kontext-, Konflikt-, CSRF-, Geräte-/MFA- und Mandantenfreigabeprüfungen bleiben bestehen.

API-Referenz: [OpenAI Images and vision](https://developers.openai.com/api/docs/guides/images-vision), Verwendung von `input_image` mit Base64-Daten-URL in der Responses API. Keine neue Runtime-Domäne oder zusätzliche Bibliothek.

## Prüfungen

- Reproduzierte fehlende Schema-Datei mit demselben `TypeError`; korrigierte Klasse ohne externe Ressourcen erfolgreich geladen, Grundschema unverändert.
- `freight_matrix_ai_image_test.php`: PNG/JPG/WebP, entfernte angehängte Metadaten, ungültige/gefälschte Formate, Größen-/Pixelgrenzen, EU-Endpunkt, genau ein Aufruf, keine zusätzlichen Kundendaten/Tools, Bildvorschau/Warnung, 39,05 EUR nach bestehender VP-Umrechnung, unlesbare/inkomplette/ungültige Antworten, doppelte Koordinaten und führende PLZ-Nullen. Nachgebildete Modellantworten, keine echte OCR-Abnahme.
- Echter lokaler HTTP-Multipart-Upload gegen den Controller mit synthetischen Daten und Fake-Transport: PNG erkannt, gleichzeitig eingefügter Text abgewiesen, JSON als `.png` abgewiesen. Keine produktiven Datenbank-/KI-Verbindungen.
- Native isolierte MariaDB: Screenshot-Vorschau im bestehenden Speicherweg, richtige Preise, Bildhash-Audit, erhaltene unbeteiligte Angebote, Rechteentzug/Manipulation/Konflikt und vollständiger Rollback bestanden. Die bisherigen Text-, Controller-, Sitzungs-, Prompt- und KI-Einstellungsregressionen bestehen.
- Gerenderte tatsächliche Vorschau: genau ein Bild, Originalabmessungen, richtiger Preis, zugänglicher Scrollbereich, genau ein gemeinsamer Kopfrücksprung und Token-Bestätigung geprüft. Syntax, Klassenimporte und Design-System-Audit der beiden betroffenen Views bestanden. Keine neuen CSS-/JS-Assets.
- **Visuelle Desktop-/Mobilprüfung dieser Erweiterung offen:** Das Browserwerkzeug startet aktuell wegen fehlender Node-Laufzeit nicht, auch nach Werkzeugneustart. HTML-Prüfung ersetzt keinen visuellen Nachweis. Die frühere Textimport-Oberfläche wurde bereits separat auf Desktop/Mobil geprüft; dieser Nachweis wird nicht auf die Screenshot-Erweiterung übertragen.
- **Echter KI-Test weiterhin offen:** Noch kein ausdrücklich freigegebener Testzugang. Keine erneute oder umgehende Beschaffung des zuvor durch die automatische Freigabeprüfung abgelehnten produktiven Schlüssels. Abschluss durch autorisierten Zugang, synthetische Screenshots mit lesbaren/unscharfen/abgeschnittenen Werten und dokumentierte korrekte beziehungsweise sicher abgewiesene Antworten.

## Übergabe und Rückweg

[frachtmatrix-ki-screenshots-upload.json](frachtmatrix-ki-screenshots-upload.json) enthält die **acht** zu diesem Folgepaket gehörenden PHP-Dateien in Uploadreihenfolge. **Nur für die bestehende Fehlermeldung genügt die aktualisierte `app/Services/FreightMatrixAiSchema.php`; für Screenshots alle acht Dateien übertragen.** Die JSON-Ressource wird dafür nicht mehr benötigt und muss auf dem Server nicht gelöscht werden, wenn sie inzwischen vorhanden ist. Keine Migration und keine Änderung an `.env`, Schlüssel oder Produktivdaten.

Nach Nutzerupload normal neu laden; Screenshot-Dateiauswahl, Bildvorschau, Fehlerzustand und bestätigten Speicherweg anhand eines autorisierten Testfalls auf Desktop/Mobil prüfen. Nicht an operativen Angeboten testweise importieren. Die tatsächliche Abnahme wird separat dokumentiert; dieses Paket ist keine Fertigmeldung für das Zielsystem.

Bei Bildproblemen Text/CSV oder den bisherigen Direktimport verwenden. Bei Bedarf das KI-Profil deaktivieren. Dateirückbau nur unter Erhalt zwischenzeitlicher Änderungen; die selbstständige Schema-Korrektur beibehalten, damit der ursprüngliche Fehler nicht wiederkehrt. Keine Matrix-/Datenbank-Gesamtrücksicherung; gespeicherte Importe bleiben normale Angebotsdaten mit Audit.

NIS2-Bezug und betriebliche Zuständigkeiten aus [Frachtmatrix-KI-Import](frachtmatrix-ki-import.md) gelten weiter. Ergänzt: begrenzte Bilddekodierung, Metadatenentfernung, keine öffentliche Bildablage, zusätzliche Übertragung sichtbarer Bildinhalte, begrenzter Sitzungsspeicher und nachgewiesene atomare Bildreferenz im Audit. Providervertrag, Speicherfristen, Vorfallbewertung/Meldung und organisatorische Verantwortlichkeiten bleiben Betreiberaufgaben. Keine Behauptung rechtlicher Betroffenheit oder NIS2-Konformität.

## Nachtrag: flexible Zuordnung und echter Modelltest

Der Nutzer hat synthetische KI-Tests ausdrücklich freigegeben. Das [Folgepaket](frachtmatrix-ki-flexibel.md) ergänzt die begrenzte Korrektur mit maximal zwei Modellaufrufen, mehrzeilige PLZ-Zuordnung, nicht importierte Collihinweise, GPT-5.4 mini sowie die Darstellung der aktiven Schlüsselquelle. Die obigen Ein-Aufruf-/Testzugangshinweise dokumentieren den ursprünglichen Stand; die aktualisierten Grenzen stehen im Folgepaket.
