# PDF-Unternehmensdaten: gleicher Abstand zur Fußlinie

Stand 15.10.2026: lokal geprüft, für Nutzerupload bereitgestellt; Migration und Zielsystemabnahme offen.

## Umfang und Lösung

Der Nutzer hat die Korrektur ausdrücklich für alle PDF-Vorlagen mit dieser Fußzeile freigegeben. Die gezeigten Unternehmensdaten stehen mit 8 pt und 18 mm Abstand zum unteren Seitenrand über der gemeinsamen zweizeiligen 7-pt-Fußzeile. Der gespeicherte Vorlagenwert `company_bottom_mm` wird auf **18,5 mm** erhöht. Der Unternehmensblock rückt damit 0,5 mm nach oben. Linie, „Alle Angaben …“, Angebotszeile, Seitenzählung und sonstige Inhalte bleiben an ihren Positionen.

Gemeinsame Muster: `pdf.footer`, `pdf.text.small`, bestehende positionierte `cover-company`-View und gespeicherte Vorlagenwerte. Keine Rendereränderung, neue Einstellung, Schemaänderung oder Browser-Asset-Version erforderlich. Die vorhandene Einstellung „Abstand Unternehmensdaten zum unteren Seitenrand (mm)“ bleibt maßgeblich. Keine Änderung von Webformularen oder Rücksprungaktionen; Desktop-/Mobil-Formularprüfungen sind daher nicht betroffen.

Migration 444 erfasst Wenzel-eigene Vorlagen aller PDF-Vorlagentypen mit dem bisherigen 8-pt-/18-mm-Unternehmensblock, Firmenzeile „Wenzel Logistics GmbH“ und gefüllter letzter Zeile. Andere Mandanten, abweichende Firmen, eigene Schrift-/Positionswerte, ausgeschaltete/unvollständige Konfigurationen und Vorlagen ohne PDF-Zuordnung bleiben erhalten. Es werden keine Unternehmensdaten auf bislang leeren Vorlagen ergänzt. Individuell abweichende Konfigurationen benötigen eine eigene Abstandsmessung; diese Migration überschreibt sie nicht.

## Prüfungen

- Tatsächlich geöffnete Produktiv-PDF WEL26-00682 lesend aufgenommen: Unternehmensblock nur auf dem Deckblatt, bestehende zweizeilige Fußzeile mit Linie. Kein Angebot bearbeitet, keine Freigabe oder Nachricht ausgelöst.
- Erster SFTP-Abgleich mit Hostschlüsselprüfung: `OfferPdfCoverCompany.php`, `cover-company.php` und `footer.php` identisch zum lokalen Prüfstand. Der erneute Vergleich vor Übergabe war mit „Connection refused“ blockiert; es werden keine PHP-Laufzeitdateien übernommen. Vor Migration bleibt der aktuelle Konfigurationsabgleich erforderlich.
- Synthetische mPDF-Dateien mit denselben Unternehmenszeilen, 8-pt-Unternehmensschrift und 7-pt-Fußzeile vor/nach der Positionsänderung gerendert. Bei 2400 px Seitenhöhe: vorher 14 px oberhalb / 18 px unterhalb der Linie, danach 18 / 18 px. Vollseite und Fußbereich visuell kontrolliert.
- mPDF und SimplePdf: alle Wörter erhalten, ausschließlich Unternehmensdaten um 0,5 mm nach oben verschoben; Körpertext, Fußtext, Seitenzählung und horizontale Koordinaten unverändert. SimplePdf verwendet weiterhin seine eigene reduzierte Schrift-/Fußzeilenmetrik; keine Pixelidentität mit mPDF behauptet. Vorbestehende PHP-8.5-Deprecation in `SimplePdf::text()` unverändert.
- Lokale, netzwerklose MariaDB-Testinstanz mit eigener kurzlebiger Testdatenbank: Tages-, Jahres- und weiterer PDF-Vorlagentyp korrigiert; fremder Mandant, eigene Werte, leere/fehlende/ungültige Konfigurationen unverändert; Wiederholung ohne weitere Änderungen. JSON-Nebenwerte erhalten. Tests und Syntax erfolgreich.

Nachweise: `_docs/pruefnachweise/pdf-unternehmensdaten-linienabstand/`. Die isolierte Arbeitskopie liegt unter `/private/tmp/weconnect-company-footer-gap-20261015/`. Der Produktivstand nach Anwendung ist noch nicht geprüft. Die PDF-Musterseite und eine separate mobile PDF-Viewer-Darstellung wurden nicht erneut geprüft; keine Weboberfläche wurde geändert.

## Upload, Aktivierung und Rückweg

Einzige hochzuladende Datei: `_database/migrations/444_offer_company_footer_spacing.sql`. Danach über den bestehenden Migrationsweg anwenden. Keine PHP-Dateien aus anderen offenen Arbeitspaketen für diese Korrektur erforderlich. Nicht den gesamten gemeinsamen Änderungsbestand pauschal hochladen.

Vor Anwendung die betroffenen `offer_templates`-Werte sichern und zwischenzeitliche Änderungen vergleichen. Die Migration schreibt nur den konkreten bisherigen Positionswert, setzt `updated_at` für den vorhandenen Revisionsschutz und begrenzt die InnoDB-Sperrwartezeit auf 5 Sekunden. Keine allgemeine Schreibsperre, keine Datenbankwiederherstellung. Historische Snapshots und archivierte PDFs bleiben unverändert.

Nach Anwendung das gezeigte Musterangebot mit normalem Neuladen erneut als PDF abrufen, die tatsächliche Fußzeile sowie Seitenzahl/Folgeseiten kontrollieren und weitere tatsächlich betroffene Vorlagen vergleichen. Das ist die noch offene produktive Abnahme. Der Nutzer führt Upload und Migration aus.

Rückweg: ausschließlich bei den durch dieses Paket geänderten Vorlagen den Wert über die vorhandene Vorlagenverwaltung wieder auf 18 mm setzen; zwischenzeitliche andere Werte erhalten. Keine gesamte JSON-Struktur oder Datenbank zurückspielen.

## Sicherheit und Betrieb

Risikoumfang ist eine bestehende numerische Darstellungseinstellung. Rechte, Mandantentrennung, Sysadmin-Regel, Authentifizierung, Protokollierung der bestehenden Verwaltung, Versand und Freigaben bleiben unverändert. Keine neuen Abhängigkeiten, Secrets, externen Runtime-URLs oder Dienste. Isolierte Migrationstests, enger Schreibfilter, Wiederholbarkeit, Sicherung und gezielter Rückweg sichern die Änderung ab. Organisatorische Zuständigkeiten und Vorfall-/Meldewege bleiben in `07-sicherheit-und-notfall.md`.

Offizielle Grundlagen am 15.10.2026 geprüft: [NISG 2026, RIS-Fassung vom 15.10.2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28, 32–35 und 51; [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de). EUR-Lex-Volltextzugriff durch Schutzseite begrenzt. Keine neue rechtliche Einstufung und keine NIS2-Konformitätsbehauptung; die kleine Positionskorrektur ändert den betrieblichen Anwendungsbereich nicht.
