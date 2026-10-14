# Tagespreisofferte: Unternehmensdaten auf dem Deckblatt

Stand 14.10.2026: isoliert umgesetzt und lokal geprüft. Das abgegrenzte Paket wird im normalen Projektordner für den Nutzerupload bereitgestellt; Upload, Migration und produktive Abnahme sind noch offen.

## Bestätigter Umfang

Ausschließlich das Deckblatt der Tagespreisofferte erhält oberhalb der bestehenden Seitenfußzeile diese drei Zeilen:

```text
Wenzel Logistics GmbH
Am Terminal 5A, 8402 Werndorf, Österreich | +43 3136 60 60 - 0 | office@wenzel-logistics.com | wenzel-logistics.com
Umsatzsteuernummer: ATU 46153102 | Firmenbuch: FN 169060v | Gericht: LG für ZRS Graz
```

Der Nutzer hat klargestellt, dass bei Tagespreisen keine Unterschrift mehr vorkommt. Deshalb wird keine Unterschrift verschoben. Dieses Paket verändert keine Signaturerzeugung und keine andere Vorlage. Die Prüfung betrifft Tagesdeckblätter ohne Unterschrift; eine spätere Wiederaufnahme einer Deckblattunterschrift benötigt eine eigene Layoutabstimmung.

Die Zeilen, Schriftgröße und der untere Abstand werden in `offer_templates.pdf_cover_layout_json` gespeichert und unter **Einstellungen → Bausteine → Deckblatt → Tagespreisofferte** gepflegt. Initial: 8 pt, 18 mm unterer Abstand. Drei leere Zeilen schalten die Ausgabe ab. Keine Wenzel-Daten und keine Prüfung auf einen Vorlagennamen im Renderer. Die Ergänzung verwendet den vorhandenen PDF-Kleintext-/Fußbereich und die bestehende positionierte Deckblatttechnik. Die Verwaltung nutzt `wc-form-grid`, `wc-field` und vorhandene Eingaben; lange Datenzeilen erhalten die erforderliche volle Breite, Maßfelder zwei Spalten bzw. mobil eine Spalte. Keine neuen CSS-/JS-Dateien.

## Upload und Aktivierung

Exakte Dateien und SHA-256-Werte: [tagespreisofferte-unternehmensdaten-upload.json](tagespreisofferte-unternehmensdaten-upload.json). Acht PHP-Laufzeitdateien und eine SQL-Migration gehören zum Paket. Neue Serviceklasse und beide neuen Views vor den aufrufenden Bestandsdateien übertragen. Dokumentation und Tests sind zusätzlich im Projektordner verfügbar. Den Upload startet der Nutzer selbst; der normale Befehl „Upload Changed Files“ umfasst weiterhin die gesamte Git-Änderungsliste und wird durch dieses Manifest nicht eingeschränkt.

Voraussetzung: bestehende Vorlagen-/Mandantenstruktur und `pdf_cover_layout_json` aus Migration 419. Der vorherige Tagespreis-Positions-/Schriftstand mit Migrationen 423/424 bleibt Voraussetzung für den bereits beauftragten oberen Titel. Zwei im Projektordner bereits vorbereitete Nachkorrekturen bleiben erhalten: allgemeine Fallbackwerte für nicht konfigurierte Überschriften und Beschränkung der oberen Schriftfelder auf den Tagesreiter. Sie wurden bei der Paketbildung nicht verworfen. Der aktuelle lesende Serververgleich bestätigte die übrige lokale Basis; diese beiden vorherigen lokalen Nachkorrekturen waren dabei noch nicht auf dem Server.

Nach vollständigem PHP-Upload ausschließlich die neue Migration `_database/migrations/425_daily_cover_company_lines.sql` über den normalen Migrationsweg anwenden. Sie ergänzt nur Wenzel-eigene Tagesvorlagen ohne bereits gespeicherte Unternehmensfelder. Jahresvorlagen, fremde Mandanten, nicht zugeordnete Vorlagen und ausdrückliche bestehende Werte bleiben erhalten. Keine DDL, keine Rekonstruktion historischer Angebote, keine Änderung vorhandener PDFs oder Archive. Wiederholung überschreibt auch bewusst geleerte Werte nicht. Vorhandene Formulare behalten neue Felder beim Speichern; tatsächlich veraltete Revisionen werden durch den bestehenden Konfliktschutz abgewiesen.

Vor Upload betroffene Dateien und Vorlagenwerte sichern sowie Serveränderungen erneut abgleichen. Lokaler Serververgleich ist kein Upload. Betrieb prüft Sperrzeit/Laufzeit der kleinen UPDATE-Migration im Zielsystem; kein allgemeiner Schreibstopp. Nach normalem Neuladen die Vorlagenfelder auf Desktop/Mobil und die tatsächliche neue PDF-Ausgabe mit dem verwendeten Briefpapier kontrollieren. Keine operativen Angebote für unautorisierte Tests ändern und keine Freigaben oder Nachrichten auslösen.

Rückweg: die drei gespeicherten Unternehmenszeilen leeren, vorhandene neue Codeunterstützung zunächst beibehalten. Bei technischem Dateirückbau zuerst ausschließlich die fünf neuen `company_*`-JSON-Schlüssel aus den betroffenen Vorlagen unter Erhalt aller inzwischen geänderten übrigen Werte entfernen; alte Parser akzeptieren unbekannte Schlüssel nicht. Dann das zusammengehörige gesicherte Dateipaket wiederherstellen. Kein Datenbank-Gesamtrestore.

## Lokale Nachweise

- mPDF und native Notausgabe: exakt drei vollständige Zeilen ohne Überlappung/Abschneiden. Alle bisherigen Deckblattwörter haben unveränderte Koordinaten; Seitenzahl und Folgeseiten sind unverändert. Standard-, lange und leere Titel, Sonderzeichen, Kundenlogo, kombinierte/getrennte Einleitung sowie eingefrorene Mandantenstände geprüft. Jahresvorlage und Ausgabe ohne Unternehmenskonfiguration gegen die bisherige Ausgabe verglichen. Relevante Deckblätter als PNG visuell kontrolliert. Das Beispiel nutzt synthetische Angebotsdaten; produktives Briefpapier ist noch nicht abgenommen.
- Isolierte MariaDB: Migration und Wiederholung, bestehende Werte/Abschaltung, andere Vorlagen/Mandanten, Speichern/Neuladen, alte Formulare, Revisionskonflikte, Eingabevalidierung, globaler Sysadmin ohne Mitgliedschaft, normale Benutzer, gesperrte Konten, Rollenentzug und atomarer Audit-Rollback bestanden.
- Lokaler HTTP-Pfad: Anmeldung, CSRF, signierter Formularbezug, Speichern/Neuladen, Konfliktschutz und Rollenansicht geprüft. Chrome 1440/390/320 px: gesamte betroffene Fläche, lange/leere Werte, Feldfluchten, mindestens 44-px-Eingaben, mobiler Umbruch und genau ein Rücksprung im gemeinsamen Kopf geprüft. Keine produktiven Schreibtests.
- PHP-Syntax des endgültigen Pakets und strikte Design-System-Prüfung der Einstellungsviews bestanden. Vorhandene PHP-8.5-Deprecation in `SimplePdf::text()` ist unabhängig von dieser Ergänzung.

NIS2 im betroffenen Umfang: unveränderte Zugriffs-/Mandantengrenzen, validierte und maskierte Texte, geschützter Speicherweg mit Audit, isolierte Prüfungen, datenerhaltender Rückweg und keine neuen Abhängigkeiten, Secrets oder externen Abrufe. Grundlage: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28, 32/33 und 51. RIS-Fassung und Übergangsregeln am 14.10.2026 geprüft; EUR-Lex-Volltextabruf war durch die Schutzseite begrenzt. Betreiberbezogene rechtliche Einstufung und organisatorische Fristen bleiben offen; keine Konformitätsbehauptung. Zuständigkeiten, Vorfall-/Meldewege: [07-sicherheit-und-notfall.md](07-sicherheit-und-notfall.md).

**Offen / Abschlusskriterium:** Nutzerupload, Migration 425 und Zielsystemabnahme: drei vollständige Unternehmenszeilen auf dem neuen Tagesdeckblatt, unveränderte Jahresofferte/Folgeseiten und korrekte Darstellung mit produktivem Briefpapier.

Textkorrektur 14.10.2026: Die dritte Zeile enthält jetzt die beiden Trennstriche. Zusätzlich Migration 426 nach 425 anwenden; [Nachweise und Uploadumfang](tagespreisofferte-unternehmensdaten-trennzeichen.md). Migration 425 selbst bleibt unverändert.
