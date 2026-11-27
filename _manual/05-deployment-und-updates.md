## OP-008: Kooperations-PDF im Mandantenweg (15.10.2026)

## 20.10.2026 – Frachtseite: Serviceklasse während des Uploads nicht ladbar

Fehlerreferenz `ERR-20261020-091822-e55f8ad0`: GET `/system/offers/freight`, Angebot 693, um 09:18:22 UTC / 11:18:22 Europe/Vienna. `OfferBlockDataService.php:204` konnte `App\Services\OfferServiceOptionsService` beim Lesen des Logistikkontexts nicht laden. Fehlerbericht vom Nutzer und gezielt per SFTP GET gelesen.

Das lokale VS-Code-SFTP-Protokoll `20261014T091723/window2/exthost/output_logging_20261016T102822/2-sftp.log` verzeichnet die Service-Datei um 11:18:21, weitere Übertragungen um 11:19:05 und 11:19:35. Das spricht für einen vorübergehend unvollständigen Übertragungsstand; der genaue Dateiinhalt und OPcache-Zustand während des fehlgeschlagenen Requests sind nicht gesichert. Die bestehende Uploadkonfiguration wurde nicht geändert.

Lesende Nachprüfung gegen 11:20 Europe/Vienna: Serverdatei vorhanden, 29.200 Bytes, syntaktisch gültig und bytegleich zur lokalen Fassung, SHA-256 `d70306ca97c3d92361f2008ee13e5d68336f6313a04df4f22cf9f7b0ef5e11aa`. Auch `OfferBlockDataService.php`, `OfferSettingsController.php` und das korrigierte Einfüge-JS stimmen mit dem lokalen Stand überein. Die konkrete Frachtseite mit Angebot 693 / Baustein 10353 lädt im Browser wieder vollständig. Keine Laufzeitkorrektur, kein Agenten-Upload, kein gespeicherter Testimport und kein externer KI-Aufruf.

Die zuerst gemeldete Referenz `ERR-20261020-091838-06dc9e8f` ist eine andere Referenz und bleibt ohne zugehörigen Bericht offen. Ein Sammeldownload von 32 Berichten des Zeitfensters wurde von der automatischen Freigabeprüfung wegen nicht zugehöriger privater Berichte abgelehnt und nicht ausgeführt. Stattdessen gezielt den zugehörigen technischen Bericht beim Nutzer angefordert. Abschlusskriterium: genaue Fehlerursache dieser Referenz anhand ihres eigenen Berichts prüfen; nicht aus dem ersten Fehler ableiten.

Nachweise lokal: `/private/tmp/weconnect-freight-error-20261020/`. Vorbeugende Änderungen am Übertragungsweg sind nicht umgesetzt; das bereits dokumentierte Risiko direkt überschriebener aktiver PHP-Dateien bleibt bestehen. Betrieb, Sicherung und Wiederanlauf folgen den vorhandenen Deployment-/Notfallregeln; keine neue Rechts-/NIS2-Konformitätsaussage.


Das abgegrenzte Paket steht in [`angebotsdetail-kooperation-pdf-upload.json`](angebotsdetail-kooperation-pdf-upload.json). Die darin genannten neun Laufzeitdateien gehören zusammen; neue Controller und View sind noch nicht geroutet. Ein Datei-Upload aktiviert den neuen PDF-Weg deshalb nicht. Die bestehende Route und Wenzels produktiver PDF-Ablauf bleiben bis zum koordinierten Angebotswechsel bestehen. Vor jedem Upload den aktuellen Serverstand der sechs vorhandenen Dateien erneut mit dem dokumentierten Ausgangsstand vergleichen und auf Namenskonflikte bei den drei neuen Dateien prüfen. Ein Sammelupload kann weitere, parallele Projektänderungen enthalten; dessen Umfang separat kontrollieren.

Für die spätere Aktivierung zuerst die vorausgesetzten Kooperationspakete, Migration 449, die gespeicherte KV-Einleitung, Wenzels neuen Mandanten-Nummernkreis, Mandantenfirma und Rechte prüfen. Der vollständige KV-PDF-HTTP-/Datenbankvergleich und die Zielsystemabnahme stehen noch aus; der synthetische Angebotsgesamtworkflow im Projektstand besteht nach Korrektur einer veralteten Test-Erwartung. Dann Dateien, Schema und Jobs als gemeinsamen Stand sichern, bestehende offene Formulare berücksichtigen und erst die koordinierte Route umschalten. Bei Fehlern den bisherigen Routenverweis wiederherstellen; keine pauschale Datenbankrücksicherung und keine Veränderung historischer PDFs. Nach normalem Neuladen Fehleransicht und PDF im Zielsystem prüfen. [Prüfnachweise und offene Grenzen](angebotsdetail-kooperation-pdf.md). Diese Codeprüfung belegt keine NIS2-Konformität; betriebliche Verantwortlichkeiten, Wiederherstellung und Meldeschritte stehen in [`07-sicherheit-und-notfall.md`](07-sicherheit-und-notfall.md).

## 26.11.2026 – VS-Code-SFTP: erneut `Failure` bei „Upload Changed Files“, Testordner ausgeschlossen

- **Befund (SFTP-Protokolle vom 26.11.2026):**
  - 182 Fehlerzeilen `Error: Failure` in vier Sammel-Uploads (12:31, 12:43, 12:59 Uhr), betroffen 107 verschiedene Dateien (105 unter `tests/`, dazu `public/assets/design-system/wc-design-system.css` und `public/assets/admin/offer-create-livesearch.js`).
  - Die Fehlschläge wechseln von Lauf zu Lauf und treten je Lauf in derselben Sekunde auf.
  - Ein Lauf umfasste 1.065 git-geänderte Dateien.
- **Ursache:** Die Erweiterung wurde auf `natizyskunk.sftp` 1.16.4 aktualisiert. Dabei ging die lokale Korrektur vom 14.10.2026 (höchstens 500 gleichzeitige Uploads) verloren. Der Befehl startet wieder je Datei einen eigenen Übertragungsplaner ohne gemeinsame Begrenzung, sodass `concurrency` nicht wirkt.
  - Am 14.10.2026 war das SSH-Limit für offene Dateien 1.024. Ob es noch gilt, ist am 26.11.2026 nicht erneut geprüft.
  - Rechte und Eigentümer am Server sind unauffällig (lesend geprüft: Dateien 0644, Verzeichnis 0755, Eigentümer = SFTP-Benutzer).
- **Folge geprüft (Hash):** Von den 107 Dateien sind 105 am Server bytegleich zum lokalen Stand, darunter beide App-Dateien. Zwei Testdateien sind älter; sie werden am Server nicht ausgeführt.
- **Maßnahme (Nutzerentscheidung 26.11.2026):** In `.vscode/sftp.json` ist `ignore` um `/tests` und `/_manual/nachweise` ergänzt, an der Projektwurzel verankert. Ein Lauf umfasst damit statt 1.065 noch 527 Dateien (Stand 26.11.2026). Die Regeln wurden mit der Ignore-Bibliothek der Erweiterung geprüft: `app/tests`, `vendor/…/tests` und `_manual/CHANGELOG.md` werden weiter hochgeladen.
  - Bisheriger Eintrag: `[".vscode", ".git", ".DS_Store", ".env", ".env.*"]`.
  - Rückweg: diese Zeile wiederherstellen.
- **Grenze:** Die Ursache in der Erweiterung bleibt bestehen. Steigt die Zahl geänderter Dateien je Lauf wieder in die Nähe von 1.000, sind erneut Fehlschläge zu erwarten; dann ist die Erweiterung wieder zu begrenzen (Korrektur vom 14.10.2026, nach jedem Update neu einspielen).

## 14.10.2026 – VS-Code-SFTP: parallele Uploads begrenzt

Beim Nutzerlauf „Upload Changed Files“ um 12:08 Uhr listete der Client 1.136 Dateien, meldete 1.021 erfolgreiche Transfers und 115 `Failure`-Antworten. Der SFTP-Server hatte noch 56 GB Speicher und freie Inodes; die geprüften Dateirechte waren korrekt. Das SSH-Limit für offene Dateien betrug 1.024. Der installierte Client `natizyskunk.sftp` 1.16.3 startete im Git-Upload-Befehl sämtliche Einzeldateien gleichzeitig und wartete vor der Ergebnisliste nicht auf deren Abschluss. Die Übereinstimmung von 1.021 erfolgreichen Transfers mit dem Limit abzüglich der bereits belegten Deskriptoren stützt die Diagnose einer erschöpften Zahl offener Dateien; der Server hat keine genauere Fehlerursache geliefert.

Auf ausdrücklichen Nutzerauftrag wurde ausschließlich die lokal installierte VS-Code-Erweiterung unter `~/.vscode/extensions/natizyskunk.sftp-1.16.3/dist/extension.js` geändert: höchstens 500 laufende Dateiuploads im Befehl „Upload Changed Files“, Abschluss der Ergebnisliste erst nach deren Ende. Die Einstellung `concurrency` für andere Uploadbefehle, die Projektdateien und die SFTP-Konfiguration wurden nicht geändert. Original und Testnachweise liegen unter `/private/tmp/weconnect-sftp-fix-20261014/`; der Original-SHA-256 ist `23162dff4dd569a74749661ee866ec3d96a7a1e7725d3174b6eb014522c0b49d`, der installierte SHA-256 `8110460dc1b71ae30ec6fa6edf7f508662a2cfc78565b067611096b9bf677c46`. Rückweg: gesicherte Originaldatei bei beendetem VS Code zurückkopieren und Editor neu laden. Eine Erweiterungsaktualisierung kann die lokale Korrektur ersetzen.

Der isolierte Clienttest reproduzierte zuvor 1.136 gleichzeitig laufende Uploads und eine verfrühte Ergebnisliste; mit Korrektur höchstens 500, vollständigen Abschluss vor der Ergebnisliste und abgefangene Einzeldateifehler. Ein neuer Echtupload wurde nicht ausgeführt. Vom fehlgeschlagenen Lauf sind 105 der 115 Dateien inzwischen bytegleich zum lokalen Stand; zehn Testdateien weichen ab. Der Nutzer startet den erneuten Upload selbst und prüft anschließend das SFTP-Protokoll. Auch ein technisch erfolgreicher Gesamttransfer ersetzt weder Paketabgrenzung noch Migrationen oder produktive Funktionsabnahme. `useTempFile=false` bleibt bestehen; das zuvor dokumentierte Risiko kurzzeitig unvollständiger Laufzeitdateien beim Upload besteht weiter.

NIS2 im betroffenen Umfang: Die Maßnahme adressiert die Verfügbarkeit und Nachvollziehbarkeit des Entwicklungs-Uploads; Clientänderung, Sicherung und Fehlernachweis sind dokumentiert. Keine neue Abhängigkeit, Secret-Verwendung im Patch, Rechteausweitung oder Änderung von MFA, Mandantentrennung und Anwendungskryptografie. Die betriebliche Prüfung von Uploadumfang, Rückweg und Vorfällen bleibt nach `07-sicherheit-und-notfall.md` erforderlich; eine rechtliche Betroffenheit oder Konformität wird hier nicht festgestellt. Rechtsreferenzen: [Art. 21 Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere die jeweils geltenden Inkrafttretens- und Übergangsbestimmungen in § 51.

## Kundenbetreuer statt Außendienst (13.10.2026)

## Ausgeschriebene Transportarten (14.10.2026)

Abgegrenzter Uploadumfang: `transportarten-upload.json`. Die Dateien einschließlich `ContactAreaSeedService` zuerst gemeinsam bereitstellen; nach Ende bereits laufender Anfragen des alten Controllers ausschließlich Migration `416_full_load_labels.sql` über den vorhandenen Migrationsweg anwenden. Katalogzeilen vorher sichern. Keine Datenbankrücksicherung, kein Versandtest. Der ausdrücklich genehmigte Umbruch der Gruppenkennzeichen ist enthalten; das zugehörige CSS verwendet Inhalts-Hash-Versionierung. Bereitgestellt, nicht hochgeladen oder produktiv abgenommen. [Details, Prüfgrenzen und Rückweg](transportarten-ausgeschrieben.md).


Status: isoliert lokal geprüft und zum Nutzerupload bereitgestellt. Noch nicht hochgeladen, migriert oder im Zielsystem abgenommen.

Nutzerauftrag: projektweit die sichtbare Bezeichnung einschließlich passender Wortformen und „AD“ → „KB“ in Angebots-/Ausschreibungslisten ändern. Die anschließende ausdrückliche Vorgabe „keine Layouts, Funktionen ändern“ ist verbindlich. Bestehende Views, gemeinsame Komponenten, CSS, Formulare, Navigation, Rücksprungpositionen, PDF-Layouts, Rechte und Fachabläufe bleiben erhalten. Technische Schlüssel wie `sales`, `sales_external`, `is_sales`, Routen und `mandant_aussendienst_*` bleiben kompatibel. Alte und neue Rollenwörter werden in bestehenden Erkennungswegen gleich behandelt; keine neue Berechtigung oder Rollenzuordnung. Der Signaturparser erhält an seinen drei bestehenden Einbindungen einen Inhalts-Hash als Asset-Version.

Bereitstellung: `_manual/kundenbetreuer-upload.json` enthält den genauen Umfang und SHA-256-Werte. 79 PHP-Dateien, ein JavaScript-Asset, sieben bestehende CLI-/Katalogskripte, neun Hilfedateien und Migration `415_customer_advisor_labels.sql` gehören zum Uploadumfang; Entwicklernachweise und Handbuchänderungen sind separat gelistet. Andere lokale Änderungen gehören nicht automatisch zu diesem Paket. Die 80 betroffenen PHP-/Assetdateien wurden ausschließlich lesend per SFTP mit strikter Hostschlüsselprüfung vom Server abgerufen und vor der Bereitstellung erneut mit dem unveränderten Ausgangsstand verglichen: keine Unterschiede.

Reihenfolge: aktuellen Datei- und betroffenen Metadatenstand sichern, die gelisteten Dateien zusammengehörig übertragen, anschließend ausschließlich Migration 415 über den vorhandenen Migrationsweg anwenden. Nicht pauschal alle im Projekt liegenden, noch offenen Migrationen starten. Die Textmigration erhält IDs, Codes, Aktivität, Rechte und Zuordnungen und ändert Namen/Beschreibungen in Rollen-, Kontakt-, Rechte-, Einstellungs- und Bausteinkatalogen. Der bisherige Standard-Badge der Erinnerungsmail wird global und in Mandantenvorlagen umbenannt; Mandantenvorlagen erhalten dabei atomar eine neue Revision und einen Vorher-/Nachher-Auditeintrag. Keine neue Freigabe, keine Abmeldung, kein Job und keine Wartungssperre. Bereits offene Vorlagenformulare erkennen eine überholte Revision über den vorhandenen Konfliktschutz.

Bewusst erhalten: historische Angebote/PDF-Snapshots, Archive, Versandnachweise, Auditdaten, bereits gespeicherte freie Angebotstexte und individuell verfasste Mailinhalte. Alte technische Platzhalter und Dateinamen bleiben erhalten. Historische Migrationen und eingefrorene Testreferenzen werden nicht umgeschrieben; aktuelle Hilfetexte und Betriebshandbuch verwenden die neue Bezeichnung.

Prüfnachweise: PHP-/JavaScript-Syntax und Design-System-Audit bestanden. Bestehende Regressionen für Kopieren, Kundenzuordnung, Export, Freigabebenachrichtigung, Versandinformation, Kontaktpriorität/-sichtbarkeit, Signatur-Fallback, Vorlagenvariablen und PDF-Ausgabe bestanden. Native MariaDB: Textmigration, unveränderte Identitäten/Rechte-/Zuordnungsdaten, individuelle Texte, andere Mandanten, Revision/Audit, Wiederholung und Rollback bei Auditfehler bestanden; ebenso primärer Mandant, Mitgliedschaften, Vorschau und Installation der Rollenstandards. Browser: Kundenformular mit vier Breiten und fünf Zuständen, Tastatur/Entfernen/Bestandswerten und eingeschränkten Rechten; bestehende Signaturübernahme einschließlich manueller Änderungen, veralteter Antworten und lokalem Fallback bestanden. Sieben Ansichten (Angebote, Kunden, Kontaktwahl, Kontakteinstellungen, Mail, Auswertung, Ausschreibungen) auf 1440/390 px vor/nach verglichen: gleiche DOM-Struktur, Formular-/Navigationsattribute und Rücksprungpositionen, kein neuer horizontaler Überlauf. Dreiseitiges synthetisches PDF gerendert und visuell verglichen: gleicher Seitenfluss und exakt gleiche Wortpositionen, ausschließlich die neue Labelbreite weicht ab. Belege liegen lokal unter `/private/tmp/weconnect-kundenbetreuer-20261013/evidence/`.

Prüfgrenzen: Kein produktiver Schreib-/Versandtest. Nicht jede betroffene Ansicht und jede individuelle PDF-Vorlage wurde visuell durchlaufen. Vorhandene Rücksprünge außerhalb des gemeinsamen Headers (u. a. in Kontakt-/Auswertungsreferenzen) bleiben aufgrund des ausdrücklichen Layoutbestandsschutzes unverändert. Vier bestehende Tests sind auch im unveränderten Ausgangsstand rot: `sales_assignment_views_structure_test.php` (alter Formular-Strukturanker), `mobile_offer_customer_lists_test.php` (alter Datumsanker), `customer_contact_address_book_sync_test.php` (alter Sync-Strukturanker), `tenant_tender_user_role_assignment_mariadb_test.php` (fehlendes SysadminAccess-Autoloading im Test). Keine Gesamt-Grünmeldung.

Nach Nutzerupload offen: normal neu laden; neue Beschriftung, migrierte Rollenanzeigen und neue Parser-Asset-URL an allen drei Einbindungen kontrollieren. Repräsentative Desktop-/Mobilansichten und beide PDF-Vorlagen im Zielsystem lesend vergleichen. Abschlusskriterium ist die produktive Bestätigung der Textumstellung bei unverändertem Layout und Verhalten. Rückweg: nur gesicherte Paketdateien zurücknehmen; Textmetadaten bei Bedarf gezielt nach aktuellem Zeilenvergleich zurückbenennen. Keine Gesamt-Datenbankrücksicherung und keine Rücknahme zwischenzeitlicher Fach-/Rechteänderungen; versionierte Vorlagen nur mit neuer Revision und Audit korrigieren.

NIS2 im betroffenen Umfang: isolierte Entwicklung, Schutz alter/aktueller Rollenidentitäten und Mandantengrenzen, keine Secrets oder neuen Abhängigkeiten/Runtime-URLs, atomare protokollierte Vorlagenanpassung, wiederholbare Migration sowie Wiederherstellungsweg. Betriebliche Zuständigkeiten und Meldeprozesse bleiben unter [Sicherheit und Notfall](07-sicherheit-und-notfall.md). Offizielle Grundlagen am 13.10.2026 geprüft: [EU-Richtlinie 2022/2555](https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:32022L2555) und [Bundesamt für Cybersicherheit – Gesetzgebung](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html); laut Bundesamt gilt das österreichische NISG 2026 vollständig seit 01.10.2026. Die konkrete organisatorische Betroffenheit bleibt betrieblich zu beurteilen; keine NIS2-Konformitätsaussage durch diese Textänderung.

## 13.10.2026 – Einleitung immer aus dem Bausteinstandard

Status: isoliert lokal geprüft und zum Nutzerupload bereitgestellt; kein Upload und keine produktive Abnahme durch den Agenten.

Nutzerauftrag: Beim Laden der Einleitung gilt immer der zentrale Bausteinstandard. Der lesende Produktivbefund zu Angebot 702 / WEL26-00682 zeigte in beiden vorhandenen Einleitungsinstanzen die Metadaten `auto_text_template_title=Einleitung * Standard`, `auto_text_template_id=6`, `auto_intro_template_profile=standard`; dieser separate Mustertext enthielt exakt die beanstandete Einleitung. Die aktuelle Bibliothek enthielt einen anderen Text. Neuerstellung und Neubeziehen führten wieder zur automatischen Überschreibung.

`OfferTextTemplateService::applyAutomaticIntro()` und `TenantOfferAutomaticIntro::applyForDisplay()` ersetzen keine Inhalte oder Inhaltsmetadaten mehr. Die vorhandenen Anlage-/Ladewege übernehmen weiterhin `default_content` und die Standarddaten der gewählten Bibliotheksvorlage; auch ein absichtlich leerer Standard bleibt leer. Ein Wechsel zwischen Standard-/Tagespreisleistungen überschreibt weder diese Kopie noch individuelle Änderungen. Die bisherige Tagespreis-Statuspflege für Einleitung/Ansprechpartner bleibt erhalten, einschließlich Editiersperren, Mandanten-/Akteursprüfung und Transaktionsrücknahme. Manuelle Mustertextauswahl und die Mustertextverwaltung bleiben verfügbar. Keine Änderung an PDF-Vorlagen, Renderern, Layout, Formularen, Navigation oder Assets; deshalb keine zusätzliche Layoutfreigabe oder Asset-Versionierung nötig.

Uploadumfang: `app/Services/OfferTextTemplateService.php` und `app/Tenancy/TenantOfferAutomaticIntro.php` gehören zusammen. Beide Dateien vor Ersetzen sichern und möglichst temporär übertragen, anschließend atomar ersetzen. Keine Migration, neue Einstellung, Betriebsfreigabe, Wartungsphase, Abmeldung oder Jobs erforderlich. Die vier angepassten Testdateien und dieses Betriebshandbuch/Changelog gehören zur Entwicklerübergabe, nicht zur Runtime-Abhängigkeit. Vollständiger Paketnachweis: `einleitung-bausteinstandard-upload.json`. Bestehende weitere Git-Änderungen sind eigenständige Pakete und werden vom normalen Git-Upload nicht automatisch ausgefiltert.

Bestand: Bereits gespeicherte Texte werden nicht stillschweigend geändert. Nach Upload bei Angebot 702 im Einleitungsbaustein die vorhandene Aktion zum Laden der aktuellen Bausteinvorlage einmal ausführen; vorher den gespeicherten Text sichern und den aktuellen Bearbeitungs-/Freigabestatus beachten. Nur die Einleitung neu laden, nicht alle Bausteine löschen. Anschließend normal neu öffnen und die PDF prüfen. Kein produktiver Schreibtest, Versand, Statuswechsel oder Archivumbau durch den Agenten. Diese produktive Nachprüfung ist noch offen; Abschlusskriterium: geladener Bibliothekstext bleibt nach erneutem Öffnen erhalten und erscheint mit korrekt aufgelösten Variablen in der aktuellen PDF.

Nachweise: Vier relevante Serverdateien vor Umsetzung und vor Bereitstellung ausschließlich per SFTP GET mit strikter Hostschlüsselprüfung gelesen und gegen die unveränderten lokalen Ausgangsstände verglichen. Entwicklung unter `/private/tmp/weconnect-intro-standard-20261013`, keine Produktiv-`.env` in der Testkopie. SQLite prüft echte Bausteinanlage, rich-text/leeren Standard, Wiederholung, mehrfachen Profilwechsel, explizites Neuladen, manuelle Inhalte und bisherige Statuspflege. Native MariaDB 10.11 nur über lokalen Socket mit synthetischen Daten prüft Mandantengrenzen, gesperrte Konten, Rollenentzug, Sysadmin ohne Mitgliedschaft/mit Einzelverweigerung, Editiersperren und atomaren Rollback. Kombinierte Angebotsansicht: 7 Status-/Inhaltsfälle, 6 Leistungsgruppenfälle, paralleler Rechteentzug über zweite Verbindung und unveränderte Strukturpflege. Eingefrorene frühere Referenz bleibt unverändert; der Vergleich nimmt ausschließlich die beauftragte Inhaltsüberschreibung aus. PDF-Regression beider Renderer prüft kombinierte/getrennte Einleitung, vier Seitenflussmodi, Seitenzahlen, einmalige Text-/Signaturausgabe und keine Live-Lesezugriffe im Mandantenrenderer. Keine neue visuelle Desktop-/Mobilabnahme; Darstellungscode unverändert. PHP-Syntax und relevante Architektur-/Bausteinregressionen geprüft.

Rückweg: ausschließlich die beiden gesicherten PHP-Dateien zusammen wiederherstellen. Kein Datenbank-Restore; zwischenzeitliche Angebote und gespeicherte Inhalte erhalten. Ein Rückweg stellt auch die bisherige unerwünschte Mustertextautomatik wieder her.

NIS2 im betroffenen technischen Umfang: Schutz gespeicherter Inhalte, unveränderte aktuelle Zugriffskontrollen, Datenerhalt, isolierte Tests, kleiner rücknehmbarer Dateiumfang; keine neuen Abhängigkeiten, externen Runtime-URLs, Secrets, MFA-Ausnahmen oder Kryptografieänderungen. Anwendungs-/Datenbankverantwortliche begleiten Upload und Nachprüfung; Vorfallbewertung/Meldungen und Backups bleiben nach `07-sicherheit-und-notfall.md` beim Betrieb. Offizielle Grundlagen am 13.10.2026: [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), Einordnung §§ 24–28 sowie Inkrafttretens-/Übergangsregeln § 51 (neun Monate nach Kundmachung mit nächstfolgendem Monatsersten, besondere Übergänge gesondert). [NIS2 / EU 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) bleibt Richtlinienreferenz; Direktabruf durch technische Vorschaltseite begrenzt. Betreiberbezogene Betroffenheit wird mit dieser Textquellenkorrektur nicht entschieden; keine Konformitätsbehauptung.

Der globale `monolith_growth_guard_test.php` scheitert bereits im unveränderten Projekt-Ausgangsstand an „Die Angebotsansicht muss den vorbereiteten Kommentarbereich verwenden.“ Derselbe unabhängige Bestandsfehler besteht in der Testkopie; die Einleitungskorrektur ändert weder die Angebotsansicht noch diesen Guard. `offer_show_new_structure_test.php` besteht. Kein pauschaler Architektur-Grünstatus.

## 07.10.2026 – Vorübergehender ParseError während des SFTP-Uploads

Fehlerreferenz `ERR-20261007-073012-3f2ea283`: GET `/cron/lead-calendar-sync` meldete am 07.10.2026 um 07:30:12 UTC / 09:30:12 Europe/Vienna einen ParseError in `app/Http/routes.php`, Zeile 609 (`unexpected string content "customers.edit", expecting ")"`), PHP 8.5.11, Build `v1447_admin_csrf_session_recovery`.

Lesende Untersuchung:

- Das lokale VS-Code-SFTP-Protokoll enthält für `app/Http/routes.php` einen Upload genau um `[10-07 09:30:12]`. Quelle: VS-Code-Loglauf `20261006T163729/window1/exthost/output_logging_20261006T163742/2-sftp.log`.
- Die bestehenden SFTP-Einstellungen lauten `useTempFile=false`, `openSsh=false`, `uploadOnSave=false`. Der installierte SFTP-Client `natizyskunk.sftp` 1.16.3 öffnet damit unmittelbar die Zieldatei zum Schreiben. Gleichzeitige PHP-Aufrufe können einen unvollständigen Übertragungsstand lesen; ein manueller Upload ist trotz deaktiviertem Upload-on-Save betroffen.
- Nach Abschluss des Uploads ausschließlich per SFTP GET und strikter Hostschlüsselprüfung abgeglichen: Serverdatei und lokale Datei bytegleich, jeweils 105891 Bytes, SHA-256 `ab52e65434fc7ad1b7a40d8704241a30b9b6f3008d9928bc937b6a5f05906efd`.
- Beide Dateien bestehen `php -l` mit lokalem PHP 8.5.7. Die heruntergeladene Serverdatei registriert isoliert 810 Routen mit expliziten Zugriffsdeklarationen. Alle drei bestehenden Kalender-Cron-Pfade zeigen auf `LeadCalendarIntegrationController::cron` mit unveränderter Router-Zugriffsdeklaration. Kein Dispatch, kein Cronlauf, kein Datenbankzugriff und keine Kalenderaktion durch diese Prüfung.

Bewertung: Der sekundengleiche Upload, das direkte Überschreiben der Zieldatei und die anschließend gültige, identische Datei sprechen stark für einen kurzzeitig gelesenen Upload-Zwischenstand. Die fehlerhaften Bytes zum Ereigniszeitpunkt wurden nicht gesichert; die Ursache ist daher eine durch diese Indizien gestützte Diagnose, keine Reproduktion des damaligen Dateiinhalts. Kein dauerhafter Syntaxfehler im jetzt gelesenen Stand nachweisbar. Ein erfolgreicher späterer produktiver Cronlauf wurde nicht geprüft.

Nutzerentscheidung vom 07.10.2026: **Nur Fehlerursache dokumentieren.** Keine Änderung an `routes.php`, SFTP-Konfiguration oder Webserverregeln, kein Agenten-Upload und keine Migration. Eine mögliche spätere Absicherung über temporären Upload und atomaren Dateiaustausch einschließlich Abrufschutz temporärer Dateien ist ausdrücklich nicht Bestandteil dieses Abschlusses. Der bestehende Uploadweg bleibt bestehen; damit bleibt auch das Risiko kurzzeitig unvollständiger Dateien während künftiger Uploads bestehen.

## 06.10.2026 – Git-Upload und nummerierte Migrationen 383–385

Verbindlicher Nutzerablauf: Control–Option–U startet `SFTP: Upload Changed Files`. Maßgeblich sind alle geänderten und neuen Dateien in der Git-Änderungsliste; solange sie dort stehen, werden sie bei jedem Lauf erneut hochgeladen, auch bei bereits identischem Serverinhalt. Ein Upload ersetzt keinen Commit. Die ergänzenden `*upload.json`-Paketnachweise ersetzen oder filtern diese Liste nicht. Keine Dateien für einen kleineren Uploadumfang committen, verwerfen oder aus Git ausblenden.

Lesender Nachweis am 06.10.2026: Die Läufe 17:43:55, 17:44:12 und 17:46:05 enthalten jeweils 206 erfolgreiche Dateitransfers, vollständig gegen die damalige Git-Liste abgeglichen. Die SFTP-Statusleiste zeigt schnell wechselnde Einzeldateien; die Einzelanzeige ist kein Dateizähler. Anschließender SFTP-Download aller 206 Dateien ergab identische SHA-256-Prüfsummen. Der konkret gemeldete Lauf 17:54:03–17:54:05 enthält erneut 206 erfolgreiche Transfers; 17:55:09–17:55:11 enthält alle inzwischen 221 Git-Dateien (rund 4,55 MB). Die zusätzlichen 15 Dateien gehören zur parallel bereitgestellten Signatur-/Logoänderung. Kein Upload durch den Agenten. Dieser Nachweis betrifft den Stand vor der folgenden Migrationskorrektur, nicht deren Bereitstellung oder produktive Anwendung.

Die irrtümlich separat bereitgestellten drei `schema.sql` sind durch fortlaufende Migrationen im regulären Verzeichnis ersetzt:

- `_database/migrations/383_tenant_m365_sender_grants.sql`
- `_database/migrations/384_tenant_newsletter_policy.sql`
- `_database/migrations/385_tenant_sms.sql`

Alle Installer, Schema-Dienste, Tests und betroffenen Paketverweise verwenden diese Pfade. Migration 384 enthält auch die bisher im Newsletter-Schemadienst ausgeführten Spalten-/Indexänderungen. Postfach-, Newsletter- und SMS-Daten, Freigaben, bestehende Aktivierung und historische Inhalte bleiben bei erneuter Ausführung erhalten; keine automatische Freigabe oder Aktivierung. Bereits ausgeführte Migrationen bis 382 bleiben unverändert.

Nach dem normalen Git-gesteuerten Dateiupload den bestehenden CLI-Migrationsweg verwenden: `php tools/migrate.php status`, `php tools/migrate.php migrate --dry-run`, nach Prüfung der offenen Liste `php tools/migrate.php migrate` und `php tools/migrate.php status --check`. Keine pauschale Baseline setzen und keine ungeprüften älteren offenen Migrationen ausführen. Bereits über die bisherigen Installer angelegte Tabellen werden wiederholbar erhalten und die neuen Dateinamen vom Runner protokolliert. Die vorhandenen Installer bleiben für Kompatibilität nutzbar und lesen dasselbe nummerierte SQL; ihre direkte Ausführung ersetzt nicht die Protokollierung durch den Migration-Runner. Newsletter-Bestandsbindung und fachliche Aktivierung bleiben separate Schritte laut `newsletter-versandarten.md`.

Alte unversionierte `schema.sql` werden lokal entfernt. Bereits hochgeladene Kopien werden dadurch vom Git-Upload nicht automatisch gelöscht; nach dem vollständigen neuen Dateiupload werden sie nicht mehr verwendet. Keine produktive Löschung oder Datenbankänderung durch den Agenten. Rückweg: zusammengehörige PHP-Dateien und SQL-Pfade aus der Sicherung wiederherstellen, ohne Datenbank-Restore oder Entfernen bereits genutzter Tabellen.

Prüfung: isolierte MariaDB mit frischem und bereits befülltem Schema, regulärem Runner/Protokoll, Wiederholung und Erhalt vorhandener Freigaben/Aktivierung; bestehende Postfach-, Newsletter-, SMS- und Runner-Regressionen. Kein UI-Eingriff und kein Versand. Produktive Ausführung der Migrationen bleibt separat nachzuweisen.

## SFTP statt FTP – 06.10.2026

Auf Nutzerauftrag verwendet die lokale VS-Code-Konfiguration `.vscode/sftp.json` nun SFTP auf Port 22 mit dem erfolgreich getesteten Zugang aus `.env`. Protokoll, Host, Port, Benutzername und Passwort wurden aus den `SFTP_*`-Werten übernommen. Das Passwort ist lokal im vorhandenen Passwortfeld der Clientkonfiguration hinterlegt; spätere Änderungen in `.env` werden nicht automatisch in diese Datei übernommen. Beide Dateien sind per `.gitignore` ausgeschlossen; keine Zugangsdaten in die Dokumentation oder Uploadpakete übernehmen.

Der bisherige FTP-Pfad `/httpdocs` wird für denselben Webordner über SFTP als `/var/www/vhosts/weconnect.wenzel-logistics.com/httpdocs` angegeben. Anmeldung, Wechsel in diesen Ordner und lesende Auflistung von `public/index.php` erfolgreich geprüft, mit aktivierter SSH-Hostschlüsselprüfung. Die gespeicherte JSON-Konfiguration wurde auf die übernommenen Werte und unveränderten übrigen Optionen geprüft. Ein Upload aus VS Code und Schreibrechte wurden nicht getestet.

`uploadOnSave=false`, `useTempFile=false` und `openSsh=false` bleiben erhalten. Es wurde kein Upload ausgelöst und keine Serverdatei geändert. Künftige Serverabgleiche und ausdrücklich beauftragte Übertragungen über SFTP durchführen. Die lokale `.env` und `.vscode/sftp.json` hierfür nicht auf den Server übertragen. Frühere FTP-/FTPS-Nachweise in diesem Handbuch beschreiben den damaligen Stand.

## Benutzerübersicht: Anzahl deaktivierter Geräteprüfungen – 02.10.2026 (zum Nutzerupload bereitgestellt)

## Echtheitsprüfung für E-Mails und Dateien (02.10.2026)

16 Laufzeitdateien gemäß `echtheitspruefung-upload.json` stehen zum Nutzerupload bereit. Die gemeinsame Routendatei enthält auch das separat vorbereitete Kundenportalpaket (`kundenportal-upload.json`); dessen Abhängigkeiten zuvor oder gemeinsam bereitstellen und keine ältere Routendatei darüberkopieren. Neue Dienste/Views/Assets zuerst, anschließend Mail-Log und Transporte, Routen zuletzt. Keine SQL-Migration, keine Änderung historischer PDFs/ZIPs. Während des Uploads `AUTHENTICITY_CHECK_ENABLED=0` belassen; die Transportcallbacks bleiben mit dem bisherigen Logger kompatibel.

Vor Aktivierung Serverdateien abgleichen/sichern, private Registerpfade prüfen und die Dateiregister-/Mailnachweisjobs einrichten. Altbestandsimport am 02.10.2026 bestätigt: Erstlauf mit `--include-existing`, zunächst als Vorschau und anschließend mit `--apply`; regelmäßiger Lauf mit `--include-existing --new-only --apply`. Originaldateien bleiben unverändert, der produktive Erstlauf steht noch aus. Lokal geprüft und bereitgestellt; kein Upload, keine Aktivierung und keine produktive Abnahme. FTPS-Abgleich am Datenkanal gescheitert, Plesk-Sitzung abgemeldet. Vollständige Anleitung und Prüfgrenzen: [Echtheitsprüfung](echtheitspruefung.md).

## Login-Kartenhöhe – 02.10.2026

Zum Nutzerupload liegt ausschließlich `public/assets/admin/admin-pro.css` bereit. Die bestehende Auth-Karte erhält `align-self:center`, damit sie entsprechend ihrem Inhalt hoch und vertikal zentriert bleibt. Keine Migration oder Aktivierung. Vor Upload Serverdatei sichern; bestehende Datei-Versionierung per Änderungszeitpunkt erhalten. Nach normalem Reload die neue CSS-URL sowie Kartenhöhe am Desktop und Mobilgerät prüfen. Lokal isoliert geprüft, noch nicht hochgeladen oder produktiv abgenommen. Das bereits vorhandene mobile Umbruchproblem im Markenbereich bleibt separat offen. Vollständige Prüfgrenzen und Rückweg: Changelog „Höhe der Login-Karte korrigiert“.


Auf ausdrücklichen Nutzerauftrag am 02.10.2026 aus dem isolierten, geprüften Paket `/private/tmp/weconnect-device-count-20261002` an die vorgesehenen Pfade im normalen Projektordner übernommen. Vor Übernahme alle drei Laufzeitdateien gegen die gesicherten Ausgangsstände verglichen: unverändert. Parallele Änderungen erhalten; Paketgleichheit nach Übernahme bestätigt (`project-staged.json`). Betroffen: `UserDeviceAuthenticationPolicy.php` (nur neue lesende Aggregation), `SystemAdministrationController.php` (Kennzahl vor Such-/Status-/Rollenfilter ermitteln), `app/Views/system/users.php` (bestehende Kachel „Geräteprüfung“: Anzahl und „deaktiviert“ statt „Je Benutzer“). Gleiche Kontengrundlage wie die bestehenden Gesamtkennzahlen; nur ausdrückliche Werte 0 bzw. '0' gelten als Ausnahme. Keine Änderung der Authentifizierungsregeln, Rechte oder Daten.

Lokal bestanden: neue Zählregression für leere Listen, Altbestände, PDO-Zeichenketten und Statusvarianten; bestehende Geräte-Session-Regression; PHP-Syntax aller drei Dateien; Design-System-Audit. Grafikprüfung ausgeführt (bestehende Risikohinweise). Bestehendes `w-user-stat`-Muster erhalten, keine CSS-/JS-Änderung. Desktop (1440 px) und Mobil (390 px) mit synthetischen Daten visuell angesehen: neue Kennzahl lesbar; bestehende mobile Übersichts-/Tabellenfläche läuft horizontal über, nicht in diesem Auftrag umgebaut. Produktive Mobilprüfung ausstehend; Viewportwechsel griff dort nicht.

Uploadumfang und Reihenfolge: zuerst `app/Services/UserDeviceAuthenticationPolicy.php`, danach `app/Http/Controller/SystemAdministrationController.php`, zuletzt `app/Views/system/users.php`. Alle drei Dateien gehören zusammen; möglichst vollständig temporär übertragen und jeweils atomar ersetzen. Keine Migration, Konfigurationsänderung oder zusätzlichen CSS-/JS-Dateien erforderlich. Tests `tests/user_device_count_test.php` und die aktualisierte Fixture `tests/support/user_onboarding_page.php` ebenfalls im Projekt abgelegt. Zähl- und Geräte-Session-Regression sowie Syntax aller drei Laufzeitdateien nach Übernahme im Projektordner bestanden.

Der Nutzer startet den Upload selbst; keine weitere Plesk-Freigabe für diese lokale Übergabe erforderlich. Kein Serverupload durch den Agenten. Aktueller Serververgleich zuvor wegen FTPS-Datenkanal-Timeout nicht möglich; alternativer Plesk-Zugriff von automatischer Freigabeprüfung blockiert. Vor Upload Serverdateien sichern und etwaige zwischenzeitliche Änderungen abgleichen. Nach Upload normale Neuladung von `/system/users`, Anzahl gegen Benutzerliste und bei aktivem Suchfilter prüfen sowie Desktop/Mobil visuell abnehmen. Produktive Abnahme weiterhin offen. Rückweg ausschließlich vorher gesicherte Dateien; keine Datenbankwiederherstellung.

Lesende Produktivzählung über die Benutzerliste am 02.10.2026: drei aktive Konten zeigen „Geräteprüfung deaktiviert“; das eine archivierte Konto zeigt „Geräteprüfung extern“. Im ursprünglichen Suchfilter „just“ wird davon ein Konto angezeigt.

## Geräte-Authentifizierung je Benutzer – 02.10.2026

Paket und lokale Originalsicherung: `/private/tmp/weconnect-user-device-policy-20261002`. Sieben Laufzeitdateien: `app/Services/UserDeviceAuthenticationPolicy.php`, `LoginSessionService.php`, `UserAccountEditorService.php`, `app/Auth/Auth.php`, Views `users/edit.php`, `users/profile.php`, `system/users.php`. Neue Abhängigkeit zuerst, PHP-Dateien vollständig temporär übertragen und atomar ersetzen. Migration `371_user_device_authentication_policy.sql` ergänzt ausschließlich `users.device_authentication_required TINYINT(1) NOT NULL DEFAULT 1`; wiederholbar, kein Neuschreiben bestehender Konten. Erst Schema, dann ausdrückliche Ausnahme oder bei vorgezogener Dateibereitstellung bis zum Schema nur Standardpflicht. Ohne Spalte bleibt Authentifizierung geschützt und das Formular zeigt die fehlende Einrichtung.

Bisherige sechs Serverdateien am 02.10.2026 per FTPS mit geprüftem Zertifikat gelesen; identisch mit dem geprüften lokalen Ausgangsstand. Nutzer hat Abgleich/Sicherung, Bereitstellung und ausschließlich Anjas Geräte-Ausnahme ausdrücklich freigegeben. Microsoft-Anmeldung, Konto-/Mandantenrechte bleiben erforderlich. Keine Zugangsdaten in Paket oder Bericht. Alle sieben Laufzeitdateien und die SQL-Migration wurden nach erneutem Serverabgleich per FTPS dateiweise atomar bereitgestellt und zurückgelesen; Nachweis `deployed.json`, Originale unter `server-before/`. Nach erneuerter Plesk-Anmeldung wurde die additive DDL über phpMyAdmin mit `lock_wait_timeout=5` ausgeführt (0,0244 Sekunden); NOT NULL und Standard 1 sowie zunächst 20 geschützte Konten bestätigt. Die SQL-Datei ist bereitgestellt; die manuell ausgeführte Migration wurde nicht zusätzlich in `schema_migrations` eingetragen. Der reguläre Runner kann sie durch `IF NOT EXISTS` wiederholen und registrieren, ohne die Benutzerwerte zu ändern.

Rückweg: zusammengehörige gesicherte Laufzeitdateien wiederherstellen; additive Spalte und Werte erhalten, keine Datenbank zurückspielen. Alter Code fordert extern wieder Geräte für alle Konten. Vor Rückfall betroffene ausdrücklich ausgenommene Benutzer über die erneute Gerätepflicht informieren. Kein automatischer Rollen-/Geräte-/Mandantenumbau.

Abschluss: Die ausdrücklich genehmigte Ausnahme wurde ausschließlich über das bestehende Benutzerformular gespeichert. Erneutes Laden zeigt „Deaktiviert“; die Datenbank bestätigt ein aktives ausgenommenes Konto und 19 Konten mit aktivierter Gerätepflicht. Der Nutzer bestätigt die erfolgreiche neue Microsoft-365-Anmeldung. Der allgemeine Schalter steht für alle berechtigt verwalteten Benutzer zur Verfügung, ohne weitere Konten automatisch auszunehmen. Desktopansicht nach normalem Reload produktiv geprüft; das bestehende UIkit-Feld-/Grid-Muster bleibt erhalten. Mobile Ansichten und Zustände bei 390/320 px sind lokal geprüft. Offen bleibt die rein visuelle produktive Mobilabnahme: Die Browser-Viewport-Umschaltung änderte die tatsächliche Breite nicht; Abschluss durch Prüfung des ausgelieferten Formulars bei schmaler Browserbreite. Keine CSS-/JS-Assets geändert.

# Deployment, Migrationen und Tests

## Controller-Ladefehler ERR-20261001-082040-811ddecd – lesende Prüfung am 01.10.2026

Der Bericht betrifft `GET /system/tenders/show?id=127` um 08:20:40 UTC / 10:20:40 Europe/Vienna: `TenantTenderController` war beim Router-Aufruf nicht ladbar. Im vorhandenen VS-Code-SFTP-Protokoll sind um 10:20:48 Übertragungen von `TenantTenderController.php` und `app/Http/routes.php` verzeichnet; im gesamten Minutenfenster 10:20 sind 83 Dateiübertragungen belegt. Der zeitliche Zusammenhang spricht für einen vorübergehend inkonsistenten Übertragungsstand. Der genaue damalige Dateiinhalt und die konkrete Ursache (fehlende, unvollständige oder zwischengespeicherte Datei) sind dadurch nicht bewiesen.

Aktuelle Prüfung um 15:46 Europe/Vienna: Der identische Produktivaufruf öffnet Ausschreibung 127 im angemeldeten Browser erfolgreich. Verschlüsselter, ausschließlich lesender FTPS-Abgleich bestätigt für Controller, AbstractController, Router, Routen, Frontcontroller sowie Composer `autoload_psr4.php` und `autoload_real.php` Bytegleichheit mit dem lokalen Stand. Syntaxprüfung der heruntergeladenen Controllerdatei und lokale Composer-Klassenauflösung bestanden. Controller-SHA-256: `035f7060ad8fe368d2f0b799b27475324de9147e52c79c86428975aee09c8fd0`. Technische Lesekopie: `/private/tmp/weconnect-controller-error-20261001/server/`.

Kein Laufzeitpatch, Upload, Cache-Reset oder produktiver Daten-/Statuswechsel durchgeführt. Der gemeldete Fehler ist aktuell nicht reproduzierbar; dies belegt keine rückwirkende Ursachenklärung und keine vollständige fachliche Abnahme. Zur Vorbeugung gilt der bestehende Bereitstellungsweg: abgegrenzte vollständige Pakete prüfen, Abhängigkeiten zuerst bereitstellen und Dateien atomar ersetzen; keine laufenden PHP-Dateien direkt überschreiben.


## Klassenladefehler während Uploadfenster – 01.10.2026

Fehlerreferenz `ERR-20261001-082041-a7ca41dd`: `App\Tenancy\TenantTenderApproval` beim lesenden Aufruf `/system/tenders/show?id=127` am 01.10.2026 um 08:20:41 UTC / 10:20:41 Europe/Vienna nicht verfügbar. Das unten genannte VS-Code-Übertragungsprotokoll verzeichnet „Upload Changed Files Result“ um 10:20:16, die Übertragung von `TenantTenderWorkflow.php` um 10:20:47 und von `TenantTenderApproval.php` um 10:20:48. Konfiguration: `useTempFile=false`. Ein unvollständiger bzw. vorübergehend nicht ladbarer Dateistand während des Uploads ist plausibel; der genaue Dateiinhalt und OPcache-Zustand zum Fehlerzeitpunkt sind nicht gesichert.

Nachprüfung am selben Tag um 15:45 Europe/Vienna: exakte betroffene URL im angemeldeten Produktivbrowser neu geöffnet; Ausschreibung 127 mit Titel, Status „Entwurf“ und Übersicht ohne Klassenfehler geladen. Lokal bestehen PHP-Syntaxprüfung und `class_exists()` über `vendor/autoload.php`; Composer findet die Klasse über den erwarteten Dateipfad, der lokale Loader ist nicht classmap-authoritative. Dies ist keine Prüfung des damaligen Server-Autoloaders und keine vollständige Workflowabnahme.

Keine Laufzeit-, Konfigurations- oder Datenänderung zur Behandlung dieses Berichts vorgenommen. Für künftige Bereitstellungen geprüfte Dateien zunächst vollständig temporär übertragen und anschließend atomar ersetzen; neue Abhängigkeiten vor ihren Aufrufern bereitstellen. Ein atomarer Einzeldateiaustausch allein garantiert keine Konsistenz eines Mehrdateipakets. Die Absicherung des tatsächlichen VS-Code-Übertragungswegs gegen lesbare Teilstände bleibt offen; Abschluss erst nach Prüfung des Übertragungsverhaltens am Zielsystem, ohne operative Schreibtests.

## ParseError während Dateiübertragung – 01.10.2026

Fehlerreferenz `ERR-20261001-082701-4030f4c7`: Newsletter-CLI-Aufruf am 01.10.2026 um 08:27:01 UTC (10:27:01 Europe/Vienna) brach beim Parsen von `app/Http/routes.php`, Zeile 204, mit `unexpected string content "/cron/ship"` ab. Im unten genannten VS-Code-SFTP-Protokoll ist die Übertragung genau dieser Datei um 10:27:10 lokaler Zeit belegt.

Die aktuelle lokale Datei besteht `php -l` mit PHP 8.5.7. Eine ausschließlich temporäre Kopie, die in Zeile 204 nach `'/cron/ship` endet, reproduziert Fehlermeldung und Zeilennummer exakt. Das spricht stark für eine während der Übertragung gelesene, noch unvollständige Datei. Der damalige Serverinhalt ist nicht gesichert; die Ursache ist deshalb eine beleggestützte Diagnose, kein abschließender Nachweis des historischen Dateistands.

Produktiver Dashboard-Aufruf am 01.10.2026 um ca. 15:45 Europe/Vienna erfolgreich. Kein Laufzeitcode, keine Übertragungseinstellung und keine Produktivdaten geändert; Newsletter-Cron nicht manuell ausgeführt. Aktueller Server-Dateivergleich und erfolgreicher nachfolgender CLI-Cronlauf bleiben ungeprüft, da Plesk eine erneute Anmeldung verlangt. Für den Abschluss lesend den Serverstand und das nächste reguläre Cronprotokoll prüfen. Vorbeugung gemäß bestehender Deploymentregel: vollständige Datei außerhalb des aktiven Pfads übertragen und prüfen, dann atomar ersetzen; aktive PHP-Dateien nicht während ihrer Nutzung überschreiben.

## Nachgewiesener VS-Code-Übertragungsweg – 01.10.2026

Die Projektkonfiguration `.vscode/sftp.json` der Erweiterung `natizyskunk.sftp` 1.16.3 verweist auf den Produktivhost und `/httpdocs`. Der Erweiterungsname lautet SFTP; das konfigurierte Protokoll ist FTP. `uploadOnSave=false`, kein zusätzlicher Projekt-Watcher oder weiteres Profil in dieser Datei. Auch die am 30.09.2026 um 15:55:47 geladene Konfiguration protokolliert `uploadOnSave=false`. Das verhindert Uploads über andere Befehle nicht.

Direkter Nachweis im VS-Code-Outputprotokoll `~/Library/Application Support/Code/logs/20260928T164342/window1/exthost/output_logging_20260930T155547/2-sftp.log` (nur relevante Dateipfade/Zeitpunkte ausgewertet, keine Zugangsdaten dokumentiert):

| Zeitpunkt 01.10.2026, lokale Protokollzeit | Ereignis `local ➞ remote` |
| --- | --- |
| 10:27:08 | `app/Tenancy/OfferCreatorRegistration.php` |
| 10:27:10 | `app/Services/OfferCloneService.php` |
| 10:27:10 | `app/Services/OfferFormSaveService.php` |

Erneute Übertragungen derselben Dateien sind um 10:33, 10:36, 10:46 und 10:55 belegt. Im gesamten Minutenfenster 10:27 gibt es 87 protokollierte Dateiübertragungen; es handelt sich somit um einen größeren Uploadumfang. Der spätere Serverabgleich bestätigte alle drei Angebotsdateien bytegleich mit dem getesteten Paket. Der Weg über die VS-Code-Erweiterung ist damit belegt. Welcher Befehl bzw. welche Person die Läufe auslöste, steht nicht im Protokoll; manuelle Uploads oder ein anderer Auslöser sind dadurch noch nicht unterschieden. Rückfrage an den Nutzer offen.

Betriebsregel: Der gemeinsame Projektordner ist uploadfähig und darf nicht als isolierte Testkopie behandelt werden. Neue Laufzeitänderungen außerhalb dieses Kontexts entwickeln und prüfen; erst im autorisierten Bereitstellungsschritt zurückkopieren oder als abgegrenztes Paket übertragen. Besonders bei mehreren parallelen Arbeiten den tatsächlichen Uploadumfang prüfen: Ein Sammelupload kann geprüfte und noch nicht freigegebene Änderungen gemeinsam übertragen. `uploadOnSave=false` allein schützt dagegen nicht. Regeln in `AGENTS.md` entsprechend ergänzt.

Diese Untersuchung änderte ausschließlich Dokumentation/Projektvorgaben. Keine weiteren Laufzeitdateien, Übertragungseinstellungen, Produktivdaten oder Jobs geändert. Keine Behauptung eines automatischen Uploads ohne Beleg.


## Ausschreibung wieder zur Bearbeitung öffnen (01.10.2026, produktiv)

Gemeinsam bereitstellen: `app/Tenancy/TenantTenderReopen.php`, `TenantTenderApproval.php`, `TenantTenderApprovalHistory.php`, `app/Http/Controller/TenantTenderApprovalController.php`, `app/Views/tenancy/tender-approval.php` und `tender-approval-history.php`. Keine Migration, Rechtevergabe, Konfigurations- oder Assetänderung. `TenantTenderReopen` als neue Abhängigkeit zuerst ausliefern. Alle Serverfassungen vorher vergleichen und privat sichern; bei Abweichungen vom geprüften Ausgangsstand stoppen und zusammenführen.

Die vorhandene Tabelle `tenant_tender_write_audit` enthält danach zusätzlich Operation `reopen`; `new_data` ist für diese Operation ein Objekt mit `round_id`, `expected`, `reason`, `status_code`. Originale Freigabeentscheidungen werden nicht überschrieben. Nach einer Wiedereröffnung keinen alten Programmstand ohne Auswertung dieser Auditbelege wieder aktivieren, weil er zurückgenommene Freigaben fälschlich als aktuell behandeln könnte.

Fachlicher Ablauf: Auf der Freigabeseite zuerst Ergebnis und dokumentierte Abgabe jeweils begründet zurücknehmen. Danach „Zur Bearbeitung öffnen“ mit Begründung ausführen. Der Status vor der Freigabe wird wiederhergestellt. Dokumente, Korrekturverlauf und Archive bleiben erhalten; aktive Kundenlinks werden widerrufen. Ein laufender oder ungeklärter Versand muss zuerst geklärt werden. Eine neue Abgabe benötigt eine neue Freigaberunde. Das Wiederöffnen sendet keine E-Mail und ruft bereits versendete E-Mails nicht zurück.

Lokal bestanden: MariaDB-Gesamtregression, Wiedereröffnungsfälle, View-/Syntax-/Importprüfung sowie Desktop-/Mobilprüfung des neuen Formulars und Verlaufs. Nach Freigabe des Plesk-Zugriffs zeigte der Serververgleich bereits exakt die sechs vorbereiteten Fassungen; Syntaxprüfung bestanden, Sicherung unter `../private/tender-reopen-verified-20261001-072811/`. Es erfolgte hierfür kein erneuter Dateiaustausch.

Die Live-Rücknahme von Ausschreibung 127 zeigte zusätzlich eine historische Prüfsummenabweichung durch die später ergänzte leere Kategorie. Dokumentmanifest identisch; nach Weglassen ausschließlich des `NULL`-Felds `category_code` stimmt die alte Prüfsumme exakt. Die ausdrücklich zusätzlich freigegebene Kompatibilitätskorrektur akzeptiert diese alte Projektion ausschließlich bei weiterhin leerer Kategorie und unveränderten Inhalten. Manifest- und Dateiprüfungen bleiben verpflichtend; gespeicherte Prüfsummen werden nicht umgeschrieben. Positive Altrunden sowie Änderungen an Kategorie, Titel, Manifest und Datei in der vollständigen MariaDB-Suite geprüft.

Eine zwischenzeitliche aktuelle-Runde-Prüfung im Entscheidungsablauf wurde beim Zusammenführen erhalten und erneut getestet. Finale `TenantTenderApproval.php` am 01.10.2026 um 07:41 UTC nach konfliktfreier Vorschau, privater Sicherung und Syntaxprüfung atomar bereitgestellt. Zielhash `0a7d7c5ce8a77453c90be82b4b9725e68cd3ba56108c0bb654147cd330af5054`, vorheriger Hash `6d7cbd4d06d4e1d60a1b0b6949e431352183f31c3e65de4b1e8cf7477c246669`. Sicherung: `../private/tender-legacy-deploy-20261001-074102-e7d65c6d/`; finales Paket/Manifest: `../private/weconnect-tender-legacy-merged-20261001/`. Keine Migration oder Konfigurationsänderung.

Ausschreibung 127 um 09:42 Europe/Vienna über Ergebnisrücknahme, Abgaberücknahme und Wiedereröffnung erfolgreich auf „Entwurf“ gesetzt. Produktive Detailseite bestätigt „Zur Bearbeitung geöffnet“ und „Bearbeiten“. Dokument und historisches Abschlussarchiv bleiben erhalten; kein neuer Mailversand. Produktives Wiedereröffnungsformular bei 1440/390 px visuell geprüft. Nach erfolgreicher Wiedereröffnung fiel die Browserverbindung aus: zusätzlicher direkter Formulareinstieg, abschließende Verlaufsansicht und Zurückstellen der temporären mobilen Ansicht konnten nicht mehr bestätigt werden. Die eigentliche Wiedereröffnung ist durch die sichtbare produktive Statusantwort belegt.


## Ausschreibungsübersicht: Bestand wiederherstellen (30.09.2026)

Die Korrektur bindet die vorhandene Cockpit-View an die mandantenbezogene Datenquelle an. Gemeinsam ausliefern: `app/Tenancy/TenantTenderList.php`, `app/Http/Controller/TenantTenderController.php` und `app/Views/tenders/index.php`. Vorher die beiden Bestandsdateien lesend abgleichen und sichern; fremde zwischenzeitliche Änderungen nicht überschreiben. Keine Datenbankmigration oder Konfigurationsänderung; Mandantenmodus eingeschaltet lassen. Die alte reduzierte View wird vom Controller nicht mehr verwendet.

Nach Bereitstellung Liste, Livesuche, Status/Kategorie/Ampel, Sortierung, 25/50/100 Einträge, Seitenwechsel und Mandantenerhalt prüfen. Der Standard blendet wie die frühere Übersicht gewonnene Ausschreibungen aus; „Alle inkl. gewonnene“ zeigt sie weiterhin. Desktop/Mobil und reine Leserechte gegenprüfen. Auswertung, Portalliste und Reminder sind in der Mandantenansicht bis zur gesonderten fachlichen Mandantenfreigabe deaktiviert; persönliche Freigaben und Preisabfragen bleiben verfügbar.

Lokale Daten-/View-/Workflowregressionen und visuelle Prüfung mit synthetischen Daten bestanden; Einzelheiten im Changelog. **Noch nicht produktiv bereitgestellt:** Die verschlüsselte FTP-Datenverbindung lief in ein Zeitlimit; unverschlüsseltes FTP wurde von der automatischen Freigabeprüfung abgelehnt. Für die Bereitstellung wird eine funktionierende verschlüsselte Verbindung oder ausdrückliche Nutzerfreigabe für das konfigurierte FTP benötigt.


## PHP-Versionsbereich seit 30.09.2026

Unterstützt: stabile PHP-Versionen **8.5.x**, Bereich `>=8.5.0 <8.6.0`. Lokal geprüft ist **8.5.7 (CLI)**; andere Patchstände und PHP-FPM benötigen die jeweilige Bereitstellungsprüfung. Eine neuere Versionsreihe ist erst nach gesonderter Freigabe zulässig. Details und Testumfang: `02-webserver-installation.md`, Abschnitt „PHP-8.5-Kompatibilitätsprüfung“.

`composer.json`, `composer.lock`, `app/Core/PhpRuntime.php`, `app/Services/SystemCompatibilityService.php` und `tools/recover-offer-freight-snapshots.php` gemeinsam bereitstellen. Paketversionen bleiben unverändert. Keine Datenbankmigration. Abhängigkeiten aus der Lockdatei installieren (`composer install --no-dev --optimize-autoloader`), anschließend mit der tatsächlich verwendeten PHP-CLI `composer check-platform-reqs --no-dev` ausführen; keine Umgehung mit `--ignore-platform-reqs`. Zusätzlich PHP-Version und Erweiterungen des Webservers in der System-Kompatibilitätsprüfung kontrollieren. In der Entwicklungs-/Testumgebung `composer check` ausführen; dies prüft jetzt auch Versionsgrenzen und Übereinstimmung mit der Lockdatei. Der generierte Composer-Autoloader allein ist kein Ersatz für die vollständige Plattformprüfung einschließlich Obergrenzen.

**Einzelprüfung 29.09.2026:** [Angebote 3, 6 und 16: Daten-/PDF-Abgleich und offene Reparaturschritte](../_docs/angebot-fracht-einzelpruefung-3-6-16.md). Angebot 16 ist inzwischen repariert und mit 55 vollständigen Positionen sowie vollständiger PDF-Frachtmatrix geprüft. Bei 3 fehlen weiterhin PDF-Preiszeilen; bei 6 ist die Zuordnung eines zusätzlichen Tarifstands offen. Verbleibend: sechs Angebote, 110 Positionsbefunde und fünf Objektbefunde.


## 28.09.2026 – Altpositionen und Standorte im Mandanten-PDF

`TenantOfferPdfLegacyContent`, die View `app/Views/offers/pdf/legacy-content.php` sowie die angepassten `TenantOfferPdfCountries`, `TenantOfferPdfPreparation` und `TenantOfferPdfDocument` gemeinsam bereitstellen. Keine Migration, neue Runtime-URL oder zusätzlichen Dateirechte. Angebotsabschnitte, Positionen und Standorte werden aus dem erfassten Stand ausgegeben. Tarifzeilen und Preisänderungen dienen nur als geprüfter Matrixnachweis und werden nicht zusätzlich gedruckt.

Vor Freigabe historischer Angebote prüfen, dass jede gespeicherte `offer_freight_tariff_lines`-Zeile über `offer_freight_matrix_cells.source_offer_line_id` in der für ihren Baustein ausgewählten Angebotsmatrix vertreten ist. Ein unvollständiger Altstand bricht die PDF-Erzeugung bewusst ab und benötigt eine fachlich geprüfte Übernahme; es gibt keinen Rückfall auf aktuelle Tarife oder lose Altpreise. Regression: `php tests/tenant_offer_pdf_legacy_content_test.php` und sämtliche `tests/tenant_offer_pdf_*_test.php`. Lokal geprüft; Produktivbereitstellung und historische Datenabnahme stehen aus.

## 28.09.2026 – Intermodal im Mandanten-PDF

`TenantOfferPdfIntermodal`, `TenantOfferPdfIntermodalPresentation`, die angepasste PDF-Vorbereitung/-Komposition sowie `IntermodalRenderer`, `IntermodalMapService` und `IntermodalTransportDiagramRenderer` gemeinsam bereitstellen. Die gebündelten Dateien `public/assets/pdf/intermodal/truck.svg` und `train.svg` sind verpflichtend; sie werden als bereinigte Bytes in den unveränderlichen PDF-Stand aufgenommen. Keine Migration, keine neue externe Runtime-URL und keine zusätzlichen Schreibrechte. Die Mandanten-PDF ruft für Intermodal weder OSRM, OSM-Kacheln noch Overpass auf und schreibt keinen Karten-Cache. Die operative Streckenverwaltung und Bildschirmvorschau verwenden ihre bisherigen Dienste unverändert.

Regression: `php tests/tenant_offer_pdf_intermodal_test.php` sowie sämtliche `tests/intermodal_*_test.php`. Das synthetische zweiseitige A4-Dokument wurde mit Poppler gerendert und visuell geprüft. Lokal umgesetzt; Produktivbereitstellung steht aus.

## 28.09.2026 – Lagerlogistik-Katalog und PDF je Mandant

Vor Auslieferung des neuen Lagerlogistik-PDF-Adapters Migration `354_tenant_warehouse_catalogs.sql` ausführen. Sie legt `tenant_warehouse_catalogs` und `tenant_warehouse_catalog_audit` an und kopiert die bisherigen `warehouse_logistics_*`-Einstellungen einmalig ausschließlich zu Wenzel. Wiederholte Ausführung überschreibt keinen bestehenden Mandantenstand. Anschließend unter **Einstellungen → Lagerlogistik** den angezeigten Arbeitsmandanten und bei Wenzel Standorte, Auftragsmail, Leistungen, Modularten, Einheiten und Lagerarten prüfen. Jeden weiteren Mandanten ausdrücklich einrichten; es gibt keinen Rückfall auf Wenzel-Werte.

Migration, `TenantWarehouseCatalogSettings`, beide `TenantOfferPdfWarehouse*`-Klassen, Vorbereitung/Komposition, Lagerlogistikservices/-renderer, Controller und Views gemeinsam bereitstellen. Datenbank einschließlich Katalog und Audit konsistent sichern. Bei Code-Rollback die neuen Tabellen und zwischenzeitliche Mandantenwerte erhalten. Regression: `php tests/tenant_warehouse_catalog_mariadb_test.php`, `php tests/tenant_offer_pdf_warehouse_test.php`, `php tests/offer_warehouse_service_test.php`, `php tests/offer_warehouse_renderer_test.php`, `php tests/tenant_offer_pdf_document_test.php` und der Angebotsworkflow. Lokal geprüft; Produktivmigration und Produktivbereitstellung stehen aus.

## 28.09.2026 – Lead-Ereignis und Kundenbetreuerinformation nach Angebotsversand

Nach Migration 057 zusätzlich `tools/local-test/tenant-offer-sent-followups.sql` als Migration 058 ausführen. Sie ergänzt die eindeutige Mandant-/ID-Bindung von `tenant_offer_deliveries` und legt `tenant_offer_sent_notifications` an. `TenantOfferSentLead`, `TenantOfferSentNotification`, den angepassten `TenantOfferDelivery`, Controller und View sowie `tools/process-tenant-offer-sent-notifications.php` gemeinsam bereitstellen. Anschließend den Worker minütlich als PHP-CLI-Aufgabe einrichten.

Vor Aktivierung Einstiegsdomain, Mandantenabsender/-transport, aktive Kundenbetreuerzuordnungen und den persönlichen Schalter „Kundenbetreuerinformation nach Kundenversand“ prüfen. Lead-Ereignis und Benachrichtigungsaufträge entstehen atomar mit bestätigtem Versand, Versandarchiv und Audit. Der externe Folgetransport erfolgt nach dem Commit. `sending`/`uncertain` nie automatisch wiederholen. Nach Code-Rollback die Nachweistabelle und Lead-Ereignisse erhalten und den Worker deaktivieren.

Regression: `php tests/tenant_offer_workflow_mariadb_test.php`, `php tests/tenant_route_policy_test.php`, `php tests/router_declarative_permissions_test.php` und der lokale Angebots-Browserlauf. Die lokale Migration ist installiert; Produktivmigration, reale Mailabnahme und Produktivbereitstellung stehen aus.

## 28.09.2026 – Angebotsfreigabebenachrichtigungen je Mandant

Nach Migration 056 zusätzlich `tools/local-test/tenant-offer-approval-notifications.sql` als Migration 057 ausführen. Sie legt `tenant_offer_approval_notifications` an. `TenantOfferApprovalNotification`, den angepassten Freigabeworkflow, Controller und View sowie den CLI-Worker `tools/process-tenant-offer-approval-notifications.php` gemeinsam bereitstellen. Anschließend den Worker minütlich als PHP-CLI-Aufgabe einrichten; er benötigt keinen HTTP- oder Cron-Schlüssel.

Vor Aktivierung Einstiegsdomain, Absender und Mailtransport jedes Mandanten sowie die persönlichen Schalter „Freigabe angefordert“ und „Freigabe erteilt“ prüfen. Anforderungen gehen an die ausdrücklich gewählten Prüfer; nach vollständiger Freigabe werden Anforderer und aktuelle Angebots-Kundenbetreuerzuordnungen benachrichtigt. Aktive Mitgliedschaft und wirksame Objekt-/Aktionsrechte werden unmittelbar vor dem Versand erneut geprüft. Der Ablauf verwendet keine globalen Mail-/Microsoft-Fallbacks und derzeit bewusst keine globalen HTML-Vorlagen.

`tenant_offer_approval_notifications`, Freigaben, unveränderliche Freigabe-PDFs und Workflow-Audit konsistent sichern. `pending` mit hohem Alter sowie `failed`, `sending` und `uncertain` überwachen; `sending`/`uncertain` niemals automatisch wiederholen. Nach Code-Rollback die Nachweistabelle erhalten und den neuen Worker deaktivieren. Regression: `php tests/tenant_offer_workflow_mariadb_test.php`, `php tests/offer_approval_controller_test.php`, `php tests/tenant_route_policy_test.php`, `php tests/router_declarative_permissions_test.php` und der lokale Angebots-Browserlauf. Keine echte Nachricht im lokalen Testbetrieb.

## 28.09.2026 – Interner Angebotsversand je Mandant

Nach Migration 055 zusätzlich `tools/local-test/tenant-offer-internal-deliveries.sql` als Migration 056 ausführen. Sie legt `tenant_offer_internal_deliveries` an. `TenantOfferInternalDelivery`, `TenantOfferInternalDeliveryController`, View, deklarative GET-/POST-/Klärungsroute und die aktualisierten Frontend-/Betriebsunterlagen gemeinsam bereitstellen. Neue Rollenrechte entstehen nicht: Versand benötigt `offers.mail` und `action.offers.internal.send`; Klärung zusätzlich den vorhandenen Scope `offers.delivery.reconcile` auf Stufe 3. Der ausgewählte Empfänger benötigt aktive Mitgliedschaft im selben Mandanten und `action.offers.pdf.open` am konkreten Angebot.

Vor Aktivierung Mailtransport und Absender jedes Mandanten prüfen. Der neue Mandantenweg verwendet weder globale Mail-/Microsoft-Einstellungen noch die globale Benutzerkopie. `tenant_offer_internal_deliveries`, Angebote und Workflow-Audit konsistent sichern. `sending` ab 15 Minuten und `uncertain` überwachen, niemals automatisch wiederholen. Nach Code-Rollback die Nachweistabelle erhalten. Regression: `php tests/tenant_offer_workflow_mariadb_test.php`, `php tests/tenant_route_policy_test.php`, `php tests/router_declarative_permissions_test.php` und der lokale Angebots-Browserlauf. Keine echte Nachricht im lokalen Testbetrieb.

## 28.09.2026 – Angebots-Kundenlinks per Mandantenmail

Nach Migration 054 zusätzlich `tools/local-test/tenant-offer-customer-link-deliveries.sql` als Migration 055 ausführen. Sie legt `tenant_offer_customer_link_deliveries` an; die Anwendung speichert darin den Versuch vor dem Transport, aber weder Token noch Nachrichtentext. `TenantOfferPublicLinkDelivery`, `TenantOfferPublicLinkController`, die View, beide neuen POST-Routen und die aktualisierten Betriebsunterlagen gemeinsam bereitstellen. Keine neuen Rollenrechte: Versand benötigt `offers.mail` und `action.offers.link.send`, die Klärung zusätzlich den vorhandenen Scope `offers.delivery.reconcile` auf Stufe 3.

Vor Aktivierung Mandantenabsender, Transport, Einstiegsdomain, Migrationen 054/055 und die gemeinsame Sicherung von Datenbank, `storage/offer_public_documents` und `storage/offer_pdf_archive` prüfen. `sending` ab 15 Minuten und `uncertain` überwachen, nie automatisch wiederholen. Nach Code-Rollback die Nachweistabelle erhalten. Ein bestätigt fehlgeschlagener Versuch kann wegen des absichtlich nicht gespeicherten Tokens nur über einen neu angelegten Link wiederholt werden. Regression: `php tests/tenant_offer_workflow_mariadb_test.php`, `php tests/tenant_route_policy_test.php`, `php tests/router_declarative_permissions_test.php` und der lokale Angebots-Browserlauf. Keine echte Nachricht im Testbetrieb.

## Mandantenverwaltung produktiv (23.09.2026)

Die Verwaltungsoberfläche unterstützt jetzt auch den Produktionsbetrieb mit `TENANT_PERMISSION_UI=1`. Vor der Aktivierung Migration 340 ausführen und einen ausdrücklichen Mandantenadministrator einrichten. Anwendungscode, Navigation und Views gemeinsam ausliefern. Einrichtung, Grenzen und Rückfall: [Mandantenverwaltung im Produktivbetrieb](35-mandantenverwaltung-produktiv.md). Migration 340 laut Nutzer produktiv eingespielt; Codebereitstellung, Konfigurationsschalter und Administratorzuordnung noch zu bestätigen.

> Adressumstellung vom 22.09.2026: Anwendungslinks verwenden jetzt `/system`; alte `/admin`-Links bleiben kompatibel. Microsoft-Redirect-URIs bleiben registriert wie bisher. Siehe [Kapitel 34 – Systemadressen](34-system-adressen.md).

## LTL: Preis bis x Lademittel (28.09.2026)

**Layoutkorrektur ohne Scrollbalken:** Zusätzlich `public/assets/admin/offer-ltl-positions.css` zusammen mit der aktuellen Bausteinview und `offers/spot/ltl-position.php` bereitstellen. Die Darstellung richtet sich über Container Queries nach der verfügbaren Breite; keine festen Mindestbreiten und kein horizontales Verschieben der Positionsfelder. Browserregression deckt 320 bis 1920 Pixel ab.

Gemeinsam bereitstellen: `app/Services/OfferFreightSpotService.php`, `app/Views/OfferFreightSpotRenderer.php`, `app/Views/offers/block-edit.php`, die neuen Views `app/Views/offers/spot/ltl-position.php` und `app/Views/offers/spot/ltl-total.php`, das neue Asset `public/assets/admin/offer-ltl-pricing.js` und `public/assets/admin/offer-loading-import.js` (Cacheversion 2). Die Checkbox wird je Position als `price_up_to_quantity` in den vorhandenen JSON-Daten gespeichert; keine Migration oder neue Konfiguration. Bestandspositionen bleiben ohne Pauschaloption.

Prüfung: `php tests/offer_ltl_price_up_to_test.php` sowie Browserregression `tests/offer_ltl_price_up_to_browser_test.js` für Speichern/Öffnen, neue Positionen, Kopieren, Zurücksetzen, Gesamtpreisverteilung und Import. Die vorhandenen SPOT-/FTL-/Mandanten-PDF- und Importregressionen ergänzen die Abnahme. Synthetische PDF visuell prüfen: „Bis 7 Lademeter“ und ein einmaliger Pauschalpreis. Lokal umgesetzt; Produktivbereitstellung und Aktivierung in bestehenden Angeboten erfolgen gesondert.

## Standard-Trailer für FTL (18.09.2026)

Gemeinsam bereitstellen: TransportVehicleService, TransportVehicleController, OfferController, die Transportfahrzeug-View sowie block-edit und die FTL-Teilviews unter offers/spot. Unter `/admin/tools/transport-vehicles` im Bereich „Standard-Trailer für FTL“ einen aktiven Trailer wählen und mit „Standard-Trailer speichern“ bestätigen. Erforderlich ist transport.manage. Die bestehende POST-Route und CSRF-Prüfung gelten auch für diese Einstellung.

Die Fahrzeug-ID wird als `transport_default_ftl_vehicle_id` in `offer_settings` gespeichert; keine Migration notwendig. Die Transportverwaltung benötigt weiterhin Migrationen 308/309. Änderungen an der Fahrzeugbezeichnung wirken auf künftig geöffnete Formulare. Bereits gespeicherte Trailertexte werden nicht ersetzt. Bei keiner Auswahl, deaktiviertem oder entferntem Fahrzeug beziehungsweise Wechsel zu Anhänger gilt wieder „Standard-Planentrailer“. Das Löschen der Auswahl erfolgt über „Keine Auswahl“.

Abnahme: Standard wählen, neuen LTL/FTL-Baustein öffnen, eine FTL-Relation und eine weitere Frachtposition hinzufügen; beide müssen die gewählte Bezeichnung zeigen. Abweichenden Trailer speichern und erneut öffnen: der gespeicherte Text muss erhalten bleiben. Regressionen: `php tests/transport_default_trailer_test.php`, `php tests/transport_vehicle_service_test.php`, `node tests/offer_ftl_add_position_browser_test.js`. Lokal geprüft; produktiv noch nicht bereitgestellt.

## LTL/FTL: weitere Frachtpositionen und gemeinsame Relationsköpfe (18.09.2026)

`app/Services/OfferFreightSpotService.php`, `app/Views/OfferFreightSpotRenderer.php`, `app/Views/offers/block-edit.php`, die Teilviews `app/Views/offers/spot/ftl-relation.php` / `ftl-position.php` sowie `public/assets/admin/offer-ftl-positions.js` gemeinsam bereitstellen. Keine Migration. Der FTL-Button „Weitere Frachtposition hinzufügen“ ergänzt Anzahl, Trailer, Beladung und Positionspreis innerhalb der aktuellen Relation. Absender/Empfänger, Beschreibung und Merkmale werden einmal pro Relation gepflegt; Änderungen gelten für alle ihre Positionen. Die Option „Sonstiges“ erlaubt eine eigene Beladungsbeschreibung je Position. Beim Wiederöffnen werden Positionen über den gespeicherten Relationsschlüssel zugeordnet; alte flache Formulare bleiben unterstützt. Neue leere Relationen weiterhin über „Relation hinzufügen“ anlegen. Bei unmittelbar aufeinanderfolgenden gleichen Relationen unterdrückt die PDF-Ausgabe den wiederholten Kopf. Sobald Transportart, eine Adresse oder die Stoppreihenfolge wechseln, erscheint wieder ein vollständiger Kopf. Auch die Rückkehr zu einer früheren Relation nach einer anderen Relation bekommt einen Kopf, damit die Zuordnung eindeutig bleibt.

Die gespeicherten Relationen werden nicht zusammengeführt; Positionen, Preis- und Gewichtsberechnung bleiben bestehen. Prüfung nach Auslieferung: FTL-Position ergänzen, Trailer/Preis ändern, speichern, erneut öffnen und gemeinsame Adressen sowie beide Positionen im PDF prüfen; zusätzlich LTL-Duplikate mit Gesamtgewicht sowie geänderte Zieladresse prüfen. Regressionen: `php tests/offer_freight_spot_pdf_relation_header_test.php`, `php tests/offer_freight_spot_service_test.php`, `php tests/offer_freight_spot_pdf_dimensions_position_test.php`, `php tests/offer_ftl_positions_test.php`, `node tests/offer_ftl_add_position_browser_test.js`. Lokal umgesetzt, produktive Bereitstellung steht aus.

## Zusatzleistungen: Übernahme-Aktion im Texteditor (18.09.2026)

Gemeinsam bereitstellen: `public/assets/admin/editorjs-init.js`, `app/Admin/Layout.php` (Editor-Asset-Version `1460`) und `app/Views/offers/service-options/central-additional-form.php`. Keine Datenbankmigration oder Änderung zentraler Leistungen erforderlich. Die gemeinsame Editor-Speicherung erhält die gedrückte Formularaktion und ihre Zieladresse. Der Übernahme-Button sendet unmittelbar an `/admin/offers/block-edit/`, ohne vorgeschaltete Verzeichnisweiterleitung.

Nach Auslieferung in einem Testangebot „Leistungen übernehmen und bearbeiten“ aufrufen: Die Angebotskopie muss als editierbare Liste erscheinen. Preis ändern, Baustein speichern, neu öffnen und anschließend „Speichern und weiter“ prüfen. Normales Speichern vor einer Übernahme darf keine Angebotskopie erzeugen. Automatische Regression: `node tests/offer_additional_services_browser_test.js` mit Playwright sowie `php tests/offer_service_options_service_test.php`, `php tests/offer_service_options_renderer_test.php` und `php tests/lead_history_editor_test.php`. Browseranfragen werden vollständig abgefangen; der Browsertest simuliert die Serverantworten und prüft die übertragenen Formularwerte, nicht die produktive Datenbank. Lokal geprüft; produktive Bereitstellung steht aus.

## UID-Prüfung: nur aktive Unternehmen (16.09.2026)

`MonthlyVatCustomerPolicyService`, die angepassten `MonthlyVatCheckService`, `MonthlyVatCountryPolicyService`, `MonthlyVatSettingsPageService`, `SystemAdministrationController` und die betroffenen Views unter `system/monthly-vat-*` gemeinsam bereitstellen. Keine neue Route oder Datenbankmigration. `monthly_vat_check_active_only` wird beim Speichern als boolesche Einstellung in `offer_settings` angelegt; ohne Einstellung bleibt die bisherige Auswahl erhalten. Bestehende Superadmin-/Sysadmin-Zugriffsregel und CSRF-Prüfung gelten unverändert.

Nach Bereitstellung unter UID-Prüfberichte → Prüfeinstellungen den Schalter „Nur aktive Unternehmen prüfen“ aktivieren und speichern. Er betrifft weitere Prüfungen in laufenden und neuen Sammelprüfläufen einschließlich technischer Wiederholungen. Historische Ergebnisse bleiben erhalten. Bei einem Code-Rollback berücksichtigt die Vorversion den Schalter nicht; für einen erforderlichen Rückfall daher die Prüfverarbeitung vorher kontrolliert anhalten. Regressionen prüfen Statusfilter, Länderpläne/Blacklist, Cron, Wiederholungen, dynamische Fortschrittszahlen, unveränderte Altberichte, ältere Formulare und fehlerhafte Einstellungen mit isolierter Datenbank und kontrolliertem Registeradapter.


## Monolith-Abschluss 22b–25: zusammengehörige Auslieferung (16.09.2026)

Dieser lokale Refactor ist noch nicht deployt. Gemeinsam ausliefern: `public/index.php`, `app/Helpers/admin.php`, `app/Http/routes.php`, alle umgestellten Controller/Services/Views sowie die neuen Hilfe-, Umsatz-, Infrastruktur- und Darstellungsdienste. Ein isolierter Austausch des Frontcontrollers führt zu fehlenden Klassen beziehungsweise alten globalen Aufrufen. Die entfernten Dateien unter `app/Services/RouteHandlers/`, `app/Services/RouteHandlerService.php` und `app/Admin/RevenueModule.php` gehören nicht mehr zum Laufzeitstand.

Für diese Zerlegung ist keine Datenmigration, kein neuer Schlüssel und kein neuer externer Dienst erforderlich. Gleichzeitig im Arbeitsverzeichnis vorhandene fachliche Migrationen (Leadbericht, Kundenbereinigung, Lead-Queue und UID-Prüfpläne) haben ihre eigenen Auslieferungsbedingungen und sind durch diese Aussage nicht freigegeben.

Vor Auslieferung zusammengehörige Anwendungsversion sichern; neue Version vollständig bereitstellen und PHP-FPM/OPcache gemäß bisherigem Ablauf aktualisieren. `/admin/system/build-check` zeigt jetzt Modulprüfsummen statt veralteter Zeilenmarker. Sein Invalidierungsbutton betrifft nur die angezeigten Dateien und ersetzt keinen vollständigen OPcache-/FPM-Neustart bei einem Gesamtrelease.

Nach Auslieferung prüfen: Anmeldung/2FA, Hilfesuche und Hilfeassets, Angebotsanlage/-bearbeitung/PDF, Kontakt- und Ländertexte, öffentliche Angebotsdownloads, Ausschreibungsantworten, Umsatzfilter/Zuordnungen, Maileinstellungen, UID-/MSSQL-Seiten und authentifizierte Cronaufrufe. Bestehende URLs und Zugriffsregeln bleiben bestehen. Der bestehende technische Aufruf `Audit::request()` steht nun vor dem Controllerdispatch. Diese Kompatibilitätsmethode ist derzeit bewusst ohne Wirkung; Änderungen werden weiterhin ausschließlich durch den DB-Mutationslayer protokolliert.

Rückfall: die vorherige vollständige Anwendungsversion einschließlich ihrer Helfer und Handler wiederherstellen, OPcache/FPM aktualisieren. Keine Datenrückmigration für diese Extraktion notwendig. Lokale Regressionen verwenden isolierte Datenbanken und kontrollierte Adapter; produktive MySQL-/Microsoft-/Cron-Integration ist separat abzunehmen.

## Kundenanlage: UID-Ausnahmen und Adressdubletten (15.09.2026)

Vor Freigabe Migration `326_customer_uid_absence_reason.sql` ausführen. Sie ergänzt die nullable Spalte `customers.uid_absence_reason`; vorhandene Kunden erhalten keine automatische Einstufung. Gemeinsam bereitstellen: `CustomerVatRequirementService`, `CustomerAddressDuplicateService`, `CustomerFormService`, `CustomerController`, deklarative Route in `app/Http/routes.php`, Kundenformular und Kundendetail, Teilviews `customers/uid-absence.php` und `customers/address-duplicates.php` sowie `public/assets/admin/customer-creation-validation.js?v=1`. Keine neuen Cronjobs oder externen Dienste.

Nach Bereitstellung Kundenanlage mit UID sowie mit jedem der drei Ausnahmegründe prüfen; bei einer eindeutigen vorhandenen Adresse muss die Anlage auch ohne JavaScript scheitern. Beim Bearbeiten einen Grund pflegen und später wieder eine UID ergänzen. Die Einzelheiten zur Definition einer Dublette stehen im [Adresshandbuch](24-unternehmensadressen.md). Falls die Datenmigration fehlt, werden gewählte Ausnahmegründe mit einer verständlichen Fehlermeldung abgelehnt.

Tests: `php tests/customer_creation_identity_test.php`, `node tests/customer_creation_identity_browser_test.js`, bestehende Kundenformular-/Kundenbetreuer-/Adresszusatztests sowie Architekturprüfung. Geprüft sind echte PDO-Abfragen auf isolierter SQLite-Datenbank, serverseitige Formularablehnung und Wiederherstellung, Speicherung/Löschen des Ausnahmegrunds im Bearbeitungsablauf, Live-Abgleich, Länder/Umlaute/Hausnummern und Browserpflichtfelder. MySQL-DDL und produktive Daten wurden nicht verändert. Rollback des Codes kann die nullable Spalte samt Daten erhalten; alte Versionen erzwingen die neuen Regeln nicht. Lokal geprüft, noch nicht deployt.

## Länder-Blacklist der UID-Monatsprüfung (15.09.2026)

`MonthlyVatCountryPolicyService`, `MonthlyVatCheckService`, `SystemAdministrationController`, View `system/monthly-vat-check.php`, neue Teilview `system/monthly-vat-country-blacklist.php` und `public/assets/admin/monthly-vat-country-blacklist.js?v=1` gemeinsam bereitstellen. Bestehende Zugriffsregeln und CSRF-Prüfung bleiben unverändert; keine neue Route oder DDL-Migration. Die Einstellung `monthly_vat_check_excluded_countries` wird beim ersten Speichern als JSON in `offer_settings` angelegt. Ohne Einstellung werden keine Länder ausgeschlossen. Beschädigte Konfiguration/Lesefehler werden nicht als leere Blacklist behandelt.

Nach Bereitstellung unter Einstellungen → Monatliche UID-/VAT-Prüfung die Länder auswählen und speichern. „Nicht-EU-Länder auswählen“ markiert die angebotenen Nicht-EU-Länder zusätzlich zu vorhandenen Ausschlüssen; einzelne Länder lassen sich wieder freigeben. „Auswahl aufheben“ und Speichern stellt das bisherige Prüfverhalten wieder her. Cron und manuelle Monatsläufe berücksichtigen die gespeicherte Auswahl auch beim Fortsetzen und Wiederholen. Bereits abgeschlossene Ergebnisse bleiben erhalten; eine gerade laufende Registeranfrage wird nicht rückwirkend abgebrochen. Bei Rücknahme dieser Anwendungsversion wird die Einstellung vom alten Code nicht berücksichtigt; erforderliche Ausschlüsse daher vor einem Rollback organisatorisch absichern.

Prüfung: `php tests/monthly_vat_country_blacklist_test.php`, `php tests/monthly_vat_check_actions_new_structure_test.php`, `php tests/monthly_vat_progress_permission_test.php`, `php tests/vat_services_test.php`, `node tests/monthly_vat_country_browser_test.js`. Registerzugriffe im Funktionstest sind ersetzt, Testdatenbank und Browserantworten isoliert; kein produktiver Lauf oder Mailversand. Produktiv noch nicht bereitgestellt.

## Sicherheitsupdate: Authentifizierung, Uploads und Schlüssel (15.09.2026)

Lokal umgesetzt, noch nicht produktiv bereitgestellt. Gemeinsam ausliefern: `PublicErrorReference`, `Csrf`, `CustomerAccessKeyService`, `CustomerAccessCipher`, `CustomerContactImageService`, `SecurityHeaders`, gemeinsame Helpers, direkter Admin-Bootstrap und Login-/2FA-/Geräteprüfseiten, Kontakt-/Angebotscontroller, `CustomerFormService`, `CustomerLogoService`, bereinigter Frontcontroller und `tools/protect-customer-access-key.php`. Die beiden `.htaccess` im Projektroot und unter `public/` sind jetzt explizit versioniert, damit die Header für statische Dateien Teil des Deployments sind. Serverindividuelle Regeln vor dem Zusammenführen vergleichen; keine Secrets in diese Dateien schreiben.

Bereitstellungsablauf:

1. Vorhandenen `APP_KEY` prüfen (mindestens 32 Zeichen, kein Platzhalter), gesichert beibehalten und zusammen mit einem konsistenten Datenbankbackup separat absichern. Einen fehlenden Wert nur vor der Umstellung bereitstellen; vorhandene APP_KEY-abhängige Daten berücksichtigen. Schlüsselwerte weder in Ausgaben noch in Tickets kopieren.
2. Anwendung und Worker für die zusammengehörige Aktualisierung anhalten. PHP-Erweiterungen DOM, fileinfo und OpenSSL sowie Schreib-/Leserechte der Bildablage prüfen.
3. Zusammengehörige Dateien bereitstellen, dann im Projektroot `php tools/protect-customer-access-key.php` mit derselben Umgebung und demselben PHP-Benutzer wie die Anwendung ausführen. Das Tool gibt keinen Schlüssel aus. Bei Fehlschlag nicht freigeben: Umgebung und gesicherten Datenbankzustand prüfen. Keine DDL-Migration notwendig.
4. PHP-FPM/OPcache aktualisieren. Login, 2FA, Geräteprüfung, bestehende Kundencodes, Microsoft-Verbindungen, Portalzugangsdaten und Kontaktbilder prüfen. Danach Worker wieder starten. Die Schlüsselumstellung erhält vorhandene Verschlüsselungsschlüssel und Datenformate der Nutzdaten.
5. Apache `mod_headers`/AllowOverride sowie tatsächliche Header einer HTML-Seite und einer direkten SVG-Datei prüfen. Bei nginx-/CDN-Auslieferung äquivalente SVG-Sandbox und `nosniff` konfigurieren und Asset-Caches leeren. Die lokale Browserprüfung ersetzt diese Serverprüfung nicht.

Rollback: Nach Umstellung auf `wrapped:v1:` kann alter Code den Schlüssel nicht mehr lesen. Bei gestoppten Schreibzugriffen nur die zusammengehörige vorherige Anwendung und das gesicherte Datenbanksnapshot mit passendem `APP_KEY` wiederherstellen. Nach erneuten produktiven Schreibzugriffen keinen pauschalen Datenbank-Restore durchführen; stattdessen einen kontrollierten Rückmigrationsplan erstellen. Alte Sicherungen können weiterhin Klartextschlüssel enthalten und bleiben besonders schützenswert.

Regression: `security_auth_error_test.php`, `security_csrf_shared_test.php`, `security_customer_images_test.php`, `security_customer_logo_response_test.php`, `security_customer_key_test.php`, `security_headers_test.php` unter `tests/`; zusätzlich bestehende Login-/2FA-, Session-Recovery-, Kunden-, Microsoft-, VAT- und Portaltests. `node tests/security_policy_browser_test.js` prüft im lokalen Chrome erzwungene CSP-Sperren, weiterhin mögliche eigene Formularaktionen und Skriptsperren bei direktem SVG-Aufruf. Testdaten und Netzwerkantworten sind isoliert; keine Produktivzugänge oder Nachrichten. Die vollständige Skript-CSP bleibt offen (siehe Sicherheitshandbuch).

## Paket 22a – Verbesserungsvorschläge (15.09.2026)

Gemeinsam ausliefern: `ImprovementSuggestionController`, die umgestellten Aufrufer in `SystemAdministrationController`, `ImprovementSuggestionCreateService`, `ImprovementSuggestionRepository`, `ImprovementSuggestionScreenshotService`, `ImprovementSuggestionUrlService`, `ImprovementSuggestionNotificationService`, `system/improvement-suggestion-create-error.php`, `RouteHandlerService` und `public/index.php`. Die beiden alten Handler `improvement-suggestion-create.php` und `improvement-suggestion-screenshot.php` unter `app/Services/RouteHandlers/` entfallen. Die vorhandenen deklarativen Routen und Zugriffsregeln bleiben erhalten.

Keine neue Migration; Basistabelle aus Migration 215 bleibt erforderlich. Die optionalen Referrer-Spalten werden verbindungsbezogen geprüft. Dateiablage und bisherige Screenshots bleiben kompatibel; vorhandene PHP-Erweiterungen fileinfo/mbstring und Dateirechte für `storage/improvement_suggestions` werden weiter benötigt. Die Vorschlagsanlage startet ihre eigene Transaktion und lehnt einen bereits offenen Transaktionskontext vor Dateiablage ab. Mailtransport, globale Einstellungen und URL-Basis sind vorhandene Integrationsabhängigkeiten; deren weitere Auslagerung gehört zu Paket 24.

Prüfungen: `php tests/improvement_suggestion_creation_test.php`, `python3 tests/improvement_suggestion_http_test.py`, `php tests/improvement_notification_preferences_test.php`, `php tests/improvement_suggestion_reply_test.php`, `php tests/improvement_reply_images_test.php`, `php tests/monolith_growth_guard_test.php`. Der HTTP-Test benötigt einen lokalen PHP-Testserver; Datenbank/Dateien liegen temporär, Benachrichtigungen sind ersetzt. Kein Produktivversand oder Live-MySQL-Test. Rollback durch Wiederherstellung der zusammengehörigen Anwendungsversion einschließlich alter Handler; keine Datenrückmigration nötig.

## Monats- und Kundentabellen: gemeinsames Layout (14.09.2026)

`app/Views/reports/commercial-status.php` und `public/assets/admin/commercial-status-analysis.css?v=4` gemeinsam bereitstellen. Beide Tabellen nutzen feste Breite und senkrechte Überschriften einschließlich „Gesamt“. Die Kundenspalte ist breiter und erlaubt den vollständigen Umbruch langer Namen. Unter 700 Pixel Inhaltsbreite werden beschriftete Werte je Monat/Kunde angezeigt; unter 400 Pixel einspaltig. Keine Migration und keine Änderung der Auswertungslogik.

Prüfung: `node tests/commercial_status_analysis_browser_test.js` (fünf Bildschirmbreiten, vollständiger Statuskatalog, lange Überschriften/Kundennamen), `php tests/commercial_status_analysis_test.php`. Lokal geprüft; Deployment ausständig.

## Monatsauswertung: kompakte Statusspalten (14.09.2026)

View `app/Views/reports/commercial-status.php` und `public/assets/admin/commercial-status-analysis.css?v=3` gemeinsam bereitstellen. Keine Migration. Die Monatsübersicht nutzt senkrechte Überschriften und feste Tabellenbreite; unter 700 Pixel Inhaltsbreite erscheinen die Werte als beschriftete Monatsblöcke (unter 400 Pixel einspaltig). Gilt durch die gemeinsame View für Angebote und Ausschreibungen. Die Kundentabelle bleibt unverändert.

Validierung: `node tests/commercial_status_analysis_browser_test.js` mit vollständigem Statuskatalog und langer individueller Statusbezeichnung, fünf Ansichtsbreiten, Screenshots der Desktop-/Mobilansicht. `php tests/commercial_status_analysis_test.php` sichert die unveränderte Auswertung. Lokal geprüft; produktives Deployment ausständig.

## Kundenbetreuerfilter in Statusauswertungen (14.09.2026)

`CommercialStatusAnalysisController`, `CommercialStatusAnalysisService`, `CustomerListService`, View `reports/commercial-status.php` und CSS `commercial-status-analysis.css?v=2` gemeinsam bereitstellen. Der bestehende Kundenbetreuerkatalog der Unternehmensliste wird wiederverwendet; keine Schemaänderung. Die zugrunde liegende Auswertungsberechtigung für Ausschreibungen setzt weiterhin Migration 325 voraus.

Regression: `php tests/commercial_status_analysis_test.php` und `node tests/commercial_status_analysis_browser_test.js`. Geprüft sind Kundenzuordnung, ausgeschlossene andere Kunden, inaktive Kontakte, leere Ergebnisse, ungültige IDs, identische Filterung fehlender Datumsangaben, alphabetische Namensausgabe, Filterwechsel bei erhaltenem Zeitraum und ausgerichtete Formularfelder auf Desktop/Mobil. Lokal geprüft, nicht produktiv bereitgestellt.

## Statusauswertungen über alle Kunden (14.09.2026)

Migration `325_tender_analytics_permission.sql` vor Freigabe der Ausschreibungsauswertung ausführen; für Angebote wird die bestehende Berechtigung aus Migration 302 genutzt. Controller `CommercialStatusAnalysisController`, Service `CommercialStatusAnalysisService`, View `reports/commercial-status.php`, CSS `commercial-status-analysis.css?v=1`, deklarative Routen und die beiden Listen-Views gemeinsam ausliefern. Keine Änderung bestehender Angebots-/Ausschreibungsdaten und keine externen Dienste oder Cronjobs. Die Auswertungsabfragen lesen aggregierte Werte und führen keine Schema-Initialisierung aus.

Prüfung: `php tests/commercial_status_analysis_test.php`, `php tests/customer_offer_analysis_test.php`, `php tests/monolith_growth_guard_test.php`, `node tests/commercial_status_analysis_browser_test.js` (Playwright/Chrome). Regressionen prüfen echte PDO-Abfragen auf isolierter SQLite-Datenbank, beide Rechte pro Route, Angebotsdatum trotz späterer Annahme, inklusive Tagesgrenzen, ausgeschlossene Papierkorbeinträge, Sonderstatus, Ausschreibungsgewinne, fehlende Daten, HTML-Escaping sowie Desktop-/Mobilansicht. Produktive MySQL-Daten und Deployment wurden lokal nicht geprüft.

## Verantwortungszeilen: reine Bleistift-Aktion (14.09.2026)

Matrix-View `app/Views/settings/contact-responsibility-matrix.php` und `contact-responsibility-matrix.css?v=7` gemeinsam bereitstellen. Die rechte Aktion zeigt nur das Bleistift-Icon, mit Tooltip „Bearbeiten“ und abteilungsspezifischem `aria-label`. Bestehende SVG-View bleibt erforderlich. Keine Migration oder Änderung des Bearbeitungsziels. Prüfung: `node tests/contact_responsibility_matrix_browser_test.js`.

## Sichtbares Bearbeiten-Icon (14.09.2026)

`app/Views/shared/icons/pencil.php`, `app/Views/settings/contact-responsibility-matrix.php` und `contact-responsibility-matrix.css?v=6` gemeinsam bereitstellen. Das unveränderte UIkit-Bleistiftsymbol wird als SVG bereits im HTML ausgeliefert und übernimmt die Textfarbe. Es bleibt bei verzögerter oder fehlender UIkit-Iconinitialisierung sichtbar. Die ältere leere `uk-icon`-Hülle wird ersetzt; keine zusätzliche JavaScript-Initialisierung, externe Quelle oder Migration. Prüfung: `node tests/contact_responsibility_matrix_browser_test.js` blockiert die UIkit-Skripte ausdrücklich.

## Verantwortungsübersicht: rechte Aktionsspalte (14.09.2026)

`app/Views/settings/contact-responsibility-matrix.php` und `public/assets/admin/contact-responsibility-matrix.css?v=5` gemeinsam bereitstellen. „Bearbeiten“ steht rechts am Ende jeder aktiven Abteilungszeile mit Bleistift-Icon. Mobil folgt die Aktion den fachlichen Angaben. Keine Migration oder Änderung der Berechtigungen/Speicherlogik. Prüfung: `node tests/contact_responsibility_matrix_browser_test.js`.

## Migration 323: Fehler 1005 / errno 121 (14.09.2026)

Ursache bei vorhandenen Tabellen aus dem früheren Matrix-Entwurf: Die Constraint-Namen `fk_wadls_department`, `fk_wadl_scope` und `fk_wadl_contact` waren erneut verwendet worden. MySQL verlangt datenbankweit eindeutige Fremdschlüsselnamen. Die aktuelle Fassung von `323_department_area_leaders.sql` verwendet stattdessen `fk_wenzel_department_lead_scopes_department`, `fk_wenzel_department_leads_scope` und `fk_wenzel_department_leads_contact`.

Die vollständige korrigierte Migration 323 erneut ausführen, anschließend die noch ausständige Migration 324. `CREATE TABLE IF NOT EXISTS` lässt bereits vorhandene Tabellen unverändert. Keine Tabellen löschen und keine Fremdschlüsselprüfung abschalten. Bereits vorhandene, erfolgreich erzeugte Zieltabellen benötigen keine Umbenennung ihrer Constraints. Zur rein lesenden Diagnose: `SELECT TABLE_NAME, CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME IN ('fk_wadls_department','fk_wadl_scope','fk_wadl_contact');`.

Prüfung: `php tests/department_lead_constraint_names_test.php`, `php tests/department_area_lead_test.php`, `php tests/department_responsibility_test.php`. Die fachlichen Tests verwenden SQLite; die Prüfung der datenbankweit eindeutigen Constraint-Namen erfolgt zusätzlich separat, weil SQLite diese MySQL-Regel nicht erzwingt.

## Ansprechpartner-Einstellungen: Reiter und Kontaktbearbeitung (14.09.2026)

`ContactSettingsController`, `app/Views/settings/contacts.php`, alle `contact-settings-*.php`-Views und die Assets `contact-settings.css?v=1`, `contact-settings-tabs.js?v=2`, `contact-settings-list.js?v=1` gemeinsam bereitstellen. Keine zusätzliche Migration oder Berechtigung. Die zuvor dokumentierte Abteilungsleitungs-Migration bleibt für die neue Leitungszuordnung erforderlich, unabhängig von dieser Darstellungsänderung.

Unter Einstellungen → Wenzel-Ansprechpartner stehen vier Reiter zur Verfügung. Ansprechpartner bündelt die persönlichen Stammdaten, Zuordnung, PDF-/Signatur-Einstellungen und die persönlichen Verantwortlichkeiten. Die Personenliste ist während der Bearbeitung eingeklappt. „Ansprechpartner speichern“ speichert das gesamte Personenformular einschließlich eingeklappter PDF-Einstellungen. Die persönlichen Verantwortlichkeiten werden nach Einrichtung der Abteilungshierarchie aus der Abteilung abgeleitet; ihre Ansicht verlinkt zur zentralen Zuordnung. Vor Migration bleibt die bisherige separate Speicheraktion verfügbar. Abteilungen/Auftragsmail, globale Verantwortungsmatrix und Rollen haben jeweils einen eigenen Reiter und ihre bisherigen Speicheraktionen.

Bestehende Direktlinks `#contacts`, `#departments`, `#areas`, `#roles` und `#contact-editor` funktionieren weiter; `#contact-responsibilities` öffnet die persönlichen Verantwortlichkeiten und ist das Rücksprungziel nach deren Speicherung. Reiterwechsel lädt die Seite nicht neu und verwirft keine Eingaben. Eine neue Person wird über eine eigene Neuanlage-URL geöffnet. Bei deaktiviertem JavaScript werden alle Bereiche untereinander angezeigt.

Prüfung: `node tests/contact_settings_tabs_browser_test.js` prüft reale Views mit isolierten Testdaten, Direktlinks, Navigation/Tastatur, Formularwerte, Validierung eingeklappter Felder, Neuanlage, verknüpfte Signaturen und Desktop/Mobil. Zusätzlich Kontaktstruktur-/Löschtests, Verantwortungsmatrix-Regressionen und Monolith-Architekturprüfung ausführen. Keine Produktivdaten oder E-Mails für diese Tests erforderlich.

## Verantwortlichkeiten: Bereich → Abteilung → Bereichsleitung (14.09.2026)

**Verbindliches Modell:** Jede Abteilung gehört genau einem Bereich. Die intern „Bereichsleitung“ genannte Leitung wird der Abteilung zugeordnet. Eine Person kann mehrere Abteilungen leiten, auch außerhalb ihrer eigenen Mitarbeiter-Abteilung. Die Disponenten einer Abteilung folgen deren Bereich; bestehende individuelle Bereichsrollen sind nach expliziter Abteilungszuordnung nicht mehr maßgeblich. Keine Leitung bedeutet keinen Andruck. Identische Personen werden in der PDF-Ausgabe weiterhin dedupliziert.

Migrationen `323_department_area_leaders.sql` und anschließend `324_department_area_assignment.sql` ausführen. 323 speichert explizite Abteilungsleitungen einschließlich bewusst leerer Auswahlen. 324 ergänzt `wenzel_department_area_assignment`: Primärschlüssel `department_id` stellt genau einen Bereich pro gepflegter Abteilung sicher. Die Tabelle gemeinsam mit `wenzel_department_lead_scopes`, `wenzel_department_leads` und den Stammtabellen sichern. Referenzierte Bereiche können nicht versehentlich gelöscht werden; eine Abteilung wird durch Änderung ihrer Zuordnung verschoben.

Migration 324 errät keine Zuordnung aus unterschiedlichen Mitarbeiterrollen. Ungepflegte Abteilungen erscheinen als „Noch nicht zugeordnet“. Ihre bisherigen Mitarbeiter-/Bereichsrollen bleiben für bestehende Abläufe wirksam, bis die Abteilung explizit gespeichert wird. Bisherige Bereichsleitungen werden zur Prüfung vorausgewählt, soweit noch keine explizite Abteilungsleitung besteht. Die erste Speicherung bestätigt sowohl genau einen Bereich als auch die gewählte Leitung. Kein Umschreiben historischer Mitarbeiterdaten oder bereits erzeugter PDF-Dateien.

Bedienung im Reiter Verantwortlichkeiten: Die kompakte Übersicht zeigt Bereich | Abteilung | Bereichsleitung | Disponenten, eine Zeile je Abteilung. „Bearbeiten“ öffnet ausschließlich die gewählte Abteilung mit drei Feldern in derselben Hierarchie. Bereich wählen, Leitung auswählen, „Zuordnung speichern“. „Weitere Bereichsleitung“ erlaubt bei Bedarf mehrere Personen. Eine Person darf bei mehreren Abteilungen gewählt sein. Disponenten werden automatisch über die Mitarbeiter-Abteilung angezeigt; ihr Name öffnet die Bearbeitung in einem neuen Tab. Abteilungen ohne Mitarbeiter können bereits zugeordnet werden. „Bereiche verwalten“ bietet die kompakte Stammdatenpflege, „Abteilung anlegen“ wechselt zum vorhandenen Abteilungsreiter.

Nach Migration zeigt die persönliche Verantwortlichkeitsansicht die abgeleitete Struktur und verlinkt zur Abteilungszuordnung. Eine konkurrierende manuelle Disponenten-Bereichszuordnung entfällt dort. Der Bereich im Personenformular wird anhand der gewählten Abteilung als deaktiviertes Feld angezeigt und bei einem Abteilungswechsel automatisch aktualisiert. Das Info-Icon oberhalb des rechten Feldrands zeigt „Wird über die Abteilung festgelegt.“ bei Mausberührung, Tastaturfokus oder Antippen. Alte individuelle Bereichswerte bleiben intern erhalten, bestimmen die neue Hierarchie jedoch nicht. Bei einem deaktivierten zugeordneten Bereich wird nicht auf alte Mitarbeiterbereiche zurückgefallen.

`DepartmentResponsibilityService` validiert aktive Abteilung/Bereich und aktive, nicht gelöschte Personen. Bereich und Leitung werden in einer Transaktion gespeichert. Eine Abteilungssperre und Versionsvergleich verhindern unbemerkte Überschreibungen durch ältere Formulare. Ungültige Auswahl oder Schreibfehler rollen beide Änderungen zurück. Der Controller verwendet die bestehende `offers.blocks`-Berechtigung und CSRF-Prüfung; Audit-Ereignis `contact.department_responsibility_saved`. Keine neue Route oder Fachlogik im Frontcontroller.

Gemeinsam ausrollen: neue Migration/Service, `DepartmentAreaLeadService`, `ContactResponsibilityMatrixService`, `OfferContactAreaService`, `ContactSettingsController`, Verantwortungsmatrix-/Personen-Views, `contacts.php`, `contact-responsibility-matrix.css?v=4`, `department-responsibility.js?v=1`, `contact-settings-tabs.js?v=2`. Ohne vollständige Migration zeigt die Matrix einen Hinweis und bietet keine neue Zuordnungsspeicherung an.

Prüfung: `php tests/department_responsibility_test.php` (Migration, eindeutiger Bereich, Verschieben, Rollback nach Teiländerung, veraltete Formulare, inaktive/gelöschte Auswahl, geteilte und leere Leitung, PDF); `node tests/contact_responsibility_matrix_browser_test.js` (drei bündige Bearbeitungsfelder, kompakte Übersicht, Suche, Speicherung und Mobilansicht); `node tests/contact_settings_tabs_browser_test.js` (Reiter-/Personenintegration). Bestehende Rollen-/PDF-, Kontaktstruktur-/Lösch- und Monolith-Tests ergänzen die Prüfung.

## Terminende-Voreinstellung in Leads (14.09.2026)

`public/assets/admin/lead-appointment-defaults.js`, `app/Views/leads/appointment-defaults-script.php`, `LeadController` und `app/Admin/lead_master_details.php` gemeinsam bereitstellen. Keine Migration oder Serverkonfiguration. Die Voreinstellung ist eine Formularhilfe: Beginn plus eine Stunde, bei Überschreiten von Mitternacht am Folgetag. Sie funktioniert in Anlage/Bearbeitung und Stammdaten; JavaScript muss aktiviert sein. Bestehende serverseitige Datumsvalidierung bleibt maßgeblich.

Manuelle Ende-Korrekturen werden erhalten. Leeres Ende bzw. vorhandener Ein-Stunden-Vorschlag folgt Startänderungen; ein bereits gespeichertes abweichendes Ende wird nicht überschrieben. Leeren des Endes aktiviert den Vorschlag für die nächste Startänderung erneut. Bestehende Datensätze werden nicht beim bloßen Öffnen verändert. Prüfung: `node tests/lead_appointment_defaults_browser_test.js` (Playwright/Chromium), `php tests/lead_create_input_integrity_test.php`, `php tests/monolith_growth_guard_test.php`.

## Antwortbilder bei Verbesserungsvorschlägen (14.09.2026)

Migration `_database/migrations/322_improvement_reply_images.sql` nach der vorhandenen Antwortmigration 241 einmalig ausführen. Gemeinsam bereitstellen: `ImprovementSuggestionReplyService`, `ImprovementReplyImageService`, beide betroffenen Controller, `app/Http/routes.php`, die drei Antwort-Views unter `app/Views/system/`, `public/assets/admin/improvement-reply-images.js` und den um die alten Antworthelfer verkleinerten `public/index.php`. Vor Migration bleiben Textantworten möglich; die Bildauswahl zeigt stattdessen einen Migrationshinweis. Ein Bild-POST ohne Migration wird vor Speicherung und Versand abgelehnt.

PHP benötigt GD mit PNG-/JPEG-Unterstützung; für WebP-Eingang zusätzlich GD-WebP-Unterstützung. Upload-Limits: maximal fünf Bilder, jeweils 5 MiB, zusammen 10 MiB (auch nach Aufbereitung); maximal 12 Megapixel und 8.000 Pixel je Seite. `upload_max_filesize` mindestens `5M`, `post_max_size` mindestens `16M`, `max_file_uploads` mindestens 5; Webserver-/Proxy-Requestlimit entsprechend mindestens 16 MiB. Der Mailtransport muss die durch Base64 ungefähr um ein Drittel vergrößerten Anhänge zulassen.

Der PHP-Prozess benötigt Schreibrechte auf `storage/improvement_suggestions/replies/` (automatisch angelegt, Verzeichnis 0750, Dateien 0640). Diesen privaten Ordner gemeinsam mit der Datenbank sichern und wiederherstellen; keine statische Webfreigabe. Bilder werden ausschließlich nach Login, `settings.view` und Sysadmin-Prüfung ausgeliefert, ohne Browsercache. Bei SMTP-/Graph-Fehlern bleiben Bilder am fehlgeschlagenen protokollierten Antwortversuch erhalten. Vor erneutem Versand Bilder erneut hinzufügen; es gibt keinen automatischen Neuversand. Dateibereinigung erfolgt bei Fehlern vor Anlage des Antwortversuchs; keine neue Cronaufgabe.

Prüfung: `php tests/improvement_reply_images_test.php`, `php tests/improvement_suggestion_reply_test.php`, `php tests/improvement_notification_preferences_test.php`, `php tests/monolith_growth_guard_test.php` und `node tests/improvement_reply_images_browser_test.js` (Playwright/Chromium). Der Browsertest startet einen isolierten lokalen PHP-HTTP-Server, nutzt echte Multipart-Uploads und einen simulierten Mailtransport; er verschickt keine E-Mails.

## Lead-Umsatzplanung und Angebotsarten (14.09.2026)

**PDF und formatierte Eingabe:** Zusätzlich `LeadPdfService`, `LeadPdfRenderer`, den erweiterten `LeadSalesPotentialService`, `sales-potential-fields.php` und `public/assets/admin/lead-sales-potential.js` gemeinsam bereitstellen. Keine weitere Migration. Bei vorhandenem Umsatz (auch 0) und mindestens einer Angebotsart erscheint „Potential“ zwischen Stammdaten und Teilnehmern; bei unvollständigen oder alten Daten entfällt der gesamte Bereich. Beide Exporte (mit und ohne Dokumente) nutzen dieselbe Darstellung. Bereits erzeugte PDFs ändern sich erst bei erneutem Export.

Das Umsatzfeld gruppiert Zahlen schon beim Tippen und zeigt nach Verlassen zwei Dezimalstellen. Dezimalstellen mit Komma eingeben; ein getippter Dezimalpunkt wird umgewandelt. Einfügen unterstützt auch Zahlen mit Dezimalpunkt. Tausenderpunkte sind reine Darstellung, gespeichert wird weiterhin der exakte Dezimalbetrag. Ohne JavaScript akzeptiert die Servervalidierung ebenfalls deutsche Zahlen mit Tausenderpunkten, einschließlich ganzer Beträge. Prüfung: `php tests/lead_pdf_potential_test.php` (benötigt mPDF und Poppler/pdftotext; optionaler PDF-Ausgabepfad), `php tests/lead_sales_potential_test.php`, `node tests/lead_sales_potential_browser_test.js`.

Migration `_database/migrations/321_lead_sales_potential.sql` einmalig ausführen. Anschließend `LeadSalesPotentialService`, `LeadController`, `app/Admin/lead_master_details.php` und die drei Views `sales-potential-fields.php`, `sales-potential-summary.php`, `sales-potential-error.php` unter `app/Views/leads/` gemeinsam bereitstellen. Das Schema wird vor Anzeige geprüft; vor vollständiger Migration werden die neuen Felder nicht angeboten. Alte Formulare ohne Feldmarker überschreiben die neuen Daten nicht.

Bedienung: Lead anlegen/bearbeiten bzw. Details → Stammdaten bearbeiten → Verkaufschance. Checkbox „Als Verkaufschance kennzeichnen“, optionale Abschlusswahrscheinlichkeit (10, 25, 50, 75 oder 100 %) sowie optionaler EUR-Betrag und Zeitraum pro Jahr, pro Monat, pro Woche oder einmalig; Tagespreise, Angebote und Ausschreibungen frei kombinierbar. Ein leerer Betrag bedeutet „Nicht angegeben“, 0 bleibt ausdrücklich 0. Keine Ableitung aus Umsatzimporten, keine automatische Jahreshochrechnung, keine Übernahme in neue Folgeleads oder Kalenderinhalte. Lead-PDFs erhalten den unten beschriebenen Potential-Bereich. Leseberechtigte sehen die Werte in den Details; Änderungen verwenden die bestehenden `customers.edit`- und CSRF-Prüfungen. Audit `lead.saved` bzw. `lead.master_data.updated` enthält `sales_potential`. Keine neuen externen Dienste oder Cronjobs.

Tests: `php tests/lead_sales_potential_test.php`, `node tests/lead_sales_potential_browser_test.js`, `php tests/lead_create_input_integrity_test.php`, `php tests/lead_customer_address_selection_test.php`.


## Leadbericht und Designlayout (15.09.2026)

Migration `_database/migrations/327_lead_report_options.sql` einmal nach 326 ausführen. Neue Spalte `leads.pdf_page_break_after_attendees`, Standard 0. `LeadController`, `lead_master_details.php`, `LeadReportOptionsService`, `LeadPdfDesignService`, `LeadPdfService`, `LeadPdfRenderer` und neue Views sowie `DesignSettingsController`/Designansicht gemeinsam bereitstellen. Vor Migration bleiben Berichte und alte Formulare benutzbar; die neue Leadoption ist ausgeblendet. Keine Änderung bestehender Teilnehmer oder Kalendereinladungen.

**Bedienung:** Unter Lead anlegen/bearbeiten oder Details → Stammdaten bearbeiten → Leadbericht den „Seitenumbruch nach den Teilnehmern“ aktivieren. Teilnehmer erscheinen erst bei mehr als einer Person einschließlich des Organisators. E-Mail-Groß-/Kleinschreibung und interne Benutzerreferenzen verhindern doppelte Organisatoren. Bei ausgeblendeten Teilnehmern erfolgt auch mit gesetzter Option kein Umbruch. Ohne Option laufen Lead-Inhalte und Bearbeitungsverlauf fortlaufend weiter. Bestehende Leads starten ohne manuellen Umbruch. Die Option wird innerhalb derselben Transaktion wie die Stammdaten gespeichert; alte Formulare ohne Kennzeichen erhalten den Wert. Audit `lead.saved` und `lead.master_data.updated` ergänzen `report_options` (true/false; null bei unveränderter Option).

`LeadPdfFilenameService` erhält Umlaute/Unicode-Buchstaben in generierten Lead-PDF-Dateinamen. `LeadDocumentController` überträgt beide Exporte mit UTF-8-`filename*` und ASCII-Fallback; Metadatentitel und UTF-8-Dateiname stimmen überein. Service, PDF-Generator und Controller gemeinsam bereitstellen. Kein Umbenennen gespeicherter Uploads; keine zusätzliche Migration.

Die Metadaten beider Lead-PDF-Exporte enthalten den tatsächlichen Ausgabedateinamen als Titel; `DisplayDocTitle` fordert dessen Anzeige durch den PDF-Viewer an. Der HTTP-Dateiname und der Titel sind damit identisch. Browser-/Viewer-Einstellungen können die Anzeige weiterhin beeinflussen. Keine neue Migration für diese Titeländerung.

Der Dokumentbereich entfällt bei fehlenden Lead-Dokumenten vollständig. „Bericht erstellt am … · Wenzel WeConnect / WeLead“ erscheint mit einem einheitlichen Erstellungszeitpunkt in der echten Fußzeile jeder Berichtsseite, 8 mm über dem unteren Seitenrand. mPDF reserviert bei sehr kleinem unteren Rand automatisch ausreichend Platz plus 3 mm Abstand zum Inhalt. Angehängte Dokumente erhalten diese Berichtsfußzeile nicht.

**Layout:** Einstellungen → Design & PDF → Leadbericht (`/admin/settings/design/#leadbericht`), bestehende Berechtigung `settings.design` und CSRF. Eigene Seitenränder (Standard oben/links/rechts 15 mm, unten 20 mm), Schriftart und Schriftgrößen für Fließtext, Titel, Leadbezeichnung, Status und Bereichsüberschriften sowie Abstände vor Stammdaten, weiteren Bereichen und innerhalb der Tabellenzellen. Zahlen werden serverseitig begrenzt. Einstellungen unter `lead_pdf_*` in `offer_settings`; keine Konfigurationsmigration nötig. Schriftart kann die globale PDF-Schrift übernehmen, alle Zahlen sind unabhängig vom Angebotslayout. Das Berichtsbriefpapier und dessen Aktivierung werden weiterhin unter Dokumente gepflegt. Beim Deployment den oberen Rand anhand des verwendeten Berichtsbriefpapiers kontrollieren. Beide PDF-Endpunkte erzeugen den Bericht mit den aktuellen Einstellungen; bereits erzeugte Dateien und angehängte PDFs/Adresskarten behalten ihr bisheriges Layout.

**Prüfung:** `php tests/lead_report_options_test.php` prüft Optionen, Wertebegrenzung, Speicherung, Teilnehmer und echte PDF-Seiten/Koordinaten (benötigt mPDF und `pdftotext`; optionales Ausgabeverzeichnis als Argument). `node tests/lead_report_design_browser_test.js` prüft die neuen Formulare mit lokalen Fixtures, gespeicherten Werten und Desktop-/Mobilbreiten (Playwright; optional `PLAYWRIGHT_CHROMIUM_EXECUTABLE`). Bestehende Prüfungen `lead_pdf_service_test.php`, `lead_pdf_potential_test.php`, `lead_pdf_address_maps_test.php`, `lead_pdf_teams_link_test.php` und `lead_sales_potential_test.php` mit ausführen. Keine neuen externen Runtime-Dienste, Secrets oder Cronjobs.

**Rückweg:** Vorherigen Code gemeinsam zurückspielen. Neue Spalte und `lead_pdf_*`-Einstellungen können in der Datenbank verbleiben; keine Datenlöschung für den Rollback erforderlich.


## Hauptkontakt in der Kundenakte anzeigen (14.09.2026)

`app/Views/customers/show.php` und `app/Views/customer-contacts/primary-badge.php` gemeinsam bereitstellen. Im Reiter Ansprechpartner erscheint die bestehende Kennzeichnung `is_primary` neben dem Namen als „Hauptkontakt“ mit Stern. Keine Datenänderung, neue Route oder Migration; Markierung weiterhin im vorhandenen Kontaktformular wartbar. Prüfungen: `php tests/customer_primary_contact_badge_test.php`, `php tests/customer_show_new_structure_test.php`.


## Adresskarten speichern und als PDF verwenden (14.09.2026)

**Lead-PDF mit Dokumenten:** `LeadPdfService` und `AddressMapSnapshotService` gemeinsam aktualisieren. Der kombinierte Export `/admin/leads/pdf-with-documents?id=…` fügt dem Lead zugeordnete Adresskarten nach den hochgeladenen PDF-Dokumenten an, einschließlich Kundenname und vollständiger Standortliste; auch ohne Uploads. Zusätzlich sind die Karten als einzelne PDF-Dateien eingebettet. Es gilt das beim separaten Kartenexport verwendete Angebotsbriefpapier, der eigentliche Bericht behält sein Berichtsbriefpapier. Keine neue Migration über die bestehende 320 hinaus. Gespeicherte Bilder werden verwendet, ohne Geocoding oder Kachelabruf. Bei fehlendem PNG/Briefpapier wird die betroffene Karte im bestehenden PDF-Fehlerablauf genannt. Temporäre Dateien `wenzel-lead-map-*` bleiben nur bis zur Ausgabe bestehen und werden auch bei Fehlern entfernt. Audit `lead.pdf_with_documents.created` enthält zusätzlich `appended_map_count`. Prüfung: `php tests/lead_pdf_address_maps_test.php` (optional Ausgabepfad als Argument), `php tests/lead_pdf_service_test.php`.

**Aktuelle Karte aktualisieren:** `AddressMapController`, `AddressMapSnapshotService`, Tool-View und `address-map.js?v=5` gemeinsam bereitstellen. Keine neue Migration. Eine geladene oder gerade gespeicherte Karte behält beim Bearbeiten, erneuten Verorten und Speichern ihre ID. „Neue Karte“ startet einen zusätzlichen Eintrag. Beim Wechsel zu einem anderen Kunden entsteht beim Speichern ebenfalls ein neuer Eintrag; eine bestehende Karte kann nicht zu einem fremden Kunden umgehängt werden. Name, Standorttabelle und PNG werden ersetzt; Erstellungsdatum und Ersteller bleiben erhalten, Speichervorgänge werden auditiert. Lead-/Angebotszuordnungen verwenden die aktualisierte Karte bei späterer Ausgabe, bereits erzeugte PDF-Dateien bleiben unverändert. Vor dem Speichern geänderter Rohdaten ist „Auf Karte anzeigen“ erforderlich. PDF vor dem Speichern verwendet die aktuellen verorteten Daten.

**Dateiaustausch:** Neues PNG wird unter einem neuen zufälligen Namen geschrieben, dann wird die Kartenzeile unter Datensatzsperre aktualisiert. Fehler rollen die Datenbank zurück und entfernen das neue PNG; das bisherige PNG bleibt erhalten. Nach Commit wird das alte PNG entfernt. Schlägt nur diese Bereinigung fehl, nennt das PHP-Log mit „Address map updated; old image cleanup required“ die alte Datei. Vor manueller Entfernung prüfen, dass kein `customer_address_maps.image_name` mehr darauf verweist. Regressionen zusätzlich: `php tests/address_map_update_test.php` und `node tests/address_map_browser_test.js`.

**Lead-Zuordnung:** Migration `320_lead_address_maps.sql` nach 319 ausführen. `LeadAddressMapService`, `LeadAddressMapController`, die Views unter `app/Views/leads/`, die aktualisierten Lead-/Kundenansichten, `AddressMapSnapshotService` und `app/Http/routes.php` gemeinsam bereitstellen. Vor Migration bleibt die Leadansicht lesbar; Zuordnungen benötigen die neue Tabelle. Keine neuen Cronjobs oder externen Dienste. Zuordnung unter Kunde → Dokumente → Adresskarten → Lead zuordnen oder direkt unter Lead → Dokumente. Nur Karten desselben Kunden sind auswählbar; Benutzer benötigen `customers.edit` zusätzlich zu `customers.view`. Die Karte wird inklusive Rohdatentabelle verknüpft; ausdrücklich gespeicherte Änderungen derselben Karte erscheinen auch im Lead. Der PDF-Button exportiert die einzelne Karte mit Briefpapier und Kundenname. Zugeordnete Karten werden im Export „PDF mit Dokumenten“ angehängt; der einfache Leadbericht bleibt unverändert.

**Löschschutz für Leads:** Auch Verwendungen in Leads sperren die dauerhafte Kartenlöschung. Zuerst im Lead unter Dokumente „Zuordnung entfernen“ ausführen. Gelöschte Leads behalten ihre Verwendungen für die Historie und sperren damit weiterhin die Kartenlöschung. Die Relationstabelle zusammen mit den Karten-Tabellen und dem privaten PNG-Ordner sichern.

**Karten löschen:** `AddressMapSnapshotService`, `AddressMapController`, `app/Views/customers/address-maps.php` und `app/Http/routes.php` gemeinsam aktualisieren. Keine neue Migration. Mit `customers.edit` unter Kunde → Dokumente → Adresskarten löschen; ohne diese Berechtigung bleiben Öffnen/PDF verfügbar. Verwendete Karten müssen zunächst aus den Angeboten entfernt werden, wobei deren bestehende Bearbeitungssperren gelten. Die Aktion löscht Karte und Rohdaten dauerhaft; Wiederherstellung nur aus Datensicherung.

Dateisystem und Datenbank werden über temporäres Umbenennen gekoppelt. Bei einem Datenbankfehler wird das PNG zurückbenannt. Nach Prozessabbruch oder einem protokollierten Bereinigungsfehler können `*.png.delete-*` in `storage/customer_address_maps` verbleiben: anhand des PNG-Namens in `customer_address_maps.image_name` prüfen; bei vorhandenem Datensatz und fehlendem Original das PNG zurückbenennen, bei endgültig gelöschtem Datensatz den Rest entfernen. Nicht pauschal löschen. Tests: erweiterter `address_map_snapshot_test.php` und `customer_address_map_delete_browser_test.js`.

**Ergänzung Rohdaten und Kundenname:** `AddressMapSnapshotService`, `AddressMapController`, Tool-View und `address-map.js?v=4` gemeinsam bereitstellen. Keine zusätzliche Migration: In `rows_json` werden neue Stände als Objekt `{version:2, rows:[…], source:{text, default_country}}` gespeichert. Der neue Leser verarbeitet auch bisherige Zeilenlisten und rekonstruiert daraus eine bearbeitbare TSV-Tabelle. Alte Programmstände ohne diesen Leser dürfen nicht auf neue Kartenstände zurückgerollt werden; den neuen Snapshot-Service auch für den Angebots-PDF-Prozess mitführen. Die bestehenden Sicherungen von Tabelle und privater PNG-Ablage enthalten damit auch die Rohdaten.

Karte laden → Tabelle bearbeiten → „Auf Karte anzeigen“ → als neuen Stand beim Kunden speichern. Originale Extra-Spalten bleiben bei neu gespeicherten Rohdaten erhalten; bei alten Karten können nur die damals gespeicherten Standortfelder rekonstruiert werden. Kundenadressen werden als bearbeitbare Kopie bereitgestellt, ohne Stammdaten zu verändern. Bis zur erneuten Verortung sind PDF und Speichern nach Eingabeänderungen deaktiviert. Beim direkten PDF-Export genügt die Kundenauswahl für den Andruck des Kundennamens; gespeicherte Karten behalten ihren zugeordneten Kunden.

**Ergänzung Dokumentenreiter:** `CustomerShowService`, `app/Views/customers/show.php`, neue `app/Views/customers/address-maps.php`, `address-map.js?v=3` und Tool-View gemeinsam aktualisieren. Bereits gespeicherte Karten werden nun unter Kunde → Dokumente angezeigt und im Zähler berücksichtigt; kein erneutes Speichern und keine weitere Migration erforderlich. Nach dem Speichern/Laden führt ein Link direkt zum Dokumentenreiter. PDF wird aus dem gespeicherten Kartenstand über den vorhandenen geschützten Export erzeugt. Tests zusätzlich: `customer_show_new_structure_test.php` und die erweiterten Snapshot-/Browserregressionen.

Vor Aktivierung Migration `_database/migrations/319_customer_address_maps.sql` ausführen. Sie legt `customer_address_maps` und `offer_address_maps` an, ohne Stammdaten zu verändern. Gemeinsam deployen: neue `AddressMapSnapshotService`, `AddressMapImageService`, `AddressMapPdfService`, `OfferAddressMapController`; erweiterte `AddressMapController`, `AddressMapService`, `OfferDocumentService`, `OfferPdfGenerationService`; Tool-/PDF-/Angebotsdokument-Views, Kundenansicht, Routen, `address-map.js?v=2` und `address-map.css?v=3`. Ohne Migration bleiben Vorschau und direkter PDF-Export nutzbar; Speicherung meldet die fehlende Migration, die Angebotsauswahl bleibt ausgeblendet.

Zusätzlich GD und mPDF bereitstellen; cURL und bestehende Kachelkonfiguration `intermodal_tile_url` bleiben erforderlich. Die bestehende Kachelablage unter `IntermodalMapService::pdfMapStorageRoot()/tiles` muss beschreibbar sein. Externe Kacheln werden nur beim direkten Export bzw. Erstellen einer gespeicherten Karte benötigt. Alle Kacheln des Ausschnitts müssen gültig sein; bei Ausfall wird ein verständlicher Fehler angezeigt. Keine neuen externen Runtime-URLs. Die erste Kartenerstellung kann durch den Kachelabruf länger dauern, gespeicherte Karten werden ohne erneuten Abruf ausgegeben.

Das zentrale Angebotsbriefpapier des Standardunternehmens (ersatzweise Branding-Asset `offer_letterhead_pdf`) muss vorhanden sein. Fehlt es, fordert der PDF-Export zur Einrichtung auf. Im Angebots-PDF gilt das Briefpapier des jeweiligen Angebots; dessen bestehende Einstellungen bleiben maßgeblich. Montserrat-Schriften liegen in `storage/fonts/montserrat`; Seitenränder und Grundschrift stammen aus den zentralen PDF-Einstellungen.

Private Ablage `storage/customer_address_maps` mit PHP-Schreibrechten (Verzeichnis 0770, PNG 0660). **Diesen Ordner zusammen mit beiden neuen Tabellen sichern und wiederherstellen**; er ist fachlicher Bestand und kein löschbarer Cache. Keine direkte Webfreigabe einrichten. Eine Karte besteht aus einer gespeicherten Standorttabelle und ihrem Bild; erneutes Speichern aktualisiert denselben Eintrag. „Neue Karte“ legt einen zusätzlichen Eintrag an. Wird eine Karte aus einem Angebot entfernt, bleibt die Kundenkarte erhalten. Änderungen an Kundenadressen ändern bestehende Karten nicht. Es werden keine Kundenadressen oder Standortnamen an den Kacheldienst geschickt, nur die angefragten Kartenausschnitte.

Benutzung: optionale Excel-Spalte „Name des Standortes“, Liste verorten, Kartenname vergeben; „PDF“ lädt die gesamte Karte einschließlich Standortliste herunter. Zum Speichern Kunden per Livesuche auswählen. Gespeicherte Karten stehen im Tool und im Kundenreiter „Adressen“ zur Verfügung. Unter Angebot → Dokumente → Adresskarten im Angebots-PDF auswählen. Nur Karten des Angebotskunden können neu zugeordnet werden; gesperrte Angebote müssen über den bestehenden Ablauf entsperrt werden. Beim Speichern und Exportieren gelten alle ermittelten Zeilen, nicht lediglich der aktuelle Länder-/Ergebnisfilter.

Regressionen: `php tests/address_map_test.php`, `php tests/address_map_snapshot_test.php`, `php tests/address_map_pdf_test.php`, `node tests/address_map_browser_test.js`, `php tests/offer_pdf_generation_service_test.php`, `php tests/offer_pdf_generation_renderer_test.php`, `php tests/offer_pdf_attachment_service_test.php`, `php tests/monolith_growth_guard_test.php`. PDF-Prüfmuster optional über zweiten Parameter des Snapshot-Tests; `ADDRESS_MAP_REAL_TILES=1` prüft öffentliche Testorte mit echten Kacheln. Produktives Briefpapier nach Bereitstellung zusätzlich mit den eigenen Seitenrändern abnehmen.

## Adresskarte (14.09.2026)

Marker-Anzeige korrigiert: `public/assets/admin/address-map.css` und `app/Views/tools/address-map.php` gemeinsam aktualisieren (CSS-Version 2). Eine gezielte Ausnahme verhindert, dass globale Responsive-Styles die Leaflet-Zeichenfläche auf 0 Pixel Breite reduzieren. Bereits eingefügte Listen vor dem Neuladen sichern und danach erneut „Auf Karte anzeigen“ ausführen. Die PLZ-Cachedateien müssen dafür nicht gelöscht werden.

Gemeinsam bereitstellen: `AddressMapController`, `AddressMapService`, `PostalMapService`, vorhandener gemeinsamer `CustomerLiveSearchService`, `app/Views/tools/address-map.php`, `public/assets/admin/address-map.js`/`.css`, gemeinsame `offer-create-livesearch.css`, deklarative Routen und Menüänderung in `app/Admin/Layout.php`. Lokale Leaflet-Dateien unter `public/vendor/leaflet` müssen vorhanden sein. Zugriff mit `customers.view`; keine zusätzliche Migration.

PHP benötigt cURL, ZipArchive und mbstring. Die optionale Intl-Erweiterung ergänzt weltweite deutsche/englische Ländernamen und Länderoptionen aus ICU; ISO2-Codes und die vorhandenen zentralen Länder-Aliasse funktionieren auch ohne Intl. Der PHP-Benutzer benötigt Schreibrechte auf `storage/cache/address-map` beziehungsweise auf den übergeordneten Ordner für die Erstanlage. HTTPS-Egress zu `download.geonames.org` erlauben. Pro angefordertem Land wird einmal die öffentliche `{ISO2}.zip` geladen (5 Sekunden Verbindungs-, 25 Sekunden Gesamttimeout; maximal 32 MB komprimiert/128 MB entpackt). Nur der erwartete `{ISO2}.txt`-Eintrag wird gelesen, keine Pfade aus Archiven extrahiert. Vorhandene TXT-Dateien können auch administrativ aus GeoNames-Länderdumps bereitgestellt werden.

Cachedateien bleiben bis zur bewussten Aktualisierung verfügbar. Zur Aktualisierung eine neue geprüfte TXT-Datei atomar ersetzen oder die betreffende TXT-Datei entfernen; der nächste Lauf lädt sie erneut. Nach fehlgeschlagenem HTTP-Download verhindert `{ISO2}.failed` eine Stunde lang wiederholte Zugriffe; nach Behebung kann die Markierungsdatei entfernt werden. Lockdateien dürfen bestehen bleiben. Der Cache enthält öffentliche Ortsdaten und kann neu aufgebaut werden; kein notwendiger Bestandteil einer fachlichen Datensicherung.

Kachelquelle bleibt über `intermodal_tile_url` wartbar. Keine Adressdaten werden an GeoNames gesendet; der Browser lädt Kartenausschnitte vom konfigurierten Kacheldienst. Die Kartenposition ist ausdrücklich nur eine PLZ-/Ortsnäherung. Nicht alle Länder/PLZ sind verfügbar; insbesondere GB/CA/NL enthalten im verwendeten Standarddump nur PLZ-Bezirke. Quelle und Lizenznachweis werden auf der Seite angezeigt.

Abnahme: gemischte Liste `PLZ / Ort / Land` mit Österreich und Deutschland, leere Land-Zelle mit AT-Vorgabe, Konflikt bei PLZ/Ort, mehrfach identische Position und Kunde mit mehr als 60 Nebenadressen prüfen. Tests: `php tests/address_map_test.php`, `node tests/address_map_browser_test.js`, Architekturprüfung. Eine laufende Verarbeitung kann nach dem aktuellen Land gestoppt werden; zum Wiederholen erneut starten. Das Schließen der Seite beendet die weitere Länderverarbeitung, bereits geladene Länderdaten bleiben im Cache.

## Portal-Livesuche entsprechend Angebotsanlage (14.09.2026)

Gemeinsam bereitstellen: `app/Services/CustomerLiveSearchService.php`, `OfferLookupService.php`, `TenderPortalService.php`, `app/Http/Controller/TenderPortalController.php`, `app/Views/tenders/portals/index.php` sowie `public/assets/admin/offer-create-livesearch.css`, `tender-portals.css` und `tender-portals.js`. Keine zusätzliche Migration. Der gemeinsame Service muss auch für den bestehenden Angebots-Suchendpunkt verfügbar sein. Bereits geöffnete Portalseiten nach Sicherung ungespeicherter Eingaben neu laden.

Abnahme: Firmenname, Kundennummer oder Ort suchen; Treffer zeigt Firmenname und Zusatzinformationen. Nach Auswahl erscheint die Auswahlkarte mit Link zum Kundenstamm und Entfernen-Aktion. Portal lässt sich nur mit ausgewählter Kunden-ID speichern. Regressionen: `customer_live_search_test.php`, `tender_portal_test.php`, `offer_lookup_new_structure_test.php` und `tender_portal_browser_test.js`. Die folgenden Angaben zum reinen Raster-Fix vom 11.09. sind durch dieses Paket erweitert.

## Ausschreibungsportale und Intermodal-Transportgrafik (11.09.2026)

Korrektur Kundenauswahl: `app/Views/tenders/portals/index.php` enthält den Raster-Fix gegen überlagerte Suchtreffer. Keine zusätzliche Migration und kein Asset-Update nötig. Bereits geöffnete Formulare nach Sicherung ungespeicherter Eingaben neu laden. Abnahme: Kunde suchen, Treffer mit der Maus auswählen, „Kunde ausgewählt.“ kontrollieren; ebenfalls mobil prüfen.

Vor Freigabe der Portalliste Migration `_database/migrations/318_tender_portals.sql` ausführen. Ohne Tabelle zeigt die Portalliste einen Migrationshinweis; das Dashboard bleibt funktionsfähig. Gemeinsam bereitstellen: `TenderPortalService`, `TenderPortalReminderService`, `TenderPortalController`, `TenderCredentialService`, neue Views unter `tenders/portals`, `tender-portals.js`, `app/Http/routes.php`, `SystemCronController`, `DashboardController`, Dashboard-/Ausschreibungs-Views, `app/Admin/Layout.php` und `UserNotificationPreferenceService`.

Seit der automatischen Portalübernahme zusätzlich `TenderWriteService` und `TenderRenderer` gemeinsam mit `TenderPortalService` ausliefern. Migration 318 bleibt Voraussetzung, keine neue Migration. Beim Speichern einer Ausschreibung mit Link wird ein fehlender Portalzugang einschließlich verschlüsselter Zugangsdaten ergänzt; bestehende Portale bleiben unverändert. Ohne Portaltabelle wird dieser Speichervorgang mit einem Hinweis auf Migration 318 vollständig zurückgerollt. Ausschreibungen ohne Link bleiben speicherbar. Kein Massenimport beim Deployment; vorhandene Ausschreibungen werden beim nächsten Speichern berücksichtigt. Regression: `php tests/tender_portal_registration_test.php`, `php tests/tender_category_write_test.php` und `php tests/tender_portal_test.php`.

Cron `/cron/tender-portal-reminders` alle 15 Minuten über den vorhandenen System-Cron-Schlüssel aufrufen (Bearer-Header oder `X-Cron-Key`, nicht im URL-Querystring). Der Endpunkt verweigert fehlende/falsche Schlüssel. Maximal 50 fällige Portale pro Aufruf; fehlende Migration wird im Ergebnis ausgewiesen. Die Webserver-Zeitzone ist für Fälligkeit und bestätigte Logins maßgeblich (Betrieb: Europe/Vienna). Versand setzt einen funktionierenden System-Mailtransport und einen aktiven zuständigen Benutzer mit E-Mail-Adresse voraus. Portal-Verantwortliche benötigen `tenders.view`, zur Bestätigung `tenders.edit`. Weitere Betriebsdetails unter `04-betrieb-und-backup.md`.

Für die Intermodal-Grafik gemeinsam bereitstellen: `IntermodalRenderer`, `IntermodalTransportDiagramRenderer`, `IntermodalDiagramAssetService`, `app/Views/intermodal/transport-diagram-pdf.php`, `app/Views/settings/intermodal-icons.php`, beide geänderten Design-/Intermodal-Einstellungsviews, `DesignSettingsController` sowie `public/assets/pdf/intermodal/truck.svg` und `train.svg`. Die gebündelten Dateien müssen im Deployment enthalten sein. Bestehende `branding_assets` werden verwendet; keine weitere Migration. Icon-Uploads liegen über den bestehenden Uploadweg in `storage/branding/destination-icons` und gehören in das Backup. Die Ansprechpartner-Aktion wird mit `app/Views/customer-contacts/index.php` ausgeliefert.

Relevante Tests: `tender_portal_test.php`, `tender_portal_reminder_test.php`, `customer_contact_create_button_test.php`, `intermodal_diagram_icons_test.php`, `intermodal_transport_diagram_test.php`, `intermodal_quick_entry_test.php`, `monolith_growth_guard_test.php` sowie die Playwright-Tests `tender_portal_browser_test.js`, `intermodal_diagram_settings_browser_test.js` und `intermodal_fixed_browser_test.js`. Das Prüfmuster `output/pdf/intermodal-transportablauf.pdf` enthält ausschließlich Beispieldaten. Keine produktive Bereitstellung in diesem Arbeitsschritt.

## Pflichtanrede bei Ansprechpartner-Anlage (11.09.2026)

Gemeinsam ausliefern: `app/Services/OfferCustomerContactCreateService.php`, `app/Views/offers/customer-contact-create.php`, `app/Views/customer-contacts/index.php` und `public/assets/admin/offer-contact-signature-parser.js` (Asset-Version 2). Die Anrede ist auch nach Signatur-/Texterkennung auszuwählen, wenn sie nicht erkannt wurde. Fehlende oder ungültige Anreden verhindern die Neuanlage; vorhandene Kontakte werden nicht nachträglich verändert. Keine Datenmigration oder neue Berechtigung erforderlich.

Prüfung: `php tests/offer_required_customer_contact_test.php` und `node tests/offer_customer_contact_browser_test.js` (Playwright/Chromium). Im Browser eine Signatur ohne Anrede übernehmen: Speichern muss bis zur Anredenauswahl blockiert sein; eine manuelle Auswahl bleibt bei erneuter Texterkennung ohne Anrede erhalten.

## Aktuell: Intermodal mit identischer FTL-Eingabemaske (11.09.2026)

Diese Vereinfachung ersetzt die nachfolgenden früheren Beschreibungen der Intermodal-Eingabemaske: vollständige gemeinsame FTL-Maske, zusätzlich Start-/Zielterminal pro Relation. Mehrere Relationen werden direkt im Baustein erfasst. Keine Karte, keine Verbindungsauswahl, kein Routing/Geocoding und keine Prüfung einer durchgehenden Bahnstrecke beim Eingeben oder Speichern. Es genügt, dass die beiden unterschiedlichen Terminals vorhanden und aktiv sind; bestehende archivierte Zuordnungen können beibehalten werden.

Gemeinsam bereitstellen: `app/Services/IntermodalQuickEntryService.php`, `IntermodalBlockService.php`, `IntermodalRenderer.php`, `SpotPriceRequestRenderer.php`, `app/Http/Controller/OfferController.php`, `app/Views/offers/block-edit.php`, `app/Views/intermodal/form.php`, `intermodal/terminal-fields.php` und `intermodal/terminals-pdf.php`. Die vorhandenen FTL-Normalisierungs-/PDF-Services einschließlich `IntermodalFtlService` bleiben erforderlich. Keine neue JavaScript-Datei: das Formular nutzt das vorhandene FTL-Skript. `intermodal-form.js` und die vorherigen eigenen FTL-Teilviews werden in diesem Ablauf nicht mehr eingebunden.

Bestandsdaten werden ohne Datenmigration zur FTL-Relation vorbelegt. Beim Speichern werden die Relationen und Terminal-Snapshots separat gespeichert; historische Streckenwerte bleiben für eine spätere Weiterarbeit erhalten. PDF/Text verwenden bei `entry_mode=ftl_terminals` nur FTL-Daten und die ausgewählten Terminals, auch wenn ältere Kartenwerte vorhanden sind. Kundenadressen werden bei Bedarf über die bestehende FTL-Auswahl geladen.

Prüfungen: `php tests/intermodal_quick_entry_test.php`, `php tests/intermodal_customer_addresses_test.php`, `php tests/spot_price_request_service_smoke_test.php`, `php tests/offer_freight_spot_service_test.php`, `php tests/monolith_growth_guard_test.php`, `node tests/intermodal_fixed_browser_test.js` und `node tests/offer_block_design_browser_test.js` (Playwright/Chromium). Keine produktive Bereitstellung oder Änderung produktiver Angebote durch diesen Arbeitsschritt.

## FTL intermodal (11.09.2026)

Ein Intermodal-Baustein entspricht einer FTL-Relation mit einem gespeicherten Bahnabschnitt. Anzahl, Trailer, Beladung, Optionen, Zeitraum und Positionspreis werden wie bei FTL erfasst. Zusätzliche Abhol- und Zustellstellen liegen jeweils vor bzw. nach dem Bahnabschnitt; maximal 20 zusätzliche Adressen je Seite. Für weitere eigenständige Relationen einen weiteren Intermodal-Baustein anlegen. Kundenadressübernahmen befüllen weiterhin die erste Adresse der jeweiligen Seite.

Gemeinsam bereitstellen: `IntermodalFtlService.php`, `IntermodalBlockService.php`, `IntermodalMapService.php`, `IntermodalRenderer.php`, `IntermodalOfferService.php`, `OfferBlockEditorRegistry.php` unter `app/Services/`, `app/Views/OfferFreightSpotRenderer.php`, die Views `intermodal/form.php`, `intermodal/ftl-fields.php`, `intermodal/additional-stop.php` und `public/assets/admin/intermodal-form.js` (Version 4). Die zuvor ergänzte `IntermodalConnectionSelectionService.php` gehört ebenfalls zur Bereitstellung. Keine Migration oder neue externe Quelle. Bestehende Angebotsfassungen werden erst beim regulären Speichern um die FTL-Werte erweitert; die gespeicherte Bahngeometrie bleibt erhalten, sofern keine neue Verbindung oder Aktualisierung gewählt wird.

Die PDF-Ausgabe nutzt den FTL-Renderer einschließlich Anzahl × Positionspreis. Einzelpreis und Gesamtpreis können unabhängig ausgeblendet werden. Straßenadressen werden beim Speichern verortet; fehlgeschlagene Verortung einer geänderten Adresse entfernt deren alte Kartenposition. Regression: `php tests/intermodal_ftl_test.php`, `php tests/intermodal_customer_addresses_test.php`, `php tests/offer_freight_spot_service_test.php`, `php tests/offer_freight_spot_pdf_dimensions_position_test.php`, `node tests/intermodal_fixed_browser_test.js`, `node tests/offer_block_design_browser_test.js` (Playwright/Chromium).

## Intermodal: Start- und Zielterminal statt zusätzlicher Verbindungsauswahl (11.09.2026)

`app/Services/IntermodalConnectionSelectionService.php`, `app/Services/IntermodalBlockService.php`, `app/Views/intermodal/form.php` und `public/assets/admin/intermodal-form.js` gemeinsam bereitstellen (JavaScript-Version 3). Keine Migration. Start und Ziel stammen aus verwendbaren Katalogverbindungen sowie der gespeicherten Angebotsfassung. Ein eindeutiges Paar wird lokal im Browser und erneut beim Speichern aufgelöst; bei mehreren Verläufen ist eine ausdrückliche Auswahl erforderlich. Bestehende Angebotsfassungen werden nicht unbemerkt aktualisiert.

Fehlt eine Verbindung, zunächst unter Einstellungen → Intermodal eine durchgehende, aktive Verbindung aus funktionalen/geprüften Abschnitten pflegen bzw. die vorhandene Sammelaktion ausführen. Im Angebotsformular findet keine externe Streckensuche und keine automatische Kataloganlage statt. Tests: `php tests/intermodal_fixed_connections_test.php`, `php tests/intermodal_customer_addresses_test.php`, `node tests/intermodal_fixed_browser_test.js` und `node tests/offer_block_design_browser_test.js` (Playwright/Chromium).

## Kundenadresse für Intermodal-Start und -Ziel (11.09.2026)

`app/Http/Controller/OfferController.php`, `app/Services/IntermodalRenderer.php`, `app/Views/offers/block-edit.php`, `app/Views/intermodal/form.php` und `public/assets/admin/intermodal-form.js` gemeinsam bereitstellen. Die View bindet JavaScript-Version 2 ein. Keine Migration. Die Auswahl nutzt die vorhandene Adressabfrage des Angebotskunden (maximal 60 Haupt-/Zusatzadressen); bei fehlenden Adressen im Kundenstamm bleiben die Übernahmebuttons deaktiviert. Manuelle Eingabe und externe Adresssuche stehen weiter zur Verfügung.

Start und Ziel getrennt auswählen und übernehmen, danach regulär speichern. Kundenstammdaten werden dadurch nicht geändert. Tests: `php tests/intermodal_customer_addresses_test.php`, `node tests/intermodal_fixed_browser_test.js`, `node tests/offer_block_design_browser_test.js` (Playwright/Chromium).

## Alle Bahnverbindungen aus Abschnitten (11.09.2026)

`app/Services/IntermodalConnectionGenerationService.php`, `app/Http/Controller/IntermodalSettingsController.php` und `app/Views/settings/intermodal.php` gemeinsam bereitstellen. Keine Migration, Cronänderung oder neue externe Quelle. Unter Einstellungen → Intermodal → Bahnverbindungen erstellt „Alle Bahnverbindungen erstellen“ alle aktuell verwendbaren gerichteten Folgen. Erneutes Ausführen ergänzt nur fehlende Folgen; manuell deaktivierte Verbindungen bleiben deaktiviert. Der Lauf benötigt die bestehende Berechtigung `offers.templates` und einen gültigen CSRF-Token.

Ergebnis zeigt neue/vorhandene Folgen, verwendbare/ausgeschlossene Abschnitte und Terminals mit nicht anschließenden Gleisen. Solche Übergänge erst im Abschnittskatalog fachlich korrigieren; die Automatik erzeugt keine Verbindungsgeraden. Das bestehende Limit von 30 Abschnitten je Verbindung bleibt bestehen. Bei mehr als 10.000 möglichen Verbindungen, 50.000 Suchschritten oder zehn Sekunden Planung erfolgt keine Teilanlage. MySQL benötigt `GET_LOCK`/`RELEASE_LOCK`; parallele Läufe werden abgewehrt, Schreibfehler rollen den kompletten Lauf zurück. Angebotsfassungen bleiben unverändert.

Tests: `php tests/intermodal_connection_generation_test.php`, `php tests/intermodal_fixed_connections_test.php`, `node tests/intermodal_fixed_browser_test.js` (Playwright/Chromium). Bereits vor Bereitstellung wurden am 11.09.2026 elf derzeit gültige Verbindungen über die bestehende Live-Maske gespeichert. Vier zusätzliche Folgen nach Poznań benötigen zunächst einen durchgehenden Anschluss der beiden Abschnitte in Wola.

## Layout der Angebotsbaustein-Bearbeitung (11.09.2026)

`app/Views/offers/block-edit.php`, `app/Views/intermodal/form.php`, `app/Views/settings/design-patterns.php` und `public/assets/design-system/wc-design-system.css` gemeinsam bereitstellen. Die zentrale CSS-Datei erhält automatisch eine Version über ihre Änderungszeit. Keine Migration oder Datenänderung. Nach Bereitstellung den Baustein-Editor neu laden; Navigation, einklappbare Zusatzbereiche, lange Feldlabels und Speicherfarben kontrollieren. Die fünf Speicheraktionen und alle fachlichen Felder behalten ihre Bedeutung.

Lokale Regressionen: `php tests/offer_block_edit_priority_layout_test.php`, `php tests/offer_block_edit_new_structure_test.php`, `node tests/offer_block_design_browser_test.js` und `node tests/intermodal_fixed_browser_test.js` (Playwright mit Chromium; optional `PLAYWRIGHT_CHROMIUM_EXECUTABLE`). Der neue Browsertest verwendet ausschließlich lokale Fixtures, prüft 1440/1024/768/390 px und fängt sämtliche Netzaufrufe einschließlich Formularübermittlung ab. Design-Raster und Muster sind in `_docs/grafik-und-designregeln.md` dokumentiert. Der globale Grafik-Scan meldet weiterhin bestehende Legacy-Risikosignale; diese Änderung ist keine repositoryweite Bereinigung.

## Schienennetz-Overlay in der Streckenvorschau

Keine Migration. View und `intermodal-settings.js?v=7` gemeinsam ausliefern. Die Streckenvorschau im Abschnitts-Editor legt das OpenRailwayMap-Netz (`standard`) über den Verlauf, damit dieser am tatsächlichen Gleis ermittelt und geprüft wird. Standard-URL `https://tiles.openrailwaymap.org/standard/{z}/{x}/{y}.png` – die Kacheln lädt der Browser des Bearbeiters. OpenRailwayMap gestattet die öffentlichen Kacheln nur für kleine, nicht kommerzielle Nutzung; für den regulären Betrieb einen eigenen Kachelserver aufsetzen und `intermodal_railway_overlay_url` in `offer_settings` darauf zeigen lassen. Leerer Wert schaltet das Overlay ab. Attribution wird in der Karte angezeigt. Kein Routing, kein Datenimport aus OpenRailwayMap.

## Automatische Abschnittsermittlung

**Werndorf–Batajnica:** `IntermodalMapService.php`, `app/data/intermodal-rail-lines.json` und `app/data/intermodal-werndorf-batajnica.sources.json` gemeinsam bereitstellen. Der Service erkennt bekannte Terminalanschlüsse direkt und filtert räumlich entfernte Vorlagen früh, damit der größere Katalog die Suche nicht ausbremst. Keine zusätzliche Migration oder Stammdatenänderung. Unter „Werndorf <> Batajnica“ **AUT * Werndorf → SRB * Batajnica** auswählen und „Strecke automatisch ermitteln“ ausführen. Beide Richtungen verwenden die lokale vollständige Vorlage mit 6.228 Gleispunkten. Nach fachlicher Kontrolle ausdrücklich speichern, gegebenenfalls als „Funktional“; der Netzvorschlag ist noch kein geprüfter betrieblicher Zuglauf. Bestehende Angebotsfassungen bei Bedarf ausdrücklich aktualisieren. Test: `php tests/intermodal_werndorf_batajnica_test.php`.

**Wola–Poznań:** `IntermodalMapService.php`, `app/data/intermodal-rail-lines.json` sowie `intermodal-wola-poznan.sources.json` und die aktualisierte `intermodal-wien-wola.sources.json` gemeinsam bereitstellen. Keine zusätzliche Migration. Die neue Vorlage berücksichtigt die vom Benutzer geänderten Positionen Wola `51.5792461,19.0074081` und Poznań `52.3707231,16.9818773`; Stammdaten werden nicht überschrieben. Wien–Wola wurde bis zum selben neuen Wola-Gleisknoten verlängert. Beide Abschnitte erneut automatisch ermitteln und nach Kontrolle speichern, damit die neue Gleisverbindung in Bahnverbindungen verwendet wird. Vorlagen mit `terminal_positions` behalten für diese exakten Positionen ihren gemeinsamen Gleisendpunkt; bei späteren Änderungen greift wieder die normale Projektion. Vorhandene Angebotsfassungen bewusst aktualisieren. Tests: `php tests/intermodal_wola_poznan_test.php`, `php tests/intermodal_wien_wola_test.php`, `php tests/intermodal_overpass_request_test.php`.

**Wiencont–Zduńska Wola:** Migration `317_intermodal_wiencont_current_position.sql` nach 316 ausführen; `app/data/intermodal-rail-lines.json` und `app/data/intermodal-wien-wola.sources.json` gemeinsam bereitstellen. Die im Live-Katalog beobachtete Kombination „aut_wiencont / AT / Hafenstraße 8/10 / 48.1369980,16.3687256“ wird gezielt auf die bestätigte Wiencont-Position `48.181337,16.467182` korrigiert. Migration 315 deckte dieses zweite falsche Koordinatenpaar nicht ab. Abweichende spätere Positionen oder andere Adressen bleiben erhalten. Betroffene Wiener Abschnitte werden ungeprüft und erhalten eine neue Revision; deshalb auch Wels–Wien erneut kontrollieren. Vorhandene Angebotsfassungen werden nicht verändert. Unter „Wien <> Wola“ die automatische Ermittlung erneut ausführen: Beide Richtungen verwenden die lokale vollständige Vorlage, auch bei gespeichertem Overpass-Fehler. Nach Kontrolle ausdrücklich speichern und gegebenenfalls „Funktional“ wählen. Tests: `php tests/intermodal_wiencont_current_migration_test.php` und `php tests/intermodal_wien_wola_test.php`.

**Duisburg–Wels:** Die korrigierte `app/data/intermodal-rail-lines.json` und `app/data/intermodal-duisburg-wels.sources.json` gemeinsam bereitstellen. Unter dem vorhandenen Abschnitt „Duisburg <> Wels“ mit **DEU * Duisburg → AUT * Wels** erneut „Strecke automatisch ermitteln“ wählen. Die Vorlage verwendet jetzt die Terminalgleise statt des Hauptbahnhofs als Anfang und ersetzt die drei großen Lücken ab Nürnberg. Beide Richtungen benötigen keinen Kartendienst; ein noch frischer Overpass-Fehlercache verhindert die lokale Ermittlung nicht. Verlauf kontrollieren, bei passender Geometrie mit Status „Funktional“ speichern. Eine Bestätigung des tatsächlich betriebenen Zuglaufs ist weiterhin die Voraussetzung für „Geprüft“. Bestehende Angebotsfassungen bei Bedarf ausdrücklich aktualisieren; keine Datenbankmigration oder Terminaländerung erforderlich. Test: `php tests/intermodal_duisburg_wels_test.php`.

Nach den Migrationen bis einschließlich 316 `IntermodalRouteProposalService.php` und `IntermodalCatalogRouteService.php` zusammen mit den aktualisierten Intermodal-Services, dem Settings-Controller, der View und `intermodal-settings.js?v=7` bereitstellen. Keine weitere Datenmigration nötig. PHP benötigt Schreibrechte auf `storage/generated/intermodal-maps/proposals` für den 24-Stunden-Erfolgscache, den 120-Sekunden-Fehlercache und nicht blockierende Anfragelocks. Unter Einstellungen → Intermodal „Strecke automatisch ermitteln“ testen: Originalterminal und angenäherte Gleisposition mit Koordinaten/Abstand vergleichen. Für Suche, Speicherung und Verwendung gilt dieselbe 3-km-Grenze. Neue Vorschläge bleiben ungeprüft; mit „Funktional“ sind sie bereits verwendbar. Vorhandene Angebote werden nicht automatisch aktualisiert. Alte Vorschlags-/Gleiscaches werden durch neue Schlüssel (`terminal-proposal-v2-real-rail` bzw. `continuous-rail-v7`) ausgeschlossen, damit früher ergänzte gerade Terminal-Zubringer nicht zurückkehren. Bereits gespeicherte Abschnitte mit solchen Zubringern ausdrücklich neu ermitteln und speichern; betroffene Angebotsfassungen bewusst aktualisieren.

## Intermodal-Bahn-Router (optional, standardmäßig aus)

Keine Migration. `intermodal_rail_router_url` ist ab Werk **leer**: der öffentliche Dienst `signal.eu.org` ist unzuverlässig erreichbar, daher wird der Streckenverlauf über das OpenStreetMap-/OpenRailwayMap-Schienennetz (Bahnnetz-Suche) ermittelt und über das Overlay geprüft. Ohne konfigurierten Router entfällt die Schaltfläche „Verlauf über Bahn-Router laden“; „Strecke automatisch ermitteln“ und die Netzsuche funktionieren normal. Wird ein zweites Verfahren gewünscht, in `offer_settings` `intermodal_rail_router_url` (und optional `intermodal_rail_router_profile`) auf eine **eigene** OSRM-Rail-/OpenRailRouting-Instanz setzen; dann muss ausgehendes HTTPS/cURL dorthin erreichbar sein. Test: `php tests/intermodal_rail_router_test.php`.

Die Ermittlung besitzt ein gemeinsames Budget von höchstens 10 Sekunden für externe Abfragen und Netzberechnung, im Browser 13 Sekunden mit Abbrechen-Funktion. HTTP-Antworten sind auf 8 MiB begrenzt, bei knappem PHP-Speicher weiter reduziert. Graph-Caps bleiben höchstens 40.000 Ways / 60.000 Knoten / 500.000 Suchschritte; verfügbare Speicherkapazität und verbleibende Zeit begrenzen sie zusätzlich. PHP-Speicher- und Laufzeitlimits werden nicht angehoben. Gespeicherte passende Abschnitte, physisch anschließende Ketten und vollständige Vorlagen benötigen keine externe Anfrage. Bei fehlenden Netzdaten oder nicht erreichbarem Dienst wird keine Ersatzgerade erzeugt. Für Strecken außerhalb dieser lokalen Daten hängt der erste neue Verlauf weiterhin von der Verfügbarkeit des konfigurierten Kartendienstes ab.

## Intermodal-Abschnittsstatus (Migration 316)

`316_intermodal_segment_status.sql` nach 314 und 315 ausführen, bevor die neuen Statusmasken bereitgestellt werden. Bisher geprüfte Abschnitte werden „Geprüft“, alle anderen „Ungeprüft“. „Funktional“ wird ausdrücklich im Abschnitt gewählt und erlaubt bereits die Verwendung in Angeboten. Wiederholtes Ausführen der Migration erhält zwischenzeitliche Entscheidungen. Die Anwendung benötigt die neue Spalte `status`; `is_verified` wird nur für bestehende Rückwärtsleser mitgeschrieben. Bei Code-Rollback bleiben funktionale Abschnitte im alten Code ungeprüft und für neue Angebote gesperrt. Tabellen und Angebots-Snapshots nicht zurücksetzen. Das Frontend-Asset ist `intermodal-settings.js?v=5`.

## Wiencont-Korrektur und Vorschlagssuche (Migration 315)

Nach Migration 314 die Datei `315_intermodal_wiencont_position.sql` ausführen. Sie korrigiert nur `aut_wiencont` mit dem bekannten falschen Koordinatenpaar 48.1331812 / 16.3681598 und Land AT. Neue Position laut Betreiber: 48.181337 / 16.467182. Betroffene Abschnitte verlieren ihre Freigabe; deren Revision steigt. Andere Terminals und bereits manuell korrigierte Positionen bleiben unverändert. PHP-Änderungen, `intermodal-rail-lines.json`, `intermodal-wels-wien.sources.json` und `intermodal-settings.js?v=3` gemeinsam ausliefern. Danach Wels–Wien und weitere betroffene Abschnitte neu prüfen; vorhandene Angebotsfassungen bei Bedarf ausdrücklich aktualisieren. Keine automatische Freigabe der OSM-Vorlage. Bei Code-Rollback die sachlich korrigierte Terminalposition beibehalten.

## Grundregel

Deployment besteht aus Code, Composer-Abhängigkeiten, Datenbankmigrationen, beschreibbaren Dateien und Konfiguration. Nur Dateien zu kopieren ist kein vollständiges Update.

## Empfohlener Ablauf

1. Releaseumfang und dieses Handbuch prüfen.
2. Erfolgreiches Backup erstellen und Wiederherstellungsweg kennen.
3. Wartungsfenster festlegen, wenn DDL oder große Datenmigrationen anstehen.
4. Code atomar oder über ein versioniertes Releaseverzeichnis deployen; `.env`, `.backup.env`, `storage/`, Importarchive und `rclone.conf` erhalten.
5. Composer anhand des Lockfiles installieren:

   ```bash
   composer install --no-dev --prefer-dist --optimize-autoloader
   ```

6. Migrationstatus und Dry Run:

   ```bash
   php tools/migrate.php status
   php tools/migrate.php migrate --dry-run
   php tools/migrate.php migrate
   php tools/migrate.php status --check
   ```

7. Syntax-/Regressionstests ausführen.
8. PHP-FPM/OPcache kontrolliert neu laden, wenn das Hosting alte Dateien cached.
9. Smoke-Tests durchführen.
10. Cronjobs, Mail, Microsoft-Verbindungen, öffentliche Links und Backupbericht beobachten.
11. Nach Migration `276_newsletter_system.sql` den minütlichen Newsletter-Queue-Cron einrichten und Stundenlimit unter `/admin/settings/newsletters` prüfen.
12. Nach Migration `277_newsletter_image_library.sql` einen Bild-Upload und den externen Abruf über `/newsletter/image?token=...` prüfen; `storage/newsletters/images/` muss für PHP beschreibbar sein.
13. Migration `278_newsletter_signature_block.sql` ausführen und anschließend die drei Absenderarten sowie den festen Signaturbaustein mit einer Testmail prüfen.
14. Migration `279_newsletter_scheduled_delivery.sql` ausführen. Danach eine Kampagne mit zukünftigem Termin einreihen und prüfen, dass der minütliche Queue-Cron sie erst ab diesem Zeitpunkt verarbeitet.
15. Migration `280_offer_company_signatures.sql` ausführen. Anschließend unter `/admin/settings/company-contact/` je anbietendem Unternehmen die Signaturdaten pflegen und eine Angebotsmail mit Firmenlogo, Website und Anschrift prüfen.
16. Migration `281_offer_company_legal_contact_data.sql` ausführen. Danach je Unternehmen allgemeine Telefonnummer, UID, Firmenbuchdaten, rechtliche Angaben und Zertifizierungen erfassen und die zugehörigen `{company.*}`-Variablen in einer Testmail prüfen.
17. Migration `282_newsletter_excel_custom_fields.sql` ausführen. Danach bestehende Excel-Empfängerlisten neu importieren und je eine Variable aus einer seltenen Quellspalte in Betreff, Textblock, Link, Vorschau, Testmail und Queue-Versand prüfen.
18. Migration `283_newsletter_excel_list_management.sql` ausführen. Danach eine Excel-Liste umbenennen, mit einer neuen Datei ersetzen und eine unbenutzte Testliste löschen. Eine von einer Kampagne verwendete Testliste muss beim Entfernen lediglich aus Übersicht und Neuauswahl verschwinden; Kampagne, Empfänger, Zustellungen und Personalisierungswerte müssen unverändert bleiben.
19. Migration `284_newsletter_queue_cancellation.sql` ausführen. Danach eine zukünftig geplante Kampagne abbrechen und prüfen, dass Kampagne und offene Zustellungen als „Abgebrochen“ erscheinen und der Queue-Cron sie nicht mehr verarbeitet. Zusätzlich einen Abbruch während eines Testlaufs prüfen; bereits versendete Zustellungen müssen protokolliert bleiben.
20. Migration `285_newsletter_queue_status_mail.sql` ausführen. Unter `/admin/settings/newsletters` den Empfänger `weconnect@wenzel-logistics.com` prüfen. Anschließend je eine abgeschlossene und abgebrochene Testkampagne kontrollieren: Es darf je Kampagne genau eine Statusmail eintreffen; bei einem simulierten Mailfehler muss der nächste Cron-Lauf erneut versuchen.
21. Migration `301_system_mail_footer_website.sql` ausführen. Danach unter `/admin/settings/mail` die Fußzeile prüfen; ein unveränderter historischer WeConnect-Hinweis wird zu `wenzel-logistics.com`, individuell gepflegte Inhalte bleiben bestehen.
22. Für WeMail `wemail.wenzel-logistics.com` im DNS und TLS-Zertifikat ergänzen und auf dasselbe `public/`-Verzeichnis wie WeConnect zeigen lassen. Im neuen VHost nur die Root-Anfrage `/` auf `/mail` umleiten; Anwendungs-, Asset- und OAuth-Pfade müssen unverändert erreichbar bleiben. Anschließend Login, Session-Cookie, Microsoft-Redirect-URI, persönliche sowie Shared Mailboxes und den Rücksprung zu WeConnect prüfen. Bis zur Freischaltung des Hosts ist WeMail unter `https://weconnect.wenzel-logistics.com/mail` nutzbar.
23. Migration `306_customer_form_price_lists_and_load_items.sql` ausführen. Danach bei einem Kunden aus einem Angebot eine Preislistenversion erzeugen, prüfen und aktivieren. Einen Anfrage- sowie Bestellzugang mit „Leistungen aus Preisliste“ testen und kontrollieren, dass gewählte Leistungen und mehrere Ladungspositionen im erzeugten Lead als Snapshot erscheinen. Bestehende Zugänge müssen weiterhin standardmäßig Zeitfenster verwenden.
24. Migration `307_load_equipment_categories.sql` ausführen. Danach unter `/admin/settings/package-sizes` mindestens ein Lademittel mehreren Kategorien zuordnen und im Seefracht-Baustein prüfen, dass ausschließlich aktive Einträge der Kategorie „Seefracht“ angeboten werden. Ein bestehendes Angebot mit einem inzwischen deaktivierten Lademittel muss seine gespeicherte Bezeichnung weiterhin anzeigen.

## Kundenbetreuer-Zuordnungen (07.09.2026)

`310_sales_assignment_requests.sql` weiterhin über den regulären Migrationslauf ausführen, sofern noch nicht angewendet. Die Anforderungstabelle wird weiter benötigt. Die darin historisch registrierte Rollenberechtigung `sales.assignments.edit` wird für Zuordnungsrechte nicht mehr ausgewertet; bestehende Migrationsdateien bleiben unverändert. Für die Korrektur auf explizite Benutzer ist keine weitere SQL-Migration nötig. Neue Services, Views, Routentabelle, Navigation und den verkleinerten Benutzer-Handler gemeinsam ausliefern.

Als Superadmin/Sysadmin unter **Benutzerverwaltung → Benutzer bearbeiten → Kundenbetreuer-Zuordnungen** die gewünschten aktiven Benutzer berechtigen. Bei einem davon zusätzlich **Änderungsanforderungen an diesen Benutzer senden** aktivieren. Die bisherige Superadmin-Auswahl wird nicht automatisch übernommen. Der neue Einstellwert `sales_assignment_access` enthält Benutzerliste und Empfänger gemeinsam. Systemmailversand muss eingerichtet sein. Ohne gültigen Empfänger bleiben Anforderungen mit Versandfehler zur Bearbeitung sichtbar.

Prüfen: Ein nicht ausdrücklich ausgewählter Superadmin/Sysadmin kann konfigurieren, aber keine Zuordnung ändern oder Anforderung entscheiden. Ein ausgewählter normaler Benutzer kann zuordnen/entscheiden, aber keine Konfiguration ändern. Normale Benutzerverwalter dürfen auch per manipuliertem POST keine Rechte vergeben. Kundenstandards werden weiterhin auf neue Angebote, Kopien und Versionen übernommen. Benutzer sperren oder aus der Auswahl entfernen und den sofortigen Zugriffsentzug prüfen. Empfängerwechsel sowie Freigabe/Ablehnung mit kontrollierten Testdaten prüfen.

Die lokale Regression verwendet isolierte SQLite-Datenbanken und kontrollierte Mailadapter; Live-MySQL, echter Mailversand und Deployment wurden dabei nicht ausgeführt.

## Migrationen

SQL-Dateien unter `_database/migrations/` werden lexikografisch nach vollständigem Dateinamen ausgeführt. Bereits angewendete Dateien niemals ändern, löschen oder umbenennen. Für jede Änderung eine neue, eindeutig benannte Migration erstellen.

Der Runner:

- verwendet `schema_migrations` mit SHA-256-Checksummen
- sperrt parallele Läufe per MySQL Advisory Lock
- bricht beim ersten Fehler ab
- markiert nur vollständig erfolgreiche Dateien

MySQL-/MariaDB-DDL erzeugt oft implizite Commits. Nach einem Fehler kann ein Teil der Datei bereits angewendet sein. Nicht blind erneut starten: Schema prüfen, Ursache verstehen und fachlich sichere Reparaturmigration erstellen.

`baseline --yes` ist nur für die einmalige Übernahme einer nachweislich vollständig migrierten Altinstallation gedacht. Es führt kein SQL aus und darf nicht verwendet werden, um unbekannte Lücken zu überspringen.

Die aktuellen Mehrfirmenänderungen liegen in:

- `273_offer_companies.sql`
- `274_customer_document_companies.sql`

## Tests

Schnelle Grundprüfungen:

```bash
composer check
php -l public/index.php
php tests/monolith_growth_guard_test.php
php tests/system_compatibility_check_test.php
php tests/migration_runner_test.php
php tests/customer_document_tool_test.php
php tests/offer_companies_test.php
```

Weitere betroffene PHP-Tests direkt mit `php tests/<datei>.php` ausführen. Viele Tests prüfen Strukturinvarianten ohne separate Testdatenbank. Für Browserabläufe stehen Playwright-Tests zur Verfügung:

```bash
npm ci
npx playwright test
```

Node/Playwright ist Entwicklungs-/Abnahmeinfrastruktur, keine Produktionsabhängigkeit.

## Smoke-Test nach Deployment

- Login lokal und optional mit Microsoft
- Dashboard und Kundenliste
- Lead öffnen, Verantwortlichenfilter, Kalenderstatus
- Angebot öffnen/erstellen, PDF erzeugen, Testversand
- Firma und Briefpapier eines Angebots prüfen; Intermodal-Mischung muss blockiert werden
- Ausschreibungsliste und Kundenbezug
- Systembrief mit korrektem Absendeunternehmen als PDF erzeugen
- Dokument-/Angebotslisten nach Unternehmen filtern
- Upload und geschützter Download
- Umsatz-/Importstatus ohne Importzwang öffnen
- `/admin/system/compatibility`
- Cronstatus und Testmail

## Rollback

Code-Rollback und Datenbank-Rollback sind getrennt. SQL-Migrationen besitzen nicht automatisch Down-Migrationen. Vor einem Release mit Schemaänderung:

- vollständiges Backup sicherstellen
- Vorwärtskompatibilität des alten Codes prüfen
- bei destruktiven Änderungen expliziten Rückweg planen
- keine Rücksetzung mit `git reset --hard` auf produktiven, ungesicherten Dateien

Bei fehlgeschlagenem Deployment zuerst Schreibverkehr begrenzen, Fehler dokumentieren und entscheiden, ob Vorwärtsreparatur oder vollständige Wiederherstellung sicherer ist.

## Dokumentationspflicht bei Änderungen

Jeder betriebsrelevante Change aktualisiert im selben Commit/Arbeitspaket:

- betroffenes Kapitel in `_manual/`
- `_manual/CHANGELOG.md`
- bei neuen externen URLs zusätzlich `_docs/externe-quellen.md`
- bei Sicherheitsauswirkungen zusätzlich `_docs/security-risiken.md`
- bei neuen Cronjobs die Tabelle in `04-betrieb-und-backup.md`
- bei neuen `.env`-Schlüsseln `_manual/env.example`


Für die angebotsweite Ansprechpartner-PDF-Steuerung Migration `312_offer_contact_pdf_roles.sql` ausführen und `OfferContactPdfService`, Formular-/Kontaktbaustein-Views, Daten-/Speicherdienste, PDF-Auswahl sowie Klonservice gemeinsam ausliefern. Die Spalte `offers.contact_pdf_roles_json` ist nullable; bestehende Angebote bleiben bis zur ersten Speicherung in der bisherigen Ausgabelogik. Nach dem Deployment ein Altangebot öffnen, gespeicherte Schalter vergleichen, eine Rolle deaktivieren, speichern und PDF sowie eine neue Angebotsversion prüfen. Bei automatischer Schemaergänzung beim ersten Speichern sind ALTER-Rechte nötig.


### Angebotsbezogener Auftragsmail-Ersatztext (Migration 313)

`_database/migrations/313_offer_booking_fallback_text.sql` vor Veröffentlichung ausführen. Sie ergänzt wiederholbar die nullable TEXT-Spalte `offers.booking_fallback_text`; bestehende Angebote erhalten ohne Datenumschreibung den Standardtext. Alternativ kann der benannte Service die Spalte beim ersten Speichern ergänzen, wofür der Datenbankbenutzer ALTER-Rechte benötigt. Für den geregelten Betrieb Migration vorab ausführen. Service, Formular-/PDF-Views, Formulardaten-/Speicherintegration und Kopierdienst gemeinsam ausliefern. Kein Cronjob erforderlich.

### Feste Intermodal-Verbindungen (Migration 314)

1. `314_intermodal_fixed_connections.sql` ausführen; bestehende Angebotsdaten werden nicht geändert.
2. Intermodal-Controller/-Services/-Views und die Frontend-Assets gemeinsam bereitstellen.
3. Unter Einstellungen → Intermodal eine Strecke prüfen und eine Verbindung daraus anlegen. Ungeprüfte Netzvorschläge werden nicht automatisch freigegeben.
4. In einem Testangebot die Verbindung auswählen, Zwischenhalte und Kartenlinien prüfen. „Karte im PDF anzeigen“ aus- und wieder einschalten; Stationen müssen in beiden Fällen erhalten bleiben. Eine spätere Katalogänderung darf das gespeicherte Angebot erst nach ausdrücklichem Aktualisieren verändern.

Rollback: Die beiden zusätzlichen Katalogtabellen und gespeicherte JSON-Daten nicht löschen. Vorherigen Anwendungscode ausrollen; die neuen Katalogdaten bleiben für eine erneute Bereitstellung erhalten.

## Rollout Lead-Benachrichtigungen (Migration 329)

Vor Aktivierung des geänderten Codes `329_lead_notification_queue.sql` ausführen und den minütlichen Cron `public/cron/lead-notifications/index.php` mit System-Cron-Schlüssel einrichten (Details im Betriebshandbuch). Danach eine Lead-Änderung speichern, nach fünf Minuten Ruhe den Versand und das Lead-Mailprotokoll prüfen. Ein erneutes Speichern ohne Änderung darf keine Queue-Zeile anlegen oder deren `due_at` verschieben. Bei Rollback zuerst die Queue kontrolliert abarbeiten; die Tabelle nicht löschen, solange Einträge ausstehen.

## Rollout frei konfigurierbare UID-Prüfpläne (Migration 330)

`330_monthly_vat_country_scopes.sql` vor dem neuen Code ausführen. Bestehende Prüfläufe behalten mit NULL-Planfeldern ihren bisherigen Länderumfang und ihre bisherige Empfängerlogik. Vor dem nächsten Nachtlauf die neuen Prüfpläne unter `/admin/settings/monthly-vat-check` prüfen und speichern: Vorbelegt sind Österreich, Deutschland und Rest EU mit dem bisherigen Prüftag und den bisherigen Empfängern. Weitere Länderpläne (z. B. Italien) samt individuellen Empfängern ergänzen. Der bestehende UID-Cron und System-Cron-Schlüssel bleiben bestehen. Der Betrieb ist in `04-betrieb-und-backup.md` beschrieben.

Bei einem Rollback laufende neue Planprüfungen zuerst abschließen oder deren Hintergrundverarbeitung stoppen: Eine ältere Codeversion kennt deren Länderbegrenzung nicht. Plan-/Laufsnapshot-Spalten sowie die gespeicherten Prüfpläne nicht löschen. Nach Auslieferung Rest-EU-Länder, einen manuellen Planstart und die richtige Empfängerzuordnung kontrollieren; keine echte Massenprüfung allein zur Deploymentkontrolle starten.

### Verkaufschance: Kennzeichnung und Abschlusswahrscheinlichkeit

Migration `_database/migrations/334_lead_sales_opportunity.sql` nach Migration 321 und vor Bereitstellung der aktualisierten Verkaufschance-Views und des `LeadSalesPotentialService` ausführen. Sie ergänzt `is_sales_opportunity` (Standard 0) und `closing_probability` (nullable). Bestehende Leads bleiben unmarkiert und ohne Wahrscheinlichkeit. Der Bereich wird erst bei vollständigem Schema angeboten. Bereits geöffnete alte Formulare bewahren die neuen Werte. Die Kennzeichnung und Wahrscheinlichkeit werden unabhängig vom Umsatz gespeichert; es erfolgt keine automatische Gewichtung. Zum Entfernen Kennzeichnung abwählen bzw. „Nicht angegeben“ wählen. Bestehende Berechtigungen und Audit-Protokolle gelten weiterhin.

### Umsatzmodul: Fehler `RevenueRenderer::flash()` (21.09.2026)

Für die Korrektur `app/Views/RevenueRenderer.php`, `app/Http/Controller/RevenueController.php` und die angepassten Views unter `app/Views/revenue/` gemeinsam bereitstellen. Keine Datenbankmigration erforderlich. Danach `/admin/revenue` und die Zuordnungsansicht mit passenden Rechten prüfen; Speicher-/Fehlermeldungen sollen nur beim ersten Aufruf nach der Aktion erscheinen. Lokale Regressionen: `php tests/revenue_navigation_renderer_test.php` und `php tests/revenue_module_decomposition_test.php`.

### Mehrfach-Auftragsnummern (21.09.2026)

Migration `337_offer_external_order_numbers.sql` vor Freigabe der Mehrfacherfassung ausführen; sie ergänzt eine nullable LONGTEXT-Spalte und verändert keine vorhandenen Nummern. Service `OfferExternalOrderService`, Controlleränderung, Schutz in `OfferOperationalDataService`, View `offers/external-orders.php`, Einbindung in `offers/show.php` und `offer-external-orders.css` gemeinsam bereitstellen. Ohne Migration bleiben vorhandene Nummern sichtbar; Hinzufügen/Entfernen wird erst nach dem Update angeboten.

Abnahme: vorhandene Shipping.net-Nummer, zusätzliche Translogica-Nummer, gezieltes Entfernen, Leseberechtigung und gesperrtes Angebot prüfen. Die vollständige Liste liegt nur in der neuen JSON-Spalte; bei Rückkehr zum alten Programmstand ist lediglich die erste Shipping.net-Nummer im bisherigen Feld sichtbar. Die neue Spalte beim Rollback erhalten. Tests: `offer_external_orders_test.php`, `offer_external_orders_mariadb_test.php`, `offer_external_orders_browser_test.js` und `offer_operational_data_test.php` unter `tests/`.

### Ausschreibungs-Umsatzplanung (22.09.2026)

Migrationen `338_tender_sales_potential.sql` und `339_tender_sales_potential_permission.sql` ausführen. 338 ergänzt `expected_revenue` (DECIMAL(15,2), nullable), `expected_revenue_period` (Standard `year`) und `closing_probability` (nullable) an `tenders`. 339 ergänzt das gesonderte Planungsrecht, die Zusatzrolle und deren Zuordnung wie in Handbuch 27 beschrieben. Bestandsausschreibungen erhalten keine geschätzten Werte. Ohne Spaltenmigration bleiben Planungsfelder ausgeblendet; normale Ausschreibungsformulare ohne Planungsmarker funktionieren weiter.

Gemeinsam bereitstellen: `SalesPotentialValues`, Anpassung in `OfferSalesPotentialService`, neuer `TenderSalesPotentialService` und Controller, deklarative Routen, Ausschreibungs-Schreib-/Seitendienste, Renderer und Views unter `tenders/`. Die neue gemeinsame Werteklasse wird auch von Angeboten benötigt. Nach Deployment Berechtigungen mit einem lesenden und einem schreibenden Benutzer, Anlage/Bearbeitung, separate Planung bei Status „Gewonnen“ und Live-Suche prüfen. Regressionen: `tender_sales_potential_test.php`, `tender_sales_potential_browser_test.js`, `tender_list_browser_test.js`, `offer_sales_potential_test.php`, `offer_sales_potential_locked_test.php`. Beim Programmrollback die neuen Spalten zur Erhaltung der Planungsdaten belassen.


## Submenüs in Seitenbreite (22.09.2026)

Gemeinsam bereitstellen: `app/Admin/Layout.php`, `app/Http/routes.php`, `RecentNavigationController`, `RecentNavigationService`, `RecentNavigationRenderer` sowie `public/assets/admin/navigation-panel.css` und `.js`. Der Verlauf verwendet den vorhandenen `WorkspaceEntityService` mit dessen Benutzer-/Mandantenfiltern. Die Asset-Versionierung erfolgt automatisch über die Änderungszeit. Keine Migration und keine neuen Konfigurationswerte erforderlich.

Die Breite wird am aktuellen `main.w-container` einschließlich dessen Innenabständen gemessen; ohne Hauptcontainer dient der Headercontainer als Bezug. Größenänderungen, Scrollen und Öffnen eines Menüs aktualisieren die Position. Lange Menüs scrollen vertikal innerhalb der verfügbaren Bildschirmhöhe. Das mobile Seitenmenü bleibt erhalten.

„Zuletzt verwendet“ bedeutet hier: in dieser Anmeldung aufgerufene Unternehmensansicht/-bearbeitung, Ansprechpartnerbearbeitung oder direkt geöffneter Ansprechpartner im Kundenakt. Je Kategorie werden drei unterschiedliche IDs gespeichert. Die PHP-Sitzung hält maximal zwölf Benutzer-/Mandantenbereiche; Namen und Kontaktdaten werden nicht im Verlauf gespeichert. Nach Sitzungsende startet der Verlauf leer. Berechtigungen und aktuelle Mandantenzuordnung werden bei jeder Abfrage erneut geprüft. Ein anderer Mandant erhält seine eigene Liste; veraltete offene Tabs erhalten eine Aufforderung zum Neuladen. Bei Ausfall des Verlaufs bleiben die fachlichen Menülinks benutzbar.

Prüfen: Hauptmenüs bei breiter und begrenzter Seitenbreite öffnen, Fenster verkleinern, mobile Navigation verwenden; vier Unternehmen nacheinander und eines erneut öffnen, anschließend drei Ansprechpartner. Der letzte Aufruf steht oben, Doppelungen entfallen. Nach Rechteentzug oder Archivierung darf kein betroffener Verlaufseintrag mehr erscheinen. Tests: `php tests/recent_navigation_test.php`, `php tests/recent_navigation_controller_test.php`, `node tests/navigation_panel_browser_test.js` und bestehende Submenü-/Zugriffsfiltertests. Die Browsertests verwenden synthetische Daten und lokale Assets.


### Leads: Import und aktuelle Einträge (22.09.2026)

Das Leads-Submenü verwendet drei Spalten: direkte Navigation, Dokumente und Importlinks ohne eigene Zwischenüberschrift, „Aktuelle Leads“ ohne erklärenden Untertext. Die rechte Spalte zeigt maximal drei offene Leads, sortiert nach `updated_at DESC, id DESC`, im erlaubten Benutzer-/Mandantenumfang. Sie wird beim Öffnen über `GET /admin/navigation/leads` geladen. Der Endpunkt erfordert `customers.view` und einen aktuellen Arbeitsbereich; abgeschlossene, stornierte oder gelöschte Leads sowie individuell geschlossene Statuswerte werden ausgeschlossen. Ein leerer Bestand und Ladefehler erscheinen als Text, ohne die Menülinks zu blockieren. Dies ist eine aktuelle Liste und kein persönlicher Aufrufverlauf.

Zusätzlich zu Layout, Routen, Navigationsrenderer/-controller und beiden Navigation-Assets den erweiterten `WorkspaceEntityService` gemeinsam bereitstellen. Dessen übrige Such-/Schreibtischabfragen behalten ihre bisherige Auswahl. Keine Migration. Tests: `navigation_panel_browser_test.js`, `submenu_navigation_test.php`, `recent_navigation_controller_test.php`, `router_declarative_permissions_test.php` und `workspace_mariadb_test.php`.


### Schnellsuche nach Art und Ausrichtung des Schreibtischs (22.09.2026)

`app/Views/workspace/shell.php`, `public/assets/admin/workspace.css`, `.js` und `WorkspaceController` gemeinsam ausliefern. Die Filter Alle/Kunden/Kontakte/Leads/Angebote/Ausschreibungen begrenzen die serverseitige Suche auf die gewählte Art. Der optionale Suchparameter `type` erlaubt ausschließlich `all`, `customer`, `contact`, `lead`, `offer`, `tender`. Ohne Parameter bleibt die bisherige Gesamtsuche erhalten. Rechte und Mandantenkontext werden unverändert geprüft. Der Filter bleibt beim Schließen und erneuten Öffnen auf derselben Seite bestehen.

Die Schnellsuche ist oben im Viewport verankert. Eine lange Ergebnisliste scrollt innerhalb des Fensters, während Suchfeld und Filter ihre Position behalten. Der Schreibtisch folgt initial der Oberkante des Seitenheaders; beim Scrollen wird seine Oberkante auf den sichtbaren Bereich unterhalb der Hauptnavigation begrenzt. Die Position wird nach Größenänderungen aktualisiert. Keine Migration. Browserprüfung auf 1920, 1440 und 390 Pixel Breite sowie bestehende Schreibtischtests ausführen.


### Einheitliche Kopfzeilen für Kunden, Leads und Tools (22.09.2026)

`app/Admin/Layout.php` und `public/assets/admin/navigation-panel.css` gemeinsam bereitstellen. Kunden, Leads und Tools besitzen eine eigene Titelzeile über die volle Breite; ihre Inhalte beginnen darunter. Tools verteilt die berechtigten Menüeinträge in bisheriger Reihenfolge auf drei Spalten. MSSQL-Firmenkontrolle ist aus Desktop- und Mobilnavigation entfernt; Zugriff und Implementierung der bestehenden Fachroute wurden nicht geändert. Keine Migration. `submenu_navigation_test.php` und `navigation_panel_browser_test.js` prüfen Anordnung, Berechtigungen und Menübreite.


## Globaler Accordionstandard

Seit 28.09.2026 gilt der vorhandene `wc-accordion`-Stil mit hinterlegtem Kopf, fachlichem Icon und Chevron verbindlich für neue und beauftragt überarbeitete Inhaltsbereiche. Referenz: `/system/settings/design-system#akkordeon`; Regeln: `_docs/grafik-und-designregeln.md`, Abschnitt „Akkordeons“. Die Darstellung kommt zentral aus `public/assets/design-system/wc-design-system.css`. Es gibt dafür keinen zusätzlichen Administrationsschalter und keine Datenmigration. Bestehende Seiten werden bei Überarbeitungen angepasst; Öffnungszustände, Sprungziele und fachliche Bedienabläufe bleiben erhalten. Tag-Picker und andere Auswahlelemente sind keine Inhaltsakkordeons.

Die präzisierte Katalogvorgabe wird mit `app/Views/settings/design-system.php` ausgeliefert. Bei künftigen Übernahmen Desktop-/Mobilansicht, Maus-/Tastaturbedienung, Sprungziele und gegebenenfalls Formularvalidierung prüfen. Die Ansprechpartnerseite dient als Anwendungsreferenz; `tests/contact_settings_accordion_browser_test.js` prüft dort die gemeinsame Komponente.

## Mehrere Abteilungen für Disposition und Innendienst (Migration 352)

Vor der Bereitstellung die reguläre Datenbanksicherung erstellen und `352_contact_department_roles.sql` über den bestehenden Migrationsablauf ausführen. Sie legt `wenzel_contact_department_roles` an und ergänzt `offer_contact_assignments.department_id`. Bestehende Angebotszuordnungen für Disposition und Innendienst übernehmen ihre bisherige Stammabteilung; bereits gespeicherte Angebotsabteilungen werden bei erneuter Ausführung nicht überschrieben. Zusätzliche Zuständigkeiten werden nicht automatisch geraten. Keine neuen Secrets, externen Dienste oder Cronjobs.

Unter **Einstellungen → Ansprechpartner → Ansprechpartner bearbeiten** bleibt die bisherige Abteilung als **Hauptabteilung** erhalten. Im Abschnitt **Weitere Abteilungen für Disposition & Innendienst** lassen sich zusätzliche Abteilungen getrennt je Rolle markieren. Die Rolle selbst wird weiterhin über das Rollenfeld bzw. das Innendienst-Kennzeichen vergeben; eine Abteilungszuordnung erteilt keine Rolle. Bereichsleitungen werden weiterhin unter **Verantwortlichkeiten** gepflegt. Dort zeigt die Übersicht auch die zusätzlichen Disponenten- und Innendienstzuordnungen an.

In den Angebotsgrunddaten wird bei Disposition und Innendienst die **Abteilung im Angebot** ausgewählt. Eine einzelne zulässige Abteilung wird vorausgewählt; bei mehreren ist eine Auswahl erforderlich. Bestehende Angebote behalten ihre gespeicherte Abteilung, auch wenn sich die Hauptabteilung oder zusätzliche Zuständigkeiten später ändern. Neu gewählte Abteilungen müssen aktuell zur Person und Rolle gehören. Bereichsleitung und Auftragsmail folgen ausschließlich der gewählten Disponentenabteilung. Die Innendienstabteilung steuert die zugehörige Kontaktdarstellung, nicht die Bereichsleitung. Eine zusätzliche Abteilung ohne Bereichszuordnung übernimmt keinen fremden Stamm-Bereich.

Alle beteiligten Services, Kontakt-Views, `offers/contact/internal-choices.php`, `offers/contact/department-choice.php` und `public/assets/admin/offer-contact-departments.js` gemeinsam bereitstellen. Der mandantenbezogene PDF-Stand erfasst die gewählte Abteilung getrennt je Kontaktrolle; bestehende Mandantenberechtigungen und Empfängerprüfungen bleiben verbindlich. Ohne Migration bleiben die bisherigen Kontaktzuordnungen verwendbar, die zusätzlichen Abteilungsfelder sind nicht verfügbar. Ein Code-Rollback auf eine ältere Version würde die gespeicherte Angebotsabteilung nicht berücksichtigen; nach produktiver Nutzung daher gemeinsam mit der Datenbank bewerten.

Regressionen: `php tests/contact_department_assignments_test.php`, `php tests/contact_department_migration_mariadb_test.php` (eigene wegwerfbare Datenbank in der markierten lokalen synthetischen MariaDB-Instanz), `node tests/contact_departments_browser_test.js` (abgefangene lokale Seiten, Desktop/Mobil), sowie die bestehenden Angebotskontakt-, Verantwortlichkeits- und PDF-Tests. Keine produktive Bereitstellung durch diese Änderung.

## Cache der mobilen Angebotsdarstellung

Die Angebotsview versieht `mobile-entity-lists.css` mit den ersten 16 Zeichen des SHA-256-Dateihashes als Versionsparameter. Geänderte Dateiinhalte erzeugen dadurch eine neue URL, auch wenn beim Upload Dateizeitstempel erhalten bleiben. View und Stylesheet gemeinsam bereitstellen, das Stylesheet möglichst zuerst. Der Inhaltshash verhindert die Wiederverwendung alter Cloudflare- und Browsercache-Einträge unter einer festen Versionsnummer.

Am 28.09.2026 lieferte die bisherige URL mit `?v=15` einen alten Cloudflare-Cachetreffer (`max-age=14400`), während dieselbe Datei mit einem zusätzlichen Prüfparameter exakt dem aktuellen lokalen Inhalt entsprach. Ein erfolgreicher Upload allein invalidiert solche vorhandenen Cache-Einträge nicht. Die Paginierung aus `wc-design-system.css` war zu diesem Zeitpunkt bereits live korrekt.

## Historische Angebots-Frachtstände prüfen und übernehmen

Mit dem Code gemeinsam `app/Services/OfferFreightSnapshotRecoveryService.php`, `app/Services/OfferFreightMatrixService.php`, `app/Tenancy/TenantOfferPdfLegacyContent.php`, `app/Http/Controller/OfferFreightSnapshotRecoveryController.php`, `app/Views/system/offer-freight-snapshot-recovery.php`, die deklarative Route und `tools/recover-offer-freight-snapshots.php` bereitstellen. Es gibt keine neue Migration und keinen automatischen Datenlauf.

Vor jeder Änderung eine konsistente Datenbanksicherung erstellen. Danach zuerst ausschließlich prüfen:

```bash
php tools/recover-offer-freight-snapshots.php --json
php tools/recover-offer-freight-snapshots.php --offer=123 --json
```

Für die über `tools/local-test/web.sh` bereitgestellte synthetische lokale Webdatenbank verwendet der normale `.env`-Zugang nicht den absichtlich separaten MariaDB-Socket. Dafür ausdrücklich ausführen:

```bash
php tools/recover-offer-freight-snapshots.php --local-test --json
```

`--local-test` akzeptiert ausschließlich die eigentümergeprüften Laufzeitverzeichnisse mit beiden Synthetic-only-Markierungen, gleicht Datenbank und Benutzer mit `ready.json` ab und verifiziert Socketbetrieb, Datenverzeichnis sowie deaktivierten Event-Scheduler. Der Modus kann nicht mit `--remote` kombiniert werden.

Wenn auf dem Produktivhost kein PHP-CLI installiert ist, als Sysadmin die bereitgestellte Seite `/system/system/offer-freight-snapshot-check` öffnen. Die Seite verwendet die Produktivverbindung der laufenden Anwendung. **Prüfung starten** ohne Angebots-ID entspricht dem lesenden Gesamtlauf; mit Angebots-ID wird nur dieses Angebot geprüft. Die Route akzeptiert ausschließlich GET, führt intern immer `run(false, ...)` aus und bietet keine Reparaturfunktion. Sie zeigt höchstens die ersten 500 Einzelbefunde, während die Summen den vollständigen Lauf wiedergeben. Browserausgaben enthalten keine Kundenbezeichnungen, Preise oder Angebotsinhalte. Für einen späteren Schreiblauf bleibt eine gesicherte PHP-CLI-Umgebung mit ausdrücklicher Bestätigung erforderlich; die Browserseite darf dafür nicht erweitert oder umgangen werden.

Sysadmins finden die Seite zusätzlich unter **Einstellungen → System → Angebots-Frachtprüfung**. Der Eintrag stammt aus dem gemeinsamen Einstellungs-Navigationskatalog und erscheint deshalb übereinstimmend in Übersicht, Desktop-Menü und Mobilmenü. Die Prüfseite wird ausdrücklich als Einstellungsdetail behandelt und zeigt den gemeinsamen Rückweg **Zurück zu den Einstellungen**. `app/Admin/SettingsNavigationCatalog.php` und `app/Admin/SettingsNavigation.php` gemeinsam mit der Prüfseite bereitstellen. Für Benutzer ohne Sysadmin-Recht wird der Eintrag ausgefiltert; die Zielseite prüft den Sysadmin-Zugriff unabhängig davon erneut.

Der Prüflauf verwendet eine `REPEATABLE READ, READ ONLY`-Transaktion. Er gibt keine Kundenbezeichnungen oder Preise aus, sondern Zählwerte, Angebots-/Baustein-/Matrix-/Zeilen-IDs und Fehlercodes. Exitcode `0` bedeutet, dass kein manueller Prüfpunkt verbleibt; `2` bedeutet fachlich zu prüfende Fälle; `1` bezeichnet einen technischen Fehler. Insbesondere `missing_block_assignment`, `missing_saved_zone`, `saved_price_mismatch`, `ambiguous_matrix_row` und `foreign_matrix_tenant` nicht automatisch korrigieren.

Die Matrixprüfung klassifiziert Angebotsbausteine zusammen mit ihrer verknüpften Katalogkonfiguration. Ein manueller LTL/FTL- beziehungsweise `freight_spot`-Editor besitzt bewusst keinen Tarif-/Zonenmatrixstand und darf keinen Befund `missing_matrix_snapshot` erzeugen. Beim Bereitstellen dieser Korrektur `app/Services/OfferFreightSnapshotRecoveryService.php` mit ausliefern; es ist keine Migration und keine Datenbereinigung erforderlich.

Nach fachlicher Prüfung den exakten Lauf bewusst starten:

```bash
php tools/recover-offer-freight-snapshots.php --apply --confirm=RECOVER_SAVED_OFFER_SNAPSHOTS --json
```

Der Schreiblauf setzt nur fehlende Matrix-Mandanten aus `offers.tenant_id`, verbindet preisgleiche vorhandene Zellen oder legt aus gespeicherten Angebotswerten eindeutig ableitbare Matrixzeilen/-zellen an. Er liest keine `freight_tariff_*`-Stammtabellen und überschreibt keine Preise. Danach denselben Prüflauf erneut ausführen und das JSON-Ergebnis zur Bereitstellungsdokumentation ablegen. Der Lauf ist idempotent; bereits vollständige Zeilen werden nur gezählt.

Für einen Rückbau die Datenbanksicherung verwenden. Eine pauschale Gegenabfrage ist nicht vorgesehen, weil vorher vorhandene und neu ergänzte Matrixzeilen fachlich nicht allein anhand ihrer Zeitstempel sicher unterschieden werden dürfen. Produktivzugriff über getrennte Remote-Variablen ist mit `--remote` möglich; Zugangsdaten gehören ausschließlich in die bestehende geschützte Umgebungskonfiguration.

## Angebots-Mandantenzuordnung vor der Frachtstand-Prüfung (Migration 355)

Die Produktivprüfung vom 28.09.2026 hat 584 Angebote und 65 gespeicherte Frachtmatrizen ergeben. Alle Matrizen verweisen auf vorhandene Angebote, keine ID beziehungsweise Angebots-ID ist kleiner oder gleich null, und der primäre Mandant `wenzel` ist genau einmal mit ID 1 vorhanden. `offers.tenant_id` fehlt; deshalb beendet der Frachtstand-Prüflauf jetzt vor Transaktionsbeginn mit einem Hinweis auf `355_offer_tenant_ownership.sql`. Es werden dabei keine Daten geändert.

Migration `355_offer_tenant_ownership.sql` ergänzt die verpflichtende Angebotszuordnung, ordnet den vorhandenen Bestand Wenzel zu und übernimmt den Angebotsmandanten in die Frachtmatrizen. Unternehmen, Ansprechpartner, Adressen und ihre Beziehungen bleiben gemeinsame Stammdaten. Fremdschlüssel sichern den Angebotsmandanten sowie die identische Mandanten-/Angebotskombination jeder Matrix. Neue Legacy-Angebote werden bis zur vollständigen Umschaltung ausdrücklich Wenzel zugeordnet; Kopien und Versionen übernehmen den Mandanten ihres Ursprungsangebots.

Vor dem Lauf eine vollständige Datenbanksicherung erstellen und Anwendungscode sowie Migration gemeinsam bereitstellen. Die produktive `schema_migrations`-Tabelle enthält im geprüften Stand nur vier historische Einträge. Deshalb weder `php tools/migrate.php migrate` noch `baseline --yes` verwenden: Beide Vorgänge würden den ungeklärten historischen Migrationsbestand einbeziehen. Ausschließlich den Inhalt von `_database/migrations/355_offer_tenant_ownership.sql` ausführen. DDL-Anweisungen führen in MariaDB implizite Commits aus; bei einem Abbruch ist die Migration nach Fehlerbehebung wiederholbar, ersetzt aber keinen Restore-Nachweis.

Nach der Migration müssen beide Abfragen `0` liefern:

```sql
SELECT COUNT(*) FROM offers WHERE tenant_id IS NULL;
SELECT COUNT(*)
FROM offer_freight_matrices m
JOIN offers o ON o.id=m.offer_id
WHERE m.tenant_id<>o.tenant_id;
```

Danach den exakten Dateinamen und SHA-256-Wert der ausgeführten Migration in `schema_migrations` erfassen, ohne andere historische Dateien zu baseline-buchen. Erst anschließend den schreibgeschützten Frachtstandlauf erneut starten:

```bash
php tools/recover-offer-freight-snapshots.php --json
```

Tests: `php tests/offer_tenant_ownership_migration_mariadb_test.php`, `php tests/offer_freight_snapshot_recovery_mariadb_test.php`, `php tests/offer_sales_potential_test.php`, `php tests/offer_clone_service_test.php` und `php tests/offer_freight_clone_service_test.php`. Der Migrationsnachweis prüft Wenzel-Backfill, gemeinsame Unternehmen, Pflichtzuordnung, Fremdmandantensperre der Matrix und einen zweiten idempotenten Lauf in der socketgebundenen synthetischen MariaDB-Instanz.

### Produktive Ausführung am 29.09.2026

Migration 355 wurde einzeln über phpMyAdmin ausgeführt. Ergebnis: 584 von 584 Angeboten und 65 von 65 Frachtmatrizen besitzen `tenant_id=1`; Angebote ohne Mandant und Matrix-/Angebotsabweichungen jeweils 0. `fk_offers_tenant` und `fk_offer_freight_matrices_tenant_offer` sowie beide verpflichtenden unsigned-Mandantenspalten wurden live bestätigt. Der erwartete Hinweis auf eine bereits vorhandene Spalte `offer_freight_matrices.tenant_id` war durch `ADD COLUMN IF NOT EXISTS` unschädlich. Der Protokolleintrag lautet `355_offer_tenant_ownership.sql`, SHA-256 `494abfd3bd45e93fe81d24a797a89b75ae1c1ec2e20129df3b1146ed734a6cdb`, Batch 2, Datenbankzeit `2026-09-29 04:53:29`. Der globale Migrationslauf und eine Baseline wurden nicht ausgeführt.

Der fachliche schreibgeschützte Gesamtlauf wurde am 29.09.2026 über die Sysadmin-Seite ausgeführt. Er prüfte 584 Angebote, 54 aktive Frachtblöcke und 3.767 Frachtpositionen. 75 Positionen sind vollständig, 1.922 inaktiv-historisch und 1.770 fachlich zu prüfen. Es bestehen 0 exakt reparierbare Positionen und 0 fehlende Matrix-Mandantenzuordnungen. Die technischen Befunde lauten `ambiguous_saved_zone` 346, `conflicting_line_link` 237, `missing_matrix_snapshot` 24, `missing_saved_zone` 1.132 und `tariff_snapshot_mismatch` 55. Wegen 0 exakt reparierbarer Positionen wurde kein `--apply`-Lauf gestartet.

Für die Fachprüfung gruppiert die Seite Befunde nach Angebot und technischem Code. Der Einstieg „Einzelprüfung“ begrenzt denselben read-only Dienst auf eine Angebots-ID und zeigt sämtliche Befunde dieses Angebots; die Begrenzung der technischen Gesamtliste auf 500 Einträge gilt dort nicht. „Angebot“ öffnet die zugehörige Angebotsansicht. Beide Wege enthalten keine Übernahme- oder Reparaturaktion.

Produktiv bereitgestellt wurden `app/Services/OfferFreightSnapshotRecoveryService.php` und `app/Views/system/offer-freight-snapshot-recovery.php`. Die Übertragung erfolgte mit vorheriger Sicherung der bestehenden Dateien, temporärem Upload, anschließendem Austausch und SHA-256-Rückprüfung. Die Gesamtseite bestätigte 36 Angebote mit Prüfbedarf in 43 Gruppen; die kontrollierte Einzelprüfung lieferte 226 vollständige technische Zeilen ohne Ausblendung. Die temporären Serverkopien wurden erst nach erfolgreicher Browser- und Prüfsummenkontrolle entfernt; die vorherigen Dateien liegen in der lokalen Deployment-Sicherung. Keine Datenbankänderung.

Für die fachlich lesbare Zuordnung wurden `app/Services/OfferFreightSnapshotReviewDisplayService.php`, `app/Http/Controller/OfferFreightSnapshotRecoveryController.php` und `app/Views/system/offer-freight-snapshot-recovery.php` gemeinsam produktiv bereitgestellt. Der neue Dienst lädt Angebotsnummer, Unternehmen und Titel nur für die im Recovery-Bericht bereits enthaltenen Angebots-IDs. CLI-Ausgabe und Recovery-Fachlogik bleiben technisch und unverändert. Die produktive Browserprüfung bestätigte die Angaben und den sicheren Angebotsbutton in allen 43 Gruppen; die drei Serverdateien wurden per SHA-256 rückgeprüft. Keine Migration oder Konfigurationsänderung. Regressionen: `php tests/offer_freight_snapshot_review_display_service_test.php` und `php tests/offer_freight_snapshot_recovery_page_test.php`.

Die View enthält außerdem feste Fachhinweise je Befundcode sowie einen sicheren neuen-Tab-Link zum betroffenen Frachtblock. Der Link verwendet ausschließlich die technischen IDs aus dem read-only Bericht; die Zielseite prüft ihre bestehenden Angebots- und Aktionsrechte selbst. Die Ergänzung ist produktiv bereitgestellt, im Gesamtbericht geprüft und per SHA-256 rückverifiziert. Keine zusätzliche Route und keine Schreibaktion.

`OfferFreightSnapshotReviewDisplayService` und die Prüfview wurden für Status und Angebotsdatum gemeinsam produktiv ausgeliefert. Es werden nur zwei bereits vorhandene Angebotsspalten gelesen; Statusbeschriftung und -darstellung verwenden `OfferStatusService` und `OfferStatusRenderer`. Die produktive Prüfung bestätigte Statusbadge und formatiertes Datum in allen 43 Gruppen; beide Dateien wurden per SHA-256 rückverifiziert. Keine Migration oder Konfigurationsänderung.

Nach Anschluss der Bausteinkatalog-Konfiguration an die Prüfung wurde `OfferFreightSnapshotRecoveryService` am 29.09.2026 produktiv aktualisiert und per SHA-256 rückgeprüft. Ein vollständiger manueller LTL/FTL-Baustein (`freight.tl` mit Editor `freight_spot`) benötigt keine Tarifmatrix. Die Einzelprüfung für Angebot 585 liefert daher korrekt 0 Matrixbausteine und 0 Befunde. Der wiederholte lesende Gesamtlauf enthält bei 588 Angeboten noch 24 betroffene Angebote in 25 Gruppen. Von 5 verbleibenden `missing_matrix_snapshot`-Befunden sind 4 als tatsächliche, noch offene Frachtkosten-Tabellen sichtbar; ein historischer gesperrter Baustein bleibt zur Einzelprüfung stehen. Es wurden keine Angebots- oder Matrixdaten geändert.

### Eindeutig falsch gespeicherte Matrixzeilen-Verknüpfung

Die Einzelprüfung für Angebot 567 weist 60 Frachtpositionen in zwei Matrixblöcken aus. Angebot, archivierter PDF-Stand, gespeicherte Angebotspositionen, Zonen und Preise sind vollständig. Jede Matrixzelle ist eindeutig mit ihrer Angebotsposition verbunden, ihre `offer_matrix_row_id` bezeichnet aber keine Zeile des eigenen Matrixstands. Im selben Matrixstand ist über den gespeicherten `source_price_row_id` jeweils genau eine passende Zielzeile vorhanden. Damit ist keine fachliche Auswahl erforderlich.

Der Leselauf klassifiziert diesen Fall als `lines_repairable` und nicht als manuellen Befund. Ein Schreiblauf ändert ausschließlich die Zeilen-ID der bereits verknüpften Zelle und verwendet Angebots-, Matrix-, Zell-, Positions- und alte Zeilen-ID als optimistische Bedingung. Zone, Preis und sonstige Angebotsdaten werden nicht geändert. Ist die Zielkombination aus Matrixzeile und Zone bereits durch eine andere Zelle belegt, bleibt der Fall zur manuellen Prüfung stehen. Der gesamte Lauf bleibt transaktional und ist idempotent. Service, Sysadmin-Ansicht und CLI wurden produktiv bereitgestellt und per SHA-256 gegen den lokalen Stand geprüft.

Vor einem produktiven Schreiblauf erneut lesend prüfen:

```bash
/opt/plesk/php/8.5/bin/php tools/recover-offer-freight-snapshots.php --offer=567 --json
```

Erwartet werden 60 exakt reparierbare und 0 manuell zu prüfende Positionen. Der ausdrücklich bestätigte Lauf lautet:

```bash
/opt/plesk/php/8.5/bin/php tools/recover-offer-freight-snapshots.php --offer=567 --apply --confirm=RECOVER_SAVED_OFFER_SNAPSHOTS --json
```

Das System unterstützt ausschließlich stabile PHP-Versionen der Reihe 8.5.x (`>=8.5.0 <8.6.0`). Das Werkzeug prüft beide Versionsgrenzen vor dem Composer-Bootstrap. `/usr/bin/php8.3` ist deshalb für diesen Lauf ungeeignet und beendet sich vor jedem Datenbankzugriff; auch PHP 8.6 und spätere Reihen sind noch nicht freigegeben. Danach denselben Leselauf mit dem Plesk-PHP wiederholen. Erwartet werden 60 vollständige, 0 reparierbare und 0 manuell zu prüfende Positionen. Der Browserweg bleibt ausschließlich lesend und bietet absichtlich keine Schreibaktion.

Der produktive Schreiblauf für Angebot 567 wurde am 29.09.2026 ausgeführt. Die unmittelbar danach über die Sysadmin-Seite wiederholte Nur-Lese-Prüfung bestätigt: 1 Angebot, 2 aktive Frachtblöcke, 60 geprüfte und vollständige Frachtpositionen, 0 reparierbare Positionen, 0 manuell zu prüfende Positionen und 0 fehlende Matrix-Mandantenzuordnungen. Es bestehen keine Befundcodes oder Prüfgruppen mehr.

Die Auswertung gruppiert sichere Kandidaten als `repair_groups` nach Angebot und Reparaturart; technische Einzelpositionen stehen unter `repair_candidates`. Dadurch werden bestätigungspflichtige Läufe je Angebot möglich. Die Produktivprüfung zeigte zunächst ausschließlich `relink_matrix_row`: Angebot 180 mit 225, Angebot 577 mit 117 und Angebot 535 mit 60 Positionen. Alle drei Läufe wurden einzeln ausgeführt. Die direkte Nur-Lese-Nachprüfung bestätigte je Angebot sämtliche Positionen als vollständig und jeweils 0 reparierbare, 0 manuell zu prüfende sowie 0 mandantenseitig offene Datensätze.

Angebot 227 enthielt zusätzlich einen vollständigen gespeicherten Frachtstand in 225 Zellen, deren alter Matrixkopf und alte Matrixzeilen nicht mehr vorhanden waren. Der kontrollierte Einzellauf ordnete ausschließlich die bereits gespeicherten Zellen dem leeren aktuellen Angebotsmatrixstand zu, legte 25 Zeilen aus den gespeicherten Angebotspositionen an und erzeugte keine neue Zelle. Wegen des nachgelagerten SQL-Audits darf das Werkzeug nach INSERTs nicht den allgemeinen `lastInsertId()` verwenden; für `offer_freight_matrix_rows` und `offer_freight_matrix_cells` wird jetzt `AuditedPDO::lastInsertIdForTable()` verwendet. Der erforderliche zweite Einzellauf korrigierte die dadurch zunächst auf Audit-IDs statt Matrixzeilen-IDs gesetzten 225 Zeilenverweise. Abschlussprüfung: 225 aktive Positionen vollständig, 261 inaktive historische Positionen unverändert, kein Reparatur-, Fachprüf- oder Mandantenzuordnungsbedarf.

Die nachfolgende Gesamtkontrolle meldet 735 vollständige, 1.922 inaktiv-historische, 572 exakt reparierbare und 538 manuell zu prüfende Positionen bei 3.767 Positionen insgesamt. Exakte Kandidaten bleiben auf vier einzeln zu bestätigende Angebote begrenzt: 186/225, 307/225, 378/117 und 394/5. Kein globaler Schreiblauf. Die 543 technischen manuellen Befunde verteilen sich auf 346 `ambiguous_saved_zone`, 137 `conflicting_orphan_line_link`, 5 objektbezogene `missing_matrix_snapshot` und 55 `tariff_snapshot_mismatch`; betroffen sind 17 Angebote. Vor jeder weiteren Einzelfallübernahme vollständige Sicherung, lesende Einzelprüfung, bestätigten Lauf mit `--offer=<ID> --apply --confirm=RECOVER_SAVED_OFFER_SNAPSHOTS` und unmittelbare Nur-Lese-Nachprüfung durchführen.

Angebot 378 (AN26-00038-V3) ist fachlich vollständig: Das produktive PDF enthält sieben Seiten und eine Frachtmatrix mit 13 Zeilen × 9 Zonen. Nach geschützter Einzelfallsicherung wurden 13 technische Matrixzeilen angelegt und 117 vorhandene historische Zellen eindeutig zugeordnet; keine neue Preiszelle wurde erzeugt. Der Vergleich mit der Sicherung bestätigt unveränderte Preise, Währungen, Zonen und Positionsbezüge sowie unveränderte Angebots-, Tarifpositions- und Matrixkopfdaten. Bei den Bausteindaten unterschied sich nach der PDF-Kontrolle ausschließlich `updated_at` von Baustein 4591. Die unabhängige Nur-Lese-Prüfung bestätigt 117 vollständige Positionen und jeweils 0 reparierbare, manuell zu prüfende oder mandantenseitig offene Positionen. Das neu erzeugte PDF zeigt weiterhin alle 117 Preise.

Die vollständige Einzelfallsicherung der sechs betroffenen Angebotstabellen einschließlich Schema liegt außerhalb von `httpdocs` unter `private/offer-recovery-backups/offer-378-before-20260929-101444.json` (Verzeichnis 0700, Datei 0600). Sie enthält 1 Angebot, 30 Bausteine, 117 Tarifpositionen, 1 Matrixkopf, 0 damalige Matrixzeilen und 117 Zellen. SHA-256: `11eef87d04cd9a85e8acb18ac416bd8d3b8d9a5e8f63dd2e066bd3674518a09a`. Für eine gezielte Rücknahme ausschließlich die gesicherten Zellverknüpfungen bei unverändertem Nachzustand wiederherstellen und die 13 neu angelegten, dann unreferenzierten Zeilen entfernen; keine pauschale Angebots- oder Datenbankrücksetzung bei zwischenzeitlichen Änderungen.

Der anschließende lesende Gesamtlauf umfasst 589 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen: 852 vollständig, 455 exakt reparierbar in den drei unveränderten Angeboten 186 (225), 307 (225) und 394 (5), 1.922 inaktiv-historisch und 538 manuell zu prüfen. Fehlende Matrix-Mandantenzuordnungen: 0. Kein globaler Schreiblauf.

Angebot 394 (WEL26-00388) ist fachlich vollständig und jetzt auch technisch vollständig zugeordnet. Nach geschützter Einzelfallsicherung wurden fünf fehlende Matrixzeilen ergänzt und die fünf vorhandenen historischen Preiszellen übernommen; keine neue Preiszelle wurde erzeugt. Der direkte Vergleich mit der Sicherung bestätigt unveränderte Angebots-, Baustein-, Tarifpositions- und Matrixkopfdaten sowie unveränderte Preise, Währungen, Zonen und Positionsbezüge. Die unabhängige Nur-Lese-Nachprüfung liefert fünf vollständige Positionen, 0 reparierbare Positionen, 0 manuelle Befunde und 0 fehlende Matrix-Mandantenzuordnungen. Das anschließend neu erzeugte vierseitige PDF zeigt weiterhin alle fünf Frachtpreise.

Einzelfallsicherung: `private/offer-recovery-backups/offer-394-before-20260929-104833.json` außerhalb von `httpdocs`, im geschützten Sicherungsverzeichnis. Enthalten sind die Schemata und Datensätze von 1 Angebot, 19 Bausteinen, 5 Tarifpositionen, 1 Matrixkopf, 0 damaligen Matrixzeilen und 5 Zellen. SHA-256: `a0ea7c5d9ad331ba5d784fddbb486ca715daef99f1c5ef35a952e9397e7fc71c`. Für eine gezielte Rücknahme bei unverändertem Nachzustand nur die gesicherten Zellverknüpfungen wiederherstellen und anschließend die fünf neu angelegten, dann unreferenzierten Matrixzeilen entfernen; keinen pauschalen Restore inzwischen veränderter Angebotsdaten ausführen.

Der anschließende produktive Gesamtlauf blieb lesend: 589 Angebote, 35 aktive Matrixbausteine, 3.767 Positionen; davon 857 vollständig, 450 exakt reparierbar in den unveränderten Angeboten 186 und 307 (je 225), 1.922 inaktiv-historisch und 538 manuell zu prüfen. Keine fehlenden Matrix-Mandantenzuordnungen und kein globaler Schreiblauf.

Die beiden letzten eindeutig reparierbaren Angebote 186 (AN26-00185) und 307 (AN26-00038-V2) wurden nach jeweils eigener geschützter Sicherung einzeln korrigiert. Je Angebot wurden 25 technische Matrixzeilen ergänzt und 225 vorhandene historische Preiszellen dem richtigen Matrixstand zugeordnet, ohne neue Preiszellen anzulegen. Die unmittelbaren Datenvergleiche bestätigen unveränderte Angebots-, Baustein-, Tarifpositions- und Matrixkopfdaten sowie unveränderte Preise, Währungen, Zonen und Positionsbezüge. Beide unabhängigen Nur-Lese-Einzelprüfungen melden 225 vollständige Positionen und jeweils 0 offene Befunde oder Mandantenzuordnungen. Die PDFs wurden vor und nach der Korrektur kontrolliert: Angebot 186 umfasst sechs Seiten, Angebot 307 neun Seiten; beide zeigen die vollständige Matrix mit 25 Zeilen × 9 Zonen.

Die Sicherungen liegen außerhalb von `httpdocs` im geschützten Verzeichnis `private/offer-recovery-backups/`: `offer-186-before-20260929-105629.json` (SHA-256 `cc6444861f37631abe1eefd4c6a5ddd7434d0e7c79127d6498f32ced04e7f553`) und `offer-307-before-20260929-105812.json` (SHA-256 `5df5899566fe9011a2b7d26e87067ba8f1678c632c486e1aa5ea991a460e463c`). Je Sicherung sind Schemata und Daten von einem Angebot, einem Matrixkopf, 225 Tarifpositionen und 225 Zellen sowie 16 beziehungsweise 30 Bausteinen enthalten; vor der Korrektur gab es jeweils keine Matrixzeilen. Für eine gezielte Rücknahme bei unverändertem Nachzustand ausschließlich die gesicherten Zellverknüpfungen wiederherstellen und anschließend die je 25 neu angelegten, dann unreferenzierten Matrixzeilen entfernen. Kein pauschaler Restore inzwischen veränderter Angebotsdaten.

Abschluss dieser Einzelfallserie am 29.09.2026: Der produktive Nur-Lese-Gesamtlauf prüft 589 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen. Davon sind 1.307 vollständig, 1.922 inaktiv-historisch und 538 manuell zu prüfen; es verbleiben 0 exakt reparierbare Positionen und 0 fehlende Matrix-Mandantenzuordnungen. Die manuellen Befunde bleiben unverändert: 346 `ambiguous_saved_zone`, 137 `conflicting_orphan_line_link`, 5 objektbezogene `missing_matrix_snapshot` und 55 `tariff_snapshot_mismatch`. Diese technischen Befunde sind einzeln mit dem gespeicherten Angebotsinhalt abzugleichen und bedeuten nicht pauschal fehlende PDF-Inhalte. Keine automatische Übernahme uneindeutiger Werte und kein globaler Schreiblauf.

Die Frachtprüfung unterscheidet jetzt zeilenbezogene historische Zonentexte von echten Zonenwidersprüchen. Beschriftungen der Form `Zone N · …` dürfen sich nur dann unterscheiden, wenn Zonennummer und Währung einheitlich sind und genau eine aktuelle Zelle derselben Quellzone mit exakt dem gespeicherten Positionstext verknüpft ist. Preis-, Zeilen-, Tarif- und Duplikatprüfungen bleiben wirksam; für fehlende Verknüpfungen wird keine Beschriftung abgeleitet. Bereits im ausgewählten Matrixstand verknüpfte Positionen werden gegen diese aktuelle Zelle geprüft. Verwaiste ältere Kopien liefern in diesem Fall keine Ersatzwerte und blockieren die gültige aktuelle Verknüpfung nicht mehr. Historische Zellen bleiben unverändert erhalten.

Produktiv ausschließlich lesend bestätigt: 373 weitere Positionen sind vollständig, ohne Datenreparatur. Alle 346 bisherigen `ambiguous_saved_zone`-Meldungen entfallen; außerdem 27 durch verwaiste Altzellen verursachte Meldungen bei den Angeboten 53 und 125. Der Gesamtlauf umfasst weiterhin 589 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen: 1.680 vollständig, 1.922 inaktiv-historisch, 165 zur Einzelprüfung, 0 exakt reparierbar und 0 fehlende Matrix-Mandantenzuordnungen. Sieben Angebote bleiben offen: 3 und 16 mit je 55 `conflicting_orphan_line_link`, 6 mit 55 `tariff_snapshot_mismatch`, sowie 166/209/210/430 mit zusammen fünf objektbezogenen `missing_matrix_snapshot`. Die 165 Positionsbefunde und fünf Objektbefunde sind getrennt zu zählen.

Betriebshinweis: Diese Änderung korrigiert die Diagnose vorhandener Daten; die gesunkenen Befundzahlen stammen nicht aus einer Preis- oder Snapshotänderung. Der vorherige Service liegt in der lokalen Deployment-Sicherung `/private/tmp/weconnect-production-backup-20260929111250-699f492c/`. Ein Code-Rollback benötigt keine Datenrückmigration, würde aber die Fehlmeldungen erneut anzeigen. Für die verbleibenden Fälle keine aktuellen Tarife als historischen Ersatz importieren und keine Preise aus alten Zellen pauschal übernehmen.

Regressionen auf isolierter MariaDB prüfen unveränderte Daten in Prüf- und Schreibmodus, mehrere obsolete Altzellen, echte Zonen-/Währungs-/Preisabweichungen, unbewiesene Beschriftungen, fehlende und doppelte aktuelle Verknüpfungen sowie die bisherigen Reparaturfälle. Service-Syntax, Prüfseiten- und Anzeige-Regressionen bestanden. Ausschließlich `app/Services/OfferFreightSnapshotRecoveryService.php` wurde mit vorheriger Dateisicherung produktiv ausgetauscht und per SHA-256 rückgeprüft. Keine Migration und kein produktiver Schreiblauf.

Früherer Zwischenstand vor der Übernahme historischer Zellen, 29.09.2026: 589 Angebote, 35 aktive Frachtblöcke und 3.767 Frachtpositionen; davon 537 vollständig, 1.922 inaktiv-historisch, 1.308 manuell zu prüfen und 0 exakt reparierbar. Matrix-Mandantenzuordnungen sind vollständig. Die 1.313 verbleibenden Befunde verteilen sich auf `ambiguous_saved_zone` 346, `missing_matrix_snapshot` 5, `missing_saved_zone` 907 und `tariff_snapshot_mismatch` 55 in 20 Angeboten. Inaktive historische Positionen gehören zu deaktivierten Bausteinen, werden im aktuellen PDF nicht ausgegeben und bleiben für Historie, Kopieren, Versionieren und mögliche Reaktivierung erhalten; sie sind kein Reparaturbestand.

Der alternative reine Prüflauf auf dem Produktivhost lautet weiterhin:

```bash
cd ~/httpdocs
/usr/bin/php8.3 tools/recover-offer-freight-snapshots.php --json
```


### Historische Matrixzeilen ohne Quellzeilen-ID (produktiv, 29.09.2026)

`app/Services/OfferFreightLegacyRowRecovery.php` zusammen mit `app/Services/OfferFreightSnapshotRecoveryService.php` ausliefern; die neue Planerklasse muss vor dem aufrufenden Service verfügbar sein. Der Planer liest keine globalen Tarife. Keine Schema-Migration erforderlich. Lokale MariaDB- und Prüfseiten-Regressionen bestanden. Beide Dateien sind produktiv bereitgestellt und per SHA-256 rückgeprüft. Die vorherige Service-Datei liegt in `/private/tmp/weconnect-production-backup-20260929113312-a298c41b/`.

Für Angebot 16 erst den Nur-Lese-Einzellauf mit PHP 8.5 ausführen und alle 55 erwarteten Kandidaten prüfen. Vor Anwendung die Angebots-, Baustein-, Positions-, Matrix-, Zeilen- und Zellbestände einschließlich verwaister Zellen geschützt außerhalb des Webroots sichern. Gezielt nur Angebot 16 anwenden; danach unveränderte Preise/Währungen/Zonen/Positionen, elf getrennte Matrixzeilen einschließlich WP und 55 eindeutige Zellverknüpfungen prüfen. Das PDF muss alle 55 Preise zeigen. Der zweite Prüflauf darf keine offenen oder reparierbaren Positionen mehr melden. Angebot 3 und 6 bleiben bis zur fachlichen Entscheidung unberührt. Kein pauschaler Schreiblauf.

Eine mögliche Datenrücknahme nur gegen den geprüften Nachzustand ausführen: ursprüngliche Zellverknüpfungen aus der Einzelfallsicherung wiederherstellen und ausschließlich die neu angelegten, dann unreferenzierten Matrixzeilen entfernen. Bestehende Angebots- und Preiswerte nicht durch einen Gesamt-Restore überschreiben. Ein reiner Code-Rollback verändert keine Angebotsdaten.

Angebot 16 (AN26-00015) produktiv abgeschlossen: Elf fehlende Matrixzeilen angelegt, 55 vorhandene historische Zellen zugeordnet, keine neuen Preiszellen erzeugt. Der unmittelbare Sicherungsvergleich bestätigt unveränderte Angebots-, Baustein-, Positions- und Matrixkopfdaten sowie unveränderte Preise, Währungen, Zonen und Positionsbezüge aller 55 Zellen. Die unabhängige Nachprüfung meldet 55 vollständige Positionen und 0 offene oder reparierbare Befunde. Das neu erzeugte achtseitige PDF zeigt auf Seite 2 wieder alle elf Preiszeilen einschließlich WP mit fünf Zonen. Der bereits zuvor vorhandene rohe JSON-Text oberhalb der Matrix ist ein separater Darstellungsbefund und wurde durch diese Datenreparatur nicht verändert.

Der anschließende produktive Nur-Lese-Gesamtlauf umfasst 591 Angebote, 35 aktive Matrixbausteine und 3.767 Positionen: 1.735 vollständig, 1.922 inaktiv-historisch, 110 manuell zu prüfen, 0 exakt reparierbar und 0 fehlende Matrix-Mandantenzuordnungen. Sechs Angebote bleiben offen: 3 und 6 mit jeweils 55 Positionsbefunden sowie 166/209/210/430 mit zusammen fünf objektbezogenen fehlenden Matrixständen. Für 3 und 6 stehen die fachlichen Entscheidungen weiterhin aus. Kein globaler Schreiblauf.

Die Einzelfallsicherung liegt geschützt außerhalb von `httpdocs`: `private/offer-recovery-backups/offer-16-before-20260929-113348.json`, SHA-256 `a90a7b4b3f072a87fd0a3c305f3149e2371edd7b81a09c716ae04fca3cdded37`. Sie enthält ein Angebot, 49 Bausteine, 55 Tarifpositionen, einen Matrixkopf, keine ursprünglichen Matrixzeilen und 55 historische Zellen.


### KI-Erkennungsbereiche und Lademeter (29.09.2026)

Die fachliche Konfiguration für Signatur- und Lademittelerkennung wird zusammen mit `AiRecognitionCatalog`, den angepassten Einstellungs-/Erkennungsdiensten, dem Controller und beiden Einstellungsviews ausgeliefert. Bestehende Konfiguration bleibt lesbar; neues Speichern schreibt Version 2. Bei Rücknahme muss eine zuvor gesicherte Konfiguration kompatibel wiederhergestellt werden, da ältere Dienste nur Version 1 kennen. Keine Schlüssel aus entschlüsselten Laufzeitwerten sichern oder protokollieren.

Die separate Migration `356_loading_meter_equipment.sql` ergänzt eine noch fehlende Lademeterart ohne Maße. Vorhandene Katalogcodes und bewusst inaktive Lademeterarten bleiben erhalten. Den aktuellen Migrationsstatus und den geplanten Batch prüfen und die Datei über den üblichen CLI-Migrationsablauf ausführen. Erkennungsdienst und `OfferLoadingUnitRecognitionService` gemeinsam bereitstellen. Lokale MariaDB- und Browserregressionen liefen ausschließlich mit synthetischen Daten; die Änderung wurde nicht produktiv ausgerollt.

## KI-Anfrageprotokoll (Migration 357)

`_database/migrations/357_ai_request_logs.sql` ergänzt die eigenständige Tabelle `ai_request_logs` ohne Änderung bestehender Fachdaten. Migration ist wiederholbar. Vor Aktivierung der neuen Seite den regulären geprüften CLI-Migrationsablauf verwenden; bereits offene andere Migrationen vorher wie üblich prüfen. Danach als Superadmin **Protokollierung → KI-Protokoll** aufrufen. Die Seite darf ohne Superadminrolle nicht erreichbar sein. Logverzeichnis `storage/logs/ai` für das PHP-Konto beschreibbar halten; keine Freigabe im Webserver ergänzen.

Gemeinsam ausliefern: `AiRequestLogService`, `AiRequestLogContext`, `AiRequestLogController`, View `system/ai-request-log.php`, die vier instrumentierten KI-/Kostenservices sowie Route und gemeinsamer Einstellungskatalog. Die Protokollierung benötigt keine Änderung des Frontcontrollers und keine zusätzlichen Secrets. Bei Rücknahme des Codes die Tabelle mit ihren historischen Einträgen erhalten. Ausfallprotokolle und Aufbewahrung sind in [Integrationen](06-integrationen.md#eigenes-ki-anfrageprotokoll) beschrieben.

Regressionen: `php tests/ai_request_log_service_test.php`, `php tests/ai_request_log_controller_test.php`, `php tests/ai_request_log_mariadb_test.php` (isolierte lokale synthetische MariaDB), `php tests/settings_tenant_navigation_test.php`, `node tests/ai_request_log_browser_test.js` (Playwright, lokale Fixtures). Bestehende Signatur-/Lademittel-/Kostenservice-Tests mit ausführen; keine echten kostenpflichtigen Anbieteraufrufe für diese Tests erforderlich.


Die Anweisungsversionierung ergänzt `AiInstructionVersionService` und `public/assets/admin/ai-instruction-versions.js`; beide gemeinsam mit den aktuellen KI-Einstellungsviews/-diensten ausliefern. Es entsteht keine weitere Tabelle. Beim Sichern/Rücknehmen der Konfiguration die enthaltenen `instruction_versions` und `active_instruction_versions` vollständig erhalten; keine automatische Bereinigung historischer Fassungen. Ältere Programmstände ohne Versionsverwaltung sollten diese Konfiguration nicht erneut speichern.

### Fehlende Matrixstände ohne Positionen (29.09.2026)

Die Prüfseite muss auch bei 0 manuell zu prüfenden Positionen warnen, wenn Objektbefunde vorliegen. Dies betrifft die fünf leeren aktiven Matrixbausteine der Angebote 166/209/210/430. Die korrigierte View wurde produktiv mit Angebot 166 geprüft. Keine Migration oder Angebotsdatenänderung nötig. Die vorherige View liegt in `/private/tmp/weconnect-production-backup-20260929114851-80297c65/`; ein Code-Rollback würde die irreführende Erfolgsmeldung wiederherstellen.

Für 166 zunächst die vorhandenen Versandarchive (Dokumente 264–266) inhaltlich prüfen. Der reguläre Download wurde im Browser durch `ERR_BLOCKED_BY_CLIENT` blockiert; die Archivdateien wurden deshalb noch nicht als Wiederherstellungsquelle bestätigt. Für die Entwürfe 209/210/430 gibt es keine gespeicherten Dokumente oder anderen Versionen der Angebotsfamilie. Aktuelle globale Tarife dürfen fehlende historische Werte nicht automatisch ersetzen. Die Bausteine bis zur fachlichen Klärung weder als vollständig markieren noch stillschweigend deaktivieren.

Deployment-Nachprüfung noch offen: Der abschließende FTP-Download zum SHA-256-Vergleich und die Bereinigung der temporären Server-Dateisicherung wurden nicht ausgeführt, weil die automatische Freigabeprüfung ihr Nutzungslimit erreicht hatte. Die produktive Browserprüfung war erfolgreich; lokale und temporäre Server-Sicherung bleiben erhalten. Nach wieder verfügbarer Freigabeprüfung das Manifest `/private/tmp/weconnect-production-backup-20260929114851-80297c65/manifest.json` mit dem vorhandenen Prüfwerkzeug abgleichen und erst danach die temporäre Server-Sicherung bereinigen.

Fortschreibung Angebot 166, 29.09.2026: Das vom Nutzer bereitgestellte Original zu Archivdokument 266 wurde nun geprüft. Es zeigt bereits auf Seite 2 „Keine Frachtkosten-Matrix vorhanden“ (AN26-00165, Versand 22.07.2026 15:12:13, zehn Seiten). Es enthält keine rekonstruierbare Grundfrachtmatrix. Die Browser-Downloadsperre wurde nicht umgangen; Prüfung erfolgte an der bereitgestellten lokalen Datei. Keine Datenreparatur vorgenommen. Fehlende Preise dürfen weder aus Zuschlagstabellen noch aus AN26-00166 oder heutigen Tarifen ersetzt werden.

## KI-Anweisungshistorie: Speicherkapazität (Migration 358)

`_database/migrations/358_ai_settings_longtext.sql` erweitert `offer_settings.setting_value` von `TEXT` auf `LONGTEXT`, ohne Werte zu ändern. Vor Nutzung längerer Anweisungshistorien ausführen. Die wiederholbare Erweiterung wurde am 29.09.2026 auf der betroffenen Produktivdatenbank über phpMyAdmin ausgeführt; beim regulären Migrationslauf darf sie erneut ausgeführt und registriert werden. Nicht auf `TEXT` zurücksetzen: vorhandene Fassungen können die alte Grenze bereits überschreiten.

`AiSettingsService`, `AiSettingsDataException` und `AiSettingsController` gemeinsam bereitstellen. Die neue Byteprüfung verhindert stilles Abschneiden auch bei nicht-striktem SQL-Modus und noch nicht migrierten Installationen. Beschädigte Altdaten werden weder überschrieben noch stillschweigend durch Standardwerte ersetzt. Wiederherstellung und produktive Einzelfallprüfung sind im Integrationskapitel bzw. Changelog beschrieben. Regression: `php tests/ai_settings_storage_mariadb_test.php` auf der isolierten lokalen Socket-Testinstanz sowie die KI-Einstellungs-, Bearbeitungs- und Versionstests. In diesem Arbeitsschritt kein PHP-Deployment; die produktive Schema-/Datenreparatur und anschließendes Speichern im Browser sind abgeschlossen.


Fortschreibung 29.09.2026, Quelle für Angebot 166: Der Nutzer bestätigt Angebot 3 einschließlich des korrekten Palettentausch-Abschlags von 3,00 EUR. Dieser ist bereits in den gespeicherten Positionsnettopreisen enthalten; nicht nochmals anwenden. Die Herkunft von 166 aus Angebot 3 ist durch Audit 2697681 belegt. Die gezielte Nur-Lese-Vorprüfung verweigert den Wiederaufbau wegen widersprüchlicher WP-/9-/10-Paletten-Zuordnung bei 15 Positionen. Keine Datenänderung oder Übernahme ausgeführt; fachliche Bestätigung angefragt. Details und Sicherungsnachweis in `_docs/angebot-fracht-einzelpruefung-3-6-16.md`. Der allgemeine Recovery-Service bleibt unverändert konservativ.


Fortschreibung 29.09.2026 – Preise für Angebote 3/166 konkretisiert: Die letzte Nutzervorlage gibt alle 55 Ausgangspreise vor, davon sind je Feld 3,00 EUR abzuziehen. Der gezielte produktive Nur-Lese-Prüflauf bestätigt ein vollständiges 11×5-Raster und genau 15 erforderliche Korrekturen bei 9/10 Paletten und WP. Preisübersicht und genauer Änderungsumfang stehen in `_docs/angebot-fracht-einzelpruefung-3-6-16.md`. Der Schreiblauf wurde durch die automatische Freigabeprüfung wegen der zusätzlich erforderlichen Beschriftungskorrekturen und Matrixkopie abgelehnt; ausdrückliche Bestätigung ausstehend. Keine produktive Änderung, keine abgeschlossene Abnahme und keine Änderung der Befundzahlen.


Abschluss 29.09.2026 – Angebote 3/166: Nach ausdrücklicher Nutzerfreigabe „ja, korrigieren“ wurden die 15 Preis-/Positionsbeschriftungskorrekturen in Angebot 3 und die identische Matrixübernahme nach Angebot 166 produktiv angewendet. Frische Sicherung mit SHA-256 geprüft, erlaubte Änderungen vor Commit abgeglichen, historische Altzellen und Versandarchive erhalten. Beide unabhängigen Frachtstandprüfungen melden je 55 vollständige Positionen und 0 offene Befunde; beide achtseitigen PDFs zeigen auf Seite 2 das vollständige bestätigte 11×5-Preisraster. Frühere Freigabesperre aufgehoben. Kein neuer globaler Gesamtlauf. Separat offen: PDF-Kopfparameter 0–900 kg / 180 cm / nicht stapelbar weichen vom gespeicherten Matrixkopf 0–600 kg / 150 cm / stapelbar ab; nicht Gegenstand der vorgenommenen Preisänderung. Sicherungsnachweis, Abnahmeumfang und offener Befund: `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.


Ergänzender Abschluss 29.09.2026: Der Nutzer bestätigt 0–900 kg, 180 cm, nicht stapelbar als korrekte Matrixparameter. Beide gespeicherten Matrixköpfe (Angebote 3/166) wurden nach eigener Sicherung transaktional auf diese bestätigten PDF-Angaben angeglichen. Ausschließlich drei Kopffelder geändert und vollständig zurückgelesen; Preise unverändert. Der zuvor dokumentierte Kopfparameter-Befund ist geschlossen. Details und Sicherung in `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.

## Vereinfachte KI-Anweisungsansicht

Gemeinsam bereitstellen: `app/Views/settings/ai.php`, `ai-recognition.php`, `public/assets/admin/ai-instruction-versions.js?v=3`, das neue `ai-settings.css?v=1` und `AiSettingsController` (erhält den ausgewählten Bereich nach dem Speichern). Der Controller benötigt auch die zuletzt ergänzten `AiSettingsService` und `AiSettingsDataException`; Migration 358 muss bereits vorhanden sein. Die Darstellung ändert keine gespeicherten Regeln, Modelle oder Versionsstände. Bestehende URLs und POST-Feldnamen bleiben erhalten.

Regression: `tests/ai_settings_page_test.php`, `ai_settings_controller_test.php` und `ai_settings_browser_test.js` (1440/390 px, Bereichswechsel ohne Datenverlust, Vorlagenübernahme, Entwürfe/Aktivierung, Direktlinks, Formularvalidierung in verborgenen Feldern und Bedienbarkeit ohne JavaScript). Zusätzlich bestehende fachliche KI-Einstellungs-/Versionstests ausführen.


Aktualisierter produktiver Gesamtlauf, 29.09.2026: 592 Angebote, 35 aktive Frachtblöcke, 3.822 Positionen; 1.845 vollständig, 1.922 inaktiv-historisch, 55 manuell zu prüfen, 0 exakt reparierbar, 0 fehlende Mandantenzuordnungen. Vier Angebote bleiben offen: 6 mit 55 widersprüchlichen Tarifzuordnungen sowie 209/210/430 mit zusammen vier fehlenden Matrixständen. 3/166 sind auch im Gesamtlauf ohne Befunde. Fachliche Auswahl des geltenden Stands für Angebot 6 angefragt. Keine weitere Angebotsdatenänderung. Einzelheiten und nächste Entscheidungen in `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.

Produktivprüfung am 29.09.2026 abgeschlossen: Das CLI-Paket `private/weconnect-ai-ui-20260929.php` meldete mit `--check` für alle sieben Dateien `UNCHANGED`; der produktive Stand war bereits bytegenau identisch. Kein erneutes Ersetzen notwendig. Private Sicherung des geprüften aktuellen Stands und SHA-256-Manifest: `private/ai-ui-20260929-124304-a7fa3f/` (keine Sicherung der früheren Oberfläche). Live sind die Bereichsauswahl, der einzelne Editor und die eingeklappten Zusatzbereiche sichtbar; aktive Signatur-Version 3 und Lademittel-Version 5 blieben erhalten. Das Paket führt ausschließlich per CLI aus. Für spätere Änderungen frisch aus dem dann aktuellen lokalen Stand erzeugen, privat hochladen, zunächst `--check` ausführen und nur bei erwarteten Abweichungen mit `--apply` bereitstellen.

Fortschreibung 29.09.2026 – Angebot 6 datenbankseitig abgeschlossen: Die aktuelle Matrix 38 / Tarif 7 mit 20 Positionen bleibt in Baustein 184 aktiv und preislich unverändert. 55 ältere Positionen und der leere Matrixkopf 37 liegen jetzt im neuen inaktiven historischen Baustein 8410. Vorherige hashgeprüfte Sicherung und vollständiger Vergleich aller erlaubten Bestandsänderungen; keine Löschung oder Änderung von Versandarchiven. Einzellauf: 20 vollständig, 55 inaktiv, keine Befunde. Neuer produktiver Service-Gesamtlauf: 592 Angebote, 35 aktive Frachtblöcke, 3.822 Positionen, davon 1.845 vollständig und 1.977 inaktiv; 0 manuell zu prüfende Positionen, 0 reparierbare Positionen, 0 fehlende Mandantenzuordnungen. Nur vier fehlende Matrixstände in den Entwürfen 209/210/430 verbleiben. Keine Kopierherkunft aus den geprüften Audit-Ereignissen belegt. Preisquelle beziehungsweise Bedarf dieser Bausteine fachlich offen. PDF-Sichtprüfung von Angebot 6 nach Änderung und Aktualisierung der Web-Prüfseite noch offen: Webanmeldung abgelaufen, Browser nach Anmeldeklick nicht erreichbar. Details und Sicherungsnachweis: `_docs/angebot-fracht-einzelpruefung-3-6-16.md`.

Betriebshinweis Angebot 6: Baustein 8410 bleibt deaktiviert. Matrix 37 besitzt weiterhin keine Zeilen/Preiszellen und benötigt vor jeder Reaktivierung eine separate belegte Wiederherstellung und fachliche Prüfung. Die private Sicherung `private/offer-recovery-backups/offer-6-before-history-split-20260929-124324.json` aufbewahren. Ein Restore muss spätere Änderungen berücksichtigen und darf den historischen Baustein nicht ungeprüft aktivieren. Keine neue Anwendungsversion oder Migration erforderlich; ausschließlich eine gezielte Bestandskorrektur.


## PDF-Matrixbeschreibung aus Editor.js (29.09.2026)

Gemeinsam bereitstellen: `app/Views/OfferFreightPdfRenderer.php` und `app/Views/offers/freight/matrix-pdf.php`. Bestehende Hilfsfunktionen in `app/Helpers/helpers.php` werden unverändert verwendet. Keine Migration oder Datenkorrektur nötig. Vor Bereitstellung aktuelle Serverdateien privat sichern und gegen den erwarteten Ausgangsstand vergleichen; fremde Änderungen nicht überschreiben. Rücknahme durch Wiederherstellung ausschließlich dieser beiden gesicherten Dateien.

Die Ausgabe wandelt gespeichertes Editor.js in Text um, lässt leere Beschreibungen weg und erhält Zeilenumbrüche bei weiterhin escapeter Ausgabe. Betrifft den gemeinsamen Matrixrenderer einschließlich der mandantenbezogenen PDF-Ausgabe. Tests: `offer_freight_pdf_renderer_test.php`, `tenant_offer_pdf_matrices_test.php`, `offer_freight_pdf_single_line_prices_test.php`, `offer_freight_pdf_dimensions_source_test.php` erfolgreich. Der erste Test erzeugt auch eine echte mehrseitige PDF. Live-Abnahme nach Bereitstellung: Angebot 6, Seite 2; kein JSON oberhalb der unveränderten 20 Preise, weiterhin acht Seiten. Aktuell lokal getestet, noch nicht produktiv bereitgestellt (Plesk-Anmeldung angefragt). Versandarchive unverändert belassen.


Abschluss 29.09.2026 – PDF-Frachtbeschreibung produktiv: Die beiden getesteten Darstellungsdateien sind nach Prüfung des Ausgangsstands und privater Sicherung bereitgestellt. Die neu erzeugte achtseitige PDF von Angebot 6 zeigt auf Seite 2 alle 20 unveränderten Preise ohne Editor-JSON. Damit ist die Frachtmatrix-Sichtprüfung abgeschlossen; keine weitere Angebotsdatenänderung und kein Eingriff in Versandarchive. Sicherung relativ zu `~/httpdocs`: `../private/pdf-matrix-description-20260929-163625/`. Nachweis und Zielhashes: `_docs/angebot-fracht-einzelpruefung-3-6-16.md`. Die vier offenen Matrixstände in 209/210/430 bleiben fachlich zu klären.


## Angebotsarchive und Freigabeübergang – Produktivprüfung 29.09.2026

Alle 1.068 registrierten PDF-Archive zu 514 Angeboten stimmen hinsichtlich Angebotsbezug, Mandantenzuordnung, Unveränderlichkeitskennzeichnung, Pfad, Lesbarkeit, Dateigröße, PDF-Header und SHA-256 mit den gespeicherten Nachweisen überein. Ausschließlich lesend geprüft; kein Archiv neu erzeugt oder ersetzt. Das belegt keine Gleichheit mit heutigen Angebotsinhalten.

`tenant_offer_approval_documents` und die weiteren Betriebs-/Versandtabellen sind produktiv vorhanden, aber leer. Vor Aktivierung der neuen Mandantenfreigabe/-versandkette ihre Struktur gegen die lokalen Schemasignaturen prüfen und den Übergang der 29 freigegebenen sowie drei angeforderten Angebote vorbereiten. Zwölf der 29 haben kein Ereignisarchiv `approved`; historische Versandarchive dürfen daraus nicht stillschweigend eine Inhaltsfreigabe erhalten. Keine pauschale Statusrücksetzung oder Ableitung historischer Hashes aus aktuellen Daten. Prüfumfang, IDs und Grenzen: `_docs/angebot-archiv-freigabe-bestand.md`. Die Frachtentwürfe 209/210/430 sind auf Nutzerwunsch zurückgestellt; ihre Befunde bleiben sichtbar.


## 29.09.2026 – Schema-Paket für Freigabe- und Versandnachweise vorbereitet

Das separat abgelegte Paket `_database/staged/tenant-offer-workflow/offer_workflow_01_delivery_evidence.sql` bündelt die lokalen Schritte 036 und 053–058 und schafft acht Nachweistabellen, Versandklärungsfelder/-indizes sowie den Katalogscope `offers.delivery.reconcile` ohne Rechtevergabe. Quellprüfsummen und Ablauf-/Wiederanlaufverfahren liegen daneben. Die lokalen Integrationstests `tenant_offer_release_package_mariadb_test.php` und `tenant_offer_workflow_mariadb_test.php` bestanden: echte Migration, protokollierter Wiederanlauf ohne erneute Ausführung, Bestandserhalt, keine automatische Altfreigabeübernahme und vollständige Freigabe-/Archiv-/Versandkette mit simuliertem Mailtransport.

Korrigierter produktiver Nur-Lese-Abgleich, keine Migration ausgeführt: Die Grundschlüssel, alle acht Nachweistabellen und 14 Betriebsgrundlagentabellen sowie `offers.tenant_status_revision` sind vorhanden; die 22 geprüften Tabellen sind leer. Das aktuelle Migrationsprotokoll belegt ihre Anlage nicht als jüngere reguläre Migration. Vor jeder Datenübernahme deshalb Strukturvergleich gegen `_database/staged/tenant-offer-foundations/schema-signatures.json`; auf dem aktuellen Produktivbestand keines der Neuaufbaupakete ausführen. Der neue Angebotsweg ist im Code weiterhin auf `APP_ENV=local` begrenzt.

Nach gemeinsamer Bereitstellung von `app/Tenancy/TenantOfferRolloutCheck.php`, `tools/check-tenant-offer-rollout.php` und dem Signaturmanifest erfolgt der reine Prüflauf mit `/opt/plesk/php/8.5/bin/php tools/check-tenant-offer-rollout.php --json`. Rückgabecode 0 bestätigt nur die Struktur. Der Abschnitt `activation` zeigt getrennt, welche Zuordnungen leer sind; das Werkzeug ändert weder Tabellen noch Daten und aktiviert keinen Arbeitsbereich.

Nächster Schritt: vorhandene Tabellen strukturell vergleichen, nur belegte Differenzen migrieren und anschließend die Wenzel-Zuordnungen sowie den kontrollierten Übergang der 32 historischen Freigabe-/Anforderungsfälle vorbereiten. Keine Umstellung von Produktion auf die lokale Umgebung, keine automatische Freigabe heutiger Inhalte und keine Änderung der zurückgestellten Entwürfe 209/210/430.

### Abschluss des produktiven Strukturabgleichs am 29.09.2026

Die aktualisierten Schemaquellen und die eng begrenzte Differenzdatei wurden nach Sicherung der bisherigen Dateien bereitgestellt. Dateisicherung relativ zu `~/httpdocs`: `../private/tenant-offer-schema-files-before-20260929-1910/files.tar.gz`, SHA-256 `055fe8c6b5f7d0170524666fda0d8689645d203ecacf1416b5905fd7a3bfcd3b`. Die sechs aktuellen Tabellendefinitionen liegen mit Modus `0600` unter `../private/tenant-offer-charset-before-20260929-1912/definitions.sql`, SHA-256 `31952c39a9bfdfeefb9bd42d834313221ee4c60e8c890219958182c92d1d51c3`.

Vor einem möglichen Schreibschritt wurden Zeilenzahlen, Signaturen und Kollationen erneut direkt geprüft. Ergebnis: sechs von sechs Tabellen leer, Gesamtprüfung `22/22` passend, Tabellenstandard `utf8mb4_general_ci`; definierte ASCII- und JSON-Sonderkollationen unverändert. `production-differences/01_utf8mb4_general_ci.sql` wurde deshalb nicht ausgeführt. Es wurden keine Betriebsdaten befüllt und kein Arbeitsbereich aktiviert. Ein künftiger Einsatz der Differenzdatei ist nur nach erneutem Nachweis exakt ihres dokumentierten Ausgangszustands zulässig.

### Bestehende Angebotsressourcen Wenzel zuordnen

Gemeinsam bereitstellen: `app/Tenancy/TenantOfferResourceOwnership.php` und `tools/assign-wenzel-offer-resources.php`. Zuerst ausschließlich prüfen:

```sh
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-offer-resources.php --json
```

Der Bericht muss `can_apply: true`, `ready_workspaces: 0`, keine unbekannten Arten, keinen Fremdbesitz und keine verwaisten Registereinträge zeigen. Vor dem Schreibmodus die beiden Registertabellen und den Prüfbericht geschützt sichern. Der bestätigte Lauf lautet:

```sh
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-offer-resources.php --apply --confirm=ASSIGN_EXISTING_OFFER_RESOURCES_TO_WENZEL --json
```

Der Lauf ergänzt nur fehlende Registerzeilen für Wenzel, überschreibt keinen vorhandenen Besitzer, erzeugt keine Mandantenfreigabe und aktiviert keinen Arbeitsbereich. Danach denselben Prüflauf wiederholen; `missing` muss gesamt null und `owned_by_target` muss gleich `source` sein. Ein zweiter bestätigter Lauf muss null Einfügungen melden. Regression vor Bereitstellung: `php tests/tenant_offer_resource_ownership_mariadb_test.php`.

Produktivlauf 29.09.2026 abgeschlossen: 172 Zeilen eingefügt und vollständig Wenzel zugeordnet. Nachprüfung: Quelle 172, Wenzel-Besitz 172, fehlend/fremd/verwaist jeweils 0, Freigaben 0, aktive Arbeitsbereiche 0; Wiederholungslauf 0 Einfügungen. Geschützter Nachweis relativ zu `~/httpdocs`: `../private/tenant-offer-resource-ownership-before-20260929-1930/`. SHA-256: `check-before.json` `1bb334e84665e833168ab442e825bbbeb3bfb681298198e81c4e6af0e9714590`, `register-before.json` `d06264c09f9190b7443d60738807ae80b0c8ce47441815f54d6dddf296042c02`, `apply-result.json` `f04a7517a7a33a8780c061bf1a922c6806d195b84b2b2d70342a5052bcf04593`, `check-after.json` `a36cae86ebace31d196a2c89fd5422f5cb11b300cb5e7a168238ad43a7b479f2`, `rerun-result.json` `84ba67a09a62233c4f94547b22948db9a11156bf7e03f39ffc82e890307ae942`.

Die vorher nicht vorhandenen Werkzeugdateien und die README wurden vor Bereitstellung unter `../private/tenant-offer-resource-tool-before-20260929-1925/` dokumentiert beziehungsweise gesichert; SHA-256 des Sicherungsarchivs `370853c1bcb294154b38ca402908e9117073c06cce53ebb0d3099add6dfee597`. Ein Rollback der Besitzzeilen darf nur erfolgen, solange keine ausdrücklichen Freigaben oder produktiven Arbeitsbereichsaktionen darauf aufbauen; dabei den gesicherten leeren Registerstand und alle späteren Änderungen berücksichtigen.

### Interne Kontakte, Angebotsersteller und Kundenbetreuer übernehmen

Gemeinsam bereitstellen: `app/Tenancy/TenantOfferActorBootstrap.php` und `tools/assign-wenzel-offer-actors.php`. Vorschau:

```sh
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-offer-actors.php --json
```

Vor dem Schreibmodus müssen `can_apply: true`, null aktive Arbeitsbereiche, null ungültige Ersteller, null abweichende Ersteller, null mehrdeutige/unaufgelöste Verkaufszuordnungen und null zusätzliche Kundenbetreuerregisterzeilen belegt sein. Die drei Zieltabelle sowie der Prüfbericht sind geschützt zu sichern. Bestätigter Lauf:

```sh
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-offer-actors.php --apply --confirm=ASSIGN_EXISTING_OFFER_ACTORS_TO_WENZEL --json
```

Das Werkzeug ergänzt ausschließlich fehlende Wenzel-Zeilen aus den belegten Quellen. Es ändert keine Angebote, Benutzer, Kontakte oder Kontaktrollen und aktiviert keinen Arbeitsbereich. Nachprüfung und bestätigter Wiederholungslauf müssen vollständig beziehungsweise mit null Einfügungen enden. Regression: `php tests/tenant_offer_actor_bootstrap_mariadb_test.php`.

Produktivlauf 29.09.2026 abgeschlossen: 48 interne Kontakte, 597 unveränderliche Angebotsersteller und 474 aktuelle Kundenbetreuerzuordnungen wurden eingefügt, insgesamt 1.119 Registerzeilen. Nachprüfung: in allen drei Mengen 0 fehlende, 0 widersprüchliche und 0 zusätzliche Einträge; bestätigter Wiederholungslauf 0 Einfügungen. Die Gesamtprüfung blieb bei `22/22` passenden Tabellen. `ready_workspaces`, Ressourcengrants, Mailwerte, Nummernkreise, Freigabedokumente und Versandnachweise blieben jeweils 0.

Geschützter Laufnachweis relativ zu `~/httpdocs`: `../private/tenant-offer-actors-before-20260929-1950/`. SHA-256: `check-before.json` `00226cc9c8dd8ae4444a7a1c3de01c79199d87ce42df037172ace9694f00f45c`, `register-before.json` `374ede7b69ad85eb2deba841f39e780b51ff107a44e58e7f3b0eb2e2ad7253a9`, `apply-result.json` `434bfd7f78b34ab86c038924aeadebb53acd598f87b069d23355eb46f390ac52`, `check-after.json` `43bf1be6b7407099cb4b314d3bb936c5dbf240ae6140ca29360b41ee5a0e638d`, `rerun-result.json` `2dafd7ad56dcdf324b663d42b1a1e5c9f8300e2ed935486a0e0705a934f06ae6`, `rollout-after.json` `e9cb32b841fd084055f33f9aa5f1d725a82d501a6de86c0b0db403181807fca7`. Werkzeug-/README-Ausgangsstand: `../private/tenant-offer-actor-tool-before-20260929-1945/`; Sicherungsarchiv SHA-256 `c9e00d757296d05addc3ec0b9a731a93430063ead0b8406e4b405443e3475148`, Liste der vorher fehlenden Werkzeugdateien SHA-256 `cb56e457296e001d173c396817b7744374933b7ce82e0c9016e3ec33576ad424`. Eine Rücknahme der Registerzeilen ist nur zulässig, solange keine späteren Mandantenaktionen darauf aufbauen, und muss den gesicherten Vorzustand sowie alle danach entstandenen Änderungen berücksichtigen.

### Wenzel-Nummernkreise vorbereiten

Gemeinsam bereitstellen: `app/Tenancy/TenantNumberRangeBootstrap.php` und `tools/assign-wenzel-number-ranges.php`. Der Vorschau-Lauf muss Wenzel als Ziel, 0 aktive Arbeitsbereiche, 0 Konflikte sowie die belegten Bereiche `WEL`/585, `K`/15726 und `KV`/3 zeigen. Er kontrolliert außerdem, dass alle vorhandenen Angebote nur einen aktuellen Ausstellerpräfix verwenden. Vor dem Schreibmodus `tenant_operation_primary`, `tenant_number_ranges`, `tenant_number_reservations` und den Prüfbericht geschützt sichern.

```sh
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-number-ranges.php --json
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-number-ranges.php --apply --confirm=ASSIGN_WENZEL_NUMBER_RANGES --json
```

Danach müssen drei passende Bereiche, Wenzel als Primärmandant und 0 Reservierungen belegt sein; ein bestätigter Wiederholungslauf muss 0 Einfügungen melden. Das Werkzeug ändert keine globale Einstellung und aktiviert weder Rechte noch Arbeitsbereiche. Regression: `php tests/tenant_number_range_bootstrap_mariadb_test.php`.

Der produktive globale Mailtransport ist `microsoft_graph_system`; Client-Secret und OAuth-Verbindung sind vorhanden. Eine gewöhnliche Profilkopie übernimmt diese Geheimnisse nie. Für die einmalige Umstellung des Primärmandanten Wenzel steht der unten dokumentierte, transaktionale Import bereit; er verschlüsselt die Werte neu mit Mandanten- und Zweckbindung und ist kein Rückfall auf globale Zugänge.

Produktivlauf 29.09.2026 abgeschlossen: Wenzel wurde als Primärmandant registriert; `offers` steht auf `WEL`/`{prefix}{yy}-{number:5}`/585, `customers` auf `K`/`{prefix}{number:5}`/15726 und `cooperations` auf `KV`/`{prefix}{yy}-{number:5}`/3. Nachprüfung: 3 passend, 0 fehlend, 0 Konflikte, 0 Reservierungen; bestätigter Wiederholungslauf 0 Einfügungen. Gesamtprüfung weiterhin `22/22`, Arbeitsbereiche 0.

Geschützter Laufnachweis relativ zu `~/httpdocs`: `../private/tenant-number-ranges-before-20260929-2035/`. SHA-256: `check-before.json` `32b0afb6033d3c13859e77b50cac4b653047cb22a9ef7d6275af345d52044446`, `register-before.json` `3f4cd0b5b7b7d66c9b93d2955214781d92427fe7de9cf9339757bebb2ede2b03`, `apply-result.json` `a14369ce93a66201f1460e120ce3190737159d8c4ed23b71af5db8f19334f9a3`, `check-after.json` `4963ac227d263632f8b78d530c6e4ffc43847626d909d4f898823131446f40c7`, `rerun-result.json` `9fa68a6da9ec462537e93f37d17bb5b9d625dfc20dd04312bf28837ade6cace5`, `rollout-after.json` `24233c1ba043f3156422ed1d87e7939bc34d887469bd189b2f917baa1250a4b3`. Werkzeug-/README-Ausgangsstand: `../private/tenant-number-tool-before-20260929-2030/`; Sicherungsarchiv SHA-256 `eb23623af55a62e13648636418192cfaab2403b24796c1d13fae26c5746117f`, Liste der vorher fehlenden Werkzeugdateien SHA-256 `fa6b97a63713e1641931f1fe7f498e5c98f4ac6a1fcfb49d4523b4b2ffcf65d2`.
#### Neuer KV-Mandantennummernkreis für Wenzel (OP-008, 15.10.2026)

Der Nutzer hat für **neue** Kooperationsvereinbarungen `WKV{yy}-{number:5}` ab 1 festgelegt; historische Nummern und der während des Parallelbetriebs aktive globale `KV`-Zähler bleiben unverändert. Der frühere Bootstrap hat produktiv `KV`/3 in Wenzels noch nicht aktiven Mandantenbereich eingetragen. Nach Bereitstellung von `app/Tenancy/TenantCooperationNumberRangePreparation.php` und `tools/prepare-wenzel-kv-number-range.php` zuerst die lesende Vorschau ausführen und den Prüfwert, die Wenzel-ID, 0 Reservierungen, 0 vorhandene `WKV`-Vereinbarungen, 0 fremde `WKV`-Präfixe und 0 Freigaben des Wenzel-Arbeitsbereichs abgleichen. Vor dem Schreibmodus `tenant_number_ranges`, `tenant_number_reservations`, `tenant_workspace_releases`, `offer_settings`, `cooperation_agreements` und `tenant_operation_audit` geschützt sichern. Nur ein aktiver globaler Sysadmin kann den geprüften Stand atomar mit Audit übernehmen:

```sh
/opt/plesk/php/8.5/bin/php tools/prepare-wenzel-kv-number-range.php
/opt/plesk/php/8.5/bin/php tools/prepare-wenzel-kv-number-range.php --apply --actor=<aktive-Sysadmin-ID> --expected=<version-aus-vorschau>
/opt/plesk/php/8.5/bin/php tools/prepare-wenzel-kv-number-range.php
```

Die Nachprüfung muss `prepared=true`, `prefix=WKV`, `format={prefix}{yy}-{number:5}`, `next_value=1` und denselben globalen `cooperation_number_next` zeigen; eine Wiederholung schreibt nichts. Die alte `assign-wenzel-number-ranges.php`-Vorschau erwartet weiterhin den damaligen `KV`-Spiegel und ist **nach diesem Schritt nicht mehr als Idempotenzprüfung geeignet**. Keine Angebotsroute oder Arbeitsbereichsfreigabe folgt automatisch. Nach einer ersten Mandantenreservierung ist ein Rücksetzen auf `KV` oder 1 unzulässig; Fehler müssen mit der gesicherten Ausgangslage und allen zwischenzeitlichen Nummern/Vereinbarungen einzeln abgeglichen werden. Lokaler Nachweis und offene Aktivierungsschritte: `_manual/angebotsdetail-kooperation-nummernkreis.md`.

#### Mandanteneigene KV-Einleitung (OP-008, vorbereitet 15.10.2026)

Die additive Migration `449_tenant_cooperation_intro_settings.sql` und das Vorschau-/Seed-Werkzeug `tools/prepare-tenant-cooperation-intro.php` sind nur vorbereitet. Vor einem späteren kontrollierten Lauf Schema-/Wenzel-Textvorschau, eindeutige Migrationsnummer, gesicherten Serverstand und Sicherung prüfen. Die Wenzel-Übernahme benötigt einen aktuellen aktiven globalen Sysadmin und den Prüfschlüssel der unmittelbar vorherigen Vorschau; sie ändert den globalen Baustein nicht. Der produktive KV-Weg bleibt bis zur gemeinsamen Angebotsumschaltung unverändert. Befehle, Rechte, Nachweise und Rückweg: `_manual/angebotsdetail-kooperation-einleitung.md`.

#### KV-Anlageformular im Mandantenweg (OP-008, vorbereitet 15.10.2026)

Sechs zusätzliche beziehungsweise aktualisierte Laufzeitdateien bereiten das bisherige KV-Anlageformular mit mandanteneigener Einleitung, aktuellem Arbeitsmandanten, signiertem neuem Formular und geprüftem Altformular-Übergang vor. Die drei genehmigten Rücksprünge liegen nur in den neuen, noch ungerouteten Views im gemeinsamen Kopf; Wenzels Unterschriftsbeschriftung bleibt gleich, weitere Mandanten zeigen ihren Namen. Vor einem Routenwechsel Migration/Seed der Einleitung, Wenzel-Nummernkreis, vollständige KV-PDF-Anbindung und Vergleich mit dem produktiven Ablauf sowie den Umgang mit Entwürfen nach Mandantenwechsel prüfen. Upload allein aktiviert nichts. Umfang, Tests und offene Grenzen: `_manual/angebotsdetail-kooperation-formular.md`.

### Mandanteneigene Microsoft-Graph-Verbindung bereitstellen

Gemeinsam ausliefern: `TenantMailOAuthSecret.php`, `TenantM365Connection.php`, `TenantMailDelivery.php`, `GraphMailTransport.php`, beide Mandanten-Mailcontroller, die Operations-View und die drei neuen deklarativen OAuth-Routen. Vor Codeaktivierung prüfen, ob `tenant_mail_m365_connections` bereits existiert. Nur bei fehlender Tabelle die additive Datei `_database/staged/tenant-offer-foundations/production-differences/02_tenant_mail_m365_connections.sql` nach einer frischen Sicherung ausführen. Eine vorhandene Tabelle nicht erneut anlegen, sondern mit der Sollsignatur vergleichen und den Zeilenbestand getrennt ausweisen. Danach muss der Strukturprüfer 23 passende Tabellen melden. `TENANT_MAIL_KEY` darf nicht geändert werden; bei fehlendem eigenem Schlüssel gilt weiterhin `APP_KEY` mit mindestens 32 Bytes.

In Microsoft Entra für jeden verwendeten Einstiegshost die Redirect-URI `https://<entry_domain>/system/settings/tenant-operations/oauth/callback` registrieren. Erst danach `TENANT_OPERATION_UI=1` setzen, Mailprofil öffnen, Verzeichnis-ID, Anwendungs-ID, Absenderadresse und neuen Client-Secret-Wert als Vorschau speichern und **Microsoft-Konto verbinden** ausführen. Das verbundene Konto muss der Absenderadresse entsprechen. Für neue oder weitere Mandanten ist dies der reguläre Weg. Ausschließlich für die Umstellung der bereits produktiv verbundenen Wenzel-Systemmailbox darf der geprüfte Einmalimport verwendet werden. Vor operativer Aktivierung Statusanzeige, Trennen/Neuverbinden und einen ausdrücklich kontrollierten Versand prüfen. Rollback: Flag entfernen und Code zurücksetzen; die additive leere/ungenutzte Tabelle kann bestehen bleiben. Bereits erzeugte Mandanten-Tokens vor einer endgültigen Rücknahme über die Oberfläche trennen.

Produktivbereitstellung 30.09.2026 abgeschlossen: Die Tabelle und alle drei Routen waren bereits vorhanden, die Tabelle war leer und entsprach exakt der Sollsignatur. Deshalb wurde die Differenzdatei nicht erneut ausgeführt. Nach gesicherter, dateiweiser Codebereitstellung meldet der Strukturprüfer `23/23`, `nonmatching: 0`; `mail_settings`, `mail_m365_connections` und `ready_workspaces` bleiben 0. Routertests für 764 Routen, Mandanten-Routenrichtlinie, PHP-Syntax, Controller-Autoload und Login-HTTP 200 bestanden. `TENANT_OPERATION_UI` bleibt deaktiviert; kein Mailprofil, Client Secret, Token, OAuth-Zugriff und keine Nachricht wurden erzeugt. Sicherung und Vor-/Nachnachweise liegen relativ zu `~/httpdocs` unter `../private/tenant-m365-before-20260930-0500/`.

Im anschließenden Bootstrap wurde ausschließlich für den Primärmandanten Wenzel ein Mailprofil mit `transport=disabled` und ein vollständig leerer Microsoft-Verbindungsdatensatz angelegt. Es wurden keine Zugangsdaten oder Tokens übernommen und kein Versand aktiviert. Vor-/Nachnachweise liegen unter `../private/tenant-mail-bootstrap-20260930-0530/`. Vor der Freischaltung der Administrationsoberfläche ist in der bestehenden Entra-App zusätzlich `https://weconnect.wenzel-logistics.com/system/settings/tenant-operations/oauth/callback` zu registrieren; danach erhält zunächst nur das ausdrücklich bestimmte Administratorkonto Zugriff.

Fortschreibung 30.09.2026: `APP_ENV` wurde nach Sicherung des irrtümlichen Werts `local` auf `production` korrigiert, `TENANT_OPERATION_UI=1` gesetzt und die Wenzel-Mailadministration dem angemeldeten aktiven Sysadmin erteilt. `TenantPrimaryMailImport` sowie `tools/import-primary-tenant-mail.php` wurden mit Paket-SHA-256 `ae5c0f073665770de6073daaeac1dad7e9c1375534cf6a3476f1cf2bb81486b9` bereitgestellt. Vorschau, bestätigter Lauf und Wiederholungsprüfung ergaben `empty` → `imported` → `imported`; die Zugangsdaten wurden mandanten- und zweckgebunden neu verschlüsselt. Der Absenderabruf bestätigte Konto, Scopes und verfügbares Token ohne Mailversand. `tenders.delivery` und `tenders.delivery.reconcile` stehen weiterhin auf 0. Ein echter Testversand und die getrennte Mail-Scope-Aktivierung bleiben offen.

## Historische Angebotsfreigaben prüfen (30.09.2026)

Gemeinsam bereitstellen: `app/Tenancy/TenantOfferApprovalTransitionInventory.php` und `tools/check-historical-offer-approvals.php`. Vor dem ersten Lauf beide produktiven Zielpfade prüfen und den bisherigen Stand beziehungsweise das Fehlen der Dateien im privaten Deployment-Nachweis festhalten. Es ist keine Migration erforderlich.

Der produktive Prüflauf verwendet PHP 8.5 und besitzt absichtlich keinen Schreibmodus:

```sh
/opt/plesk/php/8.5/bin/php tools/check-historical-offer-approvals.php --json
```

Optional begrenzt `--tenant=<ID>` den Bericht auf einen Mandanten. Der Lauf öffnet eine eigene wiederholbare Nur-Lese-Transaktion und beendet sie mit Rollback. Er verändert keine Angebote, Prüferentscheidungen, Archive, Bindungen, Rechte oder Arbeitsbereichsfreigaben. Er liest die registrierten Freigabe-/Anforderungsarchive und prüft jede Datei gegen Pfad, PDF-Header, Größe und SHA-256.

**Korrigierte Anleitung 03.10.2026:** Der Ausgangsbericht vom 30.09. enthielt 32 Fälle (29 `approved`, 3 `requested`), davon 17 Freigaben mit Archiv und zwölf ohne Freigabearchiv. Diese Zahlen sind keine aktuelle Neuzählung. Berichtsversion 2 klassifiziert fehlende neue Bindungen als `historical_approved_archive_unbound`, `historical_approved_without_archive` oder `historical_request_unbound`; Folgeaktion ist `prepare_compatible_transition`. Eine fehlende technische Bindung fordert keine neue Freigaberunde und entwertet keine bestehende Entscheidung. Bestehende Archive nicht durch heutige Inhalte ersetzen und keine historische Inhaltsbindung direkt in SQL ergänzen.

Rückgabecode 0 bedeutet: Prüfung abgeschlossen, keine Archivintegritätsbefunde oder widersprüchlichen neuen Bindungen. Er ist keine fachliche Aktivierungsfreigabe; fehlende Bindungen können weiterhin einen kompatiblen Übergang erfordern. Rückgabecode 2 weist `archive_integrity_review_required` oder `binding_review_required` aus, Rückgabecode 1 einen technischen Abbruch. Vor Aktivierung müssen die bestehenden Entscheidungs-, PDF- und Versandwege kompatibel angeschlossen sein. **Keine pauschale erneute Freigabe für Bestandsangebote veranlassen.** Regression: `php tests/tenant_offer_approval_transition_inventory_mariadb_test.php` gegen die isolierte lokale MariaDB.

Produktivlauf 30.09.2026 abgeschlossen: Beide neuen Dateien wurden aus einem Paket mit SHA-256 `8174bbd0940f084dfec9380683819da39266674cd1fead64d5e24acb77b9046e` bereitgestellt und auf dem Server per PHP 8.5 geprüft. Zielprüfsummen: Service `72ba93f96be65c3414ffce54e64541f05e4acbec41338aeed558833436608bfe`, CLI `b00d531edeaf015d8a0e9701f06fa94bafc72fe9846b9a151b927e10166026f6`.

Der produktive Nur-Lese-Bericht endete mit Rückgabecode 0: 32 Fälle, 29 `approved`, 3 `requested`, 17 historische Freigabearchive, 12 freigegebene Fälle ohne Freigabearchiv, 0 aktuelle Bindungen, 0 Archivintegritätsbefunde und 0 widersprüchliche Bindungen. Der damalige Berichtswert `requires_new_approval_round=32` ist als technische Ausgabe überholt und keine Handlungsanweisung; seit 03.10. ersetzt ihn `requires_compatible_transition`. Nachweis und festgehaltener vorheriger Dateistand: `../private/tenant-offer-approval-inventory-20260930-0605/`; Berichts-SHA-256 `2a19b5db2190056a86df99e6d440f8d8eb2ba7645e5a09cd442502e9cd060d29`. Keine Angebots-, Freigabe-, Archiv-, Rechte- oder Arbeitsbereichsdaten wurden verändert.

## Ausschreibungsstruktur vor Produktivrollout prüfen (30.09.2026)

Zunächst nur `app/Tenancy/TenantTenderRolloutCheck.php`, `tools/check-tenant-tender-rollout.php` und `_database/staged/tenant-tender-workflow/schema-signatures.json` bereitstellen. Anschließend mit PHP 8.5 ausschließlich lesend prüfen:

```sh
/opt/plesk/php/8.5/bin/php tools/check-tenant-tender-rollout.php --json
```

Der Prüfer beginnt eine Nur-Lese-Transaktion und beendet sie mit Rollback. Er erwartet `tenders.tenant_id`, den eindeutigen Objektschlüssel `(tenant_id,id)`, die Fremdschlüssel zu `app_tenants` und zum gemeinsamen `customers(id)` sowie 17 exakt signierte Workflowtabellen. Zusätzlich prüft er Engines und Schlüsseltypen aller Abhängigkeitstabellen, zählt gültige beziehungsweise verwaiste Kundenreferenzen, zugeordnete und unzugeordnete Ausschreibungen, bereite Arbeitsbereiche, aktivierte Ausschreibungs-Scopes, Freigaben, Abgaben, Ergebnisse, Archive, Versandbelege und Kundenlinks. Ein Datensatz in `customer_tenant_relations` ist ausdrücklich keine Voraussetzung.

Rückgabecode 2 ist der normale Befund bei fehlender oder abweichender Struktur und keine Aufforderung, das Gesamtpaket sofort auszuführen. Zuerst `SHOW CREATE TABLE` beziehungsweise gleichwertige Strukturbelege, Zeilenzahlen und `schema_migrations` sichern. `_database/staged/tenant-tender-workflow/tender_workflow_01_schema.sql` darf nur auf dem im README beschriebenen leeren Ausgangsstand ohne einzelne bereits vorhandene Paketobjekte verwendet werden. Bei Teilbestand eine eigene Differenzdatei erstellen und gegen die isolierte MariaDB testen.

Die Schemaanlage ordnet keine historischen Ausschreibungen zu und erteilt keine Rechte. Eine belegte Wenzel-Zuordnung, die Scope-Einrichtung, Rollenrechte und die Arbeitsbereichsaktivierung erfolgen danach getrennt. Vor dem jeweiligen Schritt Sicherung und Prüflauf wiederholen. Regression: `php tests/tenant_tender_rollout_package_mariadb_test.php`.

Produktiver Ausgangsstand vom 30.09.2026: Rückgabecode 2, `0/17` Workflowtabellen, alle vier `tenders`-Grundlagen fehlen, aber sämtliche sieben Abhängigkeitstabellen passen. Die 120 Ausschreibungen besitzen 120 gültige gemeinsame Kundenreferenzen und 0 verwaiste Referenzen. Ausschreibungs-Scopes und bereite Workspaces: jeweils 0. Bericht und vorherige Prüferfassungen liegen unter `../private/tenant-tender-rollout-20260930-0700/`; maßgeblicher Bericht `check-shared-correct.json`, SHA-256 `b221c61ce8a6045a78b34ad098fc4893ac539b01ac4db38b7eb53e843e5cc601`. Der zuvor öffentlich hochgeladene Prüfcontainer wurde in dieses private Nachweisverzeichnis verschoben.

Für genau diesen vollständig leeren Ausgangsstand `TenantTenderSchemaInstaller` und `tools/apply-tenant-tender-rollout.php` gemeinsam mit Prüfer und Stagingverzeichnis bereitstellen. Zuerst ohne Schreiboption ausführen:

```sh
/opt/plesk/php/8.5/bin/php tools/apply-tenant-tender-rollout.php --json
```

Nur `can_apply=true` erlaubt den bestätigten Lauf:

```sh
/opt/plesk/php/8.5/bin/php tools/apply-tenant-tender-rollout.php --apply --confirm=INSTALL_TENANT_TENDER_SCHEMA_V1 --json
```

Der Installer hält einen Datenbank-Lock, prüft Paket-SHA-256, Abhängigkeiten, Migrationsregister, gemeinsamen Kundenbezug und vollständig fehlende Zielstruktur erneut. Vor DDL erzeugt er unter `../private/tenant-tender-schema-<Zeit>-<Zufall>/` Definitionen der acht Grundlagen, JSON-/SQL-Sicherung aller Ausschreibungen und eine Kopie des Pakets. Nach DDL müssen 17/17 Signaturen, exakt ein passender Migrationsnachweis, identische Anzahl und SHA-256 sämtlicher bisherigen Ausschreibungsfelder, 0 zugeordnete Ausschreibungen, 0 Workflowbelege, 0 Ausschreibungs-Scopes und 0 bereite Arbeitsbereiche vorliegen. `manifest.sha256` prüfen und danach den unabhängigen Nur-Lese-Prüfer erneut ausführen. Bei Teilbestand oder Fehler keine Einzelanweisung manuell fortsetzen; den privaten Fehlernachweis sichern und eine getestete Differenz-/Wiederanlaufentscheidung erstellen.

Produktivlauf 30.09.2026 abgeschlossen: Die frische Vorschau bestätigte den weiterhin vollständig leeren Ausgangsstand und inzwischen 121 statt zuvor 120 Ausschreibungen; alle 121 Kundenreferenzen waren gültig. Das bereinigte Auslieferungsarchiv hatte SHA-256 `0ff4d2f99fdd9fb1348aa1c26bd089f25bd3b3dc261ab6e2fdaaa8060ed789f4`. 20 SQL-Anweisungen liefen in 188 ms. Nachprüfung: 17/17 Tabellensignaturen, ein passender Migrationsnachweis, Altbestands-Hash `d36da1120596eb1542cb22dd2c14575bc062eabb24294cefae46b8b344ae9103`, 121/121 Ausschreibungen unverändert und unzugeordnet, sämtliche Workflowzähler 0, Scopes 0, bereite Arbeitsbereiche 0. Der unabhängige Prüfer endete mit Rückgabecode 0; die Wiederholungsvorschau verweigert eine erneute Installation mit Rückgabecode 2 und `can_apply=false`.

Nachweise relativ zu `~/httpdocs`: eigentliche Vorher-/Nachher-/Restore-Sicherung `../private/tenant-tender-schema-20260930-052834-c6bbe1/`; Deployment, Uploads, Zielprüfsummen, Vorschau, Ausführung, unabhängige Nachprüfung und Wiederholschutz `../private/tenant-tender-schema-deploy-20260930-0725/`. SHA-256 des Deployment-Manifests: `b2da84ff231b3b9996388192d33fe502b1a1fb73f59e75673420033f3798a0bf`; alle Einträge des Migrationsmanifests wurden mit `OK` geprüft. Keine öffentliche Paketdatei blieb liegen. Die Zuordnung der 121 Ausschreibungen, Rechtevergabe und Arbeitsbereichsaktivierung sind weiterhin getrennte, noch nicht ausgeführte Schritte.

### Historische Ausschreibungen Wenzel zuordnen (30.09.2026)

`app/Tenancy/TenantTenderHistoricalAssignment.php` und `tools/assign-existing-tenders-to-wenzel.php` gemeinsam mit dem vorhandenen Rolloutprüfer und dessen Signaturmanifest bereitstellen. Zuerst ausschließlich die Vorschau ausführen:

```sh
/opt/plesk/php/8.5/bin/php tools/assign-existing-tenders-to-wenzel.php --json
```

Nur bei `can_apply=true`, `owned_by_other=0`, vollständig leerem Workflow sowie jeweils null bereiten Arbeitsbereichen und aktiven Ausschreibungs-Scopes folgt der bestätigte Lauf:

```sh
/opt/plesk/php/8.5/bin/php tools/assign-existing-tenders-to-wenzel.php --apply --confirm=ASSIGN_EXISTING_TENDERS_TO_WENZEL_V1 --json
```

Das Werkzeug sperrt den Bestand serialisierbar, sichert die Ausgangszuordnungen privat und ändert ausschließlich `tenant_id` der noch unzugeordneten Ausschreibungen. Alle übrigen Ausschreibungsfelder werden vor und nach dem Update per SHA-256 verglichen. Eine Fremdzuordnung, ein anderer Primärmandant, verwaiste Kundenreferenzen, Workflowdaten, aktive Ausschreibungs-Scopes oder ein bereiter Arbeitsbereich brechen vor dem Update ab. Nach erfolgreichem Lauf das ausgegebene Nachweisverzeichnis einschließlich `manifest.sha256` prüfen, den Nur-Lese-Rolloutprüfer erneut ausführen und den bestätigten Zuordnungslauf einmal wiederholen; die Wiederholung muss `assigned: 0` melden. Rechtevergabe und Arbeitsbereichsaktivierung bleiben eigene spätere Schritte. Regression: `php tests/tenant_tender_historical_assignment_mariadb_test.php`.

Produktivlauf 30.09.2026 abgeschlossen: Vorschau 121 insgesamt, 0 Wenzel, 121 unzugeordnet, 0 fremd; Struktur kompatibel, gemeinsame Kundenreferenzen vollständig, 17 Workflowtabellen leer, Scopes und bereite Arbeitsbereiche 0. Der bestätigte Lauf ordnete alle 121 Ausschreibungen Wenzel zu und bestätigte den Erhalt aller übrigen Felder mit SHA-256 `a75876b0b186a3d69599922b09ee8a31e10371e1876001613628da9d27470e1c`. Der unabhängige Prüfer meldete Rückgabecode 0, 17/17 Signaturen, 121 zugeordnete und 0 unzugeordnete Ausschreibungen. Die bestätigte Wiederholung meldete `assigned: 0`; Aktivierungszähler blieben 0.

Nachweise relativ zu `~/httpdocs`: Erstlauf `../private/tenant-tender-assignment-20260930-072529-f04f96/` (Manifest-SHA-256 `924725527f3ba89dc620cf5bb0a0bfe5bf07f0219a2ed1a0e6a0134b33a3ae8`), Wiederholung `../private/tenant-tender-assignment-20260930-072701-202fdf/` (Manifest-SHA-256 `ee203af13e67e72e10ff38e488cd9b564c1729c86a8a603663b3f0ee6cf3052c`) und Bereitstellung `../private/tenant-tender-assignment-deploy-20260930-072356/` (Manifest-SHA-256 `434ede7db97e3cf79b8fd15042afae209b98ffd2fdefbef629fe4e072ea29a5b`). Sämtliche Manifesteinträge wurden mit `OK` geprüft. Vorschau-, Ausführungs-, unabhängiger Prüf- und Wiederholungsbericht besitzen zusätzlich eigene SHA-256 im Bereitstellungsnachweis.

### Ausschreibungs-Rechtekatalog ohne Aktivierung vorbereiten

Gemeinsam bereitstellen: `TenantTenderPermissionCatalog.php`, `TenantTenderPermissionCatalogInstaller.php`, `TenantPermissionPage.php`, die Rechte-View und `tools/prepare-tenant-tender-permission-catalog.php`. Vor dem Schreiben mit PHP 8.5 prüfen:

```sh
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-tender-permission-catalog.php --json
```

Nur bei `can_apply=true`, vollständiger Wenzel-Zuordnung, null aktiven oder unbekannten Ausschreibungs-Scopes, null bestehenden Ausschreibungsrechten und null bereiten Arbeitsbereichen folgt:

```sh
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-tender-permission-catalog.php --apply --confirm=PREPARE_TENDER_PERMISSION_CATALOG_V1 --json
```

Danach müssen exakt elf Katalogzeilen für Wenzel mit `is_enabled=0` vorhanden sein. Rollenrechte, Benutzer-Ausnahmen, Administratorfreigaben und Arbeitsbereich bleiben 0. In der zentralen Rechteverwaltung müssen alle elf Bereiche für den Sysadmin sichtbar und als **Vorbereitet, operativ gesperrt** markiert sein. Den bestätigten Lauf einmal wiederholen; `catalog_entries_created` muss 0 sein. Das private Nachweisverzeichnis und sein `manifest.sha256` prüfen. Eine spätere Rollenfestlegung erfolgt über die Rechteverwaltung und ist keine automatische Folge dieses Werkzeugs.

Produktivlauf 30.09.2026 abgeschlossen: Zwischen der früheren Bestandszuordnung und dieser Vorschau war Ausschreibung 125 neu und noch ohne Mandant angelegt worden. Der Katalog-Installer verweigerte deshalb erwartungsgemäß jede Änderung. Das vorhandene, gesicherte Zuordnungswerkzeug ordnete ausschließlich diese eine Zeile Wenzel zu; danach waren 122/122 Ausschreibungen Wenzel zugeordnet, 0 unzugeordnet und 0 fremdzugeordnet. Der Rechtekataloglauf ergänzte anschließend exakt elf Zeilen mit `is_enabled=0`. Rollenrechte, Benutzer-Ausnahmen, Administratorfreigaben und bereite Arbeitsbereiche blieben 0.

Der bestätigte Wiederholungslauf erzeugte 0 weitere Katalogzeilen und endete nach Korrektur der reinen CLI-Exit-Auswertung mit Rückgabecode 0. Der unabhängige Rolloutprüfer bestätigt 17/17 passende Tabellen, 122 gültige gemeinsame Kundenreferenzen sowie jeweils 0 Freigaben, Abgaben, Ergebnisse, Archive, Versandbelege und Kundenlinks. Nachweise relativ zu `~/httpdocs`: Nachzuordnung `../private/tenant-tender-assignment-20260930-082054-ac176c/` (Manifest-SHA-256 `e927b8e8f9e486147b62fc91347b53163fb26b38a322aefcf5da9db5cfc6cfda`), Erstlauf `../private/tenant-tender-permission-catalog-20260930-082129-a8e008/` (`358e4d0562be042e87670295a3a8eda99916b70d6ba66ef5add31e9baf65eaeb`), Wiederholung `../private/tenant-tender-permission-catalog-20260930-082809-d2b16d/` (`00ba0c72698afcbdbd128fc36035ff48c48173c3c85957415c2fa3576384ab52`) und Bereitstellung `../private/tenant-tender-permission-catalog-deploy-20260930-081914/` (Manifest-SHA-256 `03e2c4de77dede66227f5769c089ab82f1b392bf543a09a9b0bfa27ed73a0452`). Alle Manifestzeilen wurden mit `OK` geprüft. Die nachfolgend dokumentierten Rollenwerte sind inzwischen vorbereitet; die operative Aktivierung bleibt getrennt offen.

### Ausschreibungs-Rollenstandards ohne Aktivierung vorbereiten

`TenantTenderRoleStandardCatalog`, `TenantTenderRoleStandardInstaller` und `tools/prepare-tenant-tender-role-standards.php` gemeinsam bereitstellen. Die vollständige Matrix steht unter `_docs/mandantenfaehigkeit/rollenmatrix-ausschreibungen-wenzel.md`. Zuerst ausschließlich die Vorschau ausführen:

```sh
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-tender-role-standards.php --json
```

Nur bei vollständigem deaktiviertem Katalog, vollständig Wenzel zugeordneten Ausschreibungen, null Benutzerzuordnungen/-ausnahmen/-administratoren und null bereiten Arbeitsbereichen folgt der bestätigte Lauf. Die Audit-ID muss zu einem aktuell aktiven globalen Sysadmin gehören:

```sh
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-tender-role-standards.php --apply --actor=<SYSADMIN-ID> --confirm=PREPARE_TENDER_ROLE_STANDARDS_V1 --json
```

Erwartet werden fünf neu angelegte Mandantenrollen und 55 Rollenwerte, solange der Produktionsbestand noch leer ist. Jeder Wert wird im vorhandenen Rechteaudit erfasst. Alle elf Bereiche bleiben `is_enabled=0`; es entstehen keine Benutzerrollenzuordnungen, persönlichen Ausnahmen oder Administratorfreigaben. Den Lauf einmal identisch wiederholen; `roles_created` und `role_permissions_created` müssen beide 0 sein. Manifest prüfen und anschließend die zentrale Rechteverwaltung kontrollieren. Erst nach fachlicher Prüfung folgen Benutzerzuordnung, Scope-Aktivierung und Arbeitsbereichsfreigabe als eigene Schritte.

Produktivlauf 30.09.2026 abgeschlossen: Die Vorschau meldete fünf fehlende Rollen, 55 fehlende Werte und keine Konflikte. Der erste Schreibversuch endete an der Fremdschlüsselprüfung für die über `lastInsertId()` ermittelte Rollen-ID; die Transaktion wurde vollständig zurückgerollt. Der Installer liest die eingefügte Rolle nun eindeutig über `tenant_id` und `code` zurück. Nach erneut bestandenem isoliertem MariaDB-Test und identischer sauberer Vorschau legte der bestätigte Lauf fünf Rollen, 55 Rollenwerte und 55 Auditzeilen an. Der Wiederholungslauf erzeugte 0 Rollen und 0 Werte.

Die unabhängige Prüfung bestätigt 17/17 Workflowtabellen, 122/122 Wenzel-Ausschreibungen und 122/122 gültige gemeinsame Kundenbezüge. Alle elf Ausschreibungsbereiche bleiben deaktiviert; Benutzerrollen, persönliche Ausnahmen, Rechteadministratoren, bereite Arbeitsbereiche und Workflowzeilen bleiben jeweils 0. Nachweise relativ zu `~/httpdocs`: zurückgerollter Lauf `../private/tenant-tender-role-standards-20260930-093957-8e83e2/` (Manifest `d1feb651445433cce88dc9514e84592ae3abf20005df8616cccc029c71dddf21`), erfolgreicher Lauf `../private/tenant-tender-role-standards-20260930-095243-a81bac/` (`2ba85b8bd9b9315408e400c035a7407e2549d2d8c94ec6e4645a80157e517e86`), Wiederholung `../private/tenant-tender-role-standards-20260930-095326-bb8778/` (`06b4d65df57aa569cf2397772ad94dfdd75ad199738770baf04d10c763e41f1e`) und Bereitstellung `../private/tenant-tender-role-standards-deploy-20260930-1045/` (Manifest `5e3506cfb075998c1d5454ea4c8920fc6915654cb20a8bf1683b39d821763d33`). Alle Manifestzeilen wurden mit `OK` geprüft. Noch nicht ausführen: Benutzerzuordnung, Scope-Aktivierung und Arbeitsbereichsfreigabe.


### Preisanfrage: ausdrücklicher Gesprächsabschluss und Teilnehmerbenachrichtigung (30.09.2026)

Nach Migration 360 zusätzlich `_database/migrations/361_spot_price_request_conversation_completion.sql` bereitstellen/ausführen. Sie legt ausschließlich die Tabelle `spot_price_request_conversation_completion` an; die bestehende Laufzeit-Schemapflege erledigt dies ebenfalls idempotent. Die Tabelle verwendet InnoDB mit Fremdschlüssel auf `spot_price_requests` und Löschkaskade. Neue Tabelle in Sicherung und Restore einbeziehen. Vorhandene Nachrichten werden nicht umgeschrieben; ohne ausdrücklich gespeicherte Bestätigung erscheint ein Gespräch als offen, unabhängig von der alten automatischen Anzeige.

`PriceRequestConversationService`, `PriceRequestConversationController`, `PriceRequestConversationNotificationService`, `OfferPriceRequestService`, Übersichtscontroller/-renderer, deklarative Route und Gesprächs-/Übersichts-Views gemeinsam aktualisieren (vollständiger Umfang in `26-angebote-nach-typ.md`). Keine neuen Umgebungsvariablen, Mailpostfächer oder externen Dienste. Die neue Statusroute bleibt im nicht freigegebenen Mandantenbetrieb gesperrt. Nach Bereitstellung mit synthetischen Daten prüfen: mehrere Antworten bleiben offen, ein anderer Bearbeiter schließt per Button ab, die Übersichtsmarkierung verschwindet, weitere Nachrichten öffnen nicht automatisch, ausdrückliches Wiederöffnen setzt die Markierung wieder. Ein dritter Verfasser informiert alle anderen bisherigen Gesprächspartner und wird bei weiteren Nachrichten selbst berücksichtigt; der aktuelle Absender erhält keine Selbstbenachrichtigung. Keine echten Benachrichtigungen für technische Tests auslösen.

Bei Rücknahme des Codes die neue Tabelle samt Bestätigungen erhalten; ein alter Programmstand kann deren manuellen Status nicht darstellen. Keine destruktive Rückmigration. Lokal geprüft, noch nicht produktiv bereitgestellt.


### Korrektur: Abschluss durch letzten Verfasser und Abschlussbenachrichtigung (30.09.2026)

Gemeinsam aktualisieren: `PriceRequestConversationService`, `PriceRequestConversationNotificationService`, `PriceRequestConversationController`, `app/Views/offers/price-request-conversation.php` und `price-request-conversation-mail.php`. Keine neue Migration; vorhandene Tabelle aus Migration 361 weiterverwenden. Vor Austausch Serverfassungen sichern, nur diese fünf Dateien vergleichen und nach Übertragung per SHA-256 prüfen. Anschließend eine offene Preisanfrage als letzter Verfasser nur lesend öffnen: **Rückfrage abschließen** muss unter dem Verlauf sichtbar sein. Keinen tatsächlichen Abschluss zum Produktivtest auslösen, da dies eine Abschlussmail an alle anderen Beteiligten versendet. Lokale Tests verwenden ausschließlich simulierten Mailtransport.


Produktiv bereitgestellt am 30.09.2026: ausschließlich die fünf betroffenen PHP-Dateien nach Vergleich mit dem Serverstand ausgetauscht und per SHA-256-Rücklesen verifiziert. Vorher-/Nachherfassungen, Manifest und Prüfergebnis liegen lokal unter `/private/tmp/weconnect-conversation-deploy-58piuipf/`. Live-Nachprüfung auf Preisanfrage 19 als Verfasser der letzten Nachricht bestätigt den sichtbaren Button **Rückfrage abschließen** unter dem Verlauf samt Abschlussmail-Hinweis. Kein Abschluss ausgelöst, keine produktiven Benachrichtigungen versendet.


## 03.10.2026 – Historische Angebotsfreigaben: Berichtsversion 2

Zwei geprüfte Laufzeitdateien stehen für den Nutzerupload in ihren normalen Projektpfaden bereit: `app/Tenancy/TenantOfferApprovalTransitionInventory.php` und `tools/check-historical-offer-approvals.php`. Zusammen hochladen; Uploadumfang/Prüfsummen in `historische-angebotsfreigaben-pruefung-upload.json`. Keine Migration und keine Aktivierung. Rückweg: beide gesicherten Dateien gemeinsam zurücknehmen; keine Datenbankrücknahme. Der alte Bericht enthält dann wieder die überholte Empfehlung und darf keine neue Freigabe auslösen.

JSON-Vertrag: `report_version=2`, `requires_compatible_transition` ersetzt `requires_new_approval_round`; drei Klassen sind wie oben umbenannt. `binding.current_content_verified` ist nur bei tatsächlich geprüftem aktuellem Dokument-/Inhaltsbezug wahr. Vorhandene Verbraucher des JSON-Berichts auf Version 2 umstellen; im Projekt wurden nur das zugehörige CLI und sein Integrationstest als Codeverbraucher gefunden. Alte private Berichte bleiben unverändert als historische Nachweise erhalten.

Die Nur-Lese- und Datei-Integritätsprüfungen bleiben erhalten. Isolierter MariaDB-Test bestätigt Filter, intakte/fehlende/beschädigte Archive, aktuelle/veraltete Bindung, erhaltene Freigaberegeln sowie vollständige Gleichheit aller betroffenen Tabellen und Archivdateien vor/nach der Diagnose. PHP-Syntax bestanden. Der operative Mandantenweg wird mit diesem Paket noch nicht für historische Freigaben freigeschaltet.


### Historische Angebotsfreigaben: PDF-/Versandübergang, 05.10.2026

Vier Laufzeitdateien lokal geprüft zum Nutzerupload: `angebotsfreigabe-bestandsuebergang-upload.json`. Keine Migration oder automatische Übernahme/Aktivierung. `tools/register-historical-offer-approval.php` liest standardmäßig nur und registriert ausschließlich mit ausdrücklichem `--apply`, aktivem Sysadmin, exaktem Vorschau-Hash und Auftragsschlüssel einen heutigen Einzelstand. Historische Entscheidungen/PDFs bleiben unverändert. **Jetzt keine pauschale Registrierung oder Pilotaktivierung:** offene Runden und vollständige PDF-/Versandparität sind noch offen. Betriebsanleitung, Sicherungs-/Rückweggrenzen und Tests in `angebotsfreigabe-bestandsuebergang.md`.


### Offene historische Angebotsrunden, Erweiterung 05.10.2026

`angebotsfreigabe-offene-runden-upload.json` fasst jetzt zwölf Laufzeitdateien zusammen und ersetzt die Vier-Dateien-Liste `angebotsfreigabe-bestandsuebergang-upload.json`. Vorheriges Paket nicht getrennt mit alten Prüfsummen hochladen. Lokale Tests belegen die Fortsetzung vorhandener all/any-Runden und Teilentscheidungen ohne neue Anforderung. Entscheidung und nachgelagerte Archivierung bleiben fachlich getrennt; Archivfehler nutzt den bisherigen Hinweis und lässt die bestätigte Entscheidung erhalten. Anleitung/Rückweg: `angebotsfreigabe-bestandsuebergang.md`. Keine Migration, keine produktive Registrierung oder Aktivierung vorgenommen; Gesamtparität und E-Mail-Prüferzuordnung noch offen.


### Angebotsprüfer per E-Mail, Ergänzung 05.10.2026

Die oben genannte Zwölf-Dateien-Liste ist auf **14 Laufzeitdateien** erweitert; verbindlich ist der aktuelle Stand von `angebotsfreigabe-offene-runden-upload.json`. Delta bei nachgewiesen vollständig vorhandenem Vorpaket: `TenantOfferApproverIdentity.php` zuerst, danach `TenantOfferApproval.php` und `TenantOfferApprovalPageData.php`. Anzeige und Speichern erkennen bestehende Prüfer zusätzlich anhand ihrer gültigen Benutzer-E-Mail bzw. ihres E-Mail-Benutzernamens, begrenzt auf aktive interne Kontakte des Angebotsmandanten und vorhandene offene Prüferzeilen. Aktionsrechte werden dadurch nicht vergeben. Keine Migration, Änderung von Betriebsfreigaben oder automatische Bestandsregistrierung. Synthetische Workflow-/Anzeigetests bestanden; Produktivvergleich nur lesend. Nutzerupload und Zielsystemabnahme offen. Details, Nachweis und Rückweg in `angebotsfreigabe-bestandsuebergang.md`.


### Angebots-PDF: Deckblatt-/Einleitungsparität, 05.10.2026

Zwei lokal geprüfte Laufzeitdateien gemäß `angebots-pdf-deckblatt-upload.json`: zuerst `TenantOfferPdfCover.php`, dann `TenantOfferPdfDocument.php`. Gemeinsame Deckblatt-View und bestehender Ablauf bleiben Referenz. Keine Migration/Registrierung/Aktivierung; Nutzerupload und Zielsystemabnahme offen. Vorige Freigabepakete weiterhin erforderlich. Restpunkte, Nachweise und Rückweg: `angebots-pdf-bestandsvergleich.md`.


### Angebots-PDF: Ladungssicherungsanhang, 05.10.2026

Verbindlich jetzt `angebots-pdf-ladungssicherung-upload.json`: vier Laufzeitdateien, ersetzt das frühere Deckblattmanifest. Zuerst neue `TenantOfferPdfLoadSecuring.php` und bestehende `TenantOfferPdfCover.php`, dann `TenantOfferPdfPreparation.php` und `TenantOfferPdfDocument.php`. Die übrigen historischen Freigabedateien bleiben Voraussetzung; deren ältere Vorbereitungsklasse nicht anschließend darüberkopieren. Vorhandene Dateien sichern/abweichende Serverstände vergleichen. Keine Migration, keine Registrierung oder Aktivierung. Nutzer lädt hoch; lokale Abnahme und Serverquellvergleich sind keine produktive Fachabnahme. Nachweise, Restpunkte und Rückweg: `angebots-pdf-bestandsvergleich.md`.


### Angebots-PDF: Wenzel-Einstellungen und Datum, 05.10.2026

Historischer Vorgänger, inzwischen durch `angebots-pdf-details-upload.json` ersetzt: `angebots-pdf-einstellungen-upload.json` mit sechs Laufzeitdateien; ersetzt die frühere Ladungssicherungs-/Deckblattliste. Zuerst neue `TenantOfferPdfSettings.php` und vorhandene `TenantOfferPdfLoadSecuring.php`, danach `TenantOfferPdfLayout.php`, `TenantOfferPdfCover.php`, `TenantOfferPdfPreparation.php`, `TenantOfferPdfDocument.php`. Bisherige Freigabepakete bleiben Voraussetzung; deren ältere Vorbereitungsklasse nicht erneut darüberkopieren. Vorhandene Serverdateien sichern/Änderungen vergleichen. Nutzerupload, keine Migration oder Einstellungsübernahme, keine Registrierung/Aktivierung. Bei Wenzel bleiben die bisherigen Angebotseinstellungen ausdrücklich maßgeblich. Restarbeiten, Prüfgrenzen und Rückweg: `angebots-pdf-bestandsvergleich.md`.


### Angebots-PDF: Fachschrift, Briefpapier, Inhaltsverzeichnis – 05.10.2026

Historischer Vorgänger, jetzt durch `angebots-pdf-fehlerbehandlung-upload.json` ersetzt: `angebots-pdf-details-upload.json`: zwölf Laufzeitdateien einschließlich bisheriger PDF-Abhängigkeiten. Hilfsklassen zuerst, Vorbereitung/Komposition zuletzt. Neue TOC-Klasse muss vor der Dokumentklasse vorhanden sein; sämtliche Schriftverbraucher benötigen den neuen Einstellungshelfer. Zuvor vorhandene Dateien sichern und zwischenzeitliche Abweichungen vergleichen. Nutzerupload, keine Migration, Einstellungsübernahme oder Aktivierung; laufender Bestandsweg bleibt unverändert. Keine alten PDF-Paketdateien darüberkopieren. Lokale Nachweise, produktive Abnahmegrenzen, Restliste und gemeinsamer Rückweg ohne Datenrestore: `angebots-pdf-bestandsvergleich.md`.


### Angebots-PDF: Importfehler bei Briefpapier – 05.10.2026

Aktuell verbindlich `angebots-pdf-fehlerbehandlung-upload.json` mit 13 Laufzeitdateien. Neues Delta ausschließlich `TenantOfferPdfRenderer.php`; vorherige zwölf PDF-Dateien bleiben Voraussetzung. Hilfsklassen zuerst, Renderer zuletzt. Bei nicht importierbaren erfassten Wenzel-Hintergründen bestehende Ausgabe ohne Hintergrund; kein Abfangen von Integritäts-/Inhaltsfehlern und kein automatischer Enginewechsel. Vorhandene Dateien sichern und Serveränderungen abgleichen. Rückweg dieses Deltas nur über den gesicherten Renderer, keine Daten zurückspielen. Nutzerupload, keine Migration oder Aktivierung; produktive Abnahme und zentrales Ersatzbriefpapier noch offen. Details: `angebots-pdf-bestandsvergleich.md`.


### 05.10.2026 – Bedingungsschrift: aktuelles Angebots-PDF-Paket

Aktuell `_manual/angebots-pdf-bedingungsschrift-upload.json` verwenden: 17 kumulative Laufzeitdateien, davon sechs Änderungen dieses Schritts. Es ersetzt die frühere Fehlerbehandlungs-/Details-/Einstellungs-PDF-Liste, nicht die eigenständigen Freigabevoraussetzungen. Zuerst `OfferValidationService`, dann `OfferPaymentTermsService`, Einstellungen und Textadapter, danach abhängige Komposition gemäß Manifest. Bestehende Aufrufer der Fachhelfer verhalten sich ohne neues optionales Argument unverändert.

36 Regressionen und sechs synthetische Schriftvergleichspaare lokal bestanden. Keine Migration, kein Agenten-Upload, keine Aktivierung. Rückweg: die sechs Deltadateien zusammen auf den vorher gesicherten Stand zurücknehmen; keine Daten-/Archivwiederherstellung. Vor Nutzerupload Serveränderungen erneut abgleichen. Fachliche Einfügung der Zahlungsbedingungen, Listensymbole und produktive Gesamt-PDF-/Versandabnahme bleiben offen; keine Freigabe zur Gesamtaktivierung. Details und Abschlusskriterien in `angebots-pdf-bestandsvergleich.md`.


### 05.10.2026 – Zahlungsbedingungen: aktuelles Angebots-PDF-Paket

`_manual/angebots-pdf-zahlungsbedingungen-upload.json` ersetzt die vorherige Bedingungsschriftliste: 19 kumulative Laufzeitdateien, davon sechs Änderungen dieses Schritts. Enthält neue `TenantOfferPdfPaymentTerms`, vorhandene Wenzel-PDF-Voraussetzungen und kompatible Erweiterungen der gemeinsamen Zahlungs-/Kontaktfachhelfer. Voraussetzungen vor Vorbereitung/Komposition gemäß Uploadreihenfolge ausliefern. Eigenständige Freigabepakete bleiben erforderlich.

49 lokale Regressionen sowie vollständiger isolierter MariaDB-Workflow mit neuen Zahlungsfällen bestanden; fünf synthetische PDF-Seitenpaare pixelgleich. Keine Migration, kein Agenten-Upload und keine Aktivierung. Serverdateien vor Nutzerupload sichern; bei zwischenzeitlichen Änderungen erneut abgleichen. Rückweg: fünf geänderte Laufzeitdateien gemeinsam zurücknehmen, ungenutzte neue Klasse kann bleiben. Kein Daten-/Archivrestore. Liste offener Gesamt-PDF-/Versandfälle in `angebots-pdf-bestandsvergleich.md` weiterhin verbindlich.


### 05.10.2026 – Listensymbole: aktuelles Angebots-PDF-Paket

`_manual/angebots-pdf-listen-upload.json` ersetzt die vorherige Zahlungsbedingungenliste: 20 kumulative Laufzeitdateien, davon sechs Dateien dieses Schritts. Neue Listensymbolklasse und Einstellungen zuerst, danach Vorbereitung/Textadapter/Komposition gemäß Manifest. Eigenständige Freigabevoraussetzungen bleiben erforderlich. Kein Agenten-Upload, keine Migration, keine Aktivierung.

42 lokale PDF-Testläufe, vollständiger isolierter MariaDB-Workflow und acht synthetische pixelgleiche Seitenpaare bestanden. Vor Nutzerupload vorhandene Serverdateien sichern; zwischenzeitliche Änderungen erneut abgleichen. Rückweg gemeinsam über die fünf geänderten vorhandenen Dateien; neue ungenutzte Klasse kann bleiben. Keine Daten zurückspielen. Wenzel nutzt seine vorhandene Symbol-/Logoquelle, andere Mandanten ihr eigenes Design. Produktive Gesamt-PDF-Abnahme und defekte registrierte Symboldateien bleiben offen; Abschlusskriterien in `angebots-pdf-bestandsvergleich.md`.


### 05.10.2026 – Textfluss: aktuelles Angebots-PDF-Paket

`_manual/angebots-pdf-textfluss-upload.json` ersetzt das Listenmanifest. Weiterhin 20 kumulative Laufzeitdateien; neues Laufzeitdelta nur `TenantOfferPdfDocument.php`. Bestehende Voraussetzungen gemäß Reihenfolge beibehalten, Komponist danach. Vor Upload sichern und zwischenzeitliche Serveränderungen abgleichen. Rückweg dieses Deltas über genau die gesicherte Kompositionsdatei, ohne Daten-/Archivrestore.

35 PDF-Testprogramme, elf vollständige Dokumentvarianten und 33 pixelgleiche Vergleichsseiten lokal nachgewiesen. Haupt-/Nachtextabstände, Absatz-Ausrichtung und Matrix-Freitextrahmen wie im Bestand. Keine Migration oder Aktivierung; Upload durch den Nutzer. Produktive Gesamt-PDF-/Versandabnahme und übrige Sonderfälle bleiben offen, siehe `angebots-pdf-bestandsvergleich.md`.


### 05.10.2026 – Mini-Tabellen und Logistikgruppen: aktuelles PDF-Paket

`_manual/angebots-pdf-minitabellen-gruppen-upload.json` ersetzt das Textflussmanifest: 21 kumulative Laufzeitdateien, davon vier Deltadateien. Neue `TenantOfferPdfLogisticsSections` und Textadapter zuerst, Komponist anschließend. Drei vorhandene produktive Dateien lesend hashgleich zur Ausgangsbasis geprüft. Vor Nutzerupload sichern und spätere Serveränderungen erneut vergleichen. Rückweg gemeinsam über die drei gesicherten Altdateien; die neue ungenutzte Klasse kann bleiben. Kein Daten-/Archivrestore.

40 Testprogramme und 41 neue vollständige Fachvarianten erfolgreich, zusammen mit zwei Basisfällen 155 pixelgleiche Seitenpaare. Keine Migration oder Aktivierung. Benutzer startet Upload selbst; Zielsystemabnahme, Kontaktgruppen und operative PDF-/Versandabnahme bleiben offen. Nachweisgrenzen und Abschlusskriterien in `angebots-pdf-bestandsvergleich.md`.


### 05.10.2026 – Kontaktgruppen: aktuelles kumulatives Angebots-PDF-Paket

`angebots-pdf-kontaktgruppen-upload.json` ersetzt das Mini-Tabellen-/Gruppenmanifest. 28 kumulative Laufzeitdateien; zwölf Deltadateien (zehn bestehende, zwei neue). Gemeinsame Dienste/Views und neue Kontaktklassen zuerst, danach Vorbereitung/Komposition/Renderer gemäß Liste. Zehn bestehende Produktivdateien wurden nur lesend hashgleich zur Ausgangsbasis abgeglichen. Vor Nutzerupload sichern; spätere Änderungen erhalten. Kein Agenten-Upload, keine Migration und keine Aktivierung. Rückweg: zehn geänderte Dateien gemeinsam zurücknehmen, neue ungenutzte Klassen können bleiben; keine Daten/Archive zurücksetzen.

Vorhandene Kontaktgruppen inklusive Ersatzabschnitten/Ausblendungen und Auftragskontakten aus dem autorisierten Stand lokal verglichen. 26 PDF-Paare/68 pixelgleiche Seitenpaare; native schreibgeschützte MariaDB-Erfassung und bestehende Angebots-Workflowregression bestanden. Grenzen, visuelle Bestandsbesonderheiten und produktive Abnahmekriterien: `angebots-pdf-bestandsvergleich.md`, Abschnitt Kontaktgruppen. Upload erfolgt durch den Nutzer; produktive Gesamt-PDF-/Versandabnahme bleibt offen.


### 05.10.2026 – Frachtmatrix-Beschriftung: aktuelles Angebots-PDF-Paket

`angebots-pdf-frachtbeschriftung-upload.json` ersetzt das Kontaktgruppenmanifest: 30 kumulative Laufzeitdateien, drei Dateien dieses Deltas. Neue `TenantOfferPdfMatrixLabels` vor Vorbereitung und Matrixrenderer hochladen; bisherige Abhängigkeiten gemäß Manifest. Beide geänderten Produktivdateien und bestehende Frachtaufbereitung lesend hashgleich geprüft. Vor Nutzerupload sichern und spätere Änderungen erhalten. Keine Migration/Aktivierung; Nutzer startet Upload. Rückweg: Vorbereitung und Matrixrenderer gemeinsam auf die Sicherung zurücknehmen; neue ungenutzte Klasse kann bleiben. Keine Daten oder Archive zurücksetzen.

Sechs vollständige synthetische Angebote/35 Seitenpaare pixelgleich; 43 Testprogramme einschließlich nativer READ-ONLY-MariaDB-Erfassung und bestehender Workflowregression erfolgreich. PLZ-/Quell-Tarifbeschriftungen, spezielle Zeilenfälle und produktive Gesamt-PDF-/Versandabnahme bleiben offen; Details und bestehende Layoutbesonderheiten in `angebots-pdf-bestandsvergleich.md`.


### 05.10.2026 – PLZ-/Tarifbeschriftungen: aktuelles Angebots-PDF-Paket

`angebots-pdf-matrix-plz-upload.json` ersetzt das Frachtbeschriftungsmanifest: 33 kumulative Laufzeitdateien, fünf Deltadateien. Zuerst optionale gemeinsame Fracht-/PLZ-Helfer und neue `TenantOfferPdfMatrixPresentation`, danach Matrixrenderer/Vorbereitung gemäß Liste. Vier geänderte Serverdateien und beide unveränderten Views vollständig lesend hashgleich zur Ausgangsbasis geprüft. Vor Nutzerupload sichern und spätere Änderungen erhalten. Keine Migration oder Aktivierung; Nutzer lädt hoch. Rückweg: vier geänderte Dateien gemeinsam auf die Sicherung zurücknehmen; neue ungenutzte Klasse kann bleiben. Keine Daten-/Archivwiederherstellung.

14 vollständige synthetische PDF-Vergleiche/64 pixelgleiche Seitenpaare; 50 Testprogramme einschließlich nativer schreibgeschützter MariaDB-Erfassung und bestehender Workflowregression erfolgreich. Reale historische Mehrdeutigkeiten und produktive Gesamt-PDF-/Versandabnahme bleiben offen; Details in `angebots-pdf-bestandsvergleich.md`.


### 06.10.2026 – Angebots-PDF: Lageplananhänge

Wenzel-Kartengröße und Farben im vorbereiteten Mandantenpfad auf den lesend belegten Bestand zurückgeführt; Karten-Unternehmensname unabhängig von der Empfänger-Niederlassung aus bereits erfasstem Kundenstand. Bestehende gemeinsame Kartendarstellung, Mandantengrenzen, Bildprüfungen und andere Mandantendesigns erhalten. Acht vollständige synthetische PDF-Paare mit 54 pixelgleichen Seitenpaaren, 48 Testprogramme und drei Syntaxprüfungen bestanden. Keine neue Datenbanklogik, keine Echtaktion.

Zwei geänderte Laufzeitdateien (`TenantOfferPdfMapPages` vor `TenantOfferPdfRenderer`) zum Nutzerupload im normalen Projektordner. Kumulativ `_manual/angebots-pdf-lageplaene-upload.json` mit 34 Dateien ersetzt die Matrix-/PLZ-Liste; vorherige Freigabepakete bleiben Voraussetzungen. Vor Upload die beiden Dateien sichern und aktuelle Serveränderungen abgleichen; Rückweg gemeinsam über diese Dateisicherung, ohne Daten-/Archivrestore. Keine Migration, Einstellungsschreibung oder Aktivierung. Reale Gesamt-PDFs, übrige Sonderfälle und operative PDF-/Versand-/Archivabnahme bleiben gemäß `_manual/angebots-pdf-bestandsvergleich.md` offen. Bereitstellung ist kein Nachweis eines Uploads oder einer produktiven Abnahme.


### 06.10.2026 – PDF-Dateinamen und Versand-/Archivbytes

Drei Laufzeitdateien erhalten die bestehende Benennung `angebot-<Angebotsnummer>.pdf` auch bei neu erzeugter Mandanten-PDF-Ausgabe und Kundenversand. Unveränderte gemeinsame Bereinigung, keine neue Fachbedingung, PDF-/Designänderung oder historische Datenkorrektur. Vier Serverdateien nur lesend hashgleich abgeglichen; vier Testprogramme einschließlich vollständiger isolierter MariaDB-Workflowregression und sechs Syntaxprüfungen bestanden. Regulärer und historischer Anhangsname sowie identische freigegebene/versendete/archivierte Bytes lokal nachgewiesen; keine Echtmail.

Kumulativ `_manual/angebots-pdf-versanddateiname-upload.json` mit 37 Laufzeitdateien ersetzt das Lageplanmanifest. Delta: `OfferPdfAttachmentService.php` zuerst, danach `TenantOfferPdfOutput.php` und `TenantOfferDelivery.php`. Vor Upload sichern und zwischenzeitliche Änderungen vergleichen; Rückweg über gesicherte Mandantenaufrufer vor dem gemeinsamen Helfer, ohne Daten-/Archivrestore. Dateien im Projektordner zum Nutzerupload; keine Migration oder Aktivierung. Absenderauswahl, Reply-To, CC/BCC und Versandkopien sind noch an den Bestand anzugleichen; vollständige produktive Versand-/Archivabnahme und getrennte Freigabedateinamen bleiben offen. Details und Abschlusskriterien in `_manual/angebots-pdf-bestandsvergleich.md`.


### 06.10.2026 – Angebotsversand: lokaler Backendstand, noch keine Bereitstellung

Persönliche Microsoft-Absenderpostfächer dürfen laut ausdrücklicher Nutzerentscheidung nur nach Freigabe für den jeweiligen WeConnect-Mandanten auswählbar sein. Keine automatische Übernahme aus Microsoft-Berechtigungen. Zuordnung, Verwaltung und Widerruf sind noch umzusetzen.

Isoliert vorbereitet: Graph statt unbeabsichtigtem PHP-Mail-Rückfall in fünf Angebotsversand-/Benachrichtigungswegen; optionale CC/BCC-/Antwortadresse im Kunden-PDF-Backend mit bestehendem Parser und kompatiblem Wiederholungsschutz. Sieben Testprogramme einschließlich vollständiger nativer MariaDB-Workflowregression und zehn Syntaxprüfungen bestanden; keine Echtmail. Laufzeitdateien bleiben bis zum aktuellen lesenden Serververgleich außerhalb des Uploadordners. Bisherige Uploadliste bleibt gültig. Keine vollständige Formular-/Absender-/Benutzerkopien-Parität, kein Upload und keine Aktivierung. Dateiliste, Nachweise und Abschlusskriterien: `_manual/angebotsversand-backend-pruefstand.md`.


### 06.10.2026 – Angebotsversand-Backend nach Serverabgleich bereitgestellt

Der zuvor isolierte Prüfstand ist jetzt im Projektordner bereitgestellt. Elf Produktivdateien ausschließlich lesend und vollständig hashgleich zur geprüften Ausgangsbasis verglichen (sechs bestehende Deltadateien, fünf Mailreferenzen). Sieben unveränderte, bereits getestete Laufzeitdateien und drei Tests übernommen; parallele Änderungen erhalten. Sieben Testprogramme einschließlich vollständiger MariaDB-Workflowregression und zehn Syntaxprüfungen gelten für genau diesen Stand. Keine erneute Fachprüfung unveränderter Dateien ohne Anlass; abschließender Paket-/Hashabgleich und Diff-Prüfung.

Aktuell `_manual/angebotsversand-backend-upload.json`: 43 kumulative Laufzeitdateien, sieben Deltadateien. Gemeinsame `TenantMailDelivery` und neue `TenantOfferMailEnvelope` vor Angebotsaufrufern; übrige PDF-Voraussetzungen gemäß Manifest. Nutzerupload, keine Migration/Aktivierung. Vor Upload sechs vorhandene Deltadateien sichern und spätere Serveränderungen prüfen. Rückweg Angebotsaufrufer vor gemeinsamem Transport; kein Daten-/Archivrestore. Persönliche Absender ausschließlich mit ausdrücklicher Mandantenfreigabe: Entscheidung dokumentiert, Verwaltung/Zuordnung noch offen. Vollständiges Versandformular, Antwortvorgaben, Benutzerkopien, weitere Versandarten und produktive Gesamtabnahme bleiben offen. Details: `_manual/angebotsversand-backend-pruefstand.md`.
