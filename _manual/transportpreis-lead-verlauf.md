# Transportpreis und Auftragsnummer im Lead

Stand 23.10.2026: lokal isoliert geprüft und im normalen Projektordner bereitgestellt. Kein Online-Schreibzugriff, kein Upload und keine produktive Abnahme.

## Verhalten

Lead → Details → Lead-Details enthält vor „Beschreibung und Kontext“ die Gruppe „Transportpreis und Auftrag“: aktueller Preis aus der Transportpreisliste, interne Auftragsnummer, zuletzt erfassende Person und Zeitpunkt. Bereits gespeicherte Preise erscheinen ohne erneutes Speichern. Leere Angaben bleiben ausdrücklich unbekannt; 0,00 € und die Auftragsnummer „0“ bleiben echte Werte. Ohne Preis-Migration oder ohne Transportauftrag erscheint keine zusätzliche Gruppe.

Jedes erfolgreiche Speichern einer Tabellenzeile erstellt einen eigenen Eintrag im bestehenden Bearbeitungsverlauf, auch bei erneutem Speichern gleicher Werte. Der Eintrag enthält Transportauftragstoken, tatsächlichen Benutzer mit Name/ID, Preis und interne Auftragsnummer. Bei vorhandenem Vorwert enthält er zusätzlich vorherigen Preis, vorherige interne Auftragsnummer, vorherigen Bearbeiter und Zeitpunkt. Das gilt auch beim Leeren und bei der ersten Änderung eines bereits vor dieser Erweiterung gespeicherten Preises. Vorhandene Verlaufseinträge werden beim Überschreiben des Tabellenpreises nicht geändert. Namen werden zusätzlich im Text festgehalten. Die bisherigen expliziten Bearbeitungs-/Löschrechte für Verlaufseinträge bleiben bestehen; der separate Auditnachweis bleibt erhalten.

Die Erweiterung erzeugt keine rückwirkenden Einträge für sämtliche früheren Auditereignisse. Der aktuelle Bestandswert wird angezeigt und beim nächsten Speichern als vorheriger Stand gesichert. Bereits früher überschriebene Preise werden nicht nachträglich aus anderen Quellen rekonstruiert.

## Umsetzung und Schutz

`CustomerTransportPrices::save()` bleibt der einzige betroffene Schreibweg. Seine bestehenden Prüfungen für Kundenbezug, aktuellen Benutzer/Kontostatus/Rolle, gewählte Rollenansicht, Mandant, signierten Formularkontext, CSRF und Revision bleiben erhalten. Die gesperrte Auftragsabfrage liefert zusätzlich den Leadbezug; die gesperrte Preisabfrage liefert die vorherigen Bearbeitungsangaben. `TransportPriceLeadService::append()` fügt den Verlauf innerhalb derselben Transaktion hinzu. Preis, Verlauf, Lead-Aktualisierungszeit und Audit werden gemeinsam bestätigt oder gemeinsam zurückgerollt. Keine E-Mail, Kalenderaktion, Statusänderung oder Änderung der Kundendokumente.

Die Anzeige verwendet dieselbe Lead-Lesefilterung wie die vorhandenen Lead-Details, einschließlich globalem Sysadmin und gewähltem Mandanten. Bestehende Zugriffe auf gelöschte Leads bleiben wie im Lead-Leseweg erhalten. Der Erzeugungsweg in `PublicRequestRepository` erstellt je Anfrage einen neuen Lead. Lesen erfolgt gezielt über dessen ID mit LIMIT 1; keine PDF-Auswertung und keine Dateiabfrage. Schemaprüfungen ausschließlich über `DatabaseSchema`.

Betroffene Bestandsdateien und Grundlagen wurden vor Umsetzung und vor Bereitstellung lesend mit dem Server verglichen: bytegleich zum lokalen Ausgangsstand. Im geöffneten Produktivbrowser waren Tabellenpreis und fehlende Preisgruppe im Lead feststellbar. Der neue Zustand wurde nur lokal geprüft.

## Darstellung und Prüfungen

Gemeinsame Muster aus `_docs/grafik-und-designregeln.md`: vorhandene Lead-Unterüberschrift sowie `wc-form-grid`, `wc-field`, `wc-field__value`, globale Umbruchklasse. Zwei Spalten auf Desktop, eine mobil. Bestehende Tabs, Formulare, Transportdetails, Navigation und Verlauf bleiben erhalten. Keine neuen CSS-/JS-Dateien und keine Assetänderung. Gemeinsamer Rücksprung über `page_back_action()` unverändert; im lokalen Desktop-/Mobilkopf geprüft.

- Isolierte MariaDB-Regression: Erstpreis, Speichern/Neuladen, Überschreiben, Nullpreis, Leeren, interne Nummer, vorbestehender Preis ohne früheren Verlauf, Akteurswechsel, unveränderter älterer Verlauf, unveränderte Lead-Stammdaten/Abschluss sowie Kundendaten/Teilaufträge. Fehler beim Audit und beim Verlauf rollen alle Änderungen zurück. Veraltete Revision, ungültige Eingaben, fremder Kunde/Mandant, Leser, Sysadmin ohne Mitgliedschaft, Rollenansicht, Kontosperre und Rollenentzug geprüft; auch die neue Anzeige mit Leser/Sysadmin/gesperrtem oder entzogenem Zugriff.
- Neuer Verlaufstest gegen unveränderten Ausgangscode schlägt gezielt mit „Price snapshot missing in lead history“ fehl; gegen die Erweiterung bestanden.
- HTTP-Test über tatsächlichen Preiscontroller: Speichern und Wiederlesen in Tabelle/Lead/Verlauf, CSRF, Signatur, Versionskonflikt, Feldfehler, verbotener POST und Leseranzeige bestanden.
- Rendering: HTML-Escaping, unbekannter Benutzer, leere Werte, 0,00 € und Nummer „0“; bestehender Mandanten-Lead-Detailtest bestanden. PHP-Syntax aller vier Laufzeitdateien und geänderter PHP-Prüfdateien bestanden.
- Browser: bestehende vollständige Lead-View mit synthetischem Controllerumfeld und synthetischer Datenbank. Desktop 1440 px, Mobil 390 px, befüllte/leere Werte, Maximalbetrag, 120 Zeichen ohne Leerzeichen und langer Personenname geprüft. Obere Wertkanten der Desktoppaare identisch (769,28 px bzw. 929,78 px im langen Testzustand); kein Überlauf der vier Felder. Mobile Felder identisch 321 px breit. Verlauf einschließlich vorheriger Werte und Suche nach alter Auftragsnummer geprüft. Screenshots unter `nachweise/transportpreis-lead-verlauf-20261023/`.
- Grafikchecker: vor/nach identische 470 Bestandssignale, kein zusätzliches Signal. Die synthetische Vorschau enthält kein Firmenlogo und einige globale Nebenendpunkte sind nicht angebunden; kein vollständiger Produktionsnachweis.

## Performance

Vergleich unter derselben isolierten MariaDB mit 55 synthetischen Aufträgen, ungecachter Test-PDO: Speichern vorher 15 Statements (16,00 / 6,03 / 5,08 ms), danach 17 (26,20 / 6,99 / 9,75 ms), jeweils 2 MiB PHP-Spitzenspeicher. Die zwei zusätzlichen Statements schreiben Verlauf und Lead-Aktualisierung. Kein Performancegewinn behauptet. Preislistenabruf weiterhin 12 Statements bei 25 und 52 angezeigten Aufträgen.

Neue Leadanzeige: eine begrenzte Datenabfrage plus zwei Schemaprüfungen auf ungecachter Test-PDO; gemessen 3 Statements, 1,56 ms. Auf der gemeinsamen AuditedPDO gelten die bestehenden Request-Caches. EXPLAIN nutzt Lead-Primärschlüssel, Anfrage-Leadindex und Primärschlüssel für Preis/Benutzer, jeweils eine geschätzte Zeile. Kein Lasttest mit produktiven Mengen oder parallelen Produktionssitzungen; bestehender Zeilensperr- und Revisionsschutz bleibt unverändert.

## Upload und Rückweg

Exakte vier Laufzeitdateien mit SHA-256: `transportpreis-lead-verlauf-upload.json`. Alle vier gemeinsam übertragen; neue Service-/Viewdatei vor ihren Aufrufern bereitstellen. Keine neue Migration, kein Featureflag und keine `.env`-Änderung. Die bereits vorhandene Migration 467 der Transportpreisliste bleibt Voraussetzung; hier nicht erneut ausführen. Tests und Dokumentation müssen nicht auf den Webserver.

Vor Upload betroffene Serverdateien sichern und parallele Änderungen vergleichen. Rückweg: die beiden geänderten Bestandsdateien aus der passenden Sicherung zurücknehmen; neue, dann unreferenzierte Dateien können liegen bleiben. Keine Datenbank zurückspielen und keine Preis- oder Verlaufseinträge löschen. Bei Rücknahme werden spätere Preisspeicherungen wieder ohne diese zusätzliche Leadchronik durchgeführt.

Offen nach Nutzerupload: normale Neuladung des konkreten Leads und der Transportpreisliste im Zielsystem, Desktop/Mobil und Detailpanel prüfen. Produktives Speichern ausschließlich mit konkret genehmigtem Testfall. Keine automatische Nachpflege historischer Ereignisse. Die produktive Datenbank wurde für diese Erweiterung nicht geändert oder separat ausgelesen.

## Sicherheit und NIS2

Im Auftragsumfang: aktuelle Rechte-/Kontoprüfung, Mandantenfilter, unveränderte Geräte-/Anmelderegeln, signierte Formularbindung, CSRF, escaped Ausgabe, Konkurrenzschutz, atomare Preis-/Verlaufs-/Auditaufzeichnung und datenbewahrender Rückweg. Keine neuen Abhängigkeiten oder Secrets. Zuständigkeiten, Vorfallmeldung und Wiederherstellung verbleiben im Betriebshandbuch `_manual/07-sicherheit-und-notfall.md`.

Offizielle Grundlage: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). Die aktuelle [FAQ des Bundesamts für Cybersicherheit](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html), am 23.10.2026 gelesen, nennt das vollständige Inkrafttreten des NISG 2026 am 01.10.2026 und die ab diesem Zeitpunkt zu erfüllenden Vorgaben. EU-Direktabruf war durch Browserprüfung begrenzt. Unternehmensspezifischer rechtlicher Anwendungsbereich und organisatorische Umsetzung werden mit diesem abgegrenzten Auftrag nicht festgestellt; keine NIS2-Konformitätsaussage.
