# Lagerstandorte: Land, Adressausgabe und Modulinfos im PDF

Stand 15.10.2026. Lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Noch nicht durch diesen Auftrag hochgeladen oder produktiv abgenommen.

## Auftrag und Umsetzung

- Land ergänzt Straße, PLZ und Ort je internem Lagerstandort. Vorhandene `CountrySelectRenderer`-/`country-select.js`-Livesuche mit aktivem Länderkatalog, Tastaturbedienung und dynamisch hinzugefügten Standorten. Optionales Feld, keine automatische Länderannahme. Bestehende `wc-form-grid`-/`wc-field`-Struktur; Desktop zweispaltig, mobil einspaltig. Die zuvor kompakt angeordneten Anlieferzeiten bleiben erhalten.
- `country_code` wird im vorhandenen Mandantenkatalog als ISO-Code gespeichert. Serverseitige Format-/Katalogprüfung; bereits gespeicherte Länder bleiben bei späterer Deaktivierung erhalten. Fehlende Adressfelder alter offener Formulare erhalten vorhandene Werte, explizit leere Werte löschen sie. Versionskonflikte werden weiterhin abgewiesen.
- Adresse im PDF: Straße, PLZ/Ort, ausgeschriebenes Land über `CountryDisplayService::name()`, vor Auftragsmail, auch bei ausgeblendeter Auftragsmail. Leere Adressbestandteile entfallen. Externe Lagerorte behalten ihre vorhandene freie Adressausgabe.
- Modulinfos verwenden das vorhandene kompakte PDF-Label-/Wertmuster mit gemeinsamer linker Wertkante für Lagerung, Lademittel, Lagerbereich und Basis. Erste Infozeile mit 2 mm oberem Zellenabstand; folgende Zeilen kompakt. Preis und Einheit behalten die rechte Spalte; Beschreibung und Werte vollständig umbrechbar.
- **Explizite Nutzerentscheidung:** Sowohl Adressausgabe als auch Abstand/Ausrichtung gelten in **Jahresofferte und Tagespreisofferte**. Gemeinsame Umsetzung ohne vorlagenspezifische Sonderwerte.
- Der bei Erstellung erfasste Lagerkatalog enthält nun die Adresse. Alte eingefrorene Katalogstände werden nicht aus aktuellen Stammdaten angereichert. Bereits gespeicherte/versendete PDF-Dateien und Archive werden nicht verändert.

## Upload und Rückweg

Alle **neun Laufzeitdateien** aus [lagerstandorte-land-pdf-upload.json](lagerstandorte-land-pdf-upload.json) an ihren vorhandenen relativen Projektpfaden hochladen. Neue Datei `app/Services/OfferWarehouseAddress.php` einschließen. Keine Datenbankmigration, keine neue Konfiguration, keine neue Abhängigkeit und keine Mailaktion erforderlich. Tests und Dokumentation sind keine öffentlich auszuliefernden Dateien.

Die bereits vorhandene Inhalts-Hash-Versionierung von `warehouse-location-settings.js` in der Einstellungsview verwendet nach Upload automatisch die neue Asset-URL. `country-select.js` wird bereits global geladen und unverändert wiederverwendet. Nach normalem Neuladen muss die neue Asset-URL samt initialisierter Länder-Livesuche ankommen.

Entwicklung in `/private/tmp/weconnect-warehouse-country-20261015/work`, Server vor und nach der Änderung ausschließlich lesend abgeglichen. Zwischenzeitlich bereitgestellte Änderungen an Lagernamens-/Datumsflucht in den gemeinsamen PDF-Dateien wurden erhalten und mitgeprüft. Ausgangskopien liegen im selben temporären Arbeitspaket. Vor einem späteren Upload bei weiteren parallelen Änderungen erneut abgleichen.

Bei einer Darstellungsrücknahme View und zugehörige PDF-Styles beziehungsweise Formular-JavaScript gemeinsam auf die abgestimmte Vorfassung zurücksetzen. Parser und Speicherdienst zunächst beibehalten, damit neue Adress-/Länderwerte bei alten Formularen erhalten bleiben. Keine Datenbankrücksicherung. Bereits erfasste PDF-Stände/Archive nicht überschreiben.

## Nachweise

- PHP-Syntax aller acht PHP-Laufzeitdateien und JavaScript-Syntax bestanden.
- `warehouse_delivery_hours_test.php`: ISO-Normalisierung, Rundlauf, Altformulare, Leeren, führende PLZ-Nullen, ungültige Eingaben und sicheres HTML-Escaping.
- `tenant_warehouse_catalog_mariadb_test.php`: echte isolierte Socket-only-MariaDB; Adresse/Land speichern und laden, ungültiges Land ohne Datenänderung, fremde Mandanten unverändert, Revisionsschutz, normaler Benutzer ohne Recht, gesperrtes Konto, globaler Sysadmin ohne Einzelgrant, Rollenentzug und atomarer Audit-Rollback. Erster Wiederholungslauf traf eine gestoppte lokale Testinstanz; nach kontrolliertem Neustart bestanden.
- `warehouse_address_settings_browser_test.cjs`: 1440/800/390/320 px, leere und gefüllte Felder, Suche mit/ohne Umlaut, Tastaturwahl, Leeren, neue/entfernte Standorte, lange Inhalte, Tageszustände, mehrere Zeitfenster und Fehlermeldungen; kein Überlauf, keine Browserfehler. Gesamte Formularfläche visuell geprüft. Rücksprung bleibt einmal im gemeinsamen Kopf, auch mobil.
- `offer_warehouse_address_pdf_test.php`: reale mPDF-Erzeugung in beiden Vorlagen, normal/lange Werte, Mandantenkatalog-Erfassung, Adressreihenfolge, ausgeschriebenes Land, unabhängige Mailanzeige, alte Snapshots, Escaping und keine Live-Datenbankzugriffe aus eingefrorenen PDFs.
- `offer_warehouse_address_geometry_test.py`: vier erzeugte PDFs, gemeinsame Wertkante, gemessener Titel-/Infoabstand 6,87 pt, Preisüberschrift und Preis rechts bündig, kein horizontaler/vertikaler Beschnitt, je zwei Seiten. Poppler-Renderings visuell gegen Vorfassung verglichen; bestehende Wörter/Werte außerhalb der neuen Adressen vollständig erhalten.
- Bestehende Regressionen für Renderer, Service, Runtime-Katalog, Anlieferzeiten, Mehrfachauswahl und Mandanten-PDF bestanden.
- Grafikrichtlinienprüfung ausgeführt: unverändert 459 projektweite Bestandssignale. Doppelter Seitenkopf und nicht editorisierte Katalog-Textfelder außerhalb der beauftragten Standortfläche bleiben dokumentierte Bestandsabweichungen; keine pauschale Richtlinienkonformität behauptet.

## Offene Abnahme und Grenzen

- **Upload/Zielsystem:** Nutzerupload und danach tatsächliche Darstellung bei normalem Neuladen, Desktop/Mobil und frisch erzeugte Jahres-/Tagespreisofferte prüfen. Produktive Schreibtests nur mit einem konkret autorisierten Testdatensatz; bisher ausschließlich synthetische Daten verwendet.
- **Bestehender nativer Notfallrenderer:** `OfferBlockRenderer::structuredPlain()` unterstützt Lagerlogistik bereits im Ausgangsstand nicht. Dieses Paket prüft und ändert die reguläre mPDF-Ausgabe; eine vollständige Lagerlogistik-Ausgabe im SimplePdf-Notfallweg ist nicht nachgewiesen und bleibt ein eigener offener Bestandsbefund. Abschlusskriterium dafür: fachlich vollständige native Ausgabe mit eigener Regression. mPDF muss für die hier geprüfte Ausgabe verfügbar sein.

## NIS2 und Betrieb

Die offizielle Rechtsgrundlagenprüfung und betriebliche Einordnung vom 15.10.2026 im [vorherigen Arbeitspaket](lagerstandorte-adresse-kompakt.md#nis2-bezug) gelten unverändert. Dieses begrenzte Paket erhält aktuelle Autorisierung, Mandantentrennung, Revisionsschutz, CSRF und atomare Auditierung. Eingaben werden serverseitig validiert und Ausgaben escaped; eingefrorene Kataloge greifen nicht auf aktuelle Stammdaten zu. Keine neuen externen Runtime-URLs, Geheimnisse oder Berechtigungen. Organisatorische Pflichten und Betreiberbetroffenheit bleiben beim Betreiber gemäß `07-sicherheit-und-notfall.md`; keine NIS2-Konformitätsbehauptung.
