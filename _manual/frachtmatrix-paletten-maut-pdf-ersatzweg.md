# Fracht-/Mautmatrix: Gesamt im tatsächlich verwendeten PDF-Ersatzweg

28.10.2026. Lokal korrigiert und geprüft, vier ergänzende Laufzeitdateien für den Nutzerupload bereitgestellt. Keine produktiven Schreibzugriffe oder Datenreparaturen. Produktive Darstellung nach diesem Upload noch offen.

## Befund und Korrektur des bisherigen Prüfumfangs

Der Nutzer meldete die fehlende PDF-Summe erneut, obwohl die Spalte im Editor sichtbar ist. Das vorige Acht-Dateien-Paket ist auf dem Server vollständig vorhanden: alle 26 abgeglichenen Dateien entsprechen dem lokalen Stand. Angebot 806 / WEL26-00782 ist Entwurf ohne angeforderte Freigabe. Die Produktion verwendet den Bestands-PDF-Pfad, nicht den abgeschalteten Mandanten-Lesepfad.

Lesende Prüfung am konkreten Angebotsstand: Matrix 153 zum Baustein 11284 und Tarifset 133 enthält 14 Zeilen und 28 Preiszellen; der Join über `offer_matrix_row_id` liefert jedoch **null** Treffer. Sämtliche 14 unterschiedlichen Zellverweise sind IDs von `change_logs`-Einträgen für `offer_freight_matrix_rows`, statt der dort dokumentierten tatsächlichen Zeilen-IDs 5032–5045. Die Protokollverweise belegen denselben Speichervorgang um 11:27:17 lokaler Geschäftszeit. Fachliche Protokollinhalte oder Zugangsdaten wurden nicht exportiert.

`AuditedPDO` schreibt nach dem fachlichen INSERT das Änderungsprotokoll; ein anschließendes allgemeines `lastInsertId()` liefert dann dessen ID. `OfferFreightMatrixService::syncSnapshot()` benutzte diesen Wert für Matrix- und Zeilenbezüge. Der vorhandene tabellenspezifische ID-Speicher der Auditverbindung wird jetzt verwendet. Normale PDO-Verbindungen und ausdrücklich auditfreie Aufrufe behalten ihr bisheriges Verhalten. Die Auditierung wird nicht abgeschaltet.

Wegen der unauflösbaren Zeilenbezüge verwendet `rowsForBlock()` den bestehenden Ersatzweg über gespeicherte Angebotspositionen. `applyOfferMatrixRowLabels()` übernahm dort bisher die Beschriftungen und Hinweise, aber nicht die eindeutige Fracht-/Mautkennung aus dem Angebotsstand. Jetzt wird diese einmal pro Matrix erkannt und nur auf die zugehörigen Positionen übertragen. Preise werden weiterhin aus den gespeicherten Angebotspositionen gelesen, niemals aus aktuellen Tarifpreisen. Das bestehende Angebot erhält damit die Gesamtspalte ohne erneuten Import oder Speichern.

Die vorigen Tests prüften die neue Typkennung mit korrekten Snapshot-Verknüpfungen und normalem PDO. Sie deckten diese Kombination aus aktiver Auditierung, fehlerhaften Zeilenbezügen und tatsächlichem Bestands-PDF-Ersatzweg nicht ab. Das ist mit den neuen Regressionen berichtigt.

## Ausgabe und Bestandsschutz

Beide bereits ausdrücklich beauftragten Vorlagen zeigen **Lademittel | Fracht | Maut Inl. | Gesamt**, einschließlich 18 EUP und Komplettladung. Die vorhandenen Lademittelbezeichnungen und Legende bleiben auch nach Zuschaltung der Gesamtspalte erhalten; der native SimplePdf-Pfad verwendet dieselbe Aufbereitung. Gemeinsames Muster `pdf.table.numeric`: alle Preise und Preisüberschriften rechtsbündig; Gesamtsummen im HTML/mPDF fett.

Alle 14 Summen entsprechen Fracht + Maut, ohne Multiplikation mit der Staffelmenge. Insbesondere 21,84 €, 51,77 €, 87,27 € und 115,56 €. Keine Änderung der Weboberfläche, Navigation, Preisbasis oder fachlichen Angebotsaktionen. Keine neuen Routen, Berechtigungen oder Schemaänderungen.

## Uploadumfang

Das vorige Paket ist bereits online vorhanden. Zusätzlich diese **vier Dateien gemeinsam** am bestehenden Pfad hochladen:

- `app/Services/OfferFreightPdfDataService.php`
- `app/Services/OfferFreightMatrixService.php`
- `app/Services/FreightMatrixPalletToll.php`
- `app/Views/PalletTollSimplePdfRenderer.php`

[SHA-256-Uploadmanifest](nachweise/frachtmatrix-paletten-maut-pdf-ersatzweg-20261028/upload-manifest.json). Vor Upload diese vier vorhandenen Serverdateien sichern. Keine Migration, kein erneuter Import, keine zusätzliche Aktivierung. Anschließend das PDF neu öffnen. Bereits heruntergeladene oder archivierte Dateien werden nicht verändert.

Tests und Nachweise sind nicht hochzuladen. Parallele Änderungen im Projekt, einschließlich der Screenshotfunktion, wurden erhalten. Die vier Ausgangsdateien wurden direkt vor Bereitstellung nochmals lesend mit dem Server und dem normalen Projektordner verglichen.

## Prüfungen

- Vorher mit echtem `AuditedPDO` und aktivem `change_logs`: Snapshotprüfung reproduzierbar fehlgeschlagen. Nachher sieben und 14 Zeilen mit Auditierung erfolgreich; zusätzlich 14 Zeilen mit normalem PDO. Alle Zellen verweisen auf eigene Matrixzeilen; fachliche Zeilen-INSERTs sind im Änderungsprotokoll vorhanden.
- Der neue Ersatzwegtest schlägt mit dem vorherigen PDF-Datenleser gezielt wegen verlorener Matrixkennung fehl. Mit der Korrektur besteht derselbe Test.
- Vollständige Kette `rowsForBlock → customerMatrixRows (leerer Join) → applyOfferMatrixRowLabels → prepare → Renderer` mit ursprünglichem ENUM, leerem Alt-Typ, absichtlich unauflösbaren Zeilenverweisen und gespeichertem Angebotsbaustein geprüft. Alle 14 Summen in beiden Vorlagen; keine fremden Baustein-/Tarifmetadaten; keine Veränderung gespeicherter Zellen beim PDF-Lesen. Testweise auf 999 gesetzte globale Tarife fließen nicht in die PDF-Preise ein.
- Import, Bearbeiten/Neuladen, Kopieren, Wiederholungsimport, Preis-/Zuordnungsprüfung und atomarer Rollback weiterhin erfolgreich. Parser, Matrixservice, Zeilenbezeichnungen, Dimensionsquellen, Lademittel und beide eingefrorenen PDF-Ausgaben geprüft.
- Bestehende native Länder-/Paketmatrix-Regressionen erfolgreich. Die ältere variable-Länder-Testfixture meldet weiterhin zwei Warnungen wegen fehlender `audit_logs`; deren Auditpersistenz ist durch diesen Test nicht belegt. Der neue Fracht-/Mauttest verwendet dagegen aktive und geprüfte Änderungsprotokollierung.
- Jahres-, Tagespreis- und SimplePdf-Matrix gerendert, mit Poppler in Bilder umgewandelt, Textwerte extrahiert und visuell geprüft. Synthetische Matrixausschnitte mit der vollständigen Nutzerquelle; keine vollständigen produktiven Offerten. Unveränderter PHP-8.5-Deprecation-Hinweis aus `SimplePdf::text()`.
- Fünf PHP-Syntaxprüfungen bestanden. Keine zusätzlichen Datenbankabfragen für die Korrektur: Formatmetadaten liegen bereits im gelesenen Snapshot vor, die korrekte INSERT-ID wird aus dem vorhandenen Verbindungsspeicher bezogen. Keine neue Dateiarbeit oder externen Aufrufe im Laufzeitpfad; keine gemessene Beschleunigung behauptet.
- Sicherheits-/NIS2-Einordnung und Betriebszuständigkeiten aus dem ursprünglichen Arbeitspaket bleiben bestehen. Kontext-, Berechtigungs-, CSRF-, Freigabe- und Transaktionsprüfungen erhalten; keine neue Konformitätsbehauptung.

[Produktiver Lesebefund](nachweise/frachtmatrix-paletten-maut-pdf-ersatzweg-20261028/path.json), [Regressionen](nachweise/frachtmatrix-paletten-maut-pdf-ersatzweg-20261028/regressions.json), [Jahresmatrix](nachweise/frachtmatrix-paletten-maut-pdf-ersatzweg-20261028/annual.pdf), [Tagesmatrix](nachweise/frachtmatrix-paletten-maut-pdf-ersatzweg-20261028/daily.pdf), [native Matrix](nachweise/frachtmatrix-paletten-maut-pdf-ersatzweg-20261028/simple.pdf).

## Offene Abnahme und Datenbestand

Die bestehenden falschen Snapshot-Verweise wurden online nicht repariert. Die PDF-Ausgabe nutzt für diesen Bestand den korrigierten bestehenden Ersatzweg. Künftige reguläre Snapshot-Speicherungen verwenden die richtigen IDs. Historische Daten, Freigaben, PDFs und Archive bleiben unverändert; kein Datenbankrestore als Rückweg.

Offenes Abschlusskriterium: Nutzerupload der vier Dateien, danach neu erzeugte PDF-Ausgabe des betroffenen Angebots produktiv prüfen. Die lokale erfolgreiche Ausgabe ist keine produktive Abnahme. Bei Rückbau auf die gesicherten Ausgangsdateien kehren der fehlerhafte Ersatzweg und die fehlerhafte ID-Verwendung wieder zurück; bereits korrekt gespeicherte Daten bleiben erhalten.
