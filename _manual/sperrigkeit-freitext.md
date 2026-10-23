# Sperrigkeit als vollständiger Freitext

Stand 20.10.2026: isoliert lokal umgesetzt und geprüft, zur Bereitstellung für den Nutzerupload. Kein Upload und keine produktive Abnahme der Änderung durch den Agenten.

## Nutzerentscheidung und Verhalten

„kg je Einheit > Freitext“, präzisiert als **vollständige Angabe als Freitext**. Eine Sperrigkeitszeile enthält künftig ein einzeiliges Feld „Freitext“ statt Zahlenfeld und Einheitenauswahl. Der vollständige Inhalt wird ohne automatisch ergänztes „kg je“ oder Einheit in der Angebots-PDF ausgegeben. Bis zu 500 Zeichen je Zeile und weiterhin maximal 100 Zeilen; Zeilen können wie bisher hinzugefügt und entfernt werden. HTML-Zeichen werden als Text behandelt. Leere/ungültige Eingaben erhalten die gemeinsame Feldfehlermarkierung, Meldung und den Fokus; Eingaben bleiben erhalten.

Der gemeinsame Einheitenkatalog in den Einstellungen bleibt bestehen. Er dient weiterhin der Kompatibilität bereits geöffneter alter Formulare. Neue Freitextzeilen sind nicht an diesen Katalog gebunden. Die ursprüngliche Einheitenaufgabe ist unter `sperrigkeitseinheiten.md` dokumentiert; deren Beschreibung der Angebotsauswahl wird durch diesen Folgeauftrag ersetzt.

## Daten, Rechte und Rückweg

Keine Datenbankmigration: neue Zeilen werden als `{"text":"…"}` im vorhandenen `bulkiness_rules_json` gespeichert. Vorhandene `kg`/`unit`-Zeilen bleiben lesbar und erscheinen beispielsweise als „1.750 kg je ldm“ im Textfeld. Unverändertes Speichern bewahrt deren bisherige JSON-Darstellung und erzeugt keinen neuen Sperrigkeitsänderungs-Auditeintrag. Bereits geöffnete Zahlenformulare funktionieren weiterhin; eine veraltete Revision kann inzwischen geänderten Freitext nicht überschreiben. Angebote, Kopien, Versionen und PDF-Snapshots verwenden ihren eigenen gespeicherten Inhalt. Bestehende PDF-Dateien/Archive werden nicht neu erzeugt.

Bestehende aktuelle Rechte, SysadminAccess, Rollenansicht, Mandanten-/Bausteinbezug, CSRF, Bearbeitungssperren, Konflikterkennung und atomare Auditprotokollierung bleiben im bestehenden Speicherweg erhalten. Keine neue Route oder Berechtigung. Freitext ist begrenzt, auf gültiges UTF-8/einzeiligen Inhalt geprüft und in HTML maskiert. Keine neuen Abhängigkeiten, externen Aufrufe oder Secrets. NIS2-relevante Maßnahmen und organisatorische Abgrenzung aus `sperrigkeitseinheiten.md` gelten unverändert; keine Konformitätsbehauptung.

Vor dem Upload die fünf betroffenen Serverdateien sichern. **Nach dem ersten gespeicherten Freitext nicht auf alte Leser/Renderer zurückgehen**: diese verstehen das neue Zeilenformat nicht. Bei Problemen kompatible Leser beibehalten und gezielt vorwärts korrigieren. Kein Rückspielen einer alten Datenbank über zwischenzeitliche Änderungen.

## Upload und Aktivierung

Die fünf Laufzeitdateien sind in `sperrigkeit-freitext-upload.json` mit Reihenfolge und SHA-256 aufgeführt. Das vorherige Paket Sperrigkeitseinheiten wird vorausgesetzt; dessen vier überlappende Laufzeitdateien werden durch dieses Paket ersetzt. Service und Renderer zuerst, dann das JavaScript und zuletzt die beiden View-Teile zusammen bereitstellen. Neue Formulare erst nach vollständigem Paket verwenden. Bestehende Zahlenformulare bleiben kompatibel.

Keine zusätzliche Migration, Einstellung oder Aufgabe erforderlich. Die vorhandene Frachtview versioniert das JavaScript bereits mit seinem Inhalts-Hash. Nach dem Nutzerupload bei normalem Neuladen die neue Asset-URL, vollständige Initialisierung und Freitextdarstellung im Zielsystem kontrollieren. Produktive Lese-/Darstellungsabnahme bleibt offen; keine operativen Datensätze als Tests ändern.

## Prüfungen und Gestaltung

Entwicklung in `/private/tmp/weconnect-bulkiness-freetext-20261020` außerhalb des Uploadordners. Betroffene Serverdateien vor und erneut vor Bereitstellung ausschließlich lesend verglichen. Gemeinsame Muster gemäß `_docs/grafik-und-designregeln.md`: unveränderter Seitenkopf mit `page_back_action()`, `wc-section`, `wc-form-grid`/`wc-field`, bestehende Buttons und Fehlerfarben. Das eine vollständige Textfeld nutzt innerhalb der bisherigen Zeile die verfügbare Breite; fachlicher Grund ist die nun vollständige Aussage statt Zahlenwert plus Einheit. Keine neue CSS-Regel. Sonstige Matrixfelder, Speicheraktionen und Navigation bleiben unverändert.

- Normalisierung: Freitext ohne Suffix, historische Zahlen, Grenzen, leere/fehlerhafte Werte und HTML-Escaping.
- Isolierte MariaDB: tatsächlicher Matrix-Speicherweg, Wiederladen, unveränderte Altwerte ohne JSON-Umschreibung/Auditänderung, alte Zahlenformulare, konkurrierende Revisionen, ungültige Texte mit Eingabeerhalt, Entfernen; vorhandene Rechte-/Sysadmin-/Kontosperr-/Rollenentzugs-, Mandanten-/Baustein- und Auditrollback-Regressionen.
- Kopieren/Versionieren und unveränderliche mandantenbezogene PDF-Stände einschließlich Freitext, ohne Live-Katalogzugriff.
- Browser: 1440/800/390/320 px, Altwerte, Freitext, lange Inhalte, leer, Hinzufügen/Entfernen, Pflichtfeldfehler/Fokus/Korrektur, unveränderte übrige Formularwerte, ein Rücksprung im Kopf und Inhaltsversionierung. Gemeinsamer Einstellungskatalog weiterhin in Übersicht/Desktop-/Mobilmenü. Vollständige Formularbilder und Detailausschnitte visuell verglichen.
- Native PDF und mPDF: historische Ausgabe unverändert; Freitext einschließlich Sonderzeichen, HTML als Klartext, 500 breite Zeichen ohne Leerzeichen, mehrseitige Inhalte, Randgrenzen und Folgetext. Gerenderte synthetische PDFs visuell geprüft. Schriftgrößen, Labelspalte und Linie bleiben bestehen; nur neue Freitexte werden innerhalb der bestehenden Spalte umgebrochen.
- PHP-/JavaScript-Syntax und Design-System-Audit. Graphics-Guidelines-Check: bestehende globale Risikosignale, keine neue Fundstelle in den fünf geänderten Laufzeitdateien.

Bekannte unveränderte Testgrenzen: PHP-Deprecation in `SimplePdf::text()` und fehlende Kontaktspalten bei den simulierten Kundenaktivitätsmeldungen des älteren SQLite-Kopiertests. Assertions bestehen; diese Hinweise betreffen nicht den Freitextpfad. Lokale Tests sind keine produktive Abnahme. Nachweise unter `_docs/pruefnachweise/sperrigkeit-freitext/`.

## Performance

Keine zusätzliche Datenbankabfrage. Der neue Freitextpfad benötigt keine Einheitenkatalog-Abfrage; nur alte Zahlenformulare lesen den bestehenden Katalog einmal. Schemaabfragen bleiben ausschließlich über `DatabaseSchema`. Keine Abfrage je Zeile. Verarbeitung ist auf 100 Zeilen mit 500 Zeichen begrenzt, auch das Vorfiltern alter Formularzeilen ist mengenbegrenzt. PDF-Umbruch verarbeitet die Zeichen einmal; Ausgabe weiterhin in kleinen Gruppen mit Seitenumbruch. Keine externe I/O- oder Cache-Erweiterung. Keine behauptete oder unter Produktivlast gemessene Geschwindigkeitsverbesserung.
