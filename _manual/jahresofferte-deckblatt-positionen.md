# Jahresofferte: Deckblatt mit festen Ausgangskoordinaten

Stand 14.10.2026: isoliert umgesetzt und lokal geprüft; zum Nutzerupload im Projektordner bereitgestellt. Kein Agenten-Upload, keine produktive Migration und keine produktive Abnahme.

## Bestätigter Umfang

Ausschließlich das Deckblatt der Jahresofferte erhält die neue Anordnung. Nutzerentscheidungen: 50 mm sind jeweils **freier Abstand** unter dem vorherigen Bereich; ausschließlich die genannten Deckblattangaben. Die Abweichung vom bisherigen Muster „Deckblatt und Ansprechpartner“ in `_docs/grafik-und-designregeln.md` (Trennlinie, 10-mm-Abstände, Metadaten) wurde ausdrücklich bestätigt.

- „Angebot“: linke obere Position 20 mm / 15 mm; Angebotsnummer unmittelbar darunter.
- 50 mm frei unter der Nummer, dann Angebotstitel; vorhandener Projekttitel unmittelbar darunter.
- Wieder 50 mm frei unter dem Titelbereich, dann vorhandenes Kundenlogo, Kundenname, ausgewählte Kundenansprechpartner, Straße, PLZ/Ort und ausgeschriebenes Land, jeweils untereinander.
- Vorhandene Namens-/Straßenzusätze und zulässige weitere Kundenkontakte bleiben Teil der Anschrift. Ohne Logo entsteht kein leerer Logoplatz; ohne Projekttitel schließt der zweite Abstand direkt an den Angebotstitel an.
- E-Mail, Datum, Gültigkeit, interne Ansprechpartner und Trennlinie entfallen aus diesem Deckblattbaustein. Briefpapier und gemeinsamer Dokumentfuß bleiben eigenständige, unveränderte Ausgabekomponenten. Einleitung, übrige Bausteine, Preise, Freigaben und Versandbedingungen bleiben erhalten.

Andere Vorlagen behalten ihre bisherige Ausgabe. Gespeicherte/versandte PDFs, Archive und eingefrorene Stände werden nicht verändert. Die neue Darstellung wirkt bei neuer PDF-Erzeugung mit entsprechend gespeicherter Vorlage, auch bei bearbeitbaren älteren Angeboten dieser Vorlage.

## Wartung

Bestehende Bausteinverwaltung → Deckblatt bearbeiten → Jahresofferte. Dort sind **Deckblattanordnung**, **Abstand links**, **Abstand oben**, **Freiraum vor Angebotstitel** und **Freiraum vor Logo / Empfänger** wartbar. Werte in Millimeter, bis zwei Nachkommastellen. Andere Vorlagen können administrativ unabhängig konfiguriert werden; die Migration ändert ausschließlich bisher unkonfigurierte Jahresprofile. Renderer entscheiden anhand gespeicherter Werte, nicht anhand von Namen oder IDs.

Die bereits vorhandene Einstellung „Deckblatt / Einleitung im PDF“ bleibt wirksam. Jahresofferten sind durch Migration 417 zunächst getrennt; ausdrückliche spätere Einstellungen bleiben erhalten. Layoutformulare speichern mit aktueller Rechte-/Mandantenprüfung, signierter Revision und atomarem Audit. Alte Einleitungsformulare ohne Geometriewerte erhalten die gespeicherte Geometrie. Nach einer parallelen Änderung bleibt das Formular mit Konflikthinweis und Eingaben stehen.

## Upload und Migration

Exakte 16 PHP-Dateien und Migration in [jahresofferte-deckblatt-positionen-upload.json](jahresofferte-deckblatt-positionen-upload.json). Nur diesen abgegrenzten Umfang übertragen; keine Gesamtordnersynchronisierung. Tests, Vorschauen und lokale Router sind keine Web-Uploaddateien.

1. Betroffene Serverdateien und Vorlagenzeilen privat sichern. Bei späterem Upload zwischenzeitliche Änderungen erneut vergleichen. Die letzten lesend abgeglichenen Serverdateien entsprechen der lokalen Ausgangsbasis, einschließlich der inzwischen bereitgestellten Briefpapier-Anbindung.
2. Voraussetzungen: PDF-Vorlagen aus 414, vollständige Bausteinreiter aus 417; gemeinsam berührte Renderer enthalten die erhaltene Briefpapier-Anbindung aus dem Paket 418. Dessen vollständige Laufzeitdateien müssen mitinstalliert sein. Dieses Paket ersetzt in älteren Uploadlisten nur die gemeinsam berührten Dateien; stets den aktuellen Projektstand verwenden.
3. PHP-Dateien in Manifestreihenfolge vollständig hochladen: neue Hilfsklassen und Views vor ihren Aufrufern. Keine CSS-/JS-Datei wurde geändert; bestehende inhaltsversionierte Reiterfunktion bleibt erhalten.
4. Anschließend ausschließlich `_database/migrations/419_offer_cover_position_layout.sql` über den normalen Migrationsweg ausführen. Neue nullable LONGTEXT-Spalte `offer_templates.pdf_cover_layout_json`; Jahresprofile mit noch NULL erhalten einmalig die bestätigten Werte. Erneute Ausführung erhält eigene Einstellungen einschließlich „Bisheriges Deckblatt“. Angebote und Bausteininstanzen werden nicht migriert.
5. DDL verwendet `ALGORITHM=INPLACE, LOCK=NONE` und fünf Sekunden Metadaten-Lockwartezeit. Bei Fehler abbrechen, Ursache klären und wiederholen; keine sperrende Kopie als Ersatz. Lokale MariaDB-Prüfung ersetzt keine produktive Lastmessung. Keine allgemeine Schreibsperre oder Abmeldung.
6. Nach normalem Neuladen die ausgelieferte Vorlagenfläche auf Desktop/Mobil prüfen und einen konkret autorisierten PDF-Prüffall mit/ohne Logo/Projekttitel ansehen. Keine operativen Angebote, Freigaben, Nachrichten oder Kundenlinks allein zum Test verändern.

Ohne Migration bleibt die alte Ausgabe erhalten. Rückweg: in den Vorlageneinstellungen bewusst „Bisheriges Deckblatt“ speichern oder bei Codefehler die gesicherten Dateien gemeinsam und unter Erhalt zwischenzeitlicher Änderungen zurücknehmen. Additive Spalte und gespeicherte Werte erhalten, kein Datenbank-Restore über neu entstandene Geschäftsdaten. Verantwortlich sind Anwendungs-/Datenbankbetrieb; Protokolle und Rückweg wie im Betriebshandbuch führen.

## Lokale Nachweise

- Echte mPDF-Ausgabe: Nummer getrennt unter „Angebot“, Anschrift zeilenweise, keine alten Deckblatt-Metadaten/Trennlinie, optionaler Projekttitel/Logo, längere Titel/Namen, HTML-Escaping. Gemessene Textposition links 20,000 mm, Oberkante 14,774 mm (15-mm-Layoutkante mit Schriftmetriken); freie Abstände 50,024 und 50,127 mm.
- Jahreslayout aus gespeicherten Werten in beiden PDF-Pfaden; eingefrorener Mandantenstand einschließlich Kundenlogo ohne Live-Datenbankabfrage. Nicht konfigurierte Tages-/Bestandsvorlagen liefern unveränderten HTML-Body. Bestehende zwölf Vorlagen-/Einleitungs-Kombinationen, getrennte/gemeinsame Einleitung, Briefpapier und Logo-Proportionen weiterhin erfolgreich.
- Native Notausgabe: gleiche Textreihenfolge, Koordinaten und gespeicherte Geometrie über die tatsächliche Fallback-Funktion. Ihre bereits bestehende Textausgabe unterstützt weiterhin kein Kundenlogo; die reguläre mPDF-Ausgabe zeigt das Logo. Bestehende PHP-Nullable-Deprecation der nativen PDF-Klasse unverändert.
- Native isolierte MariaDB: Migration wiederholt, Speichern/Neuladen, eigene Werte erhalten, vollständige Zahlenvalidierung, alte Formulare, Konflikt, Mandantengrenzen, Sysadmin ohne Grant/Mitgliedschaft, gesperrtes Konto, Rollen-/Rechte-/Mitgliedschaftsentzug und atomarer Rollback bei Auditfehler.
- Echter lokaler Controller-/HTTP-Weg mit CSRF/Formsignatur, aktualisierter Formularrevision, Fehlversuchen und Konflikt. Synthetische Anmeldung/Betriebsfreigaben im Test-Hüllrahmen; produktive Authentifizierung unverändert.
- Chrome 1440/390/320 px, gesamte Bibliotheksseite und Vorlagenfläche visuell geprüft. Neue Felder verwenden `wc-form-grid`/`wc-field`: Desktop zwei fluchtende Spalten mit 44-px-Eingaben, mobil eine Spalte, kein Seitenüberlauf. Pflichtfeld, Speichern/Neuladen, Konflikterhalt, unabhängiger Tagesreiter; ein Rücksprung über bestehenden `page_back_action()`-Kopf. Bestehende Formular-/Reiter-/Routenregressionen und Design-System-Audit bestanden.
- Alle 16 PHP-Dateien syntaxgeprüft. Keine neuen Runtime-Abhängigkeiten oder externen URLs. Tests und Nachweisdateien stehen im Manifest; PDFs enthalten ausschließlich synthetische Daten.

## NIS2 und offene Abnahme

Im betroffenen Umfang: bestehende Mandantentrennung und aktuelle Sysadmin-/Kontoprüfung erhalten, Zahlenwerte strikt validiert, Ausgaben escaped, konkurrierende Änderungen geschützt, Änderung und Audit gemeinsam transaktional, keine neuen Datenabflüsse/Secrets/Abhängigkeiten; additive Einführung und datenerhaltender Rückweg. Organisatorische Zuständigkeiten und Vorfall-/Meldewege gemäß [07-sicherheit-und-notfall.md](07-sicherheit-und-notfall.md).

Offizielle Quellen am 14.10.2026 gelesen: [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), Einordnung §§ 24–28, Maßnahmen § 32 und Übergänge § 51. [NIS2-Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) bleibt Projektgrundlage; EUR-Lex lieferte beim erneuten Abruf eine technische Vorschaltseite. Betreiberbezogene rechtliche Betroffenheit/Organisationspflichten werden nicht neu entschieden; keine NIS2-Konformitätsbehauptung.

**Offen:** Nutzerupload, Migration 419 und tatsächliche Zielsystemabnahme. Abschlusskriterium: ausgelieferte Jahresvorlage mit gespeicherten Koordinaten, korrekte PDF-Ausgabe einschließlich vorhandenem Briefpapier/Kundenlogo und unveränderte Tagespreisvorlage im Zielsystem. Kein Agenten-Upload oder produktiver Schreib-/Versandtest.
