# Lagerlogistik: Hinweis und Verfügbarkeit wieder anzeigen

Stand 15.10.2026: isoliert lokal geprüft, im Projektordner zum Nutzerupload bereitgestellt. Nicht hochgeladen und nicht produktiv abgenommen.

## Ursache und Umfang

`ViewRenderer::render()` hält den übergebenen Kontext in `$data`; `extract(..., EXTR_SKIP)` überschreibt diese Variable absichtlich nicht. Die Lagerformularview las `warehouse_notes` und `warehouse_available_from` unmittelbar aus diesem Kontext, obwohl die gespeicherten Lagerwerte unter dessen Schlüssel `data` liegen. Der Speicherweg schrieb die Eingaben korrekt; beim Wiederöffnen erschienen sie leer. Erneutes Speichern des so geleerten Formulars konnte die zuvor gespeicherten Werte tatsächlich löschen.

Die View entnimmt jetzt beide Werte aus dem bestehenden Datenkontext. Nur `app/Views/offers/warehouse/form.php` ist Laufzeitänderung dieses Fehlerpakets. Kein Umbau des gemeinsamen Renderers, der Datenbank, Berechtigungen, Editoren, PDF-Layouts, Navigation oder Speicheraktionen. Das vorhandene UIkit-Feldpaar, die gemeinsamen Formular-/Speicherkomponenten und `page_back_action()` bleiben bestehen. HTML-Escaping bleibt wirksam. Keine Assetänderung oder Migration.

## Bereitstellung und Rückweg

Die Projektdatei enthält außerdem die separat beauftragte, bereits bereitgestellte Lagerorte-Mehrfachauswahl. Diese parallelen Änderungen wurden erhalten. Falls jenes Paket noch nicht auf dem Server liegt, die Datei **zusammen mit den Voraussetzungen und in der Reihenfolge aus [Lagerorte-Mehrfachauswahl](lagerorte-mehrfachauswahl.md) / `lagerorte-mehrfachauswahl-upload.json`** übertragen; die gemeinsame View nicht vor ihren dort genannten Klassen und Teilviews hochladen. Der vorliegende Fix erweitert diesen Paketumfang nur um die korrekte Wertausgabe. Die neue Prüfsumme der gemeinsamen Datei ist in beiden Uploadnachweisen vermerkt. Keine Testfixtures produktiv veröffentlichen.

Vor Upload aktuellen Serverstand sichern. Der abschließende lesende SFTP-Abgleich ergab dieselbe produktive Lagerformularview wie bei der Aufnahme; der Produktivstand enthält noch die frühere Einzelauswahl. Den Upload startet der Nutzer. Danach die betroffene Ansicht normal neu laden und Desktop/Mobil prüfen; einen produktiven Schreibtest nur mit ausdrücklich autorisiertem Datensatz ausführen. Das gemeldete Angebot 20 / Baustein 711 wurde nur gelesen; seine beiden Felder waren beim Befund bereits leer. Fehlende ursprüngliche Inhalte lassen sich aus dieser Korrektur nicht rekonstruieren.

Ein Rückweg nimmt nur diese Wertbindung zurück und erhält alle parallel bereitgestellten Lagerorte-Änderungen sowie zwischenzeitlich gespeicherte Daten. Kein Datenbank-Restore. Ein Rückbau würde den Anzeigefehler wieder einführen.

## Prüfnachweise

- Neuer Integrationstest `tests/offer_warehouse_fields_save_test.php`: tatsächlicher Speicher-Service mit isolierter SQLite-Datenbank, erneutes Laden und echte Formularview; vor dem Fix reproduzierbar Fehler „Reopened form lost warehouse_notes“, danach bestanden. Befüllte und bewusst geleerte Werte werden geprüft. Die Unternehmenspolicy ist im Test als unabhängige Grenze ersetzt; dies ist keine neue Rechte-/Mandantenabnahme.
- Derselbe Test mit den tatsächlich heruntergeladenen produktiven Renderer-/Formulardateien und der identischen kleinen Korrektur ebenfalls bestanden.
- Browser mit realem Editor.js und isolierter SQLite-Fixture: POST, Neuladen, gefüllte/leere Felder, lange Hinweise, Umlaute und HTML-Sonderzeichen bei 1440 und 390 px bestanden. Die HTTP-Fixture verwendet den tatsächlichen Lagerparser; der vollständige Speicher-Service wird separat im vorgenannten Integrationstest ausgeführt.
- Vorher/Nachher: Feldkanten, Feldhöhen, Header-Rücksprung und Speicherleiste geometrisch identisch; ganze Formularfläche auf Desktop/Mobil visuell geprüft. Vorhandener schmaler Modul-hinzufügen-Button bleibt unverändert. Die neue Mehrfachauswahl gehört zum separaten Paket und ist keine Gestaltung dieses Fixes.
- Bestehende Lager-Service-/Renderer-Regressionen und PHP-Syntax bestanden. Grafikrichtliniencheck Exit 0 mit bestehenden projektweiten Warnungen; keine zusätzliche Stylingänderung. Vorhandene Array-to-string-Warnungen in `OfferBlockEditSaveService.php:478` bei der Modul-Verifikation auch im Ausgangsstand; außerhalb dieser Feldanzeigekorrektur unverändert.
- Belege und isolierte Arbeitskopie: `/private/tmp/weconnect-warehouse-fields-20261015/`. Keine produktiven Schreib-, Versand- oder Statusversuche. Vollständige Freigabe-/Versand-/Archivkette und produktive Abnahme nicht erneut ausgeführt.

Browser-Reproduktion in isolierter Kopie: `php -S 127.0.0.1:8983 -t public tests/support/warehouse_fields_router.php`, anschließend `NODE_PATH=<Playwright-Installation>/node_modules node tests/warehouse_fields_browser_test.cjs`. Fixture-Daten liegen ausschließlich in der temporären SQLite-Datei `weconnect-warehouse-fields-browser.sqlite`.

## Sicherheit und Betrieb

Risikogerechte Datenintegrität und sichere Wartung: lokaler Fehlernachweis vor Änderung, isolierte synthetische Schreibtests, Escaping-Prüfung, Serververgleich, abgegrenzter Upload und dateibasierter Rückweg. Keine neuen Abhängigkeiten, externen Runtime-URLs, Secrets, Zugriffswege oder Änderung an MFA, Sysadmin-Regel, Mandantengrenzen, Kryptografie oder Audit. Zuständigkeiten, Backup/Wiederherstellung und Vorfall-/Meldeprozesse bleiben im [Betriebshandbuch Sicherheit und Notfall](07-sicherheit-und-notfall.md).

Offizielle Grundlagen: [NIS2 Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und am 15.10.2026 abgerufenes [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), einschließlich Anwendungsbereich und § 51. Betreiberbezogene rechtliche Betroffenheit und organisatorische Umsetzung bleiben gesondert zu beurteilen; keine Konformitätsbehauptung durch diesen Fehlerfix.
