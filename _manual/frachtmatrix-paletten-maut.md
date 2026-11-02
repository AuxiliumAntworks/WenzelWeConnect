# Frachtmatrix: Paletten, Fracht und Inlandsmaut

**Aktueller PDF-Nachtrag:** [Korrektur der fehlenden Gesamtspalte und Uploadumfang (acht Dateien)](frachtmatrix-paletten-maut-pdf.md). Der persistente Typ ist jetzt `custom` mit eindeutigen Formatmetadaten. Die ursprüngliche Testabweichung vom produktiven ENUM ist dort berichtigt.

**Nachtrag:** Die vollständige Tabelle mit „komplett“ wird im [Korrekturpaket mit zwei Laufzeitdateien](frachtmatrix-paletten-maut-komplett.md) unterstützt. Die folgenden Nachweise beschreiben den ursprünglichen Sieben-Zeilen-Stand.

Stand: 28.10.2026. Lokal umgesetzt und geprüft, im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Online-Schreibzugriff, keine produktive Abnahme.

## Bestätigter Umfang und Verwendung

Im bestehenden Frachtimport die Preisbasis **Palettenpreise** wählen und die Tabelle einfügen. Fracht und Maut sind jeweils Preise **je Palette** der betreffenden Mengenstaffel. Gesamt wird centgenau aus beiden Bestandteilen berechnet; keine Multiplikation mit der Staffelmenge. Die Aufteilung erscheint im Editor, in der Importvorschau und ausdrücklich in **Jahresofferte und Tagespreisofferte**. Bestehende Lademittelbezeichnungen und deren Legenden bleiben erhalten.

| Pal. | Fracht | Maut Inl. | Gesamt |
|---|---:|---:|---:|
| 1 Pal. | 21,58 € | 0,26 € | **21,84 €** |
| 2 Pal. | 31,83 € | 0,51 € | **32,34 €** |
| 3 Pal. | 41,54 € | 0,77 € | **42,31 €** |
| 4 Pal. | 48,01 € | 1,03 € | **49,04 €** |
| 5 Pal. | 50,49 € | 1,28 € | **51,77 €** |
| 6 Pal. | 55,56 € | 1,53 € | **57,09 €** |
| 7 Pal. | 62,58 € | 1,78 € | **64,36 €** |

Die beiden abweichenden Quellsummen werden auf ausdrücklichen Nutzerentscheid korrigiert und in der Importvorschau ausgewiesen. Die Testfixture enthält absichtlich die ursprünglichen abweichenden Werte. Tabulator-/Semikolontext, Markdown und die eingefügte Chatdarstellung mit leeren Zwischentabellen sind abgedeckt. Höchstens 1.000 Preiszeilen/1 MiB; Beträge nicht negativ, maximal zwei Nachkommastellen und Gesamt höchstens 99.999.999,99 €. Andere Preisbasen werden für dieses Format abgewiesen.

## Verarbeitung und Bestandsschutz

`FreightMatrixParser` / `FreightMatrixImportSelection` erkennen das genaue Format und delegieren an `FreightMatrixPalletToll`. `FreightMatrixImportService` speichert über den eigenen `FreightMatrixPalletTollStorage` zwei Komponenten pro Zeile mit Typ `PALLET_TOLL`. Die bestehende Matrixstruktur wird als typisiertes Raster verwendet; keine geografischen Zonenmodelle werden angelegt. Gesamt ist eine berechnete Ausgabespalte und wird weder als dritte Tarifposition noch als zusätzliche Angebotsposition gespeichert.

Der bestehende Angebotsimport materialisiert 14 Einzelpreise und erstellt den Angebotsstand innerhalb derselben Transaktion. Kopieren erhält den Matrixtyp. `OfferFreightSaveService` prüft Preise und tatsächliche Matrixzuordnung vor dem Schreiben; fehlende/ungültige Komponenten bleiben als Entwurf erhalten. PDF-Ausgabe verwendet die gespeicherten Komponenten des jeweiligen Angebotsstands. Beide Vorlagen nutzen den vorhandenen gemeinsamen HTML-Renderer; auch der native SimplePdf-Rückfallpfad berücksichtigt die neue Aufteilung.

Bestehende Formulare, Navigation und Aktionen bleiben erhalten. Gemeinsame Muster: `page_back_action()`, bestehender Seitenkopf, Matrix-/Formularkomponenten, mobile Zeilendarstellung aus `parcel-country-matrix.css`, `wc-field__error` und `aria-invalid`. Gesamt ist schreibgeschützt und aktualisiert sich bei Eingaben. Neue JavaScript-URL mit SHA-256-Versionierung. Kein Frontcontroller/Übergangs-Handler erweitert; keine neuen Routen.

## Nachweise und Grenzen

- Neue Parserprüfung: sieben Textdarstellungen, sämtliche Komponenten/Summen, Nullpreise, abweichende Summen, Preisbasen und fehlerhafte Eingaben erfolgreich.
- Native isolierte MariaDB: Import, Bearbeiten/Neuladen, Kopieren, Wiederholungsimport, andere Angebote/Bausteine unverändert; gefälschte Matrixzuordnung abgewiesen; künstlicher Snapshotfehler rollt Import vollständig zurück. Instanz ohne Netzwerk/Event-Scheduler, ausschließlich synthetische Daten.
- Vorschau-/Autorisierungsprüfung: Sysadmin ohne Einzelgrants, normaler Benutzer, gesperrtes Konto, Rollenentzug, Rollenansicht/Workspace, Angebot/Baustein/Session, Paralleländerungen, Manipulation, Ablaufzeit und Einmalbestätigung bestanden. Bestehende Route-/CSRF-/Signaturprüfungen bleiben erhalten.
- Beide PDF-Vorlagenauswahlen gegen gespeicherten Stand geprüft: vier Spalten, sieben Zeilen, richtige Summen, rechtsbündige Preisüberschriften, fett dargestellte Gesamtsummen, keine Live-Datenbankabfragen. Gerenderte Matrixausschnitte für Jahres-/Tagesofferte und SimplePdf visuell geprüft. Die beigefügten PDFs sind **synthetische Matrixnachweise**, keine vollständigen operativen Offerten.
- 17 von 20 gezielten PHP-Prüfskripten erfolgreich. Drei weitere scheitern identisch im Ausgangsstand: `offer_freight_navigation_test.php` fehlt die Tarifset-Tabelle in seiner SQLite-Fixture; `offer_freight_scope_view_test.php` enthält unvollständige Layoutvariablen; `offer_freight_import_price_basis_test.php` benötigt eine hier nicht gestartete separate `matrixdest`-Testinstanz. Anschließend wurden die drei vorhandenen nativen Prüfungen `offer_freight_parcel_country_test.php`, `offer_freight_country_parcel_test.php` und `offer_freight_import_price_basis_test.php` mit ausschließlich angepasstem Socketpfad auf der eigenen isolierten Instanz erfolgreich ausgeführt. Damit ist die Preisbasisprüfung ebenfalls fachlich bestanden. Die Länderfixture meldet dabei ihre fehlende `audit_logs`-Testtabelle; ihre Fachassertions bestehen, daraus wird kein Auditnachweis abgeleitet. Die zwei übrigen Ausgangsfehler bleiben offen. Keine Behauptung einer vollständig grünen Projekttestsuite.
- Browser: vollständiger Editor bei 1440 und 390 px, Matrix zusätzlich bei 320 px; Vorschau bei 1440 und 390 px. Kopf-Rücksprung, lange Firmenbezeichnung, leere/befüllte Preisfelder, Summenaktualisierung, Feldfehler/Fokus/Korrektur und versioniertes Asset nach normalem Neuladen geprüft. Bestehende Formularaktionen sichtbar erhalten. Unveränderte Standardmatrix rendert vor/nach bytegleich nach Normalisierung ausschließlich des zufälligen CSRF-Tokens.
- Grafikprüfung beendet ohne Fehlercode; 470 Risikosignale sowohl vorher als auch nachher. Keine pauschale Konformität der unbeteiligten Bestandsseiten behauptet. PHP-8.5-Hinweis im vorhandenen `SimplePdf::text()` bleibt unverändert.
- 24 abschließende Syntaxprüfungen erfolgreich. Kein produktiver Import, Speichern, Versand, Kundenlink, Freigabe oder vollständiger operativer PDF-Abruf getestet. Produktive Darstellung und Cacheankunft nach Upload noch offen.

Nachweise: [Uploadmanifest](nachweise/frachtmatrix-paletten-maut-20261028/upload-manifest.json), [Regressionen](nachweise/frachtmatrix-paletten-maut-20261028/regressions.json), [Native Bestandsprüfungen](nachweise/frachtmatrix-paletten-maut-20261028/native-regressions.json), [Ausgangsfehler](nachweise/frachtmatrix-paletten-maut-20261028/baseline-failures.json), [Desktop](nachweise/frachtmatrix-paletten-maut-20261028/preview-desktop.jpg), [Mobil](nachweise/frachtmatrix-paletten-maut-20261028/preview-mobile.jpg), [Jahresmatrix](nachweise/frachtmatrix-paletten-maut-20261028/annual.pdf), [Tagesmatrix](nachweise/frachtmatrix-paletten-maut-20261028/daily.pdf).

## Performance, Sicherheit und Betrieb

Bekanntes Textformat wird ohne KI-Netzwerkaufruf erkannt; Screenshottranskription bleibt im bestehenden freigegebenen KI-Weg. Eingabegröße/Zeilenzahl sind begrenzt, Summen linear und centbasiert. Speicherimport liest Set, Spalten und vorhandene Zeilen jeweils einmal, bereitet Schreibstatements außerhalb der Schleifen vor und hält Import/Angebotsstand atomar. Keine neuen Abfragen je Preiszelle für Typ-/Schemaprüfungen. Laufzeitschema ausschließlich über `DatabaseSchema`.

Lokale Parsermessung (PHP 8.5, zehn Durchläufe nach Aufwärmung): sieben Zeilen durchschnittlich 0,035 ms, 1.000 Zeilen 4,411 ms; gemeldeter Prozess-Spitzenspeicher 2/4 MiB. Das ist eine isolierte Größenmessung, kein Nachweis einer Verbesserung des Gesamtsystems. Vorher konnte dieses Format nicht importiert werden. Kein produktiver Lasttest.

NIS2 im Änderungsumfang: Eingabevalidierung, aktuelle bestehende Berechtigungs-/Kontextprüfungen, unveränderte Protokollierung, atomare Fehlerbehandlung, begrenzte Ressourcen, keine neuen Abhängigkeiten/Secrets, keine externen Aufrufe für exakte Texttabellen. Betriebszuständigkeiten und Vorfallprozesse bleiben in `07-sicherheit-und-notfall.md`. Offizielle Einordnung geprüft: [österreichisches BACS](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) und [NIS2-Richtlinie, Art. 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). Österreichische Umsetzung vollständig ab 01.10.2026; konkrete rechtliche Unternehmensbetroffenheit hier nicht neu festgestellt. Keine NIS2-Konformitätsbehauptung.

## Upload und Abnahme

**Nur die 17 Laufzeitdateien im Uploadmanifest**, jeweils am dort angegebenen relativen Pfad, gehören zum Uploadpaket. Tests, lokale Testserver, Nachweise und diese Dokumentation nicht als öffentliche Laufzeitdateien ausliefern. Alle Dateien liegen im normalen Projektordner. Keine neue Migration, Konfiguration oder Jobaktivierung. Die benötigten Spalten aus bestehenden Migrationen 405/431 wurden auf dem Server lesend als vorhanden bestätigt; Migrationen nicht erneut pauschal ausführen.

Unmittelbar vor Bereitstellung waren sämtliche geprüften bestehenden Laufzeit-/Abhängigkeitsdateien serverseitig hashgleich zum lokalen Ausgangsstand; neue Paketdateien waren dort nicht vorhanden. Schemaabfrage erfolgte in einer nur lesenden Transaktion ohne Anwendungsbootstrap. Keine Produktionsdaten geändert.

Upload startet der Nutzer. Zusammengehöriges Paket vollständig übertragen, anschließend normal neu laden und das versionierte JavaScript sowie die neue Matrixdarstellung prüfen. Produktive Prüfung mit einem ausdrücklich benannten Testangebot: Import, Speichern/Neuladen und beide PDF-Vorlagen. Keine operative Offerte nur zur Prüfung überschreiben und keinen Versand auslösen.

Vor Upload vorhandene Dateien sichern. Vor dem ersten neuen Import kann auf den gesicherten Code zurückgegangen werden. **Nach Speicherung einer `PALLET_TOLL`-Matrix deren Lesefähigkeit erhalten**; kein blinder Rückbau der Renderer und kein Datenbankrestore über zwischenzeitliche Geschäftsdaten. Bei einem Problem neue Importe aussetzen und gezielt vorwärts korrigieren. Historische Daten/PDFs werden nicht migriert.
