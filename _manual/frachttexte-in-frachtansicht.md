# Frachttexte direkt in der Frachtansicht

Stand 13.10.2026. Lokal geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Noch nicht hochgeladen oder produktiv abgenommen.

## Bedienung und Bestand

Einleittext und Ausleittext des Frachtkosten-Bausteins stehen unter der bestehenden Matrixbearbeitung. Editor.js und Variablenauswahl bleiben erhalten. „Weitere Einstellungen“ enthält Bausteintitel, PDF-Textausrichtung, Seitenumbruch, PDF-Link und „Bausteinstandard laden“. Die vorhandene Speicherleiste speichert Texte und Matrix gemeinsam. Ohne Matrix können die Texte ebenfalls gespeichert werden. Rücksprung bleibt über `page_back_action()` im gemeinsamen Seitenkopf.

Der bisherige GET-Link zur Bausteinbearbeitung führt bei Frachtmatrizen in die Frachtansicht. Andere Bausteine, insbesondere Spot und FTL-Preislisten, behalten ihre Bearbeitung. Bereits geöffnete alte Bausteinformulare dürfen weiterhin an den bisherigen Endpunkt speichern. Alte Frachtformulare ohne Textfelder lassen die gespeicherten Texte und PDF-Einstellungen unverändert. Die bisherige Vorlagen-Ladeaktion bleibt am alten POST-Endpunkt.

Keine Migration und keine automatische Umschreibung bestehender Angebote: Einleitung bleibt in `offer_block_instances.content`, Ausleitung und PDF-Einstellungen bleiben in `data_json` bzw. den vorhandenen Seitenumbruchspalten. Andere JSON-Werte, historische Tabellenzeilen, Preise und Zuordnungen bleiben erhalten. Erkennung älterer Frachtbausteine verwendet dieselben Bibliotheksmerkmale wie der bisherige Editor. PDF-Erzeugung, Kopieren und Archivformate werden nicht geändert. Bestehende archivierte PDFs werden nicht neu erzeugt.

Texte, Matrix und Protokolleintrag werden innerhalb der bestehenden Transaktion gespeichert. Ein Konflikt bei zwischenzeitlich geänderten Texten/Einstellungen verhindert die gesamte Speicherung und erhält die Eingaben zum Vergleich mit dem aktuellen Stand. Zeilenaktionen erhalten die neuen Texte als Sitzungsentwurf. Es werden keine Tokens im neuen Wiederherstellungsentwurf gespeichert.

## Upload und Rückweg

Exakte acht Laufzeitdateien und SHA-256 stehen in `frachttexte-in-frachtansicht-upload.json`. Nur dieses abgegrenzte Paket hochladen; der gemeinsame Projektordner enthält weitere Arbeiten.

Reihenfolge der Liste beachten: neue Service-/View-/Asset-Dateien und Editor-Unterstützung zuerst, Speicherverarbeitung danach, Controller/Ansicht anschließend; `OfferController.php` mit der Weiterleitung zuletzt. Dateien serverseitig vollständig bzw. atomar ersetzen. Vor Upload aktuellen Serverstand sichern und zwischenzeitliche Änderungen abgleichen. Die betroffenen vorhandenen Laufzeitdateien waren beim lesenden SFTP-Abgleich am 13.10.2026 bytegleich mit der Arbeitsbasis. Keine produktiven Schreibtests oder Agenten-Uploads.

Keine SQL-Migration, neue Umgebungsvariable, Abhängigkeit oder Aktivierung der Mandantenpfade erforderlich. JavaScript verwendet Inhalts-Hashes (neues Asset direkt in der Ansicht, gemeinsamer Editor über bestehendes Layout). Nach Nutzerupload normales Neuladen und tatsächlich geladene Asset-URLs, beide initialisierten Editoren, Speichern und Neuladen im autorisierten Testangebot sowie PDF prüfen.

Rückweg: zusammengehörige gesicherte Laufzeitdateien zurückspielen. Keine Datenbank zurücksetzen; seit dem Upload gespeicherte Texte liegen weiterhin im kompatiblen Altformat. Neu angelegte Dateien können ungenutzt liegen bleiben. Produktionsdaten und zwischenzeitliche Bearbeitungen erhalten.

## Prüfnachweise

Isolierte Arbeitskopie außerhalb des Uploadordners, synthetische SQLite- und MariaDB-Daten, MariaDB nur lokaler Unix-Socket mit abgeschaltetem Netzwerk/Event-Scheduler. Kein Laden der produktiven `.env`.

- `tests/offer_freight_texts_mariadb_test.php`: gemeinsames Speichern/Neuladen von Preisen und Texten, Editor.js/HTML/Leertexte, historische JSON-Daten, alte offene Formulare, parallele Änderungen samt Rollback und Entwurf, Bibliotheksmerkmale alter Bausteine, ausgeschaltete/Spot-Bausteine, fremdes Angebot, gesperrtes Angebot, normaler Benutzer, aktiver Sysadmin ohne Einzelgrant, inaktives Konto, Rollenentzug, Mandanten-Betriebssperre, Auditfehler und Rollback.
- `tests/offer_freight_texts_view_test.php`: befüllt/leer/Konflikt/ohne Matrix, genau ein Formular, vollständige Formularzuordnung, unveränderte Preisfelder, gemeinsame Speicheraktionen, Rücksprung und Asset-Version.
- Bestehende Regressionen bestanden: `offer_block_previous_save_test`, `offer_block_text_roundtrip_test`, `offer_freight_row_label_test`, `offer_freight_save_dock_test`, `offer_freight_save_dock_view_test`, `offer_freight_bulkiness_layout_test`, `offer_freight_pdf_renderer_test`, `offer_freight_pdf_data_service_test`, `offer_clone_service_test`, `offer_freight_clone_service_test`, `editorjs_html_security_test` (jeweils `.php` unter `tests/`). Die PDF-Prüfung umfasst vorhandene native/mPDF-Renderer. Vorbestehende PHP-8.5-Deprecation in SimplePdf und Fixture-Hinweise bei Kopiertests, kein Testfehler.
- PHP-Syntax und beide JavaScript-Dateien geprüft. Design-System-Audit bestanden; Grafikprüfung erfolgreich mit 468 bestehenden repositoryweiten Hinweisen.
- Produktionsseiten vor Änderung lesend aufgenommen. Lokale reale Ansicht mit synthetischen Daten im Chrome-Browser geprüft: Desktop 1440 × 1000 und Mobil 390 × 844; neue Bereiche vollständig, befüllte/leere Texte, lange Namen, geöffnete Einstellungen, Konfliktvergleich und ohne Matrix. Desktop-Feldpaar Titel/Ausrichtung fluchtet (44 px Eingabehöhe); Mobil einspaltig, keine zusätzliche Seitenüberbreite; sechs Dockaktionen jeweils 44 × 44 px. Gemeinsame Muster: `wc-section`, `wc-form-grid`, `wc-accordion`, bestehende Editor-/Variablenkomponente und Kopf-Rücksprung.
- Variable per Picker eingefügt; Browserübermittlung der Editor.js-Inhalte, Einstellungen und Preise gemeinsam verifiziert, auch ohne Matrix. Browser-POST im isolierten Empfänger zeigt ausschließlich synthetische Daten; Persistenz/Neuladen separat durch MariaDB-Integration geprüft.

Lokaler Wiederholungsweg: `bash tools/local-test/freight-texts-mariadb.sh start`, `php tests/offer_freight_texts_mariadb_test.php`, anschließend `bash tools/local-test/freight-texts-mariadb.sh stop`. Lokale Browserfixture: `php -S 127.0.0.1:8793 -t public tests/support/offer_freight_texts_router.php`; `/preview?state=filled`, `empty`, `error` oder `no-matrix`. Testwerkzeuge nicht produktiv hochladen.

## Offene Abnahme

Nach Nutzerupload: ausgelieferte Frachtansicht auf Desktop/Mobil, normaler Reload/Asset-Versionen, alter Direktlink, autorisierter Speicher-/Neuladetest und PDF des Testangebots prüfen. Produktive Freigabe, Versand, Kundenlink und Archiv wurden nicht ausgelöst und sind keine behauptete End-to-End-Abnahme. Diese Abläufe sind nicht geändert; die lokale Kopier-/PDF-Regressionsprüfung ersetzt die Zielsystemabnahme nicht. Verantwortlich für Upload ist der Nutzer, technische Nachprüfung anschließend im selben Arbeitspaket. Bis dahin Status „bereitgestellt, produktive Abnahme offen“.

## Sicherheit und NIS2

Im betroffenen Umfang sichere Wartung, Live-Berechtigungen/Kontoaktivität einschließlich Sysadmin, vorhandener Mandanten-Betriebsschutz, CSRF der bisherigen Route, Angebots-/Bausteinzuordnung, Sperren, atomare Speicherung/Audit und wiederherstellbare Dateibereitstellung berücksichtigt. Keine neue externe Runtime-Quelle oder Abhängigkeit, keine Änderungen an MFA, Geräteschutz, Verschlüsselung, Versand oder Secrets. Rechte-/Rollback-Nachweise siehe Tests. Vorfallbehandlung, betriebliche Verantwortlichkeiten und Meldeprozesse bleiben im Betriebshandbuch `07-sicherheit-und-notfall.md`.

Offizielle Grundlagen: [Richtlinie (EU) 2022/2555, Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichisches NISG 2026, RIS-Fassung](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), letzteres am 13.10.2026 geprüft (Anwendungsbereich §§24/25, Risikomaßnahmen §32, Meldungen §34, Inkrafttreten/Übergang §51). §51 enthält gestaffelte Inkrafttretens-/Übergangsregeln. Die konkrete organisatorische Betroffenheit des Betreibers bleibt gesondert zu klären; diese begrenzte Oberflächenänderung begründet keine Aussage einer vollständigen NIS2-Konformität.
