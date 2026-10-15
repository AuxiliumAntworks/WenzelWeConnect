# Linienart 02 für alle Angebotsbausteine

**Präzisierung 15.10.2026:** Für Jahresofferte und Tagespreisofferte bleiben Hauptüberschriften ohne Linie; nur Unterüberschriften erhalten die Bausteinlinie. Dies ersetzt die nachfolgend dokumentierte frühere Reichweite. [Korrektur, Uploadumfang und Prüfnachweise](pdf-unterueberschriften-linien.md).

Nutzerauftrag 15.10.2026: „Für alle PDF-Offerte: 02-Baustein für alle Baustein-Überschriften verwenden“.

**Lokal geprüft und im normalen Projektordner bereitgestellt.** Kein Upload, keine produktive Migration und keine Zielsystemabnahme durchgeführt. Die bereits ausdrücklich erteilte Ausnahme zur Bereitstellung ohne abschließenden SFTP-Serverabgleich gilt für die Fortsetzung dieses Linienpakets; nur auf dem Server entstandene Änderungen bleiben ungeprüft.

## Ergebnis und Umfang

Alle neu erzeugten PDF-Offerten verwenden „Trennlinie 02 – Baustein“ unter den ausgegebenen Hauptbausteinüberschriften und den untergeordneten Logistik- und Kontaktbausteinüberschriften. Jahresofferte und Tagespreisofferte sind ausdrücklich eingeschlossen. Die Vorlagenzuordnung bleibt wartbar unter „Linie unter allen Bausteinüberschriften“; Farbe und Stärke kommen aus der vorhandenen zentralen Linienart 02 (anfänglich #82BC21, 0,35 mm). Neue bzw. vorlagenlose Ausgaben verwenden 02 als Standard; eine später ausdrücklich gespeicherte andere Zuordnung bleibt wirksam.

Die bestehende Kundendatenlinie 01 und deren Tagespreis-Geltungsbereich bleiben erhalten. Bausteine ohne ausgegebene Überschrift erhalten keine zusätzliche Leerlinie. Eingefügte Zwischenüberschriften innerhalb von Freitexten, Tabellenüberschriften, Deckblatt-Titel und Kontaktrollen innerhalb eines Bausteins sind keine Bausteinüberschriften und behalten ihre Gestaltung.

Gemeinsame Klassen für Hauptbausteine, Logistik-Unterbausteine und Kontakt-Unterbausteine; kein pauschaler Eingriff in sämtliche h3-Elemente. Schrift, Nummerierung, Inhalte und bestehende Abstände bleiben erhalten; die zusätzliche Linie unter Hauptüberschriften gehört zum beauftragten Umfang. Im nativen Ersatzrenderer erhalten dessen tatsächlich ausgegebene Bausteinüberschriften die gleiche Linienart. Seine bestehende abweichende Gruppendarstellung wurde nicht neu aufgebaut.

Neue eingefrorene PDF-Stände erfassen die erweiterte Überschriftenausgabe. Ältere Stände ohne diese Versionskennung behalten ihre bisherige Linienverwendung, auch wenn sie mit dem aktuellen Renderer erneut ausgegeben werden; archivierte PDFs werden nicht umgeschrieben. Keine Live-Abfrage bei der Ausgabe eingefrorener Stände.

## Prüfung

- Echte mPDF-PDFs für Jahres-/Tagespreisofferte, Haupt-/Logistik-/Kontaktüberschriften und lange zweizeilige Überschrift visuell geprüft; keine Überlagerung. Vier Linien mit 0,35 mm je Muster im Poppler-Raster nachgewiesen; unabhängiger Test mit 02 in #AA2200 / 0,7 mm ebenfalls bestanden. Textausgaben vorher/nachher identisch.
- Tatsächlicher SimplePdf-Pfad für beide Vorlagen, jeweils zwei Hauptbausteinlinien in der frei konfigurierten Testfarbe und -stärke geometrisch geprüft.
- Alte eingefrorene Stände ohne neue Überschriftenlinien, neue Stände mit Linien, unveränderte HTML-Inhalte, keine zusätzlichen Live-Abfragen und expliziter Rückweg „Bisherige Linien“ geprüft.
- Isolierte MariaDB: Migration 447 zweimal, beide Vorlagen zugeordnet; Speichern/Neuladen der Jahresvorlage und Erhalt einer Auswahl bei älteren geöffneten Formularen geprüft. Bestehende Mandanten-/Sysadmin-/Rollenentzug-/Audit-Rollback-/CSRF-Regressionen bestanden. Erfassung der Versionskennung in neuen PDF-Ständen nachgewiesen.
- PHP-Syntax aller 11 geänderten Laufzeitdateien und Design-System-Audit bestanden. Unveränderte PHP-8.5-Deprecation in SimplePdf::text bleibt außerhalb des Auftrags.
- Vorlagenfelder beider Arten im bestehenden wc-form-grid/wc-field auf Desktop (1200 px) und Mobil (390 × 844 px) visuell geprüft. Desktop zweispaltig, Mobil einspaltig, keine abgeschnittene Auswahl. Gemeinsamer Kopf-Rücksprung im synthetischen Vorschaukopf vorhanden; produktive Layout-/Navigationskomponenten unverändert. Keine neuen Menüpunkte oder CSS-/JS-Assets, daher keine neue Assetversion nötig.

Tests: `tests/pdf_all_block_lines_test.php`, `tests/pdf_all_block_lines_native_test.php`, `tests/pdf_all_block_lines_geometry_test.py`, `tests/offer_pdf_template_settings_mariadb_test.php`, `tests/tenant_design_parameters_mariadb_test.php` (isolierter allowlist-/markergeprüfter Testserver). Arbeitskopie und vollständige PDF-Belege: `/private/tmp/weconnect-block-lines-all-20261015/`. Enger Änderungspatch: `_docs/pruefnachweise/pdf-linienarten/all-block-headings.patch`.

## Upload und Aktivierung

- Erweiterung: **11 PHP-Dateien und Migration 447** laut `pdf-bausteinlinien-alle-upload.json`.
- Falls das vorige Linienpaket noch nicht vollständig hochgeladen wurde: aktuelle gemeinsame Uploadliste `pdf-linienarten-upload.json` verwenden (20 Dateien insgesamt). Sie enthält die vollständigen Voraussetzungen und aktualisierte Hashes.
- Vollständige Laufzeitdateien zuerst hochladen. Migration 445 nur ausführen, wenn noch nicht erfolgt; danach **447_offer_all_block_heading_lines.sql** über den bestehenden Migrationsweg ausführen. Andere ausstehende Migrationen nicht beiläufig aktivieren. Nummer 446 gehört zum parallelen Nummernkreisauftrag.
- Migration 447 setzt die Bausteinlinienzuordnung sämtlicher vorhandener PDF-Angebotsvorlagen auf 02 und erhält sonstige JSON-Vorlagenwerte. Sie verändert weder Schema noch Angebote/Archive. Wiederholung direkt nach Durchführung ist wirkungslos; eine spätere manuelle Wiederholung würde zwischenzeitlich bewusst geänderte Linienzuordnungen erneut auf 02 setzen. Deshalb über den versionierten Migrationsweg einmal anwenden.
- Anschließend normalen Seitenaufruf und die gespeicherten Vorlagenwerte prüfen; neu erzeugte Jahres-/Tagespreis-PDFs lesend abnehmen. Keine operativen Angebote für unautorisierte Schreib- oder Versandtests verwenden.

Rückweg: jeweilige Linienzuordnung in der Vorlage auf „Bisherige Linien“ stellen oder gezielt den zuvor gesicherten Vorlagenwert wiederherstellen. Eine früher ausschließlich für Logistik-Unterbausteine geltende 02-Zuordnung benötigt für exakt diese alte Reichweite den abgegrenzten Dateirückweg; vorher aktuellen Serverstand und zwischenzeitliche Änderungen sichern/abgleichen. Kein pauschales Datenbank-Restore. Ausgangsdateien des Pakets liegen unter `/private/tmp/weconnect-block-lines-all-20261015/pre-handoff/`.

## Sicherheit und Betrieb

Risiko ist eine unbeabsichtigte Ausweitung der Darstellung oder Veränderung eingefrorener Ausgaben; dem dienen die expliziten Bausteinklassen, erfasste Versionskennung, Vorlagenvalidierung sowie Inhalts-/Geometrie-/Snapshotregressionen. Bestehende aktuelle Berechtigungsprüfung, Mandantenabgrenzung, CSRF, Audit und Transaktionen bleiben bestehen; keine neuen Rechte, Secrets, externen Quellen oder Abhängigkeiten. NIS2-Betriebszuständigkeiten und rechtliche Einordnung bleiben wie im ursprünglichen Arbeitspaket `pdf-linienarten.md` und `_manual/07-sicherheit-und-notfall.md`; keine Konformitätsbehauptung. Produktive Prüfung bleibt offen.
