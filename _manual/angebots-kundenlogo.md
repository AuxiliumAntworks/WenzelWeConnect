# Kundenlogo im Angebots-PDF – 13.10.2026

## Auftrag und Bedienung

Angebot 686 zeigt ein zu breites Kundenlogo. Nutzerentscheidung: maximal **60 mm breit und 18 mm hoch**, proportional und ohne Abschneiden. Wartung unter **Einstellungen → Design & PDF → PDF-Ausgabe → Kundenlogo**, direkt nach den Seitenrändern. Beide Werte gehören zum ausgewählten Designprofil; Grundwert-Vererbung und eigene Mandantenwerte funktionieren wie bei den vorhandenen Feldern.

- `pdf_customer_logo_max_width_mm`: Standard 60, zulässig 1 bis 100 mm.
- `pdf_customer_logo_max_height_mm`: Standard 18, zulässig 1 bis 60 mm.
- Komma oder Punkt als Dezimaltrennzeichen. Beide Grenzen gelten gleichzeitig. Kleine Bilder werden nicht künstlich auf die Maximalmaße vergrößert.
- Gilt für Kundenlogos auf kombiniertem und separatem Angebotsdeckblatt. Bestehende Position, Ausrichtung, Container, Titel, Kontaktdaten, Briefpapier und übrige Inhalte bleiben erhalten.
- Neue gemeinsame Formularfelder: `wc-form-grid` / `wc-field`, Desktop zweispaltig, mobil einspaltig. Keine zusätzlichen Akkordeons, Textareas oder Änderungen an Navigation/Rechten.

## Umsetzung und Kompatibilität

Die feste Logohöhe von 18 mm ohne Breitenlimit wurde durch zwei validierte Maximalmaße ersetzt. mPDF wertet diese gemeinsam aus; gemessene PDF-Bildtransformationen bestätigen die Grenzen und das Seitenverhältnis. Die neuen Werte werden nur für diese Logo-Ausgabe aus dem ausgewählten Mandantenprofil gelesen. Andere Designparameter werden durch dieses Paket nicht zusätzlich aktiviert.

`OfferCustomerLogoService` enthält den Leser und die Formatierung. Der Mandanten-PDF-Pfad erfasst die Maße innerhalb seiner bestehenden Snapshot-Transaktion; das Rendern liest keine Livewerte nach. Frühere erfasste Stände ohne neue Maße bleiben mit den vereinbarten Standardwerten lesbar. Die bestehende Integritätsprüfung und die Zuordnung zum Angebotsmandanten bleiben erhalten. Bei deaktivierten Mandanten-Designparametern verwendet der bisherige Wenzel-Pfad die beiden gleichnamigen Angebotseinstellungen. Andere Mandanten übernehmen diese alten globalen Werte nicht über den Snapshot-Pfad.

Keine Änderung am fachlichen Angebotsfingerprint, an Freigabe, Versand, Archivierung oder gespeicherten PDF-Dateien. Keine produktiven Schreib-/Versandtests durchgeführt. Der native SimplePdf-Ersatzweg stellt Kundenlogos bereits im Ausgangsstand nicht dar; dieses Paket erweitert ihn nicht. Seine vorhandenen Text-/Tabellenregressionen bestehen weiterhin.

## Nachweise

- Produktives PDF 686 und vorhandene Design-&-PDF-Seite lesend im Browser aufgenommen. Ursache im ausgelieferten Quellstand bestätigt. Betroffene bestehende PHP-Dateien vor Eingriff und vor Bereitstellung per SFTP ausschließlich lesend mit der lokalen Basis verglichen.
- Entwicklung/Tests in `/private/tmp/weconnect-customer-logo-20261013/work`, ohne `.env` und ohne Synchronisierung. Synthetische MariaDB 10.11 ausschließlich per lokalem Unix-Socket, Netzwerk und Events deaktiviert.
- `offer_customer_logo_pdf_test.php`: tatsächliche mPDF-Geometrie für breite, quadratische, hohe und kleine Rasterlogos sowie breite/hohe SVGs, jeweils beide Deckblattvarianten und beide Composer (24 PDF-Fälle); Proportionen und Limits. Gleicher Deckblattinhalt beider Wege. Sichere Rückfälle bei ungültigen numerischen Eingaben.
- `tenant_design_parameters_mariadb_test.php` mit `support/tenant_customer_logo_cases.php`: Speichern/Neuladen, Dezimalkomma, Vererbung/Zurücksetzen, unveränderlicher Snapshot, fremder Mandant, Grenzwerte, aktiver globaler Sysadmin ohne Einzelgrant, abgewiesener normaler Benutzer, gesperrtes Konto, Rollenentzug und Historieneintrag. Bestehende Controllerfälle für signierte Formulare, CSRF, veraltete Formulare, Mandantenwechsel, Rollenansicht und Betriebsfreigabe bestanden.
- Bestehende Regressionen: PDF-Einstellungen, Dokumentrenderer, PDF-Erzeugungsdienst und -renderer, Settings-Parität, native Länder- und WP-Tabellen. Erwarteter Testfall für beschädigtes Briefpapier. Vorbestehende PHP-8.5-Deprecated-Meldung zu `SimplePdf::text()` unverändert.
- Lokale komplette Design-View mit bestehenden Profilkontrollen im Browser geladen. Neue Feldgruppe bei Desktop, 390 und 320 px visuell geprüft; Desktop-Eingaben gleiche Oberkante und 44 px Höhe, mobile Ansichten ohne horizontalen Seitenüberlauf. Eigene/geerbte Werte umgeschaltet. Serverseitige Leer-/Fehlwerte abgewiesen. Die Fixture ersetzt nur äußeren Seitenkopf und Betriebsdaten; produktive Kopf-/Navigationsabnahme nach Upload offen.
- Bestehender produktiver Rücksprung „Zurück zu den Einstellungen“ im gemeinsamen Seitenkopf festgestellt; Kopf und Rücksprung werden nicht geändert. Keine CSS-/JS-Datei geändert; vorhandene Asset-Hashversionen bleiben wirksam.

## NIS2 im betroffenen Umfang

Schutzmaßnahmen: bestehende aktive Konto-/Sysadmin-Prüfung, Mandantenprofilzuordnung, signierte Formulare, CSRF, Transaktion und atomare Änderungshistorie weiterverwenden; numerische Grenzen serverseitig prüfen und CSS nur aus endlichen Zahlen erzeugen. Keine neuen Uploadarten, externen Abrufe, Secrets, Abhängigkeiten, Jobs oder Berechtigungen. Vorhandene Logo-Dateizugriffe und PDF-Bildintegrität unverändert. Isolation, gezielte Regressionen, Serververgleich und dateibasierter Rückweg sichern die Wartung ab.

Offizielle Grundlagen geprüft am 13.10.2026: [Richtlinie (EU) 2022/2555, insbesondere Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [Bundesamt für Cybersicherheit – Gesetzgebung](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Laut Bundesamt ist das österreichische NISG 2026 seit 01.10.2026 vollständig in Kraft; die Pflichten gelten ab dann ohne allgemeine zusätzliche Maßnahmenfrist. Die konkrete rechtliche Unternehmensbetroffenheit und organisatorische Pflichten werden durch diese begrenzte Layoutänderung nicht beurteilt oder als erfüllt erklärt. Betriebszuständigkeiten, Meldungen und Notfallprozesse siehe `07-sicherheit-und-notfall.md`.

## Bereitstellung und Rückweg

Zehn Laufzeitdateien gemäß `angebots-kundenlogo-upload.json` als zusammengehöriges Paket im normalen Projektordner bereitgestellt. Nur diese Dateien hochladen; Tests/Fixture dienen der lokalen Prüfung. Keine Migration, kein neuer Schalter, keine Abmeldung oder Schreibsperre. Ohne gespeicherte neue Werte gelten sofort 60 × 18 mm für neu erzeugte Angebots-PDFs. Einstellungen anschließend im gewünschten Designprofil wartbar.

Vorherigen Serverstand in `/private/tmp/weconnect-customer-logo-20261013/server-before` gesichert. Rückweg: die acht geänderten bestehenden Laufzeitdateien aus diesem Stand wiederherstellen, nach Abgleich zwischenzeitlicher Dateiänderungen. Die zwei neuen Klassen-/Viewdateien können zunächst unbenutzt bestehen bleiben. Kein Datenbank-Restore; gespeicherte Angebote und zwischenzeitliche Änderungen bleiben erhalten. Neue Einstellungsschlüssel können gespeichert bleiben und werden vom alten Stand ignoriert.

**Status:** lokal geprüft und zum Nutzerupload bereitgestellt. **Offen:** Nutzerupload aller zehn Laufzeitdateien; danach normale Neuladung von Design & PDF auf Desktop/Mobil und lesende Kontrolle der tatsächlich ausgelieferten PDF-Ausgabe 686. Keine produktive Abnahme behauptet. Bestehende historische/archivierte PDFs werden nicht neu erzeugt oder überschrieben.
