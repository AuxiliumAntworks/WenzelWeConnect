# IBC-Import: freie Zielbezeichnungen

Stand 12.10.2026: isoliert lokal geprüft; Paket für den Nutzerupload. Keine produktiven Datensätze geändert und kein Agenten-Upload.

## Auftrag und Bedienung

Die Importfunktion ist nicht an Beispiel-Länder oder bestimmte Postleitzahlen gebunden. In der vorhandenen Quelle steht links `PLZ`, daneben stehen die IBC-Mengen. Jede Zielzeile darf eine freie Bezeichnung enthalten: Postleitzahl beliebiger Länge, alphanumerische Kennung, Ortsname, Lager, Gebiet oder anderer Text. Die vorhandene Ausgabe bleibt erhalten: **Ziele/Zonen in Spalten, Lademittelmengen in Zeilen**. Preise sind unveränderte Sendungsgesamtpreise; keine Division durch die IBC-Anzahl.

Die [neue Beispielquelle](matrix-ibc-orte-de-at-vorlage.txt) enthält DE-87437, DE-97762, AT-3151, AT-4963 und AT-5280 mit allen 50 gelieferten Beträgen. Sie ist ein Prüfbeispiel, keine Liste zulässiger Ziele. Die bisherige Quelle mit CH/AT/SI bleibt unterstützt. Die damalige Korrektur SL → SI war ausschließlich die bestätigte Korrektur dieses Beispiels; es gibt keine automatische Umschreibung im Import.

Bestehenden Import verwenden, Lademittel IBC und Preisbasis **Sendungspreise** wählen. Namen, Groß-/Kleinschreibung und führende Nullen werden gespeichert. Die bestehende CSS-Darstellung kann Tabellenüberschriften weiterhin in Großbuchstaben anzeigen. Quellbedingte Leerzeichen am Zellenrand, geschützte Leerzeichen, Markdown-Fettschrift und HTML-Entities werden wie beim bisherigen Einfügeformat normalisiert.

Technische Grenzen: 1 bis 120 Zeichen je Ziel entsprechend dem bestehenden Datenbankfeld, keine Steuerzeichen, keine doppelten Bezeichnungen (ohne Beachtung der Groß-/Kleinschreibung), vollständige eindeutige Preiszuordnung. Bestehende Grenzen 1 MiB / 2.500 Quellzeilen / 100 Ziele / 100 Mengen gelten weiter. Trennzeichen in Texten werden anhand des Formats behandelt: TSV oder korrekt quotierte Semikolon-Zellen; in Markdown `|` als `&#124;` schreiben. Die flache Chatfolge kann freie Texte mit Trennzeichen enthalten.

## Umsetzung und Datenverträglichkeit

- `FreightMatrixDestinationParser`: Länder-/Vierstellenprüfung entfernt; Überschrift bleibt Quelltext. Das Trennzeichen der Kopfzeile gilt für die ganze Quelle, sodass Semikolon und Pipe innerhalb freier Zieltexte nicht plötzlich weitere Spalten erzeugen. CSV-Anführungszeichen bleiben im Zieltext erhalten; Entities werden nach dem Teilen der Zellen dekodiert.
- Nur bei explizitem `CC-Postcode` mit Ziffern und einem vom vorhandenen Länderanzeigedienst erkannten Präfix entstehen optionale Land-/PLZ-Metadaten. Numerische und alphanumerische Postcodes haben keine vorgeschriebene Länge. Keine PLZ-Ortssuche oder geografische Zuordnung aus freien Namen. Auch unbekannte Präfixe werden als freie Bezeichnung angenommen.
- `OfferLogisticsContextService`: Enthält eine bereits zugriffsberechtigt ermittelte Matrix ein Ziel ohne Land, wird sie nicht aufgrund des Empfängerlands ausgeschlossen. Bei vollständig expliziten Länderzielen bleibt der bisherige Länderabgleich wirksam. Keine Änderung an Mandanten-, Rollen-, Sysadmin- oder Datensatzrechten.
- Vorhandenes Speicher-/Snapshot-/Kopierformat bleibt unverändert; kein Schemawechsel, keine Datenmigration und keine Neuberechnung historischer Preise. Wiederimport der alten Quellen bleibt kompatibel.
- Keine Änderung an Views, CSS, JavaScript, Navigation oder Formularen. Gemeinsames Matrixraster, `page_back_action()` im Seitenkopf und numerische PDF-Spalten bleiben bestehen. Gestaltungsregeln (Seitenkopf, Tabellen, Formulare, PDF) geprüft; keine pauschale Designkonformität behauptet.

## Lokale Nachweise

- Parser: alle bisherigen 40 und alle neuen 50 Beträge unabhängig gegen erwartete Zahlen geprüft; TSV, Semikolon, Markdown und flache Chatquelle. Freie Namen, Unicode, andere Länder, fünfstellige und alphanumerische Postcodes, führende Nullen, Anführungszeichen, Trennzeichen und escaped Markup; 120-Zeichen-Grenze, Steuerzeichen und Duplikate geprüft.
- Echte isolierte MariaDB, socket-only und Event-Scheduler aus, je Testfall eigene zufällige synthetische Datenbank mit anschließender Löschung: alte Quelle, neue fünf Zielspalten und freie Texte. Speichern, erneutes Lesen, Snapshots, zweimaliger Import, Aktualisieren/Ersetzen/Kopieren, Mengen-/Preisänderung, Länderfilter, Fremdbausteinschutz und atomarer Rollback bei künstlichem Snapshotfehler bestanden. JSON-Kopien werden inhaltlich verglichen, da deren bestehender Encoder Unicode unescaped schreibt.
- Browser bei 1440 und 390 px: reale Fracht-View mit synthetischer Seitenhülle; jeweils Vorher/Nachher mit denselben gespeicherten Testdaten (Screenshots bei beiden Breiten und beiden Quellen bytegleich), zehn Mengenzeilen, fünf Zielspalten und alle 50 Werte. Gemeinsamer Header-Rücksprung, vorhandene Aktionen, letzte Spalte/letzte Zeile im Scrollbereich, bearbeitbarer Preis, Importformular/VP-Nutzlast und Feldfluchten geprüft; keine JavaScript-Fehler. Die bestehende mobile horizontale Matrix bleibt auf ausdrücklichen Nutzerwunsch erhalten.
- Normale mPDF-Ausgabe mit fünf Zielen und mit längeren freien Namen gerendert und visuell geprüft; korrekte Überschriften, sichere Textausgabe, zehn Mengenzeilen und alle 50 Preise. Native SimplePdf-Probe ebenfalls gerendert; Einschränkung siehe unten. Keine vollständige authentifizierte produktive PDF-Strecke.
- Regressionen: IBC-LDM, LDM, Importauswahl, Paketländer, Gewichtsimport, EWP-Textzonen, gespeicherte Mandanten-PDF-Matrix, Matrixformat, PDF-Datenaufbereitung und Logistikkontext; Syntaxprüfungen bestanden. Bestehende PHP-8.5-Deprecation in `SimplePdf::text()` unverändert.
- Reproduzierbare Tests: `freight_matrix_ibc_free_destinations_test.php`; Speicher-/Browserfälle über `IBC_DESTINATION_CASE=original|de_at|free`. Speicherprüfungen schreiben Fixture-JSON in `IBC_DESTINATION_OUTPUT`, Browser liest `IBC_DESTINATION_VIEW`, PDF liest `IBC_DESTINATION_PREPARED`. Browser-/PDF-Nachweise unter `_docs/pruefnachweise/matrix-ibc-freie-ziele/`.

## Bereitstellung und Rückweg

Nur **zwei Laufzeitdateien** gemäß [Uploadmanifest](matrix-ibc-freie-ziele-upload.json) hochladen. Das bereits ausgelieferte IBC-Ortsmatrixpaket einschließlich bestehendem Schema aus Migration 405 wird vorausgesetzt. Zwölf zugehörige Serverdateien wurden vor der Änderung und vor Bereitstellung ausschließlich lesend geprüft und entsprachen der lokalen Ausgangsbasis. Keine neue Migration, keine neuen Assets/Cache-Schlüssel, Abhängigkeiten, externen URLs, Jobs oder Einstellungen.

Vor dem Nutzerupload die zwei Serverdateien sichern; das Paket liegt an den normalen relativen Projektpfaden. Tests, Beispielquelle und Nachweise brauchen keinen Runtime-Upload. Kein allgemeiner Ordnerupload wegen paralleler Arbeiten. Nach Import freier Namen bevorzugt vorwärts korrigieren: der alte Parser lehnt solche Quellen ab und der alte Länderfilter blendet freie Ziele teilweise aus. Gespeicherte Preise bleiben erhalten; kein Datenbank-Restore.

## Sicherheit / NIS2 und Nachweisgrenzen

Sicherheits-/NIS2-Einordnung und offizielle Quellen des [IBC-Arbeitspakets](matrix-ibc-orte.md#sicherheitsumfang--nis2) gelten weiter. Neue relevante Risiken sind unkontrollierte Freitextlänge, Trennzeichenverschiebung, aktive HTML-Ausgabe und unberechtigtes Vermischen von Matrixdaten. Begrenzt durch Feld-/Quelllimits, eindeutige Zell-/Preiszuordnung, bestehende escaped Views, gebundene SQL-Werte, unveränderte Zugriffsgrenzen und Transaktions-/Fremdbausteintests. Kein neuer Zugriffspfad und keine Änderung an MFA, Gerätepflicht, Kryptografie, Secrets, Backup oder Versand. Organisatorische Betroffenheit und betriebliche Meldepflichten bleiben gesondert zu klären; keine NIS2-Konformitätsbehauptung.

**Offen:** Nutzerupload und Abnahme im Zielsystem (normales Neuladen, Import in ausdrücklich autorisiertem Testfall, Speichern/Neuladen, Desktop/Mobil und PDF). Keine produktiven Angebots-, Freigabe-, Versand-, Kundenlink- oder Archivaktionen getestet.

**Gesonderte Darstellungsgrenze:** Der bestehende native SimplePdf-Ersatzrenderer schätzt Zeichenbreiten pauschal. Bei langen freien Überschriften kann Text in die nächste Spalte ragen; in der Probe überschneiden sich „Umgebung“ und „Werk“ um etwa 1,9 pt. Die normale mPDF-Ausgabe bricht dieselben Texte korrekt um. Die mobile Bestandsmatrix zeigt lange Überschriften nur innerhalb ihres horizontalen Scrollfensters. Ein gezielter Textumbruch im nativen PDF wurde aufgrund des Design-Bestandsschutzes in AGENTS.md separat zur Entscheidung gestellt; keine ungefragte Renderer-/Layoutänderung vorgenommen. Abschlusskriterium dafür: bestätigter Umfang und überlappungsfreie lange Überschriften bei gleicher Spaltenanordnung/Schrift/Ausrichtung.
