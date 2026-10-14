# Eigenes Briefpapier der Jahresofferte

Stand 14.10.2026: lokal geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Migration und keine Zielabnahme durch diesen Auftrag.

## Bedienung

Einstellungen → **PDF-Vorlagen** → **Jahresofferte** (`/system/settings/pdf-templates`). Zwei getrennte Uploadfelder verwalten **Briefpapier erste Seite** und **Briefpapier Folgeseiten**. Je eine unverschlüsselte, importierbare, einseitige PDF bis 5 MiB auswählen; beim ersten Speichern beide Dateien. Danach lässt sich jede Datei einzeln ersetzen; die jeweils andere bleibt erhalten. Beide Originaldateien können getrennt heruntergeladen werden. „Eigenes Briefpapier entfernen“ entfernt die eigene Zuordnung für beide Seiten und stellt den bisherigen Firmenbriefpapier-Rückfall wieder her.

Der erste Hintergrund erscheint ausschließlich auf Seite 1, der zweite auf allen Seiten ab Seite 2. Gilt ausschließlich für die Jahresofferte im jeweiligen Mandanten. Tagespreisofferte, Standardvorlagen, Kooperationsvereinbarungen und andere Dokumenttypen behalten ihr bisheriges Verhalten. Die bestehende Einstellung zur Verwendung von Briefpapier bleibt wirksam. Keine Änderung von Seitenrändern, Texten, Layoutwerten, gespeicherten Bausteinen, Freigaben oder Versandbedingungen. Die Aufteilung von Deckblatt/Einleitung bleibt unabhängig davon in den bestehenden PDF-Vorlagenreitern wartbar.

## Upload und Voraussetzungen

Exakter Umfang: [Uploadliste](jahresofferte-briefpapier-upload.json). Nur diese Dateien gezielt übertragen; keine Gesamtordner-Synchronisierung. Der Nutzer startet den Upload selbst.

**Voraussetzung:** Das separat bereitgestellte [PDF-Vorlagen-/Bausteinreiterpaket einschließlich Migration 417](pdf-vorlagen-bausteinreiter.md) muss vollständig installiert sein, bevor die hier gemeinsam berührten Renderer-/Routendateien hochgeladen werden. Der abschließende lesende Serververgleich bestätigt die zugehörigen Renderer-/Controllerdateien bereits auf dem Server; die Ausführung von Migration 417 wurde dabei nicht über die Datenbank geprüft. Dessen parallel entstandene Änderungen wurden erhalten und in die abschließenden lokalen Prüfungen einbezogen. Die Jahres-/Tagesprofile aus Migration 414 bleiben Voraussetzung. Migration 418 ersetzt keine früheren Pakete.

1. Betroffene Serverdateien und Datenbank privat sichern; bei späterem Upload inzwischen entstandene Änderungen erneut vergleichen.
2. Die PHP-Dateien vollständig übertragen; neue Service-/Controller-/View-Dateien vor ihren Aufrufern bereitstellen. Keine CSS-/JS-Änderungen in diesem Paket.
3. `_database/migrations/418_offer_template_letterheads.sql` über den normalen Migrationsweg ausführen. Sie legt ausschließlich eine neue Tabelle an, ist wiederholbar und ändert keine vorhandenen Angebots-/Vorlagenzeilen. Metadaten-Lock-Wartezeit fünf Sekunden; keine lange Änderung einer Bestandstabelle. Nicht den gesamten Migrationsordner ungeprüft ausführen.
4. Ohne Schemaergänzung bleibt die bestehende PDF-Ausgabe unverändert; die neue Einstellungsseite zeigt den Migrationshinweis. Nach der Migration werden Hintergründe erst durch ausdrückliches Speichern beider Dateien aktiviert. Keine Abmeldung, Schreibsperre oder Wartungsphase erforderlich.
5. Für zwei Dateien bis 5 MiB müssen PHP/Webserver den vollständigen Multipart-Upload zulassen: `upload_max_filesize` mindestens 5M, `post_max_size` mindestens 12M und entsprechende Request-Grenze des Webservers. MariaDB `max_allowed_packet` mindestens 16 MiB. Kleinere Servergrenzen begrenzen die tatsächlich hochladbare Dateigröße. Keine automatische Änderung dieser Betriebseinstellungen.
6. Nach normalem Neuladen die tatsächlich ausgelieferte Einstellung auf Desktop/Mobil und eine ausdrücklich freigegebene synthetische Jahresofferte prüfen. Erste Seite und mehrere Folgeseiten, Einzelersatz, Download, Entfernen sowie Tagespreisofferte vergleichen. Keine operativen Angebote ändern und keine Nachrichten allein zum Test versenden.

## Speicherung, Rechte und Rückweg

`offer_template_letterheads` speichert zwei Originaldateien und einen daraus importierten zweiseitigen Hintergrund als BLOBs mit Mandanten-/Vorlagenschlüssel, Dateinamen, SHA-256, Revision, Akteur und Zeitpunkt. Bestehende mPDF-/FPDI-Abhängigkeiten werden verwendet; keine neue Runtime-Abhängigkeit, URL, Cronaufgabe oder Dateiablage. Datenbankbackups müssen diese Tabelle einschließlich Binärdaten enthalten (`--hex-blob` bei SQL-Dumps). Die Speichergröße beträgt im normalen Fall ungefähr die Summe der beiden Originaldateien plus deren kombinierten Import.

Aktuelles Konto, bestehendes Recht `offers.templates`, Mandantenzugriff und Vorlagenfreigabe werden geprüft. Aktive globale Sysadmins benötigen keine Mitgliedschaft und keinen Einzelgrant. Ansichtswechsel/Impersonation sind für die Pflege gesperrt. CSRF, signierter Akteur-/Mandanten-/Vorlagen-/Revisionsbezug, Sperren innerhalb der Transaktion und atomarer Eintrag `settings.pdf_letterhead.changed` schützen Änderungen. Auditdaten enthalten Prüfsummen und Kontext, keine PDF-Inhalte. Ein Fehler im Audit rollt alle Datei-/Revisionsänderungen zurück.

Die mandantenbezogene PDF-Vorbereitung übernimmt die konkreten Bytes in den vorhandenen eingefrorenen PDF-Stand. Späterer Austausch/Entfernen verändert keine bereits gespeicherten PDF-Stände, Archive oder Versandnachweise. Der Native-Notmodus erhält den Hintergrund über mPDF-Import; bei eingerichtetem eigenem Briefpapier ist mPDF daher auch dort erforderlich. Ohne eigenes Briefpapier bleibt die bisherige native Ausgabe unverändert.

Rückweg: beide eigenen Hintergründe über „Eigenes Briefpapier entfernen“ deaktivieren. Bei einem Codeproblem die gesicherten Dateien des vollständigen vorherigen Pakets wiederherstellen; Tabelle und inzwischen gespeicherte Daten erhalten. Kein pauschaler Datenbank-Restore. Verantwortliche für Anwendung/Datenbank sichern und prüfen Paket, Schema, Uploadgrenzen, Logs und Wiederherstellung.

## Prüfnachweise und Grenzen

- Isolierte MariaDB 10.11 ohne TCP/Events, neue synthetische Datenbanken: Migration zweimal, Initialupload, Einzelersatz beider Dateien, Download/Reload, Entfernen, fehlende Zweitdatei, ungültige/übergroße PDFs, keine HTTP-Uploadsimulation durch lokale Dateipfade, veraltete Revision, fremder Mandant, Tages-/Standardvorlage unverändert, Sysadmin ohne Grants, normaler Benutzer, gesperrtes Konto, Rollen-/Rechteentzug, Auditfehler mit vollständigem Rollback.
- Echte HTTP-POSTs über den neuen Controller mit echten Multipart-Dateien und realer Speicherung: Upload, Download beider Originale, Einzelersatz, Entfernen, CSRF, ungültiges PDF, veraltetes signiertes Formular. Der lokale Test-Hüllrahmen stellt Anmeldung/Betriebsfreigaben synthetisch bereit; die produktive Anmeldung/Geräteprüfung wurde nicht umgebaut oder neu abgenommen.
- Chrome 1440, 390 und 320 px: gesamte Formularfläche, leer/befüllt, lange Dateinamen, Fehlerzustand, gleiche Feldhöhen/-kanten, kein horizontaler Überlauf, genau ein Rücksprung im gemeinsamen Kopf über `page_back_action()`. Bestehendes `wc-form-grid`/`wc-field` und globale Header-/Buttonkomponenten. Keine neuen Assets oder Cacheversionen nötig.
- Echte vierseitige PDFs: erster Hintergrund genau einmal, Folgeseiten-Hintergrund auf Seiten 2/3/4, gleiche Inhalte/Seitenzahl wie der Vergleich ohne eigenen Hintergrund. Tagespreisofferte, Kooperationskontext und deaktiviertes Briefpapier behalten denselben Inhalt ohne Jahresofferten-Hintergrund. Native-Ausgabe ebenfalls vierseitig geprüft; gerenderte PNGs visuell kontrolliert. Bestehende PDF-Renderer-/Anhang-/Navigationsregressionen ergänzen die neuen Tests.
- Bekannte unveränderte PHP-8.5-Deprecation in `SimplePdf::text()` in der synthetischen Native-Prüfung; keine neue Warnung aus dem Briefpapiercode.

Tests: `tests/offer_template_letterhead_snapshot_test.php`, `tests/offer_template_letterhead_mariadb_test.php`, `tests/offer_template_letterhead_pdf_test.php`, `tests/offer_template_letterhead_browser_test.js`. Der HTTP-Hilfsrouter unter `tests/support/` gehört ausschließlich in die isolierte Testumgebung und wird nicht produktiv hochgeladen. Bild-/Prüfbelege unter `_docs/pruefnachweise/jahresofferte-briefpapier/`.

**Offen:** Nutzerupload einschließlich erforderlichem Vorgängerpaket, Migration 418, tatsächliche Briefpapierdateien des Nutzers und Abnahme im Zielsystem. Abschlusskriterium: beide gespeicherten Dateien in der ausgelieferten Einstellungsseite und erste/Folgeseiten eines autorisierten Test-PDFs nachgewiesen; Tagespreisofferte unverändert. Eine lokale synthetische Prüfung ersetzt diese Zielabnahme nicht.

## NIS2 im betroffenen Umfang

Risikogerechte Maßnahmen dieses Pakets: begrenzte echte PDF-Uploads, Importprüfung vor Datenbanksperren, bestehende Bibliotheken ohne Versionsänderung, Mandantentrennung, aktuelle Berechtigungen, CSRF/Formularbindung, atomare Änderungen/Protokollierung, datenerhaltender Rückweg und dokumentierte Backup-Anforderung. Anmeldung/MFA/Geräteschutz und betriebliche Meldewege bleiben bestehen. Organisatorische Zuständigkeiten und Vorfallbewertung gemäß [Sicherheits- und Notfallhandbuch](07-sicherheit-und-notfall.md).

Offizielle Grundlagen am 14.10.2026 lesend geprüft: [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere Einordnung §§ 24–28 und Inkrafttretens-/Übergangsregeln § 51 (gestaffeltes Inkrafttreten nach Kundmachung; spezielle Übergänge). [NIS2-Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), Art. 20/21/23, bleibt Projektgrundlage; der erneute EUR-Lex-Abruf lieferte eine technische Vorschaltseite. Betreiberbezogene rechtliche Betroffenheit wird durch dieses abgegrenzte Uploadpaket nicht neu entschieden; keine NIS2-Konformitätsbehauptung.
