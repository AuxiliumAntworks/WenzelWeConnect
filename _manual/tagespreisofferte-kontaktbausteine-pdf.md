# Tagespreisofferte: Kontaktbausteine im PDF ausblenden

Stand 14.10.2026: isoliert umgesetzt und lokal geprüft; abgegrenztes Paket im normalen Projektordner für den Nutzerupload. Upload, Migrationen und Abnahme im Zielsystem stehen aus.

## Bestätigter Umfang und Bedienung

Nutzerentscheidung: vorerst ausschließlich im PDF ausblenden und in den Einstellungen definieren. Die Bearbeitung und gespeicherte Kontaktbausteine bleiben erhalten. Andere Vorlagen werden nicht automatisch umgestellt.

**Einstellungen → Bausteine → Kontakt → Tagespreisofferte → Kontaktbausteine im PDF → Ausblenden.** Die Auswahl ist je PDF-Vorlage wartbar. „Anzeigen“ stellt deren bisherige Kontaktbausteinausgabe wieder her. Erfasst sind die Kontaktgruppe sowie Firmenkontakt, Ansprechpartner und Auftragskontakt, auch als einzelne Kontaktbausteine. Kontaktangaben auf Deckblatt/Einleitung oder in freien Texten sind keine Kontaktbausteine und bleiben erhalten. Bestehende erzeugte/versendete PDFs, Archive und eingefrorene Stände werden nicht neu geschrieben.

Das neue Feld verwendet `wc-form-grid`/`wc-field` und die vorhandenen Vorlagenreiter sowie Speicheraktion. Die Grunddatenform des Kontaktbausteins ist im DOM identisch geblieben. Der Rücksprung bleibt genau einmal über `page_back_action()` im gemeinsamen Kopf. Keine neue Route, keine Änderung der Einstellungsnavigation, keine neuen CSS-/JS-Dateien; das vorhandene Vorlagen-JavaScript besitzt weiterhin eine Inhaltsversion.

## Uploadumfang und Aktivierung

Verbindliche Dateiliste und SHA-256-Werte: [Uploadmanifest](tagespreisofferte-kontaktbausteine-pdf-upload.json). Das zusammengeführte Paket enthält **14 PHP-Dateien und zwei Migrationsdateien (428/429)**. Es umfasst auch die erhaltenen Abhängigkeiten des parallel bereitgestellten Unternehmensabschnitt-Pakets, damit die gemeinsamen Dateien vollständig ausgeliefert werden.

1. Neue Klassen `app/Services/OfferPdfContactVisibility.php` und `app/Services/OfferPdfCompanySection.php` sowie die Feld-View `app/Views/settings/contact-template-fields.php` zuerst übertragen.
2. Die übrigen elf PHP-Dateien aus dem Manifest vollständig übertragen: Vorlagenservice/-controller/-panel, Reiter-View, `OfferContactRenderer`, `OfferPdfGenerationService`, `OfferPdfService`, `TenantOfferPdfContactOutput`, `TenantOfferPdfCatalogs`, `TenantOfferPdfStructure` und `TenantOfferPdfDocument`.
3. Falls noch offen, `_database/migrations/428_daily_offer_company_section.sql` über den normalen Migrationsweg anwenden; anschließend `_database/migrations/429_offer_pdf_contact_visibility.sql`. Keine anderen offenen Migrationen pauschal starten.

Beide PDF-Einstellungen bleiben unabhängig gespeichert. „Kontaktbausteine: Ausblenden“ unterdrückt alle Kontaktbausteine einschließlich des Unternehmensabschnitts. Bei „Anzeigen“ gilt wieder die gespeicherte separate Unternehmensauswahl. Die vorhandene Unternehmensauswahl bleibt links, die neue Kontaktauswahl steht rechts im gemeinsamen Formularraster; mobil stehen beide untereinander.

Voraussetzung ist der bestehende Vorlagen-/Mandantenstand mit `pdf_layout_key` und Vorlageneinstellungen ab Migration 417. Die weiteren bereits im Bestand vorhandenen Deckblatt-/Einleitungseinstellungen bleiben erhalten. Die zunächst betroffenen Bestandsdateien wurden vor Umsetzung und vor der ersten Übernahme lesend per SFTP verglichen; sie entsprachen der ursprünglichen lokalen Ausgangsbasis. Eine abschließende lokale Hashprüfung erkannte das inzwischen parallel bereitgestellte Unternehmensabschnitt-Paket und stoppte die Übernahme vor dem ersten Kopieren. Dessen Änderungen und Abhängigkeiten wurden isoliert übernommen und gemeinsam mit der Kontaktauswahl erneut geprüft. Das aktuelle gemeinsame Manifest ersetzt die älteren Hashlisten für die nun zusammengeführten Dateien; keine älteren isolierten Dateikopien darüberladen. Unabhängige Änderungen im Projektordner werden nicht zurückgesetzt. Der Nutzer führt den Upload aus; „Upload Changed Files“ ist nicht durch das Manifest auf dieses Paket beschränkt.

Migration 429 ergänzt `offer_templates.pdf_contact_blocks_mode` additiv und nullable (`show`/`hide`). Nur Wenzel-eigene Tagespreisvorlagen ohne gespeicherte Entscheidung erhalten `hide`. Andere Mandanten, Jahresvorlagen, nicht zugeordnete Vorlagen und explizites `show` bleiben unverändert. Wiederholbar; keine Angebots-, Baustein-, Kontakt- oder Archivdatenmigration. Vorhandene gespeicherte Nullwerte ändern die Prüfsummen anderer erfasster Vorlagen nicht. Neue Tagesvorlagen ohne gesetzten Wert behalten die bisherige Ausgabe, bis die Einstellung bewusst gespeichert wird.

DDL verwendet `ALGORITHM=INPLACE, LOCK=NONE` und begrenzt die Metadaten-Lockwartezeit auf fünf Sekunden; Erstinstallation und Wiederholung auf der isolierten MariaDB 10.11 geprüft. Produktionslast und tatsächliche Sperrdauer bleiben vor Aktivierung betrieblich zu beobachten. Bei einer Sperrkollision nach deren Ende wiederholen, keinen allgemeinen Schreibstopp einführen. Dateien und betroffene Vorlagenwerte zuvor sichern. Der vollständige zusammengeführte Code ist vor den Migrationen erforderlich; ohne Spalte bleibt die bisherige PDF-Ausgabe aktiv. Kein neuer Mandantenpfad wird durch dieses Paket aktiviert.

Alte geöffnete Vorlagenformulare übermitteln die neue Auswahl nicht und erhalten den gespeicherten Wert. Hat sich die Vorlage inzwischen geändert, weist der bestehende Revisionsschutz den alten Speicherstand zurück; andere neue Werte werden nicht überschrieben. Anmeldung, Geräte-/Rollenansicht, CSRF, signierter Formularbezug, aktuelle Konto-/Rollen-/Mandantenprüfung und atomarer Audit bleiben wirksam. Sysadmin-Zugriff wird weiterhin durch `SysadminAccess` live geprüft.

**Rückweg:** In der betroffenen Vorlage „Anzeigen“ speichern; Schema und neue Codeunterstützung können bestehen bleiben. Bei technischem Rückbau ausschließlich das zusammengehörige gesicherte Dateipaket zurückspielen, nach Abgleich zwischenzeitlicher Änderungen. Die additive Spalte darf bestehen bleiben. Kein Datenbank-Gesamtrestore und keine Änderung inzwischen entstandener Angebote. Bei späterem Wiedereinspielen bleiben ausdrücklich gespeicherte Werte erhalten.

## Lokale Prüfungen

- `tests/offer_pdf_contact_visibility_mariadb_test.php`: Erstinstallation/Wiederholung, Wenzel-/Vorlagenabgrenzung, explizites Anzeigen, Speichern/Neuladen, alte und veraltete Formulare, globale Sysadmins ohne Mitgliedschaft, normale Benutzer, gesperrte Konten, Rollen-/Rechteentzug, ungültige Werte und atomarer Audit-Rollback.
- Nach Zusammenführung zusätzlich bestanden: `daily_offer_company_section_settings_test.php`, `daily_offer_company_section_pdf_test.php`, `daily_offer_company_section_native_test.php` und `daily_offer_company_section_view_test.php`; wechselseitiger Erhalt beider Einstellungen beim Speichern, Feldausrichtung nebeneinander/untereinander, erneute HTTP-/Browser-/Snapshot-/PDF-Prüfung.
- Bestehende Vorlagen-/Deckblatt-MariaDB-Regressionen bestanden: `offer_pdf_template_settings_mariadb_test.php`, `daily_cover_company_settings_mariadb_test.php`.
- `tests/offer_pdf_contact_visibility_http_test.py`: tatsächlicher Controller mit synthetischer Anmeldung/DB, CSRF, Signaturen, Akteur-/Mandantenbindung, Arrays/ungültige Werte, Speichern/Neuladen, Revisionskonflikt und Rollenansichtsperre.
- `tests/offer_pdf_contact_visibility_browser_test.cjs`: gesamte Bibliotheks-/Einstellungsfläche 1440/390/320 px; Auswahl Anzeigen/Ausblenden, echtes HTTP-Speichern/Neuladen, konkurrierende Formulare mit erhaltener Auswahl, Jahresvorlage, Grunddaten, genau ein Kopfrücksprung, kein horizontaler Überlauf, mindestens 44-px-Feldhöhe. Screenshots visuell geprüft; gemeinsames Formularmuster und mobiler Umbruch erhalten.
- `tests/offer_pdf_contact_visibility_view_test.php`: Grunddatenform des Kontaktbausteins identisch, getrennte Vorlagenform, keine verschachtelten Formulare, keine fremden Deckblatt-/Einleitungsfelder.
- `tests/offer_pdf_contact_visibility_pdf_test.php`: mPDF und erfasster Mandantenstand, komplette/mehrfache Kontaktgruppen, fehlende Kinder und Seitenumbrüche einschließlich Inhaltsverzeichnis. Keine gespeicherten Bausteine verändert, kein Livezugriff beim Rendern erfasster Stände. Anzeigen bleibt identisch, Ausblenden entfernt alle Kontaktbausteine einschließlich ihrer Überschriften/Umbrüche/TOC-Einträge.
- `tests/offer_pdf_contact_visibility_native_test.php`: tatsächliche native Fallback-Closure. Text- und Pixelvergleiche aller Beispielseiten bestätigen für mPDF und native Ausgabe: Anzeigen entspricht dem bisherigen Default; Ausblenden entspricht einer Ausgabe derselben übrigen Bausteine ohne Kontakte. Die betroffenen Seiten wurden als PNG visuell geprüft. Native Ausgabe besitzt weiterhin ihre bisherige einfachere Darstellung; keine Änderung daran.
- `tests/offer_pdf_contact_visibility_snapshot_test.php`: additive NULL-Spalte erhält bisherige Katalogstände/Prüfsummen, explizite Auswahl wird erfasst, fremder Mandant bleibt gesperrt.
- PHP-Syntax aller 14 Laufzeitdateien und strikte Design-System-Prüfung der geänderten View bestanden; bestehender Jahres-/Tagesvorlagen-Layouttest ebenfalls bestanden. Bekannte PHP-8.5-Deprecation der unveränderten `SimplePdf::text()`-Signatur bleibt bestehen.

Tests liefen ausschließlich mit synthetischen Daten außerhalb des Uploadkontexts. Keine operativen Angebote geändert, keine Freigabe/Versand-/Kundenlink-Aktion ausgelöst. Repräsentative visuelle Belege liegen unter `_docs/pruefnachweise/tagespreisofferte-kontaktbausteine-pdf/`; weitere lokale Ausgaben unter `/private/tmp/weconnect-contact-pdf-20261014/evidence`. Reproduzierbare Tests liegen im Projektordner. Test-Hilfsrouter/Fixtures nicht produktiv hochladen.

## NIS2 im betroffenen Umfang

Geprüfte Anforderungen: sichere Wartung, Zugriffsschutz und Mandantentrennung, Integrität der erfassten PDF-Stände, Secret-Schutz, nachvollziehbare Änderungen und wiederherstellbare Einführung. Umsetzung/Nachweise: bestehende signierte Formulare und Transaktions-/Liveberechtigungsprüfungen wiederverwendet, strikte Werteliste, Audit atomar zum Schreibvorgang, getestete Rücknahme bei Auditfehler, isolierte Tests, keine neuen Abhängigkeiten, Secrets oder externen Runtime-URLs. Anmeldung/MFA/Gerätepflicht und betriebliche Sicherungs-/Meldewege bleiben bestehen.

Offizielle Grundlagen am 14.10.2026 geprüft: [NIS2-Richtlinie, insbesondere Art. 20/21/23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) und [FAQ des Bundesamts für Cybersicherheit](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Die Behörde nennt den 01.10.2026 als vollständiges Inkrafttreten; die Vorgaben sind für betroffene Einrichtungen ab dann zu erfüllen. Der EUR-Lex-Volltextabruf war durch die Schutzseite eingeschränkt. Betreiberbezogener Anwendungsbereich und organisatorische Pflichten bleiben gesondert zu bewerten; diese begrenzte Darstellungseinstellung ändert die rechtliche Einordnung nicht. Keine NIS2-Konformitätsbehauptung. Zuständigkeiten und Vorfall-/Meldewege: [Betriebshandbuch Sicherheit](07-sicherheit-und-notfall.md).

## Offene Abnahme

- **Nutzerupload und Migrationen 428/429:** alle Manifestdateien übertragen, Migration erfolgreich angewendet.
- **Zielsystem:** bei normalem Neuladen neue Einstellung/initialisierte Reiter prüfen, Desktop und Mobil; an einem autorisierten Testfall neue Tages-PDF ohne Kontaktbausteine sowie unveränderte Jahresofferte bestätigen. Bestehende Bearbeitungsbausteine und Archiv-PDFs müssen erhalten bleiben. Produktive Schreib-/Versandtests sind durch dieses Paket nicht autorisiert.

Bis dahin lautet der Status „lokal geprüft und bereitgestellt“, nicht „produktiv abgenommen“.
