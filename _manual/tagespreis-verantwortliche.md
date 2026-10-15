# Tagespreisofferte: Verantwortliche(r) am Deckblatt

Stand 15.10.2026: lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Migration und keine Zielsystemabnahme durch den Agenten.

## Umfang und Pflege

Nutzerentscheidung: ausschließlich Tagespreisofferte. Die Deckblattzeile „Innendienst:“ wird mit „Verantwortliche(r):“ beschriftet. Kontaktperson, Daten, Reihenfolge, Schrift, Abstände, andere Vorlagen und historische PDF-Stände bleiben erhalten. Umsetzung über das vorhandene Muster `pdf.label-value` in mPDF und SimplePdf; kein vorlagenabhängiger Sondertext im Renderer.

Der gespeicherte Schlüssel `offer_templates.pdf_contact_defaults_json.cover_processor_label` wird im bestehenden Kontaktbaustein-Einstellungsbereich des jeweiligen Vorlagenreiters als „Innendienst-Bezeichnung am Deckblatt“ gepflegt. Bestehendes `wc-form-grid`/`wc-field`: zwei Spalten auf Desktop, eine auf Mobil. Leer verwendet die bisherige Bezeichnung „Innendienst“. Die getrennte Beschriftung des Ansprechpartner-Bausteins bleibt unabhängig. Maximal 160 UTF-8-Zeichen, keine Steuerzeichen, HTML-Ausgabe escaped. Alte offene Einstellungsformulare erhalten die neue gespeicherte Beschriftung.

## Upload und Aktivierung

Die sieben PHP-Dateien und eine Migration sind in `tagespreis-verantwortliche-upload.json` mit Prüfsummen aufgeführt. Nur diesen Umfang zusammenhängend bereitstellen; Tests und synthetische Prüfbelege sind kein Web-Upload. Voraussetzung ist die vorhandene Vorlagen-Kontaktkonfiguration aus Migration 433. Zuerst alle PHP-Dateien hochladen; nach Abschluss noch mit altem Code laufender Requests ausschließlich `450_daily_cover_processor_label.sql` ausführen. Kein pauschaler Lauf anderer ausstehender Migrationen. Alternativ nach Codebereitstellung den Wert im Tagespreis-Vorlagenreiter speichern.

Migration 450 ergänzt nur bislang fehlende Deckblatt-Beschriftungen von Wenzel-eigenen Vorlagen mit `pdf_layout_key=daily`. Eigene Werte einschließlich bewusster Leerwerte, fremde Mandanten, nicht zugeordnete und Jahresvorlagen bleiben erhalten. Wiederholbar, keine Schemaänderung, fünf Sekunden InnoDB-Sperrwartezeit. Vorher betroffene Dateien und Vorlagenkonfiguration sichern; Last und Sperren am Zielsystem beobachten. Keine allgemeine Schreibsperre oder erzwungene Abmeldung.

Lesender SFTP-Abgleich vor Bereitstellung: sechs PHP-Dateien bytegleich zum lokalen Ausgangsstand. `TenantOfferPdfCover.php` enthält lokal bereits die separat vorbereitete Kooperationsausgabe. Dieser vorhandene Stand bleibt erhalten; die zusätzliche Änderung dieses Pakets übergibt ausschließlich die Deckblatt-Beschriftung. Die noch nicht hochgeladene Kooperationsarbeit bei der Dateiauslieferung mit ihrem bestehenden Paket abstimmen. Keine produktiven Angebote, Freigaben, Nachrichten oder Kundenlinks wurden verändert.

Rückweg: Im Tagespreis-Vorlagenreiter die Deckblatt-Beschriftung leeren oder auf „Innendienst“ setzen. Kompatiblen Leser für den neuen Schlüssel beibehalten: Ein Rückspielen einer älteren strikten JSON-Validierung könnte neue eingefrorene PDF-Stände ablehnen. Kein Datenbank-Restore und keine Bearbeitung historischer Stände.

## Nachweise und Grenzen

- Echte mPDF-Ausgabe vor/nach Änderung: nur Pixel der Beschriftung verändert, zweite Seite identisch; Jahres-HTML unverändert. Erfasster Mandantenstand verwendet ausschließlich eingefrorene Werte, keine Live-Abfragen; ältere Stände bleiben unverändert. Escaping und ungültige/überlange/mehrzeilige Werte geprüft.
- Native SimplePdf-Ausgabe erzeugt und visuell geprüft, neue Bezeichnung und vollständige Kontaktwerte vorhanden. Vorhandene PHP-8.5-Deprecation in `SimplePdf::text()` unverändert.
- Isolierte MariaDB: Migration zweimal, Eigentümer-/Vorlagengrenzen, eigene und leere Werte, Speichern/Neuladen, alte/offene und veraltete Formulare, Sysadmin ohne Einzelgrant, normaler Benutzer, gesperrtes Konto, Rollenentzug und atomare Auditprüfung. Bestehende Kontaktvorauswahl- und Jahreslabel-MariaDB-Regressionen bestanden.
- Tatsächliche Einstellungsview in Chrome bei 1440 und 390 px: gesamte Formularfläche, leere/befüllte/lange Werte, bündige Feldpaare, eine Rücksprungaktion im gemeinsamen Kopf, kein horizontaler Überlauf. Keine CSS-/JS-Änderung, deshalb keine neue Asset-Version.
- Syntax aller sieben Runtime-Dateien geprüft. Die ältere `tenant_offer_pdf_settings_parity_test.php` scheitert bereits im unveränderten Ausgangsstand an „Page/font settings differ from existing path“; deshalb unabhängige bestehende Einleitungsfixture und gezielte Deckblattprüfung verwendet.

Lokale Belege: `/private/tmp/weconnect-daily-responsible-20261015/evidence/`. Offene Abschlusskriterien nach Nutzerupload: gespeicherte Tagespreis-Beschriftung nach normalem Neuladen im Zielsystem und ein autorisierter synthetischer Tagespreis-PDF-Fall; Jahresofferte als Kontrolle. Produktive Abnahme ausstehend.

## Sicherheit / NIS2

Begrenzte Beschriftungsänderung ohne neue Abhängigkeiten, Dienste, Runtime-URLs oder Secrets. Bestehende aktuelle Konto-/Sysadmin- und Mandantenprüfungen, CSRF/Formsignatur, Revisionskonflikte und atomare Protokollierung bleiben zuständig; geprüfte Werte und escaped Ausgabe verhindern die Interpretation als HTML. Backup, Wiederherstellung und betriebliche Vorfall-/Meldezuständigkeiten gelten gemäß [Sicherheits- und Notfallhandbuch](07-sicherheit-und-notfall.md).

Offizielle Quellen am 15.10.2026 geprüft: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) (Abruf durch Bot-Prüfung begrenzt) und [NISG 2026, geltende Fassung](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28, 32, 34 und 51. § 51 regelt das Inkrafttreten grundsätzlich nach neun Monaten ab Kundmachung mit dem folgenden Monatsersten und besondere Übergänge. Die konkrete rechtliche Betroffenheit des Betreibers bleibt betrieblich zu klären; dieses Beschriftungspaket entscheidet sie nicht und behauptet keine NIS2-Konformität.
## Kumulativer Dateistand 15.10.2026

Das später geprüfte Jahresofferten-Paket `_manual/jahresofferte-einleitung-zahlungsbedingungen-upload.json` hat drei gemeinsame Laufzeitdateien weiterentwickelt (`OfferPdfTemplateSettings.php`, `OfferPdfService.php`, `TenantOfferPdfCover.php`). Das Uploadmanifest dieses Tagespreis-Pakets verweist nun auf deren aktuelle Projekt-Hashes und bewahrt die früheren Paket-Hashes als Zwischenstand. Der Tagespreis-Beschriftungsumfang bleibt gleich; bei gemeinsamer Bereitstellung erst Migration 450, anschließend 451 ausführen. KV-PDF- und Jahresofferten-PDF-Tests mit der aktuellen gemeinsamen Datei bestanden; die Tagespreis-Zielabnahme bleibt offen.

