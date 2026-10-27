# Frachtmatrix-PDF: frei ergänzbare Abstandsstaffeln

Stand 23.10.2026. Lokal isoliert umgesetzt und geprüft; im Projektordner zum Nutzerupload bereitgestellt. Kein Online-Schreibzugriff, kein Upload, keine produktive Abnahme der Änderung.

## Auftrag und Verhalten

Ausdrücklich bestätigt: frei ergänzbare Staffeln **ab Datenzeilen → Zeilenabstand in mm**, gemeinsam für Jahres- und Tagespreisofferten. Gezählt werden die Datenzeilen **jeder einzelnen ausgegebenen Matrix**, ohne Tabellenköpfe, PLZ-Köpfe und Trennzeilen. Der Wert der höchsten erreichten Grenze gilt oben und unten für sämtliche Datenzellen dieser Matrix. Unterhalb der ersten Grenze gilt der allgemeine Matrixabstand. Köpfe behalten den allgemeinen Abstand. Keine Änderung an Preisen, Spalten, Rechtsausrichtung oder Schriftgrößen.

Beispiel: ab 8 Zeilen 0,7 mm, ab 25 Zeilen 0,2 mm, ab 50 Zeilen 0 mm. Die Grenze ist einschließlich; bei 25 Datenzeilen gilt bereits 0,2 mm. Ein bewusst eingetragener Staffelwert wird exakt verwendet, auch wenn er größer als der allgemeine Abstand ist. Keine Staffel bedeutet allgemeiner Abstand für alle Zeilen.

Bis zu 100 ergänzbare/entfernbare Staffeln, Grenzen 1–1.000.000, eindeutige ganze Zeilenzahlen, Abstände 0–10 mm mit höchstens zwei Nachkommastellen; Dezimalkomma und Dezimalpunkt. Speicherung sortiert aufsteigend. Fehler werden am sichtbaren Feld angezeigt, rot markiert und fokussiert. Ungültige Staffeln verhindern serverseitig das Speichern des globalen Formulars; normale Eingaben bleiben erhalten.

Ohne neuen Einstellungsschlüssel bleibt die bisherige Regel über 10 Datenzeilen wirksam. Das Formular zeigt dafür die äquivalente Staffel **ab 11** mit dem bisherigen wirksamen Abstand. Lesend online festgestellt: allgemeiner Wert 1 mm und alter Sonderwert 0,35 mm. Diese Werte wurden online nicht verändert. Bereits geöffnete alte Formulare löschen die neuen Staffeln nicht.

Der bestehende mPDF-Weg und neu erfasste PDF-Stände übernehmen die Staffeln. Historische Stände ohne Staffelwert behalten ihre damals erfasste Regel, ohne aktuelle Einstellungen nachzuladen. Bereits erzeugte/archivierte PDF-Dateien bleiben unverändert. Die separate native SimplePdf-Ausgabe behält wie bei der vorherigen Abstandseinstellung ihre bisherige Darstellung.

## Verarbeitung, Rechte und Isolation

`DesignSettingsController` bzw. der bestehende Mandanten-Designcontroller → `FreightMatrixPdfSpacingService` / `TenantDesignParameterCatalog` → Einstellung `pdf_freight_matrix_row_spacing_tiers` als kanonisches JSON. Der reine Service `FreightMatrixPdfSpacingTiers` validiert und wählt den Wert. PDF-Generierung liest die Konfiguration einmal und reicht sie an Dokument-, Logistik- und Matrixrenderer weiter. `TenantOfferPdfSettings` erfasst sie im Snapshot; `TenantOfferPdfMatrices` und `TenantOfferPdfLayout` lesen ausschließlich diesen Stand.

Bestehende Login-, Rollenansicht-, CSRF-, signierte Formular-, Versions- und Mandantenprüfungen bleiben bestehen. Globale Schreibprüfung mit `SysadminAccess` innerhalb der Transaktion und atomarem Audit; Mandantenprofile behalten ihre bestehende Historie. Keine neue Route, keine Änderung am Frontcontroller, kein Schema-/Umgebungswechsel, keine neue Laufzeitabhängigkeit. Kein Operativangebot wurde zu Testzwecken geändert oder versandt.

Entwicklung unter `/private/tmp/weconnect-matrix-tiers-20261023/work`, mit separater synthetischer MariaDB über lokalen Socket, ohne Projekt-`.env`. Die betroffenen vorhandenen Produktivdateien wurden per verifiziertem SFTP-Host ausschließlich gelesen und vor Übergabe erneut verglichen. Alle 17 dabei betrachteten Dateien waren mit dem lokalen Ausgangsstand identisch; davon gehören 14 vorhandene Dateien zum neuen Uploadumfang. Drei weitere neue Laufzeitdateien ergänzen das Paket.

## Oberfläche und ausdrücklich freigegebene mobile Korrektur

Neue Feldpaare verwenden das gemeinsame `wc-form-grid` / `wc-field`, gemeinsame Eingaben, Fehlerfarben und Sekundärbuttons. Desktop zweispaltig mit gleichen Eingabekanten und 44 px Höhe in der synthetischen 44-px-Konfiguration, mobil einspaltig. Die Staffelgruppe integriert sich in den bestehenden Frachtmatrixabschnitt. Kein neuer Menüeintrag und keine Änderung an vorhandenen Navigationseinträgen oder Textareas.

Die unveränderte Referenz **und** die ausgelieferte Seite schnitten bei schmaler Breite das Formular rechts ab: automatisches Mindestmaß des Grid-Tracks, Formularbreite ca. 486 px. Nutzerfreigabe am 23.10.2026: „Ja, mobile Breite korrigieren“. Gezielte Ergänzung in `design-settings.css` bis 800 px: Schrumpfen des Formular-/Stackrasters mit `minmax(0,1fr)` und `min-width:0`. Keine Änderung an Desktop-Regeln. Bei 390 px Viewport nachher Formularbreite 359 px, neue Eingaben 327 px vollständig innerhalb des Formulars. Bestehende horizontal scrollbar gestaltete Registerkarten-Vorschau bleibt scrollbar.

Browserprüfung bei 1440 × 1000 und 390 × 844: befüllte/mehrere/leere Staffeln, Hinzufügen, Entfernen, fehlende Werte, Fehlerfokus und Korrektur, Speichern/Neuladen, eigener und vererbter Profilwert. Alle Eingabefelder und Buttons der geöffneten Formularfläche auf seitlichen Überlauf vermessen; nur die bewusst scrollbar gestaltete Registerkarten-Vorschau überschreitet ihren inneren Scrollbereich. Kopf und Frachtmatrixbereich visuell geprüft. Rücksprung genau einmal im gemeinsamen Kopf, Ziel `/system/settings/offers`, Desktop/Mobil erhalten. Markenmedien-/Briefpapierbereiche und sämtliche übrigen fachlichen Einstellungsaktionen wurden nicht vollständig funktional erneut abgenommen.

CSS und beide JavaScript-Dateien werden über bestehende bzw. neue Inhalts-Hashes versioniert. Nach normalem lokalen Neuladen neue Asset-URL und initialisierte Staffelkomponente geprüft. Kontrolle des tatsächlich produktiv geladenen Stands bleibt nach Nutzerupload offen.

## Prüfnachweise

- `php tests/freight_matrix_pdf_tiers_test.php`: Grenzwerte, Sortierung, Komma, Null, keine Staffeln, Duplikate, Werte-/Mengenlimits; beide Vorlagen bei 1/7/8/11/24/25/49/50/80 Datenzeilen; sämtliche Datenzellen, unveränderte Kopf-/Trennzeilen; getrennte Matrizen; direkter Dokument-/Logistikpfad; Snapshot-Erfassung, historische Stände, Mandantengrenze und keine Live-Abfragen beim erfassten Rendern. Bezieht die bisherige Abstandsregression ein.
- Vollständige isolierte `tenant_design_parameters_mariadb_test.php` bestanden, einschließlich neuer Fälle in beiden `freight_matrix_pdf_spacing_*_cases.php`: Speichern/Neuladen, Vererbung, explizit keine Staffeln, Mandantentrennung, globaler Sysadmin ohne Einzelgrant, normaler/gesperrter Benutzer, Rollenentzug, CSRF/Signatur/Replay und Rollback bei Auditfehler.
- `python3 tests/freight_matrix_tiers_http_test.py`: echter globaler Controller, HTTP 422 vor jeglichem Schreiben bei ungültiger Staffel, Eingabeerhalt, kanonisches Speichern und erneutes Laden; bestanden. Ausschließlich Loopback-Prüfserver mit synthetischer Fixture.
- Bestandsregressionen bestanden: `offer_pdf_generation_service_test.php`, `offer_pdf_generation_renderer_test.php`, `offer_pdf_document_renderer_test.php`, `offer_freight_pdf_renderer_test.php`, `offer_logistics_pdf_renderer_test.php`, `tenant_offer_pdf_layout_test.php`, `tenant_offer_pdf_matrices_test.php`, `freight_matrix_pdf_headers_test.php`, `offer_pdf_price_alignment_test.php`, `tenant_design_patterns_view_test.php`.
- Zwei bekannte weitergehende Vergleiche scheitern an `tenant_offer_pdf_settings_parity_test.php:62` („Page/font settings differ from existing path“), direkt sowie über `tenant_offer_pdf_matrix_presentation_test.php`. Derselbe Fehler wurde in der unveränderten Ausgangskopie reproduziert. Nicht durch dieses Paket behoben; kein vollständig grüner Gesamttestlauf behauptet.
- Ohne neuen Staffelwert: CSS und 14 Matrix-HTML-Varianten (annual/daily, 7/8/10/11/25/50/80 Datenzeilen) bytegleich mit unveränderter Ausgangskopie.
- 14 echte mPDF-Dateien, beide Vorlagen bei 7/8/24/25/49/50/80 Zeilen, mit Poppler geprüft. Sämtliche Zeilen und jeweils vier Preise vorhanden; Kopfposition gleich. Gemessener Zeilenabstand zwischen Textpositionen: 7 Zeilen/allgemein 1 mm → 6,0568 mm; 8/24 Zeilen/0,7 mm → 5,4571 mm; 25/49 Zeilen/0,2 mm → 4,4570 mm; 50/80 Zeilen/0 mm → 4,0569 mm. Werte enthalten Schrift-/Zeilenhöhe, sind nicht mit dem reinen Innenabstand gleichzusetzen. Beispiel-PDFs und Fortsetzungsseite visuell kontrolliert, Preise rechtsbündig und vollständig.
- PHP-/JavaScript-Syntax des endgültigen Pakets bestanden. `php tools/graphics-guidelines-check.php` Exit 0, unverändert 470 bestehende Risikosignale vor/nachher; keine neuen Signale. Kein Beleg für projektweite Gestaltungsfehlerfreiheit.

Messwerte und exemplarische PDF-Seiten liegen unter `nachweise/frachtmatrix-pdf-staffeln-20261023/`. Test-PDFs sind synthetisch.

### Lokale Reproduktion des Formularwegs

In isolierter Arbeitskopie, ohne produktive `.env`: `bash tools/local-test/logo-design-mariadb.sh start`; danach `WE_DESIGN_KEEP_FIXTURE=1 php tests/tenant_design_parameters_mariadb_test.php`, `php tests/support/freight_matrix_tiers_fixture.php`, `php -S 127.0.0.1:8794 tests/support/freight_matrix_tiers_preview.php` und `python3 tests/freight_matrix_tiers_http_test.py`. Der Router verweigert andere Laufzeitarten/Remote-Adressen und verlangt den Marker der synthetischen Fixture. Testdateien gehören nicht zum Webupload.

## Performance, Sicherheit und Betrieb

Eine begrenzte Einstellungsabfrage je PDF statt einer Abfrage je Matrix/Zeile; weiterhin ein SELECT für alte und neue Werte zusammen. Auswahl einmal je vorhandener Matrix, maximal 100 Staffeln, ohne zusätzliches I/O. Isolierter Vergleich von 500 Renderdurchläufen derselben vorbereiteten 80×4-Matrix: vorher 132,43 ms, nachher mit drei Staffeln 139,82 ms; beide 4 MiB PHP-Spitzenspeicher und null Renderer-Datenbankabfragen. HTML wächst durch explizite Zellabstände von 97.176 auf 113.555 Bytes. Einzelmessung, keine Last-/Performancezusage für das Gesamtsystem.

NIS2-relevanter Umfang: begrenzte/validierte Eingaben, sichere Wartung, unveränderte aktuelle Zugriffskontrollen, Mandantentrennung, atomare Protokollierung und wiederherstellbares Dateipaket. Keine neuen Secrets, externen Verbindungen oder Lieferkettenabhängigkeiten im Laufzeitpaket. Grundlage: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), Artikel 21, und [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 2, 24 und gestaffeltes Inkrafttreten/Übergangsregeln in § 51. RIS am 23.10.2026 konsultiert. Kein neuer rechtlicher Anwendungsbereich festgestellt und keine NIS2-Konformität behauptet. Betreiberzuständigkeiten und Meldewege aus `07-sicherheit-und-notfall.md` bleiben unverändert.

## Upload, Rückweg und offene Abnahme

Die **17 Laufzeitdateien** stehen im [Uploadmanifest](frachtmatrix-pdf-staffeln-upload.json) mit Pfaden und SHA-256. Nur diese Dateien an die dortigen relativen Pfade übertragen; Tests und Nachweise nicht hochladen. Keine Migration, `.env`-Änderung oder zusätzliche Aktivierung. Zusammengehörige PHP-Dateien zuerst, neue/angepasste Assets und Einstellungsview im selben abgegrenzten Upload bereitstellen; keine Teilstände zur Nutzung freigeben. Bestehende Dateien vorher sichern.

Rückweg: zusammengehörige gesicherte Laufzeitdateien wiederherstellen; neue Einstellung erhalten, keine Datenbank zurückspielen und keine PDFs neu erzeugen. Der ältere Code ignoriert den zusätzlichen Schlüssel und nutzt wieder die bisherige feste Grenze/den alten Abstand. Nach einer Rücknahme angewandte Staffelwerte sind dadurch nicht mehr wirksam; vor dem Rückweg beachten.

Offen bis nach Nutzerupload: tatsächlich geladene Asset-Hashes, vollständige Initialisierung, Desktop/Mobil und Einstellungen im Zielsystem lesend prüfen. Ein produktiver Speicher-/PDF-Test benötigt einen konkret freigegebenen Fall; keine Änderung operativer Angebote allein zur Prüfung. Keine Freigabe-/Versandaktion vorgesehen.
