# Angebots-PDF: Linien nur unter Unterüberschriften

Stand 15.10.2026: **Lokal geprüft und im Projektordner bereitgestellt. Upload und Zielsystemabnahme offen.** Nutzerkorrektur und anschließende ausdrückliche Bestätigung gelten für Jahresofferte und Tagespreisofferte.

## Verhalten und Umfang

Hauptüberschriften wie 1., 2. erhalten keine Linie. Die untergeordneten Logistik- und Kontaktüberschriften wie 1.1, 1.2, 2.3 behalten die bestehende Bausteinlinienzuordnung, standardmäßig „Trennlinie 02 – Baustein“. Farbe, Stärke und alternative Vorlagenzuordnungen bleiben über die vorhandenen Einstellungen wartbar. Die Beschriftung lautet jetzt „Linie unter Baustein-Unterüberschriften“. Kundendatenlinie, Nummerierung, Schrift, Inhalte, Navigation und fachliche Abläufe bleiben erhalten.

Gemeinsame PDF-Klassen `pdf-block-title`, `pdf-block-heading-divider` und `pdf-contact-block-heading`; keine Erkennung anhand zufälliger Zahlen im Überschriftentext. Die neue Versionskennung `block_lines_subheadings_only` wird für neu erfasste PDF-Stände gespeichert. Bereits eingefrorene Stände ohne diese Kennung behalten ihr bisheriges Verhalten, einschließlich der kurzzeitig für Hauptüberschriften aktivierten Linie. Archivierte PDFs werden nicht geändert. Keine Live-Abfragen beim Rendern eingefrorener Stände.

Der native SimplePdf-Ersatzpfad zeichnet unter seinen Hauptüberschriften ebenfalls keine Linie mehr. Seine schon vorher abweichende Gruppendarstellung wird durch diese Korrektur nicht erweitert. Kein neuer HTTP-Pfad, keine neue Abhängigkeit und keine zusätzliche Vorlageneinstellung.

## Prüfnachweise

- Isolierte Arbeitskopie `/private/tmp/weconnect-subheading-lines-20261015/work`, ausschließlich synthetische SQLite- und markierte netzwerklose MariaDB-Testdaten. Keine operativen Angebote verändert, versendet oder freigegeben.
- `tests/pdf_all_block_lines_test.php`: beide Vorlagen, lange Hauptüberschrift, Logistik-/Kontaktunterüberschriften, frei eingefügte Zwischenüberschrift, unveränderter Inhalt, beide historischen Versionsstände, explizite alte Linienzuordnung und Standardwerte; keine zusätzlichen Live-Abfragen.
- `tests/pdf_all_block_lines_geometry_test.py`: je Vorlage nur zwei Unterüberschriftenlinien mit 0,35 mm; alternativ 0,7 mm/#AA2200. Keine Hauptüberschriftenlinie im nativen Pfad. Vorher-/Nachher-Text identisch. Historischer Stand mit vier Linien erhalten; Rastervergleich gegen die Belege des vorherigen Pakets für beide Vorlagen pixelgleich.
- `tests/pdf_all_block_lines_native_test.php`: tatsächlicher SimplePdf-Pfad beider Vorlagen. Vorbestehende PHP-8.5-Deprecation zu `SimplePdf::text()` unverändert, außerhalb des Auftrags.
- Bestehende vollständige PDF-Regression für kombiniertes/getrenntes Deckblatt und Einleitung, vier Seitenumbruchvarianten, Seitenzahlen und Signatur bestanden.
- `tests/tenant_design_parameters_mariadb_test.php` mit `WECONNECT_TEST_RUNTIME=/private/tmp/weconnect-mariadb-501-offerprice`: Erfassung der neuen Versionskennung, gespeicherte Linienwerte, Mandantentrennung, eingefrorene Werte, Sysadmin, gesperrte/entzogene Rollen, signierte Formulare, CSRF, Konflikte und Audit-Rollback bestanden.
- `tests/pdf_subheading_lines_browser_test.cjs`: beide Vorlagen bei 1200, 390 und 320 px, richtige Beschriftung/Zuordnung, Wechsel aller drei Linienoptionen und keine horizontale Überbreite. Relevante Feldbereiche visuell geprüft: bestehendes `wc-form-grid`/`wc-field`, Desktop zwei Spalten, Mobil eine Spalte. Lokale synthetische Vorschau mit Rücksprung im Kopf; produktive Kopf-/Navigationskomponenten nicht verändert. Keine CSS-/JS-Assetänderung.
- PDF-Seiten bei Desktopgröße und auf 390 px skalierter Breite visuell geprüft. Lokale PDF-Belege und enger Patch unter `_docs/pruefnachweise/pdf-linienarten/unterueberschriften/`; vollständige Zwischenbelege unter `/private/tmp/weconnect-subheading-lines-20261015/evidence/`.
- Syntax aller sechs PHP-Dateien und Design-System-Audit bestanden. Allgemeiner Grafikscan meldet 468 Bestands-Risikosignale außerhalb der engen Änderung; keine globale Designbereinigung beauftragt. Produktive Design-Musterseite und vollständiger produktiver Einstellungsdialog in diesem Folgepaket nicht erneut abgenommen.

## Upload, Rückweg und offene Abnahme

**Sechs PHP-Dateien** gemäß `pdf-unterueberschriften-linien-upload.json` gemeinsam hochladen. Für diese Korrektur **keine zusätzliche Migration**. Wenn das vorausgehende Linienpaket noch fehlt, die aktualisierte gemeinsame Liste `pdf-linienarten-upload.json` verwenden und dessen Voraussetzungen beachten; bereits angewendete Migrationen 445/447 nicht erneut ausführen. Insbesondere Migration 447 kann zwischenzeitlich individuell gewählte Zuordnungen überschreiben.

Die für dieses Linienpaket bereits dokumentierte Nutzerfreigabe zur Bereitstellung ohne abschließenden SFTP-Abgleich bleibt maßgeblich. Vor Übergabe wurden die sechs Projektdateien mit der Ausgangskopie abgeglichen; parallele Änderungen sind erhalten. Nur auf dem Server entstandene Änderungen bleiben ungeprüft. Der Nutzer führt den Upload durch.

Rückweg: die sechs vor diesem Folgepaket gesicherten Dateien gezielt und unter Erhalt zwischenzeitlicher Änderungen wiederherstellen; lokale Sicherung `/private/tmp/weconnect-subheading-lines-20261015/pre-handoff/`. Keine Datenbank-Rücksicherung und keine Änderung gespeicherter Angebote nötig. Ein alter Renderer ignoriert die zusätzliche Kennung; für nach der Korrektur eingefrorene Stände würde damit wieder die frühere Hauptüberschriftenlinie erscheinen. Deshalb bei einem Dateirückweg keine historischen PDFs neu erzeugen oder ersetzen.

Offen: Nach Nutzerupload normal neu laden, Beschriftung beider Vorlagen prüfen und tatsächlich neu erzeugte Jahres-/Tagespreis-PDFs im Zielsystem lesend abnehmen. Dabei Hauptüberschriften ohne Linie, Unterüberschriften mit richtiger Linienart sowie Seitenumbrüche kontrollieren. Keine operativen Schreib-/Versandtests ohne konkreten autorisierten Testfall. Bis dahin keine produktive Fertigmeldung.

## Sicherheit und Betrieb

Enges Darstellungsrisiko: versehentliche Entfernung von Unterüberschriftenlinien oder Änderung eingefrorener Nachweise. Dagegen stehen getrennte bestehende Überschriftenklassen, erfasste Versionskennung, PDF-/Raster-/Inhaltsvergleich und konfliktgeprüfte Übergabe. Berechtigungen einschließlich globaler Sysadmin-Regel, MFA/Geräteprüfung, Mandantentrennung, Kryptografie, Secrets, Audit, Versand und Freigaben unverändert; keine neuen Dienste oder Lieferkettenabhängigkeiten. Datei-Sicherung und gezielter Rückweg erhalten Verfügbarkeit und Daten.

NIS2-Grundlagen am 15.10.2026 geprüft: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), insbesondere sichere Wartung/Wirksamkeitsprüfung, sowie [österreichisches NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28, 32–34 und Übergangsbestimmungen § 51. Die rechtliche Betreiberbetroffenheit ist hier nicht abschließend festgestellt und wird durch die Layoutkorrektur nicht verändert. Organisatorische Zuständigkeiten, Vorfall-/Meldewege und Wiederherstellung bleiben unter `07-sicherheit-und-notfall.md`; keine Behauptung von NIS2-Konformität.
