# Betrieb, Cronjobs und Backups

## 20.10.2026 – Ausbleibende Backup-Statusmails: Pfadkorrektur

Backup-Aufgabe 65 war weiterhin aktiv, verwendete aber veraltete Chroot-Pfade. Auch `.backup.env` enthielt diese Kurzpfade; die Prüfung scheiterte mit `WeConnect-Verzeichnis nicht gefunden: /httpdocs`. Nach ausdrücklicher Nutzerfreigabe acht Konfigurationspfade mit privater Originalsicherung und den Befehl der bestehenden Plesk-Aufgabe korrigiert; der private Dump-Wrapper mit weiteren Chroot-Pfaden wird durch das vorhandene `/usr/bin/mariadb-dump` ersetzt. Zeitplan, Mailziel und Aufbewahrung erhalten. Vollständiger Lauf am 20.10.2026 um 12:14 Uhr Wiener Zeit erfolgreich abgeschlossen; vier Dateien in OneDrive und „Erfolgreich / Versendet“ in der produktiven Historie bestätigt. Lokale `.backup.env` entspricht dem Serverstand. Postfacheingang und nächster regulärer Nachtlauf bleiben getrennte Betriebsnachweise. [Befund, Nachweise und Rückweg](backup-statusmails-2026-10-20.md).

## 01.10.2026 – Korrigierte Freigabe-Auswahl produktiv nachgewiesen

Nach erneuter Plesk-Anmeldung den Server ausschließlich lesend geprüft. `app/Tenancy/TenantTenderApproval.php` war bereits bytegleich mit dem lokal getesteten neuen Stand: SHA-256 `de1fe70aa2584efae2b4845bd1e9d1392c2d1abf4473459d9a029b5a7a92ea8f`. Auch `app/Auth/SysadminAccess.php` stimmt mit lokal überein (`0b570651c82181489e0d4e13fae87ca1d26ac08ff6bdcdf47893ea943b6b0952`). Deshalb keine erneute Dateiänderung oder Sicherung durch diesen Prüfschritt. Der Übertragungsweg des bereits vorhandenen Standes wurde nicht ermittelt.

Produktive PHP-CLI **8.5.11**: Syntaxprüfung bestanden. In expliziter `READ ONLY`-Transaktion die tatsächlichen Methoden `people()` und `decisionAllowed()` für Testausschreibung **126**, Mandant **1**, ausgeführt: **11** zulässige Prüfer, aktiver globaler Sysadmin auswählbar und entscheidungsberechtigt. Der vorhandene produktive Sysadmin besitzt eine Mandantenmitgliedschaft; die Variante ohne Mitgliedschaft sowie Sperre/Rollenentzug bleiben durch die isolierte lokale Regression nachgewiesen. Keine künstlichen Konten, Mitgliedschaften oder Rollenänderungen im Produktivbestand.

Zusätzlich produktive Webansicht `/system/tenders/approval-workflow?tenant=1&id=126` geladen: dieselben elf Prüfer einschließlich WeConnect Admin sichtbar, beide Regeln „1 von X“/„X von X“ verfügbar, weiterhin **0 Freigaberunden**. Kein Formular abgeschickt. Damit ist der zuvor offene Serverabgleich dieser Korrektur abgeschlossen. Keine neue Freigabe, Nachricht oder Änderung am Testentwurf ausgelöst.

## 01.10.2026 – Freigabeprüfer: globalen Sysadmin ohne Mitgliedschaft berücksichtigen

`TenantTenderApproval::people()` erzwang eine aktive Mandantenmitgliedschaft, obwohl `decisionAllowed()` einen aktiven globalen Sysadmin bereits korrekt zuließ. Die Kandidatenabfrage verwendet jetzt die gemeinsame SQL-Regel `SysadminAccess::USER_SQL` oder eine aktive Mitgliedschaft; die anschließenden fachlichen Freigabe-/Dokumentprüfungen bleiben wirksam. Keine zusätzlichen Mitgliedschaften oder Einzelgrants erforderlich.

Regression zunächst mit „Global sysadmin without membership missing from approver candidates“ reproduziert. Danach `php tests/tenant_customer_tenders_mariadb_test.php` vollständig auf der isolierten MariaDB 10.11 bestanden: Auswahl ohne Mitgliedschaft, persönliche Verweigerung beim Sysadmin, reguläre Benutzerrechte, gesperrtes Konto, Rollenentzug und Superadmin-Abgrenzung; direkte Freigabeanforderung und Entscheidung nach Sperre/Entzug blockiert. Eine Runde „X von X“ mit zwei Prüfern schließt erst nach beiden Zustimmungen ab. Bestehende Paket-, Versand-, Archiv-, Kundenlink- und Mandantentests ebenfalls bestanden; Mailtransport ausschließlich simuliert.

**Bereitstellung offen:** lokale Korrektur getestet, produktiver Server noch nicht abgeglichen. Der neu geöffnete Plesk-SSH-Zugang führt zur Anmeldung. Nur `app/Tenancy/TenantTenderApproval.php` ist Laufzeitänderung; keine Migration oder Konfigurationsänderung. Vor Bereitstellung Serverdatei abgleichen und sichern, anschließend Syntax und Prüferauswahl kontrollieren. Bestehende Oberfläche unverändert; keine neue visuelle Prüfung durchgeführt. Produktive Testausschreibungen 126/127 und Testkontakt 356 unverändert.

## 01.10.2026 – Produktives Abschlussarchiv vollständig geprüft

Der Nutzer hat das erzeugte Abschlussarchiv **1** als `/private/tmp/weconnect-paket-abnahme-20261001/ausschreibung-127-abschluss-1.zip` gespeichert. Lokaler Prüfablauf `verify-closure.py ... lost` erfolgreich: **2412 Byte**, SHA-256 `fd694c77dc1ba905e860d674bcd2c371f1e2110943a34dd2021415db821fcfc4` stimmt exakt mit dem zuvor in der produktiven Oberfläche angezeigten Archivbeleg überein.

Nachgewiesen: äußeres und enthaltenes ZIP ohne CRC-Fehler; genau `freigegebene-unterlagen.zip`, `abschlussnachweis.json` und `abschlussnachweis.txt` vorhanden. Manifestformat `weconnect-tender-closure/v1`, Mandant **1**, Ausschreibung **127**, gemeinsamer Kunde **1424**, Freigabe **1** (genehmigt, `any`, eine Zustimmung), Abgabe **1** (E-Mail), Ergebnis **1** (`lost`) korrekt verknüpft. Abgabe-Paketprüfsumme entspricht dem tatsächlich empfangenen Mailanhang; Prüfsumme und Größe des eingebetteten Freigabepakets entsprechen seinem Manifest. Die enthaltene Unterlage `138_WZ-PAKET-20261001-01.txt` ist bytegleich mit dem ursprünglichen synthetischen Dokument. Textnachweis enthält die Testreferenz. Maschinenlesbarer lokaler Nachweis: `closure-verification.json` im selben Verzeichnis.

**Die produktive Ende-zu-Ende-Abnahme dieses Wenzel-Testablaufs ist damit bestanden:** finale Unterlage → Vorprüfung → interne Freigabe (1 von X, ein Prüfer) → Paketdownload → einmaliger E-Mail-Versand → automatische Abgabe → bestätigter Eingang und bytegleicher Mailanhang → ausdrücklich simulierter Verlustabschluss → heruntergeladenes und geprüftes Abschlussarchiv. Dieser Nachweis gilt für den ausgeführten Testfall; er ersetzt keine produktive Mehrprüfer-, Fremdmandanten-, Kundenlink-, Rücknahme-/Korrektur- oder Rollen-Negativabnahme. Deren vorhandene lokale Regressionen bleiben gesonderte Nachweise. Kein weiterer Versand, keine Rücknahme, keine Bereinigung oder Änderung von Bestandsdaten in dieser Dateiprüfung. Testentwurf 126, abgeschlossener Test 127 und Testkontakt 356 bleiben erhalten.

## 01.10.2026 – Simulierter Ergebnisabschluss und Abschlussarchiv produktiv erstellt

Der Nutzer wählte ausdrücklich **„Verloren – technischer Test ohne Zuschlag“** für Testausschreibung **127**. Dieser Status wurde um **06:34** über das vorhandene Ergebnisformular gespeichert; Referenz `WZ-PAKET-20261001-01 – ausdrücklich bestätigter simulierter Testabschluss`. Begründung und interne Notiz nennen den rein synthetischen Test, keine reale Kundenentscheidung und keinen verlorenen Geschäftsauftrag. Ergebnis **1** ist in der Oberfläche als **Verloren** belegt; die bestehende Abgabe, Freigabe und der Dokumentstand bleiben geschützt. Keine erneute E-Mail und keine Rücknahme.

Danach Abschlussarchiv **1** für Ergebnis **1** über die vorhandene Aktion erstellt. Nach erneutem Laden weiterhin als **Aktueller Abschluss** sichtbar, 2,4 KiB, SHA-256 laut Serveroberfläche `fd694c77dc1ba905e860d674bcd2c371f1e2110943a34dd2021415db821fcfc4`. Der Erstellungsbutton wurde durch den Downloadbeleg ersetzt. Route: `/system/tenders/archive-download?tenant=1&id=127&archive=1`.

Der automatisierte Download wurde von Chrome mit `ERR_BLOCKED_BY_CLIENT` blockiert. Nutzer um manuellen Download in `/private/tmp/weconnect-paket-abnahme-20261001/` gebeten; keine Umgehung der Browserblockade. Der lokale Prüfer `verify-closure.py` ist für äußeres/inneres ZIP, Manifestbezüge (Mandant 1, Ausschreibung 127, Freigabe 1, Abgabe/Ergebnis), Mailpaket-Prüfsumme und Bytegleichheit der synthetischen Unterlage vorbereitet. **Archivinhalt und heruntergeladene Archivprüfsumme noch nicht produktiv verifiziert**. Erstellung und gesicherter UI-Beleg sind bereits nachgewiesen; die letzte Inhaltsprüfung bleibt offen.

## 01.10.2026 – Empfangenen Mailanhang geöffnet und Inhalt bytegleich nachgewiesen

Der Nutzer speicherte den tatsächlich empfangenen Mailanhang als `/private/tmp/weconnect-paket-abnahme-20261001/ausschreibung-127-freigabe-1_mail.zip`. Prüfung mit Python `zipfile`: Archiv lesbar, CRC fehlerfrei, genau ein Eintrag `138_WZ-PAKET-20261001-01.txt`, **211 Byte**. Der entpackte Inhalt stimmt im direkten Bytevergleich sowohl mit der ursprünglichen Testdatei als auch mit dem zuvor heruntergeladenen Freigabepaket überein; SHA-256 jeweils `09791f66596760d1d462bcb3f121a6f2152876d1fb229b954445477f15e5d080`.

Beide ZIP-Dateien sind 339 Byte groß, ihre Archivprüfsummen unterscheiden sich: Freigabedownload `fb8f4739f2ea3f0a82d051869d60f2b099e4707da6087d2e2eb5e4b65011ec20`, Mailanhang `d53afe64b2f45055d930acb90aeefc301bf1c583d771171b48615082344c4ff5`. Der vollständige Bytevergleich zeigt ausschließlich vier abweichende Bytes an Offsets 10/11 und 255/256, jeweils das ZIP-Zeitfeld im lokalen bzw. zentralen Header: `2026-10-01 04:21:38` gegenüber `2026-10-01 04:27:00`. Dateiname, CRC, Nutzdaten, Kompression und übrige Archivbytes sind identisch. Kein Inhaltsverlust oder abweichender Freigabestand. Prüfbeleg: `mail-attachment-verification.json` im selben lokalen Verzeichnis.

Damit ist Testausschreibung **127** produktiv von finalem Upload über interne Freigabe und Paketdownload bis Versand, automatischer Abgabe, Empfängereingang und lesbarem, unverändertem Mailanhang nachgewiesen. Noch offen: produktive Ergebnisentscheidung und Abschlussarchiv. Keine erneute Nachricht, Datenänderung oder Freigabeaktion durch diese Dateiprüfung.

## 01.10.2026 – Empfang der produktiven Testpaket-Mail bestätigt

Der Nutzer bestätigte ausdrücklich „Mail ist angekommen“ für den zuvor einmal an die Wenzel-Systemadresse gesendeten Pakettest **WZ-PAKET-20261001-01**, Ausschreibung **127**, Freigaberunde **1**, Versand-/Abgabenreferenz **WeConnect E-Mail-Versand #1**. Damit ist die produktive Kette aus finalem Upload, Vorprüfung, interner Freigabe, bytegleich geprüftem ZIP-Download, bestätigtem Transport, automatisch dokumentierter Abgabe und Empfängereingang nachgewiesen. Ein Öffnen bzw. gesonderter Bytevergleich des per Mail empfangenen Anhangs wurde noch nicht bestätigt; der vorhandene Bytevergleich betrifft den Freigabedownload. Keine erneute Nachricht, Ergebnisentscheidung, Rücknahme oder Archivierung ausgelöst. Produktive Ergebnis-/Abschlussarchivprüfung bleibt offen.

## 01.10.2026 – Freigegebenes Testpaket versendet und Abgabe automatisch belegt

Auf das gesonderte Nutzer-Ja zum konkret benannten Paketversand wurde das intern freigegebene ZIP von Testausschreibung **127**, Runde **1**, einmal über das Wenzel-Mailprofil an die bestätigte Wenzel-Systemadresse (`weconnect@wenzel-logistics.com`, Testkontakt **356**) gesendet. Betreff: `[TEST] WZ-PAKET-20261001-01 – freigegebenes Testpaket`. Die Nachricht kennzeichnet Inhalt und Vorgang als technischen Test ohne geschäftliche Zusage. Ausschließlich die synthetische finale Unterlage **138** gehört zum Paket; dessen Download wurde zuvor bytegleich geprüft.

Produktiver UI-Nachweis am **01.10.2026, 06:27**: Rückkehr mit `result=sent`, Versandverlauf **Versendet**, Empfänger und Betreff korrekt. Freigabeseite zeigt automatisch erzeugte **Dokumentierte Abgabe**, Abgabeweg **E-Mail**, Referenz **WeConnect E-Mail-Versand #1**, Akteur WeConnect Admin. Freigabe und Dokumentstand bleiben gesperrt; weiterer Versand wird wegen des aktiven Abgabenachweises nicht angeboten. Keine Rücknahme oder Wiederholung ausgelöst. Damit sind Transportbestätigung und automatische Abgabe produktiv belegt; **Eingang beim Empfänger und Öffnen des Mailanhangs noch zu bestätigen**. Ergebnisentscheidung und Abschlussarchiv weiterhin offen.

Auf den Nutzerlink hin wurde das gemeinsame Unternehmensregister erneut geprüft: inzwischen Kontakt **357** (Werner Moritz) neben Testkontakt 356 vorhanden. Dieser zusätzliche Kontakt wurde in diesem Arbeitsschritt weder angelegt noch geändert und nicht als Testempfänger verwendet. Der übermittelte Anker `#customer-tab-panel-contacts` zeigte zunächst die Übersicht; der Ansprechpartnerreiter wurde per vorhandener Navigation geöffnet (`#customer-tab-contacts`). Keine Design- oder Navigationsänderung implementiert.

## 01.10.2026 – Genehmigten Testansprechpartner angelegt und Paketversand vorbereitet

Nach ausdrücklichem Nutzer-Ja wurde beim gemeinsamen Unternehmen **Wenzel logistics GmbH (1424)** der aktive Kontakt **356**, **[TEST] WeConnect Paketabnahme**, mit der bestätigten Wenzel-Systemadresse angelegt. Anrede Firma; Position `Technischer Testkontakt WZ-PAKET-20261001-01`. Keine Zuständigkeiten als Hauptkontakt, Angebote, Rechnungen oder Dispo gesetzt und kein Benutzerkonto oder Recht verändert. Vorher zeigte das Unternehmensregister 0 Ansprechpartner; interne Wenzel-Ansprechpartner und Benutzerkonten sind eigenständige Bestände und ersetzen keinen Kundenansprechpartner für diesen Versandweg.

Der Kontakt wurde über die Firmenansprechpartner-Livesuche im Versandformular der Testausschreibung **127** zurückgelesen und ausgewählt; die vorherige Empfängersperre ist damit aufgelöst. Betreff `[TEST] WZ-PAKET-20261001-01 – freigegebenes Testpaket`; Nachricht erläutert den technischen Test mit ausschließlich synthetischer Textdatei, ohne geschäftliche Zusage, und bittet um Eingangs-/ZIP-Bestätigung. Nur im geöffneten Formular vorbereitet, **noch nicht gesendet**. Ein tatsächlicher Versand würde den Abgabenachweis erzeugen und Testausschreibung 127 auf `Abgegeben` setzen. Kontakt bleibt sichtbar als Test markiert; spätere Bereinigung nur im vereinbarten Umfang. Nutzerupload/Testentwurf 126 bleibt unverändert.

## 01.10.2026 – Freigegebenes Produktivpaket heruntergeladen und bytegleich geprüft

Der Nutzer bestätigte den erfolgreichen Download für Testausschreibung **127**, Freigaberunde **1**. Das tatsächlich gespeicherte ZIP `/private/tmp/weconnect-paket-abnahme-20261001/ausschreibung-127-freigabe-1.zip` wurde anschließend lokal gelesen: **339 Byte**, SHA-256 `fb8f4739f2ea3f0a82d051869d60f2b099e4707da6087d2e2eb5e4b65011ec20`, ZIP-CRC-Prüfung ohne Fehler. Genau ein Eintrag: `138_WZ-PAKET-20261001-01.txt`, **211 Byte**; SHA-256 `09791f66596760d1d462bcb3f121a6f2152876d1fb229b954445477f15e5d080` und direkter Bytevergleich stimmen mit der ursprünglichen synthetischen Datei überein. Lokaler Prüfbeleg: `verification.json` im selben Verzeichnis. Damit ist der zuvor durch den Browser blockierte Paketdownload samt Inhalt nachgewiesen. Keine erneute Freigabe oder Nachricht.

Nächste Grenze in der produktiven Versandoberfläche: Für das gewählte gemeinsame Unternehmen Wenzel logistics GmbH (1424) ist **kein aktiver Ansprechpartner mit gültiger E-Mail-Adresse** verfügbar. Der Versandbutton bleibt erwartungsgemäß deaktiviert. Es wurde kein Empfänger erfunden, kein gemeinsamer Kontakt angelegt und keine Einreichung protokolliert. Für den Paketversand ist zunächst ein ausdrücklich bestimmter Kundenansprechpartner erforderlich; die früher bestätigten Mailtransport-Testadressen allein ersetzen diese fachliche Zuordnung nicht. Paketversand, tatsächlicher Empfang, Ergebnis und Abschlussarchiv bleiben offen.

## 01.10.2026 – Paketdownload des intern freigegebenen Tests noch offen

Testausschreibung 127, Runde 1, ist intern freigegeben; keine E-Mail oder Abgabe ausgeführt. Der native Browserablauf „Link speichern unter“ wurde mit Ziel `/private/tmp/weconnect-paket-abnahme-20261001/WZ-PAKET-20261001-01-approved.zip` vorbereitet; anschließend existierte dort keine ZIP-Datei. Der direkte Aufruf von `/system/tenders/approval-package?tenant=1&id=127&round=1` zeigte Chrome **ERR_BLOCKED_BY_CLIENT**. Die zusätzlich versuchte Browser-Downloadübersicht wurde von der Werkzeug-URL-Richtlinie abgewiesen; keine Umgehung oder Änderung von Browserschutz vorgenommen. Daraus lässt sich kein serverseitiger Paketfehler ableiten. Paketinhalt, CRC und Bytegleichheit sind produktiv noch nicht nachgewiesen. Nutzer um manuelles Herunterladen über „Freigegebene Unterlagen herunterladen“ gebeten; die Freigabeseite bleibt geöffnet. Der lokale Originalprüfwert steht im vorangehenden Nachweis.

## 01.10.2026 – Produktive Paketvorprüfung und interne Testfreigabe bestanden

Separater Vorgang **127**, `[TEST] WZ-PAKET-20261001-01 – Freigabe und Paketprüfung`, Wenzel/Kunde 1424, ohne Frist oder Empfänger angelegt. Uploadtest 126 bleibt als Entwurf unverändert. Einziges finales Dokument **138**, Version 1: `WZ-PAKET-20261001-01.txt`, 211 Byte, ausschließlich synthetischer Text ohne Kundendaten, Preise oder Zusagen. Lokale Originalprüfsumme SHA-256 `09791f66596760d1d462bcb3f121a6f2152876d1fb229b954445477f15e5d080`.

Produktive Freigabevorprüfung: Datei und Uploadbeleg geprüft, Voraussetzungen erfüllt. Zuvor wurde am Test 126 ohne finale Unterlagen der erwartete Blocker bestätigt. Interne Runde **1** für Vorgang 127 mit Regel **1 von X** und einzigem Prüfer **WeConnect Admin** gestartet; Oberfläche zeigt **Offen** und die Dokumentsperre. Kein Mailversand. Die automatische Aktionsprüfung verweigerte den anschließenden Klick auf `Freigeben`, weil die Testautorisierung den konkreten Freigabestatuswechsel nach ihrer Bewertung nicht ausdrücklich einschließt. Die anschließend konkret angefragte interne Testfreigabe wurde vom Nutzer mit „weiter“ bestätigt und am 01.10.2026 um 06:19 erfolgreich ausgeführt. Die Oberfläche zeigt Runde 1 als **Freigegeben**, den einzigen Prüfer WeConnect Admin und die ausdrücklich als technisch gekennzeichnete Begründung; weiterhin nicht eingereicht. Der Downloadlink für das freigegebene Paket wird angeboten. Noch kein Paketdownload-, Versand-, Ergebnis- oder Archivnachweis. Prüfseite: `/system/tenders/approval-workflow?tenant=1&id=127`.

## Produktiver Schreibtest Dokumente und Notizbilder vom 01.10.2026

Kontrollierter Test im Wenzel-Arbeitsmandanten mit angemeldetem WeConnect Admin: Ausschreibung **126**, `[TEST] WZ-UPLOAD-20261001-01 – Dokumente und Notizbilder`, gemeinsamer Kunde 1424. Der ausdrücklich markierte Test bleibt als **Entwurf** erhalten; keine Frist, Empfänger oder Nachricht. Keine Änderung an Rollen, Freigaben oder Betriebsflags und kein erneutes Deployment.

- Nutzerupload Dokument **134** mit Notiz `Test` unverändert belassen. Der Nutzer bestätigte anschließend den erfolgreichen Mehrfachupload.
- Drei synthetische Dateien gemeinsam gespeichert: **135** `abnahme-bild.png` (339 Byte), **136** `abnahme-02.txt` (153 Byte), **137** `abnahme-01.txt` (151 Byte), jeweils Originaldokumente, Version 1, gemeinsame Notiz `Testupload`. Rückkehr mit `documents_uploaded=3`, alle drei Einträge samt Notiz sichtbar.
- Eingebettetes PNG über die bestehende Bildauswahl hochgeladen und mit Notiz **79** sowie Bezug auf Dokument **137** gespeichert. Anschließend Text ergänzt und Notizstatus auf `Erledigt` geändert. Nach erneutem Seitenladen bleiben Text, Dokumentbezug und Bild **22** (`/system/tenders/note-image?id=22`, vollständig geladen, 160 × 80 px) erhalten; im Desktop-Browser visuell bestätigt.
- Download **137** erzeugte ein Browser-Downloadereignis; Download **136** wurde angeklickt, das erwartete Ereignis konnte wegen Werkzeug-Zeitüberschreitung nicht bestätigt werden. Ein Byte-/SHA-256-Vergleich der lokalen Downloads war wegen macOS-Zugriffsschutz (`Operation not permitted`) auch mit erweitertem Ausführungszugriff nicht möglich. Daher kein vollständiger Download-Integritätsnachweis.

Prüflink: `/system/tenders/show?id=126&tenant=1&tab=notes#tender-notes`. Vorhandener Jodit-Editor, Dateiauswahl und Notizverlauf unverändert verwendet. Produktiv Desktop geprüft; Mobil weiterhin nur lokal synthetisch nachgewiesen. Löschen, produktive Negativtests unter anderen Konten/Mandanten sowie vollständiger Paketversand waren nicht Bestandteil dieses Schreibtests. Die vorhandenen isolierten Regressionen bleiben deren technischer Nachweis. Der vorherige Nur-Lese-Abgleich unten beschreibt die vorausgehende Phase; der nun belegte Schreibtest ergänzt ihn.

## Produktivabgleich Dokumentupload / Notizen vom 01.10.2026

**Bereitstellung bereits vorhanden, produktiv lesend bestätigt.** Diese Prüfung ersetzt die früheren Statusangaben „lokal / noch nicht produktiv bereitgestellt“ in den nachfolgenden Abschnitten zu Upload, Notizen und Notiz-Revisionskorrektur. Kein erneuter Rollout und keine produktiven Schreibtests in diesem Arbeitsschritt. Lokaler Bezugsstand: Commit `a65dc1bb02ee0b35e106732d2596b8f5cd726a25`.

Dateien des exakt übereinstimmenden Pakets, in Prüfreihenfolge: `app/Http/Controller/TenantTenderController.php`, `TenantTenderDocumentController.php`, `TenantTenderNoteController.php`; `app/Tenancy/TenantTenderDocuments.php`, `TenantTenderNotes.php`, `TenantTenderDetail.php`; `app/Http/routes.php`; `app/Views/TenderRenderer.php`, `app/Views/tenancy/tender-detail.php`, `app/Views/tenders/detail-tenant-actions.php`, `detail-tenant-documents.php`, `detail-tenant-requests.php`; `public/assets/admin/tender-note-editor.js`. SHA-256 über die Ausgabe von `sha256sum` dieser geordneten 13 Dateien: `794ef9e0670d6994b00e73852d5eb780a24f919fe9920980af919c1fba4c5a4a`.

Zusätzlich exakt abgeglichen: `app/Auth/SysadminAccess.php`, `app/Auth/Auth.php`, `app/Tenancy/TenantScopeReadFilter.php`, `TenantWorkspace.php`, `TenantTenderWorkspace.php`, `TenantCustomerRelation.php`, `PermissionFormContext.php`, `TenantTenderMode.php`, `app/Services/TenderNoteService.php`, `TenderDocumentService.php`, `app/Admin/Ui.php`. Geordnete Prüfsummen-Ausgabe erneut SHA-256: `346633020697978d8bf8d03e4ef53011465a4f3d663ad3d3cfc18507053a853a`. Der Vergleich allein ist kein Nachweis weiterer, nicht aufgeführter Serverdateien oder Migrationen.

Angemeldete Sichtprüfung `/system/tenders/show?id=125&tenant=1&tab=documents`: ursprüngliches direktes Uploadformular mit Mehrfachauswahl und Notiz vorhanden. Register Notizen: Editor und Bildauswahl aktiv sichtbar, keine frühere Sperrmeldung, kein Detail-TypeError. Produktive Prüfung ausschließlich lesend bei tatsächlichen 1800 px; die Browser-Größenumschaltung auf 390 px blieb unwirksam und wurde zurückgesetzt. Desktop-/Mobil-Bedienung mit Dateien wurde zuvor lokal synthetisch geprüft. Für eine vollständige produktive Schreibabnahme ist noch ein ausdrücklich als Test verwendeter Vorgang mit kontrolliertem Dokument-/Bild-/Notizinhalt erforderlich; in dieser Prüfung wurden keine Geschäftsvorgänge verändert.

## Ausschreibungsdetail: falscher Revisionstyp in Notizformularen

Der Fehler `ERR-20260930-140543-590f06c2` beim Öffnen von `/system/tenders/show?id=125` entsteht in `TenantTenderNoteController::fields()`: Der Parameter `$workspace` war als `int` deklariert, obwohl `TenantWorkspace` eine 32-stellige zufällige Zeichenfolge erzeugt und `TenantCustomerRelation::tenderContext()` sie unverändert weitergibt. Der Parameter ist jetzt `string`. Keine Umwandlung in eine Zahl vornehmen: Führende Nullen und sämtliche Zeichen müssen in der Signatur erhalten bleiben; die strikte Revisionsprüfung beim POST schützt weiter gegen Formulare aus einem früheren Arbeitsmandantenstand.

Für diesen Typfehler genügt bei vollständig vorhandenem Mandanten-Notizpaket die korrigierte `app/Http/Controller/TenantTenderNoteController.php`. Keine Migration, Datenkorrektur, neue Einstellung oder Assetänderung erforderlich. Nach Bereitstellung Datei-/Opcode-Stand kontrollieren und die Detailseite mit Notizbearbeitungsrecht neu laden. Die Korrektur betrifft sowohl Formulare auf der Detailseite als auch die Notizbearbeitung. Kein Mailversand zur Prüfung erforderlich.

`php tests/tenant_tender_note_context_test.php` reproduzierte den TypeError vor der Korrektur und besteht danach mit echter Workspace-/Kontextauflösung auf isolierter SQLite, echten Signaturen und Controller-POSTs bis zur simulierten Speicherung. Geprüft sind Anlage/Änderung/Löschung, führende Nullen, veraltete Revisionen einschließlich Bild-Upload, manipulierte Signaturen und CSRF. Die echte Speicherung und Berechtigungen deckt die ebenfalls bestandene isolierte MariaDB-Regression `tests/tenant_tender_notes_mariadb_test.php` ab. Formularsignatur- und Detailview-Regression, PHP-Syntax, Klassenimporte und Laufzeitrichtlinie bestanden. Keine Darstellungsänderung oder visuelle Prüfung; lokal korrigiert, in diesem Arbeitspaket nicht produktiv bereitgestellt.

## Ausschreibungsdetail: ursprünglichen Dokumentupload wiederhergestellt (30.09.2026)

Auf Nutzerhinweis wurde der reine Weiterleitungsbutton im Dokumentregister wieder durch das ursprüngliche direkte Uploadformular ersetzt: rechts neben der Dokumentliste (mobil darunter), Felder **Bereich → Dokumente → Notiz → Hochladen**. Verwendet werden unverändert `Ui::dropdown()`, `Ui::filePicker()` mit Mehrfachauswahl/Drag-and-drop sowie die bestehenden UIkit-/`w-card`-Klassen. Die separate Dokumentverwaltung bleibt für Versionierung und geschütztes Entfernen erreichbar. Keine Umgestaltung der Dokumentgruppen oder globalen Komponenten.

Der wiederhergestellte Ablauf verwendet den vorhandenen mandantenbezogenen Uploadendpunkt mit signiertem Formulartyp `tender_document_batch`. Eine Übermittlung speichert alle Dateien samt gemeinsamer Notiz atomar; Fehler einer Datei oder des Auditbelegs rollen sämtliche Dateien/Zeilen dieses Versuchs zurück. Identische Wiederholung liefert dieselben Dokument-IDs; geänderte Dateiauswahl, Reihenfolge, Gruppe oder Notiz ergeben einen Konflikt. Mandant, aktueller Arbeitsbereich, Rechte und Fachstatus werden erneut geprüft. Keine festen Rollen, zusätzlichen Freigaben oder Umgehung der Freigabe-/Abgabesperre. Uploadnotizen erscheinen wieder unter dem Dateinamen. Grenzen: 1–20 Dateien, seit 08.10.2026 maximal 64 MiB je Datei, insgesamt maximal 64 MiB, Notiz maximal 10000 Zeichen; niedrigere PHP-/Webservergrenzen gelten zusätzlich.

Zusammen mit dem bestehenden Detailpaket bereitstellen: `app/Http/Controller/TenantTenderController.php`, `app/Http/Controller/TenantTenderDocumentController.php`, `app/Tenancy/TenantTenderDocuments.php`, `app/Views/tenders/detail-tenant-documents.php`. Vorherigen zusammengehörigen Stand sichern; Rückbau erhält hochgeladene Dateien, Dokumentnotizen und Auditbelege. Keine Migration oder neue Assets. Lokal umgesetzt und geprüft, noch nicht produktiv bereitgestellt.

Prüfungen: erweiterte synthetische MariaDB-Ausschreibungsregression inklusive Mehrfachupload, Notizen, Replay/abweichender Wiederholung, falscher Mandant, veraltetem Stand, Leserrechten, globalem Sysadmin ohne Mitgliedschaft, Konto-/Rollenentzug, Auditfehler und Fehler der zweiten Datei. Bestehende Versionierungs-/Freigabe-/Versandregressionen bestehen. Browserfixture bei 1440/390 px visuell geprüft: ursprüngliche Feldreihenfolge und Position, Auswahl und Drag-and-drop von zwei Dateien, Notiz und signierte Felder im Multipart-Request sowie Leser-/Sperrzustände. Uploadendpunkt im Browsertest simuliert; keine authentifizierte produktive Speicherung. Unbeteiligte Bestandsbereiche wurden nicht neu gestaltet.

## Ausschreibungsnotizen im Mandantenbetrieb (30.09.2026)

Lokal umgesetzt und geprüft, noch nicht produktiv bereitgestellt: Der bestehende Notizbereich unterstützt Anlage, Bearbeitung, Löschen und eingebettete Bilder auch bei aktivem `TENANT_TENDER_WORKFLOWS`. Es gibt keinen zusätzlichen Freigabeschalter und keine neue Migration. Die vorhandenen Tabellen `tender_notes` und `tender_note_images` erben den Mandanten ausschließlich von ihrer Ausschreibung. Gemeinsame Firmen oder Dokumentrechte allein erlauben keinen Notizzugriff.

Lesen benötigt den aktiven Bereich `tenders` ab Stufe 2, Schreiben einschließlich Bild-Upload Stufe 3; die bestehenden HTTP-Rechte `tenders.view`/`tenders.edit` gelten weiterhin. Ein aktiver globaler Sysadmin wird über die gemeinsame Live-Prüfung ohne Mitgliedschaft oder Einzelgrant anerkannt; Konto-/Rollenentzug, Arbeitsmandant, technische Freigabe und Ansichtswechsel-Sperren bleiben wirksam. Interne Verlaufsnotizen verändern kein genehmigtes Dokumentpaket und bleiben unabhängig von dessen Bearbeitungssperre verfügbar.

Gemeinsam ausliefern: `app/Tenancy/TenantTenderNotes.php`, `app/Http/Controller/TenantTenderNoteController.php`, `app/Http/Controller/TenantTenderController.php`, `app/Tenancy/TenantTenderDetail.php`, `app/Http/routes.php`, `app/Views/TenderRenderer.php` und `public/assets/admin/tender-note-editor.js` (Cacheversion `6-tenant`). Voraussetzung ist der zusammengehörige bestehende Mandanten-Detailstand samt Teilviews und zentraler Sysadmin-Prüfung. Keine einzelnen Dateien aus einem parallel bearbeiteten Arbeitsverzeichnis ungeprüft auf einen älteren Serverstand kopieren. Vor Bereitstellung betroffene Dateien sowie Datenbank und privaten Ausschreibungs-Dateispeicher sichern; danach Hashes/Opcode-Stand und die vorhandenen Notizaktionen kontrollieren. Rückbau nur als zusammengehöriger Code-Stand; Notizen, Bilddateien und Auditbelege erhalten.

Formulare sind an Benutzer, Mandant, Arbeitsbereichsrevision, Ausschreibung und Notizstand signiert; CSRF, aktuelle Schreibrechte, Versionskonflikte und doppelte Übermittlung werden geprüft. Speichern und Audit sind atomar. Notizbilder bleiben privat unter dem vorhandenen Ausschreibungs-Dateispeicher (`<Ausschreibung>/note-images/`); Abrufe prüfen auch die Notizzugehörigkeit. Noch nicht angehängte Bilder sind nur für den eigenen berechtigten Uploader bzw. den globalen Sysadmin lesbar. Neue Uploads erlauben geprüfte JPG-, PNG- und WEBP-Dateien bis 8 MiB und 40 Megapixel. Externe Bildquellen werden nicht übernommen. Entfernte Bilder werden erst nach Datenbank-Commit physisch aufgeräumt. Bei unklarer Upload-Commit-Bestätigung bleibt die Datei zur Vermeidung von Datenverlust erhalten; unzugeordnete Dateien nicht ohne Referenzprüfung löschen.

Nachweis: `tests/tenant_tender_notes_mariadb_test.php` prüft synthetisch zwei Mandanten, Rechteentzug, globalen Sysadmin, Dokument-/Bildbindung, Replay, veraltete Formulare, Audit-Rollback und verlorene Commit-Bestätigung. Detail- und Legacy-Notizregressionen bestehen. `tests/tenant_tender_notes_browser_test.js` prüft den vorhandenen Jodit-Editor einschließlich signiertem Multipart-Upload und Nur-Lese-Zustand bei 1440/390 px mit simuliertem Endpunkt. Kein authentifizierter produktiver Schreibtest. Die vorhandene Position „Zum Notizverlauf“, gekürzte sehr lange mobile Untertitel und umbrechende mobile Bearbeitungsbuttons bleiben gemäß Designbestandsschutz erhalten; keine ungeprüfte vollständige Layoutkonformität behaupten.

## Ausschreibungsdetail: `PersonNameService::forList(null)`

Der Bericht `ERR-20260930-135356-0f9c94d6` betrifft `/system/tenders/show?id=125`. Der ältere `app/Views/TenderRenderer.php` erwartet in Zeile 526 die globale Empfängerliste `$wcs`. `TenantTenderDetail::page()` liefert diese Liste absichtlich nicht: Die Mandantenseite verwendet eigene, berechtigungsgebundene Aktionen und Preisabfragen. Mit dem älteren Renderer und der Mandantenview wurde der gemeldete TypeError lokal exakt reproduziert. Die bereits im Arbeitsverzeichnis vorhandene Renderer-Fassung verzweigt über `tenantDetail` zu den Mandanten-Teilviews und besteht die Regression ohne diese Liste. Den Fehler nicht durch globale Empfängerabfragen oder eine nullable Signatur in `PersonNameService` verdecken.

Zur Behebung den tatsächlich ausgeführten Serverstand mit dem zusammengehörigen Ausschreibungs-Detailpaket abgleichen: `app/Http/Controller/TenantTenderController.php`, `app/Tenancy/TenantTenderDetail.php`, `app/Views/tenancy/tender-detail.php`, `app/Views/TenderRenderer.php` sowie `app/Views/tenders/detail-tenant-actions.php`, `detail-tenant-documents.php` und `detail-tenant-requests.php`. Abhängigkeiten des freigegebenen Pakets, insbesondere der vorhandenen Notizfunktion, mitprüfen; nicht nur Controller und Einstiegsview austauschen. Nach Bereitstellung Hashes vergleichen. Bei übereinstimmenden Dateien und fortbestehendem Fehler den Opcode-Cache des bedienenden Web-PHP-Prozesses erneuern. Ein gemischter Serverstand oder veralteter Opcode-Cache ist ohne Serverabgleich nicht abschließend bestätigt.

Lokale Prüfungen: `php tests/tenant_tender_detail_view_test.php` prüft alle sechs Bereiche, vorhandene/fehlende Dokumentrechte, Nur-Lese- und Leerzustände sowie fehlende, `null`, leere und gefüllte Legacy-Empfängerlisten. Der alte Empfängerdialog und globale Empfänger dürfen im Mandantenablauf nicht erscheinen. `php tests/tenant_tender_detail_mariadb_test.php` prüft auf der isolierten synthetischen MariaDB Mandantentrennung, Historie, Dokumentrechte, Geheimnisschutz und Sysadmin-/Konto-/Rollenentzug. Beide Prüfungen bestanden. Anschließend produktiv die betroffene Detailseite lesend öffnen und Fehlerprotokoll kontrollieren; kein Versand erforderlich. In diesem Diagnosepaket keine Anwendungscode-/Designänderung, neue Migration, Serverprüfung oder produktive Bereitstellung.

## Portalbenachrichtigungen an gemeinsame Postfächer

`OfferPortalNotificationService` prüft bei Innendienst, Kundenbetreuer, dem Verfasser-Fallback und kontaktbezogenen Disponenten die Benachrichtigungseinstellung anhand der konkreten Ansprechpartner-ID. Eine explizite Benutzerverknüpfung hat Vorrang vor der bloßen E-Mail-Übereinstimmung. Dadurch kann ein gelöschtes Altbenutzerkonto oder ein anderer Ansprechpartner mit derselben Sammeladresse die Nachricht nicht für den tatsächlich zugeordneten aktiven Empfänger sperren. Ohne explizite Verknüpfung bleibt die bestehende E-Mail-Zuordnung erhalten; ohne Präferenztabelle bleibt das bisherige Versandverhalten bestehen. Benutzerbezogene Tagespreis-Disponenten behalten ihre bisherige Auflösung.

Die Prüfung erfolgt vor dem Zusammenfassen gleicher E-Mail-Adressen: Ein berechtigter zweiter Angebotskontakt kann dieselbe Sammeladresse erhalten, auch wenn ein anderer zugeordneter Kontakt das Ereignis abgewählt hat. Pro Adresse wird weiterhin höchstens eine Mail je Portalaktion versendet. Ein Opt-out des Innendienstes löst keinen zusätzlichen Verfasser-Fallback aus. Gesperrte verknüpfte Benutzer und explizite Abschaltwünsche bleiben ausgeschlossen.

Bereitstellung: `app/Services/OfferPortalNotificationService.php`; keine Migration, Benutzeränderung oder neue Einstellung. Regression: `php tests/offer_portal_shared_mailbox_notification_test.php`. Bei fehlenden Nachrichten zuerst Angebotskontakt, Benutzerverknüpfung und „Kundenreaktionen im Angebotsportal“ prüfen. Bereits angenommene Angebote werden nicht automatisch erneut benachrichtigt; der Status darf zur Nachholung nicht zurückgesetzt werden. Ein gezielter Nachversand muss gesondert beauftragt werden. Am 30.09.2026 lokal korrigiert; keine produktive Bereitstellung oder Nachsendung in diesem Arbeitspaket. Die Server-Logprüfung per FTPS blieb wegen Zeitüberschreitungen beim Datenkanal ohne Ergebnis.

## Kundensuche und Kundendetail nach Ausschreibungsaktivierung

Die Fehler `ERR-20260930-115305-fc703cff` (Angebots-Kundensuche) und `ERR-20260930-115405-43000f53` (Kundendetail) wurden im produktiven PHP-Log auf dieselbe Ursache zurückgeführt: `SQLSTATE[42S02]`, fehlende Tabelle `customer_tenant_relations`. Die Ausschreibungsaktivierung hatte über die gemeinsame Kontextfunktion unbeabsichtigt auch den Kunden-/Angebotspiloten eingeschaltet. Die Meldung ohne Stacktrace bei der Livesuche entsteht, weil deren bestehende Fehlerbehandlung die Exception abfängt; die Ursache steht unter `Offer customer search failed` im PHP-Log.

`TenantCustomerRelation::context()` bleibt ausschließlich an `OfferReadMode` gebunden. Die zwölf Ausschreibungscontroller verwenden ausdrücklich `tenderContext()` mit dem eigenen Schalter `TENANT_TENDER_WORKFLOWS`. Beide verwenden dieselbe Prüfung des angemeldeten Akteurs, freigegebenen Arbeitsmandanten und der Workspace-Revision. Den Fehler nicht durch spontane Anlage der Pilot-Kundenbeziehungstabellen oder Aktivierung von `TENANT_OFFER_READS` umgehen.

Gemeinsam bereitstellen: `app/Tenancy/TenantCustomerRelation.php` und die zwölf `TenantTender*Controller.php` mit Kontextaufruf. Keine neue Migration, Änderung von Berechtigungen oder Umstellung von Kundendaten erforderlich. Regression: `php tests/tenant_tender_customer_context_test.php`; sie verwendet bewusst eine isolierte Datenbank ohne Kundenbeziehungstabellen. Am 30.09.2026 wurden alle 13 produktiven Dateien per SHA-256 mit der korrigierten lokalen Fassung abgeglichen. Kundendetail 888, Treffer der Angebots-Kundensuche und Ausschreibungsübersicht mit 122 Einträgen anschließend lesend im angemeldeten Browser bestätigt. Keine produktive Speicherung oder Nachricht ausgelöst.

## Ausschreibungsaktivierung Wenzel (30.09.2026)

Der produktive Ausschreibungsbereich benötigt `TENANT_WORKSPACE_UI=1` und `TENANT_TENDER_WORKFLOWS=1`. `TENANT_OFFER_READS` ist davon unabhängig und bleibt bis zur eigenen Angebotsfreigabe aus. Vor einer Aktivierung oder Nachprüfung immer zuerst die Nur-Lese-Vorschau ausführen:

```sh
cd ~/httpdocs
/opt/plesk/php/8.5/bin/php tools/activate-tenant-tenders.php --json
```

Der Schreibmodus benötigt einen aktiven Sysadmin als Audit-Akteur und die feste Bestätigung `ACTIVATE_WENZEL_TENDERS_WITHOUT_MAIL_V1`. Er ist nur für den geprüften Wenzel-Ausgangsstand beziehungsweise dessen bereits exakten Wiederholungsstand zulässig. Die privaten Nachweisverzeichnisse enthalten Vorschau, Transaktionsstand, Ergebnis, begrenztes Rollback und `manifest.sha256`; Rechte `0700`/`0600` beibehalten.

Wenzel ist produktiv im Zustand `active_without_mail`: neun Ausschreibungsbereiche sind aktiv, `tenders.delivery` und `tenders.delivery.reconcile` bleiben aus. Vor deren Freigabe müssen Wenzel-Absender, Transportverbindung und Geheimnisse ausschließlich in den Mandanten-Maileinstellungen eingerichtet und mit einem kontrollierten Testversand geprüft werden. Es gibt keinen Rückfall auf globale Mailzugänge. Die `.env`-Sicherung der Aktivierung liegt unter `../private/tenant-tender-env-20260930-1220/.env.before`; keine Secretwerte in Tickets oder Dokumentation kopieren.

### Wenzel-Mailprofil für die Ausschreibungsfreigabe

Am 30.09.2026 wurde die bereits bestehende globale Wenzel-Graph-Verbindung mit dem einmaligen Werkzeug `tools/import-primary-tenant-mail.php` in das zuvor leere Profil des Primärmandanten übernommen. Das Werkzeug ist kein allgemeiner Kopierweg: Es akzeptiert ausschließlich Wenzel mit der produktiven Einstiegsdomain, stoppt bei einem abweichenden Ziel und verlangt, dass `tenders.delivery` sowie `tenders.delivery.reconcile` deaktiviert sind. OAuth-Geheimnisse werden beim Übergang entschlüsselt und mit `TenantMailOAuthSecret` neu nach Mandant und Zweck verschlüsselt; Audit und JSON-Ausgabe enthalten keine Geheimnisse.

Prüfung beziehungsweise kontrollierte Wiederholung:

```sh
cd ~/httpdocs
/opt/plesk/php/8.5/bin/php tools/import-primary-tenant-mail.php --json
/opt/plesk/php/8.5/bin/php tools/import-primary-tenant-mail.php --apply --actor=<aktive-sysadmin-id> --confirm=IMPORT_WENZEL_PRIMARY_MAIL_V1 --json
```

Der produktive Zustand ist `imported`; die Oberfläche meldet Microsoft verbunden und verwendet die Rücksprungadresse `https://weconnect.wenzel-logistics.com/system/settings/tenant-operations/oauth/callback`. Ein serverseitiger Abruf über `TenantM365Connection::sender(1)` bestätigte Absenderübereinstimmung, vorhandene Mail-Scope-Angaben und ein verwendbares Zugriffstoken, ohne eine Nachricht zu versenden. Das Paket liegt unter `../private/tenant-primary-mail-import-20260930-1440/package.tgz`, SHA-256 `ae5c0f073665770de6073daaeac1dad7e9c1375534cf6a3476f1cf2bb81486b9`. Die vorherigen `.env`-Stände liegen unter `../private/tenant-operation-ui-20260930-1430/`.

Für den Betrieb gilt `APP_ENV=production` und `TENANT_OPERATION_UI=1`. Die Oberfläche benötigt eine ausdrückliche Berechtigung für den Bereich `mail` und erteilt keine Fachrechte. Der kontrollierte Versandtest `WZ-MAIL-20260930-01` vom 30.09.2026 um 13:07:38 UTC ist bestanden: zwei angenommene Textmails, SQL-Mail-Log IDs 11/13, übereinstimmende private Archive mit Mandant 1 und vom Nutzer bestätigter interner und externer Eingang. Der vorhandene Archiv-BCC wurde angewendet. Privater Nachweis: `../private/tenant-primary-mail-import-20260930-1440/test-WZ-MAIL-20260930-01.result.json`; eine exklusive `.started`-Datei verhindert die Wiederholung desselben Testlaufs. Keine automatische erneute Ausführung. Offen bleiben die gesicherte Aktivierung von `tenders.delivery` und `tenders.delivery.reconcile` sowie die Prüfung der vollständigen Ausschreibungs-Paketkette. Beide Scopes sind weiterhin 0; bis zur getrennten Aktivierung bleibt der Zustand `active_without_mail`.

Der produktive Mail-Log-Code und die Tabelle `mail_logs` sind vorhanden. Für `365_mail_logs.sql` fehlt jedoch der Eintrag in `schema_migrations`. Den allgemeinen MigrationRunner deshalb nicht zur nachträglichen Erfassung verwenden: Seine Nur-Lese-Prüfung stoppt bereits an der älteren, im Repository fehlenden Datei `tender_workflow_01_schema.sql`. Vor einer Bereinigung zuerst die vorhandene `mail_logs`-Signatur und den früheren Ausschreibungs-Migrationsnachweis abgleichen; weder Migration 365 noch ältere Ausschreibungs-DDL blind erneut ausführen oder pauschal baseline-markieren. Diese formale Buchungsabweichung verhindert weder den vorhandenen Mail-Log noch den kontrollierten Testversand, bleibt aber als gesonderter Deployment-Abgleich offen.

## Preisanfrage: unbekannte Methode `questionStatuses()`

Der Fehlerbericht `ERR-20260930-043606-f72aaae1` nennt einen Aufruf von `PriceRequestConversationService::questionStatuses()` in `OfferPriceRequestService::show()`. Im geprüften lokalen Stand verwendet die Detailseite bereits `messages()` und `state()`; `questionStatuses()` ist dort weder definiert noch aufgerufen. Damit weicht der gemeldete ausgeführte Servercode vom geprüften lokalen Stand ab. Ein älterer oder gemischter Deploymentstand beziehungsweise veralteter PHP-Opcode-Cache ist als Ursache zu prüfen; ohne Serverabgleich ist keine dieser Ursachen bestätigt.

Bei der Behebung `app/Services/OfferPriceRequestService.php` und `app/Services/PriceRequestConversationService.php` mit demselben freigegebenen Release abgleichen. Zugehörige Controller, Views, Routen und Schemapflege müssen ebenfalls zum Release passen; insbesondere benötigt der gespeicherte Gesprächsabschluss die bereits vorhandene Migration `361_spot_price_request_conversation_completion.sql`. Für diesen Fehlerbericht wurde keine neue Migration angelegt. Dateien nach Bereitstellung per Hash prüfen. Stimmen die Dateien, aber der Fehler bleibt bestehen, den Opcode-Cache des tatsächlich bedienenden Web-PHP-Prozesses erneuern und erneut prüfen.

Lokale Prüfung: `php tests/price_request_show_conversation_test.php` führt die echte Detailaktion mit dem echten Konversationsservice und der Gesprächs-View auf isolierten SQLite-Testdaten aus. Anschließend die betroffene Detailseite auf dem Server lesend prüfen; Nachrichtenversand oder Abschluss sind zur Kontrolle des GET-Fehlers nicht erforderlich. Die lokale Prüfung ersetzt keine Serverprüfung. In diesem Arbeitspaket wurde weder produktiv bereitgestellt noch der Serverstand geprüft.

## Folgeaktionen nach bestätigtem Angebotsversand

`tenant_offer_sent_notifications` und die Lead-Einträge mit `source='tenant_offer_delivery'` gehören zusammen mit `offers`, `tenant_offer_deliveries`, `offer_documents`, `tenant_offer_workflow_audit` und `storage/offer_pdf_archive` in einen konsistenten Sicherungs- und Wiederherstellungsstand. Der Benachrichtigungsauftrag bindet Mandant, Angebot, Versandnachweis, ursprünglichen Absender und Empfängerbenutzer. Gespeichert werden Empfänger, Betreff und SHA-256 des Nachrichtentexts, aber weder Nachrichtentext noch PDF.

Der unmittelbare Versand nach dem Commit und der minütliche CLI-Worker `tools/process-tenant-offer-sent-notifications.php` verwenden nur den Mailtransport des Angebotsmandanten. Der Worker benötigt keinen HTTP- oder Cron-Schlüssel und verarbeitet höchstens 50 `pending`-Zeilen je Lauf. Vor dem Transport werden aktiver Benutzer, aktive Mandantenmitgliedschaft, aktuelle Angebots-Kundenbetreuerzuordnung, `action.offers.view`, die persönliche Präferenz `offer_sent` und der bestätigte Kundenversand erneut geprüft. Entfallene Empfänger wechseln auf `skipped`.

`sending` und `uncertain` dürfen wegen möglicher Transportannahme nie automatisch wiederholt werden. Mailserver-/Transportprotokoll und Empfänger fachlich prüfen; Status nicht direkt per SQL ändern. `failed` bezeichnet einen Fehler vor dem externen Transport, `blocked` die lokale Versandsperre. Alte `pending` sowie alle `failed`, `sending` und `uncertain` überwachen. Der Worker liefert bei `failed` oder `uncertain` einen von null abweichenden Exitcode. Ein solcher Zustand ändert den bereits bestätigten Kundenversand und das Lead-Ereignis nicht.

## Automatische Angebotsfreigabebenachrichtigungen je Mandant

`tenant_offer_approval_notifications` gehört zusammen mit `offers`, `offer_approvals`, `tenant_offer_approval_documents` und `tenant_offer_workflow_audit` vollständig in Datenbanksicherung und Wiederherstellung. Der Datensatz bindet den Auftrag an Mandant, Angebot, Workflow-Anfrage und Benutzerempfänger. Gespeichert werden Empfänger, Betreff und SHA-256 des Nachrichtentexts, jedoch kein Nachrichtentext.

Der unmittelbar nach einer Freigabeaktion gestartete Versand und der minütliche CLI-Worker `tools/process-tenant-offer-approval-notifications.php` verwenden ausschließlich den Mailtransport des gebundenen Mandanten. Der Worker benötigt keinen HTTP- oder Cron-Schlüssel und verarbeitet höchstens 50 noch nicht begonnene `pending`-Zeilen je Lauf. Vor jedem Transport werden aktiver Benutzer, aktive Mandantenmitgliedschaft, persönliche Benachrichtigungseinstellung sowie aktuelles Objekt- und Aktionsrecht erneut geprüft. Nicht mehr zulässige Empfänger wechseln auf `skipped`.

`sending` oder `uncertain` bedeutet einen ungeklärten Transportausgang. Diese Zeilen werden absichtlich nicht automatisch wiederholt. Mailserver und Empfänger prüfen und den Fall fachlich klären; bis eine eigene Klärungsfunktion bereitsteht, Status nicht direkt per SQL ändern. `failed` bezeichnet einen Fehler vor dem externen Transport, `blocked` die lokale Versandsperre. Für die Überwachung `pending` mit hohem Alter sowie alle `failed`, `sending` und `uncertain` erfassen. Der Worker liefert bei `failed` oder `uncertain` einen von null abweichenden Exitcode.

## Interner Angebotsversand im Mandantenmodus

`tenant_offer_internal_deliveries` gehört zusammen mit `offers`, `tenant_offer_workflow_audit` und den für die PDF-Erzeugung benötigten Angebotsdaten vollständig in Datenbanksicherung und Wiederherstellung. Die Tabelle enthält Versandnachweise mit Empfänger, Betreff, Inhalts- und PDF-SHA-256, aber weder Nachrichtentext noch PDF-Datei. Das PDF wird für den Versand aus dem erneut geprüften Angebotsstand erzeugt.

Status `sending` älter als 15 Minuten oder `uncertain` bedeutet einen ungeklärten Transportausgang. Mailserver-/Transportprotokoll und Empfänger prüfen; niemals automatisch wiederholen oder die Zeile direkt per SQL freigeben. Unter **Angebot → Intern senden** kann ein Benutzer mit `offers.delivery.reconcile` Stufe 3 und weiterhin gültigem Angebotszugriff den Versuch mit Pflichtbegründung als versendet oder nicht versendet bestätigen. Die Klärung löst keinen weiteren Transport und keine Änderung des Kundenversandstatus aus. Bei „nicht versendet“ wird ein neuer ausdrücklicher Versuch für denselben Empfänger möglich.

Bei Restore stichprobenartig prüfen, dass Mandant, Angebot, Akteur, Empfänger und Audit auflösbar sind und die gespeicherten Inhalts-/PDF-Hashes zum dokumentierten Versuch gehören. Offene `sending`-/`uncertain`-Zeilen in die betriebliche Überwachung aufnehmen.

## Zusammengefasste Lead-Benachrichtigungen

- Vor Auslieferung des Codes Migration `329_lead_notification_queue.sql` ausführen. Die persistente Tabelle `lead_notification_queue` gehört in die Datenbanksicherung.
- In Plesk eine Aufgabe **PHP-Skript ausführen** für `public/cron/lead-notifications/index.php` einrichten, Argument `--key=<System-Cron-Schlüssel>`, Zeitplan `* * * * *`. Den tatsächlichen absoluten Pfad zeigt `/admin/system/cron-jobs`. Den Schlüssel nicht in HTTP-URLs verwenden.
- Änderungen werden pro Lead und Empfänger gesammelt. Jede weitere relevante Änderung verschiebt den Versand auf fünf Minuten danach. Beim minütlichen Cron erfolgt die Zustellung üblicherweise nach fünf bis sechs Minuten. Ohne Cron bleiben die Nachrichten in der Warteschlange; das Speichern funktioniert weiterhin.
- Dies gilt für automatische Lead-Mitteilungen ausschließlich an interne Verantwortliche und interne Standard-Kundenbetreuerkontakte, einschließlich neuer Leads und Outlook-Aktualisierungen. Externe Kunden und Kundenansprechpartner erhalten keine automatischen Lead-Änderungsmails. Outlook-Einladungen werden ausschließlich für die Leadart `appointment` an ausdrücklich gespeicherte Teilnehmer übertragen. Andere Leadarten und Wiedervorlagen sind interne Kalendereinträge ohne Teilnehmer-Einladungen. Bewusst versendete Kundenmails und Outlook-Termineinladungen werden weiterhin unmittelbar versendet.
- Speichern ohne fachliche Änderung erzeugt keine Benachrichtigung und verschiebt auch keine bereits wartende Nachricht. Speicherdatum, Bearbeiter, Editor-Metadaten und neu erzeugte Teilnehmer-Zeilen-IDs zählen nicht als Änderung. Teilnehmer, Verlauf, Umsatzpotenzial und Berichtsoptionen werden berücksichtigt. Reines Lesen erzeugt keinen Queue-Eintrag.
- Der Versand prüft erneut Empfängerstatus, Zuständigkeit und Benachrichtigungseinstellung. Erfolgreiche Zustellungen werden entfernt und im Lead-Mailprotokoll sowie als `lead.notification_digest.sent` protokolliert. Fehlgeschlagene Zustellungen bleiben mit `attempts` und `last_error` erhalten und werden frühestens fünf Minuten später erneut versucht.
- Kontrolle: Cronstatus `lead_notifications` und überfällige Zeilen (`due_at < NOW()`) in `lead_notification_queue` prüfen. Wiederholte Fehler anhand von `last_error` beheben; Queue-Einträge nicht pauschal löschen. Fehlt die Migration, melden PHP-Fehlerprotokoll und Cron den Datenbankfehler; es gibt keinen Rückfall auf Einzelmails.
- Wie bei gewöhnlichem SMTP-Versand kann ein Prozessabbruch nach Mailannahme, aber vor Datenbank-Commit einen erneuten Versand bewirken. Regulär parallele Worker und Speichervorgänge werden durch eine Datenbanksperre pro Lead serialisiert.

## Tägliche und wöchentliche Kontrollen

Täglich beziehungsweise automatisiert:

- HTTP-Verfügbarkeit und TLS-Ablauf
- PHP-/Webserver-Fehlerquote
- Cronstatus und letzte erfolgreiche Läufe
- fehlgeschlagene Mail-, Import- und Microsoft-Graph-Vorgänge
- freier Speicher in Projekt, Datenbank, Temp- und Backupbereich
- Backupbericht an `weconnect@wenzel-logistics.com`

Wöchentlich:

- `/admin/system/compatibility` und `/admin/system`
- ausstehende Migrationen
- OneDrive-Aufbewahrung und vollständige Vierergruppen pro Sicherung
- Wachstum von `change_logs`, `audit_logs`, `revenue_facts`, Uploads und PDF-Archiven
- Microsoft-Verbindungen mit `error`/`reconnect`

Mindestens quartalsweise eine vollständige Wiederherstellung in isolierter Umgebung testen.

Die Tabellen `tenant_tender_submissions`, `tenant_tender_results`, `tenant_tender_submission_withdrawals`, `tenant_tender_result_withdrawals`, `tenant_tender_archives`, `tenant_tender_deliveries`, `tenant_tender_public_links` und `tenant_tender_public_link_accesses` gehören vollständig in Datenbanksicherung und Wiederherstellung. Zusätzlich sind `storage/tender_archives` und `storage/tender_public_packages` zusammen mit `storage/tender_documents` zu sichern; Datenbank und Dateien müssen denselben Sicherungszeitpunkt abbilden. Der Abgabenachweis enthält freigegebene Runde, Abgabeweg, Ziel, externe Referenz, Zeitpunkt und SHA-256-Prüfsumme des damals erzeugten Pakets. Der Ergebnisnachweis bindet `won` beziehungsweise `lost` an genau diese Abgabe; Rücknahmen erhalten die früheren Nachweise samt Pflichtgrund. Das Abschlussarchiv bindet genau einen Ergebnisdatensatz an seine unveränderliche ZIP-Datei mit Größe und SHA-256. Der Mailversand hält Versuch, Empfänger, Paketprüfsumme, Ausgang, Abgabenbezug und eine etwaige manuelle Klärung fest. Ein Kundenlink bindet Empfänger-Snapshot, Ablauf und Widerruf an eine eigene unveränderliche Paketkopie; der gespeicherte Token-Hash ersetzt den geheimen Token nicht. Bei einer Wiederherstellungsprobe müssen aktive und zurückgenommene Nachweise weiterhin zu Ausschreibung, Freigaberunde und Benutzer auflösbar sein; jedes Archiv und jedes noch gültige Kundenpaket muss lesbar sein und Größe sowie Prüfsumme erfüllen. Ein Status ohne passenden aktiven Nachweis, ein ersetzter Beleg ohne Rücknahmedatensatz, eine Archiv-/Linkzeile ohne passende Datei oder ein Dateibestand ohne Tabellenbezug ist unvollständig.

Versandbestätigungen (Stand 30.11.2026: werden bei jedem Download neu erzeugt, nicht archiviert): Die Tabelle `tenant_tender_delivery_senders` (Absenderpostfach je Versand) gehört in Sicherung und Wiederherstellung. Die Tabelle `tenant_tender_submission_confirmations` und der Ordner `storage/tender_submission_confirmations/<Mandant>/<Ausschreibung>/` werden nicht mehr verwendet. Den Ordner niemals im Webserver freigeben.

`tenant_tender_deliveries` mit Status `sending` seit mehr als 15 Minuten oder `uncertain` benötigt eine fachliche Prüfung des Mandanten-Mailservers und Empfängers. Niemals durch direkten Datenbankeingriff auf `failed` setzen oder erneut versenden. Unter Ausschreibung → Einreichung per E-Mail mit eigenem Recht `tenders.delivery.reconcile` und Pflichtbegründung als tatsächlich versendet oder tatsächlich nicht versendet klären. Nur die zweite Entscheidung gibt einen neuen Versand frei.

## Cronjobs

Alle Anwendungscronjobs verwenden einen gemeinsamen System-Cron-Schlüssel. Er wird unter `/admin/system/cron-jobs` verwaltet. Schlüssel nie in URLs oder Webserver-Access-Logs verwenden; bevorzugt direkte CLI-Aufrufe über Plesk „PHP-Skript ausführen“.

Die physischen `public/cron/*/index.php`-Wrapper bleiben für bestehende Zeitpläne kompatibel. Ihre `/cron/.../index.php`- und `/public/cron/.../index.php`-Pfade sind nun deklarative Router-Aliasse; Cronlogik liegt in den jeweiligen Controllern und Services, nicht mehr in `public/index.php`.

Aktueller Sollplan:

| Aufgabe | Skript | Zeitplan |
| --- | --- | --- |
| Kalenderabgleich | `public/cron/lead-calendar-sync/index.php` | `*/5 * * * *` |
| Adressbuch-Queue | `public/cron/customer-contact-address-book-sync/index.php` | `* * * * *` |
| Newsletter-Versandqueue | `public/cron/newsletters-process/index.php` | `* * * * *` |
| Kontaktdaten-Prüfung | `public/cron/contact-data-completion/index.php` | `15 3 * * *` |
| Monatliche UID-/VAT-Prüfung | `public/cron/monthly-vat-check/index.php` | `*/5 * * * *` |
| BMD-UID-Import | `public/cron/address0-bmd-import/index.php` | `*/5 * * * *` |
| Shipping.net-Queue-Worker | `public/cron/shippingnet-companies-worker/index.php` | `* * * * *` |
| Translogica-Testlauf-Worker (**Plesk-PHP 8.5**, braucht `pdo_sqlsrv`) | `public/cron/translogica-sync-worker/index.php` | `* * * * *` |
| Globale 500-Fehlerberichte (CLI, ohne Schlüsselargument) | `tools/process-system-errors.php` | `* * * * *` |
| Angebotsfreigabebenachrichtigungen (CLI, ohne Schlüsselargument) | `tools/process-tenant-offer-approval-notifications.php` | `* * * * *` |
| Angebotsversand-Folgeinformationen (CLI, ohne Schlüsselargument) | `tools/process-tenant-offer-sent-notifications.php` | `* * * * *` |
| Shipping.net-Unternehmensabgleich | `public/cron/shippingnet-companies/index.php` | `0 * * * *` |
| Kundenbetreuer-Reminder | `public/cron/sales-reminders/index.php` | `0 7 * * *` |

### Newsletter-Versandqueue

Newsletter werden nach der Freigabe nicht im Browser vollständig versendet, sondern als einzelne Zustellungen in `newsletter_deliveries` eingereiht. Beim Einreihen kann optional ein Versanddatum mit Uhrzeit in der lokalen Anwendungszeitzone festgelegt werden. Ohne Termin ist die Kampagne beim nächsten Queue-Lauf freigegeben; mit Termin bleibt sie bis `newsletter_campaigns.scheduled_at` vollständig gesperrt. Der Queue-Lauf verarbeitet nur fällige Kampagnen in zeitlicher Reihenfolge und beachtet immer das globale rollierende Stundenlimit.

- Administration: `/admin/settings/newsletters`
- Standard: 100 E-Mails pro Stunde, 10 E-Mails pro Queue-Lauf
- Empfohlenes Intervall: jede Minute
- Authentisierung: gemeinsamer System-Cron-Schlüssel als `Authorization: Bearer …` oder `X-Cron-Key`
- Status: Newsletter-Übersicht und `cron_status_newsletter_queue`

Die administrierte Batchgröße wird vollständig bis zum zulässigen Maximum von 100 Zustellungen pro Lauf angewendet; es besteht keine zusätzliche interne 25er-Begrenzung. Da Microsoft-Graph-Zustellungen einzeln verarbeitet werden, soll insbesondere bei großen Batches der direkte CLI-Cronwrapper verwendet werden. Der Queue-Prozessor hebt sein PHP-Zeitlimit für den kontrollierten Lauf auf; vorgeschaltete Webserver- oder Proxy-Timeouts werden damit nicht umgangen.

Der URL-Parameter `key` bleibt technisch kompatibel, soll wegen möglicher Access-Logs im Betrieb aber nicht verwendet werden. Bei einem Fehler bleiben nicht verarbeitete Zustellungen in der Queue; ein neuer Lauf setzt die Verarbeitung fort. Abmeldungen werden in `newsletter_suppressions` global gespeichert und vor jedem Kampagnenversand berücksichtigt.

Absender- und Signaturauflösung erfolgen vor dem Öffnen der Queue-Transaktion. Kompatibilitätsprüfungen der Audit-Struktur führen innerhalb einer fachlichen Transaktion niemals DDL aus, weil MySQL solche Transaktionen sonst implizit beendet. Dadurch darf beim Einreihen keine PDO-Meldung `There is no active transaction` auftreten.

Geplante oder bereits angelaufene Kampagnen können in der Newsletter-Übersicht oder direkt in der Kampagne über „Versandqueue abbrechen“ gestoppt werden. Dabei wechselt die Kampagne auf `cancelled`; Zustellungen mit `pending` oder `sending` werden ebenfalls als `cancelled` markiert und vom Cron nicht mehr berücksichtigt. Bereits als `sent` protokollierte E-Mails bleiben unverändert. Eine im selben Moment bereits an Microsoft Graph beziehungsweise den Mailserver übergebene E-Mail kann technisch nicht zurückgerufen werden. Der Queue-Prozessor beansprucht jede Zustellung atomar und überspringt sie, wenn sie zwischen Auswahl und Versand abgebrochen wurde.

Nach dem terminalen Queue-Status `sent`, `failed` oder `cancelled` versendet das System genau eine Statusmail. Standardempfänger ist `weconnect@wenzel-logistics.com`; die Adresse wird unter `/admin/settings/newsletters` im Feld „Statusmail nach Queue-Ende“ administriert. Die Mail nennt Kampagne, Betreff, Gesamtzahl sowie versendete, fehlgeschlagene, unterdrückte und abgebrochene Zustellungen und verlinkt die Kampagne. `completion_notification_claimed_at` verhindert Doppelversand bei parallelen Cron-Läufen. Nach erfolgreicher Übergabe wird `completion_notified_at` gesetzt. Bei einem Fehler wird die Meldung in `completion_notification_error` abgelegt und der nächste minütliche Cron-Lauf versucht die Statusmail erneut.

Nach Übergabe einer Kampagne an die Queue zeigt ihre Detailseite die zugehörigen Versanddatensätze im Bereich „Kampagnen-Rückmeldungen“. Je Empfänger können ein definierter Rückmeldestatus und ein freier Hinweis bis 2.000 Zeichen gespeichert oder wieder entfernt werden. Die Angaben liegen ausschließlich im jeweiligen Datensatz in `newsletter_deliveries` und verändern weder Kundenstammdaten noch importierte Empfängerlisten. Rückmeldungen werden vorrangig angezeigt; bei großen Kampagnen begrenzt die Oberfläche die Ausgabe auf 200 Datensätze und bietet eine Suche nach Name, Firma, E-Mail und Hinweis. Migration `287_newsletter_campaign_feedback.sql` ergänzt die benötigten Felder.

Benutzer mit `newsletters.manage` und `customers.edit` können aus einem Rückmeldungsdatensatz über „Unternehmen anlegen“ das bestehende Kundenformular öffnen. Unternehmensname, Adresse, Land, E-Mail, Telefon, Website und Branche werden soweit vorhanden aus dem unveränderlichen Zustellungssnapshot beziehungsweise den freien Excel-Feldern vorbefüllt; der Rückmeldungshinweis und die Kampagnenquelle werden ebenfalls übernommen. Vor der Vorbefüllung wird auf einen exakt gleich benannten bestehenden Kunden geprüft und dieser gegebenenfalls direkt verknüpft. Die eigentliche Neuanlage bleibt dem normalen Kundenformular mit Kundennummern-, Pflichtfeld-, UID- und Dublettenprüfungen vorbehalten. Nach erfolgreicher Anlage verweist `newsletter_deliveries.customer_id` dauerhaft auf das Unternehmen; Migration `289_newsletter_feedback_customer.sql` ergänzt diese Zuordnung. Beim Löschen eines Kunden wird nur die Zuordnung entfernt, der Kampagnen- und Rückmeldungsdatensatz bleibt erhalten.

Kampagnen können als klassischer Newsletter, kompakter Newsletter oder Info-Mail erstellt werden. Newsletter enthalten immer den technischen Abmeldelink und beachten die globale Sperrliste. Info-Mails besitzen keinen Abmeldelink und sind ausschließlich für notwendige, reguläre Information vorgesehen. Alle Designs können definierte Kunden-/Excel-Listen oder direkte Empfänger verwenden. Kampagnenanhänge liegen außerhalb des Webroots unter `storage/newsletters/<Kampagnen-ID>/`; maximal fünf Dateien, 15 MB je Datei und 30 MB je Kampagne. Standardmäßig werden sie als klassische Mailanhänge versendet. Mit „Als Download-Links in die Mail einbauen“ erscheinen sie stattdessen vor der Signatur als vollständige, nicht erratbare Token-Links über `/newsletter/attachment`; der öffentliche Besitz des Links berechtigt zum Download. Migration `286_newsletter_attachment_links.sql` ergänzt die Kampagnenoption und eindeutige Tokens für neue sowie bestehende Anhänge.

Häufig verwendete Dokumente werden unter `/admin/newsletters/attachments` zentral verwaltet und liegen in `storage/newsletters/library/`. Migration `295_newsletter_global_attachments.sql` trennt die Dateibibliothek von der kampagnenbezogenen Auswahl. Im Kampagneneditor können bis zu fünf aktive Bibliotheksdateien ausgewählt werden; Versand als klassischer Anhang oder Download-Link folgt derselben Kampagnenoption wie bei einmaligen Uploads. „Ausblenden“ löscht weder Datei noch Verknüpfung: Bereits ausgewählte Kampagnen behalten das Dokument und können auch nach der Archivierung gespeichert, dupliziert, getestet und versendet werden. Neue Kampagnen bieten den ausgeblendeten Eintrag nicht mehr an. Die Bibliothek erfordert die Berechtigung `newsletters.manage` und protokolliert Upload sowie Archivierung im Auditlog.

Migration `298_newsletter_attachment_categories.sql` ergänzt die Stammdatentabelle `newsletter_attachment_categories` und die verpflichtende Zuordnung `newsletter_global_attachments.category_id`. Vorhandene Anhänge erhalten automatisch die geschützte Systemkategorie „Allgemein“. Unter `/admin/settings/newsletters#attachment-categories` können Benutzer mit `newsletters.manage` Kategorien anlegen, umbenennen, über `sort_order` reihen, ausblenden und wieder aktivieren. Ausblenden löscht weder Kategorie noch bestehende Anhangszuordnungen; nur der Upload neuer Anhänge akzeptiert ausschließlich aktive Kategorien. Die Systemkategorie kann umbenannt, aber nicht ausgeblendet werden. Upload, zentrale Übersicht, Kampagnenauswahl und Bildauswahl werden nach Kategorie sortiert und zeigen deren Namen. Änderungen werden mit den Ereignissen `newsletter.attachment_category_saved`, `newsletter.attachment_category_archived` und `newsletter.attachment_category_restored` auditiert.

Im Bilddialog des Vorlageneditors werden aktive JPG- und PNG-Dateien bis 8 MB aus dieser globalen Anhangsbibliothek als zusätzliche Quelle angezeigt. Beim Auswählen kopiert das System die Datei kontrolliert nach `storage/newsletters/images/` und registriert sie mit demselben nicht erratbaren Token in `newsletter_images`; wiederholte Auswahl desselben Anhangs verwendet den bereits registrierten Bilddatensatz. PDF-, Office- und zu große Bilddateien werden nicht als Bilder angeboten. Die Übernahme benötigt weiterhin `newsletters.manage` und wird als `newsletter.global_attachment_image_imported` auditiert. Das Backup von `storage/newsletters/` deckt Quelle und übernommene Bilddatei ab.

Wiederverwendbare Newsletter-Bilder liegen unter `storage/newsletters/images/`; erlaubt sind JPG, PNG, WEBP und GIF bis 8 MB. Mailprogramme laden sie über eine öffentliche, nicht erratbare Token-URL. Das gesamte Verzeichnis `storage/newsletters/` muss in Backup und Restore enthalten sein. Das Ausblenden eines Bildes entfernt es nur aus der Verwaltungsauswahl und löscht weder die Datei noch bestehende Kampagnenreferenzen.

Unter `/admin/newsletters/templates` werden wiederverwendbare Kampagnenvorlagen verwaltet. Migration `288_newsletter_campaign_templates.sql` legt die Systemvorlagen „Standard-Newsletter“ und „Firmenvorstellung“ an. Migration `297_newsletter_template_categories.sql` ergänzt die Kategorien Allgemein, Newsletter, Vorstellung und Information; bestehende Systemvorlagen werden passend zugeordnet. Über „Neue Vorlage“ können zusätzliche Vorlagen direkt und ohne vorherige Kampagne angelegt werden, beispielsweise „Vorstellung Ansprechpartner“. Name, Kategorie, Beschreibung, Mail-Design, Betreff, Vorschautext und sämtliche Inhaltsbausteine werden bereits beim Anlegen mit demselben Rich-Text-, Bild- und Live-Vorschau-Editor wie bei Kampagnen gepflegt. Die Editorleiste unterstützt linksbündige, zentrierte, rechtsbündige und Blocksatz-Ausrichtung. Dabei wird ausschließlich ein gültiger `text-align`-Wert auf geeigneten Absatz- und Listenelementen erhalten; andere Stilangaben entfernt die HTML-Bereinigung weiterhin. Alternativ kann jede gespeicherte Kampagne über „Als Vorlage speichern“ übernommen werden. Empfängerquelle, Direktempfänger, Anhänge, Absender-Snapshot und Versandstatus gehören bewusst nicht zur Vorlage. Benutzerdefinierte Vorlagen können gelöscht werden, Systemvorlagen bleiben als verlässliche Ausgangspunkte erhalten. Bereits aus einer Vorlage angelegte Kampagnen sind eigenständige Datensätze und werden durch spätere Änderungen oder das Löschen einer Vorlage nicht beeinflusst.

Der Inhaltsbaustein „2 Spalten“ speichert genau zwei Bereiche mit jeweils optionalem Bild und formatiertem Text. In der Bearbeitungsmaske stehen Optionen, Spalte 1 und Spalte 2 untereinander und nutzen jeweils die volle Formularbreite; nur Vorschau und Mail werden zweispaltig dargestellt. Beide Bereiche müssen mindestens Text oder ein verfügbares Bild enthalten. Je Baustein kann „Kein Hintergrund“ oder „Hellgrauer Hintergrund“ gewählt werden. Dessen zentraler Farbwert wird unter `/admin/settings/newsletters` als `newsletter_two_column_background_color` gepflegt (Standard `#F2F4F6`). Die kommagetrennte Einstellung `newsletter_two_column_ratios` bestimmt die angebotenen Verhältnisse von Spalte 1 zu Spalte 2; initial sind 30/70, 40/60, 50/50, 60/40 und 70/30 hinterlegt. Jeder Eintrag muss aus zwei Anteilen von mindestens zehn Prozent mit Summe 100 bestehen. Bereits gespeicherte, später aus der Auswahlliste entfernte Verhältnisse bleiben an bestehenden Bausteinen erhalten. Bilder werden bündig ohne Innen- oder Außenabstand ausgegeben. Bei aktiviertem Hintergrund werden die Textabstände oben, unten und außen separat über `newsletter_two_column_text_padding_top`, `newsletter_two_column_text_padding_bottom` und `newsletter_two_column_text_padding_outer` zwischen 0 und 80 Pixel gepflegt (jeweils Standard 20 Pixel). Die innere Kante zum ohnehin vorhandenen Spaltenabstand bleibt bei 0 Pixel; „außen“ wird für die rechte Textspalte rechts und für die linke Textspalte links angewendet. Der erste und letzte Absatz innerhalb der Textspalte erhalten inline `margin-top:0` beziehungsweise `margin-bottom:0`, damit Outlook nicht zusätzlich zu den administrierten Innenabständen eigene Absatzränder zur Spaltenhöhe addiert. Ohne Hintergrund bleibt der bisherige umlaufende Textabstand von 20 Pixel bestehen. Im Mail-HTML wird dafür eine präsentationsorientierte Tabelle verwendet; der horizontale Abstand zwischen den Inhalten wird als `newsletter_column_gap` zwischen 0 und 60 Pixel gepflegt (Standard 20 Pixel). Unterhalb des Blocks bleiben 8 Pixel Abstand. Technisch leere Rich-Text-Absätze wie `<p><br></p>` werden weder im Versand noch in der Live-Vorschau ausgegeben. Eine responsive CSS-Regel stellt beide Zellen bei höchstens 600 Pixel Bildschirmbreite unabhängig vom gewählten Desktop-Verhältnis untereinander dar und setzt dort 8 Pixel Abstand zwischen die gestapelten Spalten. Die maximale Inhaltsbreite wird als `newsletter_mail_width` zwischen 480 und 800 Pixel gepflegt (Standard 640 Pixel). Alle Einstellungen gelten einheitlich für klassische und kompakte Newsletter, Info-Mails und die Live-Vorschau und verwenden die bestehende allgemeine Einstellungsablage; eine Datenbankmigration ist nicht erforderlich. Auch die äußere Info-Mail-Fläche wird als zentrierte Präsentationstabelle mit expliziter Breite, Zelltypografie und Innenabständen ausgegeben. Das ist für Outlook verbindlich, weil ein reines `max-width`-`div` dort nicht zuverlässig der Editorvorschau entspricht.

Firmenvorstellungen erzeugen ab der Änderung vom 30.09.2026 erst bei erfolgreicher Übergabe an die Versandqueue einen offenen Mail-Lead. Öffnen, Entwurfsspeicherung, Testmail (auch bei Fehler) und Löschen eines unversendeten Entwurfs erzeugen keinen Lead. Auch bei geplantem Versand entsteht der Lead bereits bei der Queue-Übergabe, nicht erst beim späteren Cronlauf. Leadanlage, Protokolleintrag, Kampagnenverknüpfung und Queue-Einträge werden gemeinsam transaktional gespeichert; bei einem Fehler wird alles zurückgerollt. Eine atomare Statusänderung schützt gegen doppelte Queue-Anforderungen. Die Kundenaktivitätsbenachrichtigung erfolgt erst nach dem Commit. Für die neue Leadanlage benötigt der auslösende Benutzer weiterhin `customers.edit`; bereits verknüpfte Leads bleiben erhalten und werden nicht dupliziert.

Die serverseitige Workflow-Kennung `workflow=company_presentation` liegt als zusätzliches Feld im vorhandenen Empfänger-Snapshot `direct_recipients_json`, außerhalb der Personalisierungsvariablen. Sie erhält die Einschränkung auf Vorstellungsvorlagen auch ohne Lead und wird beim erneuten Versand an einen anderen Systemkontakt übernommen. Empfängeradresse, Name und Empfängerart für den Lead stammen aus dem gespeicherten Snapshot; verantwortlich bleibt der Ersteller des Kampagnenentwurfs. Kein rückwirkendes Löschen bestehender Leads. Bereitstellung gemeinsam: `NewsletterService.php`, `NewsletterController.php`, `newsletters/campaign-edit.php` und `leads/introduction.php`; keine Migration und keine neue Einstellung. Vor dem ersten Speichern bereits geöffnete neue Vorstellungseditoren neu laden, damit die Workflow-Kennung mitgesendet wird.

Beim Start von „Vorstellung senden“ im Lead-Bereich des Kundendetails und in der Kundenkontaktverwaltung wird eine konkrete Vorlage ausgewählt. Die Auswahl enthält ausschließlich Datensätze mit `category='presentation'`; dieselbe Einschränkung wird beim Controller und im Newsletter-Service erneut geprüft. Manipulierte Formularwerte oder URLs können daher keine allgemeinen Newsletter-Vorlagen in den persönlichen Vorstellungsablauf übernehmen. Die gewählte Vorlage wird beim Öffnen des Kampagneneditors mit den Echtdaten und der Briefanrede des Empfängers personalisiert.

Im Kundendetail ist auch „Allgemeine Unternehmensadresse“ als Empfänger möglich, sofern eine gültige allgemeine Kunden-E-Mail hinterlegt ist. Gibt es keinen Ansprechpartner mit gültiger E-Mail, ist diese Adresse vorausgewählt. Die gemeinsame Livesuche findet sie über Bezeichnung oder E-Mail. Der Editor verwendet „Sehr geehrte Damen und Herren“; der offene Mail-Lead bleibt ohne Ansprechpartnerzuordnung. Der tatsächliche Versand wird erst im Kampagneneditor ausgelöst. Technisch ist `customer_contact_id=0` hier ein gültiger Empfänger; eine leere Auswahl hat den Wert `""`, damit die Livesuche die Firmenadresse nicht als Leerwert ausblendet. Für die Korrektur vom 30.09.2026 genügt die Bereitstellung von `app/Views/customers/show.php`; keine Migration, Konfiguration oder Assetaktualisierung.

Auch in einem bereits gespeicherten Kampagnenentwurf kann über „Vorlage übernehmen“ eine andere Vorlage gewählt werden. Die Aktion ersetzt ausschließlich `design_style`, `subject`, `preview_text` und `content_json`. Interner Kampagnenname, Empfängerquelle und -snapshot, Kunden-/Kontakt-/Lead-Verknüpfungen, Absender, CC/BCC, Zeitplanung und Anhänge bleiben erhalten. Die Oberfläche weist vor der Übernahme darauf hin, dass nicht gespeicherte Editoränderungen sowie der bisherige Betreff und die Inhaltsbausteine überschrieben werden. Nach Übergabe an die Versandqueue ist die Vorlagenübernahme gesperrt. Bei Firmenvorstellungskampagnen wird die Auswahl zusätzlich serverseitig auf die Kategorie `presentation` begrenzt.

Der Kampagneneditor ermittelt die Personalisierungsfelder aus der gewählten Empfängerquelle. Bei Kundenlisten werden die unterstützten Kundendatenfelder angeboten. Bei Excel-Listen wird jede benannte Spalte vollständig in `newsletter_recipients.custom_fields_json` gespeichert und als Variable angeboten; beispielsweise werden „Ausstellername“ zu `{ausstellername}`, „Datensatz-ID“ zu `{datensatz_id}` und „Warengruppen“ zu `{warengruppen}`. Umlaute werden ausgeschrieben, Sonderzeichen durch Unterstriche ersetzt und doppelte Spaltennamen eindeutig nummeriert. Kollisionen mit globalen Systemvariablen erhalten das Präfix `daten_`. Zusätzlich stehen die kanonischen Variablen `{email}`, `{vorname}`, `{nachname}`, `{firma}`, `{land}`, `{sprache}` und `{abteilung}` sowie `{jahr}` als Systemvariable bereit. Beim Wechsel der Liste oder bei der Auswahl eines Systemkontakts aktualisiert sich die Anzeige unmittelbar.

Der Bereich „Verfügbare Variablen“ im Kampagneneditor zeigt sämtliche Variablen nach ihrem Gültigkeitsbereich: alle Felder der aktuell gewählten Datenquelle, System- und Absenderwerte, `{briefanrede}` samt Alias `{anrede}` für die Firmenvorstellung sowie alle Variablen des Signaturbausteins einschließlich `{signatur}`, persönlicher Kontaktdaten, Logo- und Bildvariablen. Bei einem Wechsel der Kunden- oder Excel-Liste wird ausschließlich die Gruppe der Datenquellenfelder live aktualisiert; die übrigen systemweiten Gruppen bleiben vollständig sichtbar.

Newsletter-Kampagnen unterscheiden drei Empfängerquellen: „Definierte Kunden-/Excel-Liste“, „Empfänger direkt eingeben“ und „System“. Migration `290_newsletter_system_recipient_mode.sql` erweitert dafür `newsletter_campaigns.recipient_mode` um `system`. In neuen Kampagnen und normalen Entwürfen kann nach Auswahl von „System“ ein aktiver Kundenkontakt mit gültiger E-Mail-Adresse über die Livesuche ausgewählt werden. Der Server lädt und validiert den Kontakt erneut; frei eingegebene Vorschauwerte werden nicht als Systemdaten übernommen. Bereits als Systemkampagne gespeicherte Empfänger bleiben unveränderlich an ihren Snapshot gebunden. Migration `291_newsletter_system_source_links.sql` ergänzt die relationalen Verknüpfungen `system_customer_id`, `system_customer_contact_id` und `system_lead_id`. Bereits gespeicherte Systemkampagnen werden über die eindeutige Empfängeradresse sowie den zugehörigen Firmenvorstellungs-Lead nachgezogen. Der Editor bietet anschließend direkte Rücksprünge zu Unternehmen, Ansprechpartner und Ausgangslead. Werden diese Quelldatensätze später gelöscht, bleiben Kampagne und Empfänger-Snapshot erhalten; die jeweilige Referenz wird durch `ON DELETE SET NULL` gelöst.

Beim Bearbeiten einer bestehenden Systemkampagne ist ausschließlich der in `direct_recipients_json` gespeicherte Empfänger-Snapshot maßgeblich; der Kundenkontakt wird nicht erneut geladen. Dadurch können CC, BCC, Inhalt, Absender und Anhänge auch nach Änderung oder Entfernung des ursprünglichen Kontakts gespeichert werden. Bei historischen Firmenvorstellungs-Kampagnen ohne vollständigen Snapshot versucht das System eine kontrollierte Wiederherstellung aus `leads.metadata_json.recipient_email`; fehlen sowohl Snapshot als auch Lead-Metadaten, bleibt der Versand gesperrt und die Kampagne muss aus einem gültigen Lead neu angelegt werden.

Migration `292_newsletter_campaign_cc_bcc.sql` ergänzt optionale CC- und BCC-Adressen auf Kampagnenebene. Mehrere Adressen werden mit Komma, Semikolon oder Zeilenumbruch getrennt, normalisiert, dedupliziert und beim Speichern validiert; maximal 50 eindeutige Adressen je Feld sind erlaubt. Beim regulären Queue-Versand werden CC und BCC an jede einzelne personalisierte Hauptempfänger-Mail angehängt. Bei einer Listen-Kampagne erhalten diese Adressen daher mehrere Kopien. Testmails ignorieren die gespeicherten CC-/BCC-Felder bewusst und gehen ausschließlich an die im Testformular angegebene Adresse. CC-/BCC-Adressen zählen nicht zur Empfänger- oder Versandstatistik und besitzen keine eigene Personalisierung oder Abmeldung.

Wird eine Firmenvorstellung aus einem Kundenkontakt gestartet, gilt dieser Kontakt als vollständige System-Datenquelle und nicht als bloße manuelle Direkteingabe. Der Editor übernimmt E-Mail, Vorname, Nachname, Firma, Land, Sprache und Abteilung sowie Briefanrede, Titel, Position, Telefon, Mobilnummer, Kundennummer und Kundenort. Die Live-Vorschau verwendet diese Echtdaten bereits vor dem ersten Speichern. Beim Speichern verbleibt der Datenkontext als unveränderlicher Snapshot im vorhandenen `direct_recipients_json`; zusätzlich bleiben die relationalen Quell-IDs erhalten. Beim Queue-Übergang werden Kontext und Unternehmensverknüpfung in die Zustellung übernommen. Dadurch verwenden Editorvorschau, Testmail und regulärer Versand denselben Empfängerdatensatz und die Versandhistorie bleibt dem Unternehmen zugeordnet.

Ist kein Ansprechpartner bekannt, kann im Lead-Bereich des Kundendetails die allgemeine E-Mail-Adresse aus `customers.email` als Empfänger der Firmenvorstellung gewählt werden. Das System validiert die Adresse serverseitig, legt bei erfolgreicher Queue-Übergabe einen Firmenvorstellungs-Lead mit `customer_contact_id=NULL` an und kennzeichnet den Snapshot in `metadata_json` mit `recipient_kind=company_email`. Kampagne und Lead bleiben dem Unternehmen zugeordnet; Ansprechpartner-Variablen bleiben leer, `{firma}` enthält den Firmennamen und `{briefanrede}` beziehungsweise `{anrede}` liefern „Sehr geehrte Damen und Herren“. Änderungen an der allgemeinen Kundenadresse verändern den bereits gespeicherten Empfänger-Snapshot nicht.

Migration `293_newsletter_campaign_unique_lead.sql` erzwingt für Unternehmensvorstellungen eine eindeutige Beziehung zwischen Lead und Kampagne. Beim Öffnen eines Leads ermittelt WeConnect die über `newsletter_campaigns.system_lead_id` verknüpfte Kampagne. Besteht bereits eine Kampagne, führen Hauptaktion und Mehr-Menü direkt zu diesem Datensatz; der Preset-Einstieg wird auch bei einem alten Lesezeichen serverseitig auf die bestehende Kampagne umgeleitet. Eine zweite Kampagne kann für denselben Lead weder über parallele Browserfenster noch durch Duplizieren einer abgebrochenen Systemkampagne angelegt werden. Eine weitere Unternehmensvorstellung beginnt als neuer Kampagnenentwurf; ihr neuer Lead entsteht bei der Queue-Übergabe. Vorhandene Mehrfachverknüpfungen werden bei der Migration auf die zuletzt angelegte Kampagne konsolidiert; ältere Kampagnen bleiben erhalten, verlieren aber die doppelte Lead-Referenz. Für ältere Firmenvorstellungen, die vor Einführung der Systemquelle noch als Direktempfänger-Kampagne gespeichert wurden, verwendet die Auflösung kontrolliert Empfängeradresse und Zeitfenster zwischen zwei Firmenvorstellungs-Leads. Dadurch führt auch ein Lead mit später gelöschtem oder nicht mehr auflösbarem Kundenkontakt zur bereits vorhandenen Kampagne, statt erneut den Preset-Aufbau zu starten. Neu gespeicherte Kampagnen hinterlegen ihre ID zusätzlich im vorhandenen Lead-Metadaten-Snapshot.

Besteht am Lead bereits eine Kampagne, bietet die Lead-Detailseite zusätzlich „Neue Leadkampagne“ an. Diese Aktion verwendet Unternehmen und Ansprechpartner des aktuellen Leads, öffnet über den regulären Firmenvorstellungsprozess einen neuen Kampagnenentwurf. Dessen eigenständiger Lead wird erst bei erfolgreicher Queue-Übergabe angelegt. Manuelle URL-Zusätze wie `lead_id=452M` sind nicht zulässig: Lead-IDs werden strikt als positive Ganzzahlen geprüft und nicht mehr still auf einen vorhandenen Lead gekürzt.

Entwurfskampagnen können über „Kampagne löschen“ kontrolliert aus der aktiven Newsletter-Verwaltung entfernt werden. Migration `294_newsletter_campaign_soft_delete.sql` ergänzt dafür `deleted_at` und `deleted_by`; die Kampagne und ihre Anhänge bleiben als wiederherstellbarer, auditierbarer Datensatz in der Datenbank beziehungsweise im Storage bestehen. Kampagnen mit Queue-, Versand- oder Abschlussstatus sind unveränderbare Versandhistorie und können nicht gelöscht werden. Auch eine bereits relational mit einem Lead verbundene Systemkampagne bleibt als Vorgangsnachweis geschützt; eine neue Unternehmensvorstellung beginnt mit einem neuen Kampagnenentwurf.

Die vollständige Datenquelle ist nicht auf den Signaturbaustein beschränkt. Ihre Felder können in Betreff, Vorschautext, Überschriften, allen Textblöcken, Buttontext und -URL, Bild-Alternativtext und -Link sowie in administrierten Header-/Footertexten verwendet werden. Vorschau und Testmail verwenden dafür einen echten Beispieldatensatz aus der gewählten Liste. Beim Einreihen wird `custom_fields_json` in `newsletter_deliveries` kopiert, damit spätere Listenänderungen einen laufenden Versand nicht verändern. Bereits vor Migration 282 importierte Excel-Listen müssen neu importiert werden, weil deren zusätzliche Spalten zuvor nicht gespeichert wurden. Bei Direkteingaben sind `{email}` sowie – abhängig vom Format `Vorname Nachname <mail@domain>` – die erkannten Namensvariablen verfügbar.

Importierte Excel-Listen können in der Newsletter-Übersicht und auf ihrer Detailseite bearbeitet oder entfernt werden. Beim Bearbeiten lässt sich die Bezeichnung ändern und optional eine neue `.xlsx`-Datei einspielen; ein neuer Import ersetzt atomar sämtliche aktuellen Empfänger und Personalisierungsfelder der Liste. Bereits erzeugte Queue-Zustellungen behalten E-Mail, Name, Firma, Land, Sprache, Abteilung und freie Quelldaten als Snapshot. Eine von mindestens einer Kampagne verwendete Liste wird beim Entfernen ausschließlich über `archived_at` ausgeblendet: Liste, Empfänger und Kampagnenverknüpfung bleiben vollständig erhalten, die Liste wird aber für neue Kampagnen und in der Newsletter-Übersicht nicht mehr angeboten. Nur unbenutzte Excel-Listen werden dauerhaft gelöscht. Migration 283 ergänzt diese Archivierung und sichert Zustellungssnapshots zusätzlich über Beziehungen mit `ON DELETE SET NULL` ab.

Der letzte Kampagnenbaustein ist immer der Signaturbereich. `{signatur}` fügt die vollständig gerenderte persönliche Signatur aus `/admin/signature` ein, einschließlich des zentral verwalteten HTML-Templates und der dort wirksamen persönlichen Werte. Alternativ lassen sich die einzelnen zentralen Signaturvariablen `{name}`, `{position}`, `{email}`, `{phone}`, `{mobile}`, `{office}`, `{company}`, `{website}`, `{url}`, `{logo_url}`, `{extra}` und `{photo_url}` verwenden. `{website}` gibt nur die lesbare Domain ohne Protokoll und führendes `www.` aus, beispielsweise `wenzel-logistics.com`; `{url}` liefert die vollständige HTTPS-Adresse, beispielsweise `https://wenzel-logistics.com`. Bestehende zentrale Vorlagen mit `href="{website}"` werden beim Rendern automatisch kompatibel auf `{url}` umgestellt. `{logo:50}` fügt das zentral definierte Logo mit 50 Pixel Höhe ein; zulässig sind 10 bis 300 Pixel. Relative Bild- und Linkpfade der vollständigen Signatur werden vor dem Versand in vollständige öffentliche HTTPS-Adressen umgewandelt. Geschützte `/admin/asset`-Logos und die öffentlichen SVG-Logo-Endpunkte werden für E-Mails durch `/assets/branding/wenzel-logo-mail-v2.png` ersetzt: Der neue Pfad umgeht langfristig zwischengespeicherte ältere Logo-Dateien, ist ohne Adminsession erreichbar und wird von Outlook zuverlässig unterstützt. Die Mailgrafik ist pixelgenau auf den sichtbaren Logoinhalt zugeschnitten und beginnt links ohne weißen Rand; Logo-Bilder erhalten außerdem ausdrücklich keinen Außen- oder Innenabstand. Bei angemeldeten oder mit einem Ansprechpartner verknüpften Benutzern werden die effektiven Werte aus dem Signaturgenerator geladen; Ansprechpartner ohne Benutzerverknüpfung verwenden ihre zentral gepflegten Kontaktdaten als Fallback. Die Absenderwahl `Angemeldeter Benutzer`, `Wenzel-Ansprechpartner` oder `WeConnect` steuert außerdem Reply-To und die Absenderidentität. Vor dem Signaturbaustein wird keine feste Trennlinie eingefügt.

Unter `/admin/signature` pflegen Benutzer ihre freigegebenen persönlichen Werte. Superadmins und Sysadmins erhalten auf derselben Seite zusätzlich den Bereich „Zentrales Signaturlayout“ mit Jodit-HTML-Editor und Variablenbuttons. Das Speichern wird serverseitig erneut über `Auth::isSuperadmin()` abgesichert, wirkt auf alle zentral gerenderten Signaturen und wird als `signature.layout.updated` protokolliert. Normale Benutzer sehen den Layouteditor nicht und erhalten beim direkten POST-Versuch HTTP 403.

Im zentralen Signaturlayout kann die Logohöhe direkt über die Variable angegeben werden: `{logo_url:70}` setzt die Höhe auf 70 Pixel. Zulässig sind 10 bis 300 Pixel; kleinere oder größere Angaben werden auf diesen Bereich begrenzt. `{logo_url}` bleibt für bestehende Vorlagen kompatibel.

Für Superadmins und Sysadmins steht die Signaturvorschau unmittelbar rechts neben dem zentralen Layouteditor. Editor und Vorschau teilen die verfügbare Breite jeweils zur Hälfte. Die Vorschau aktualisiert sich während der Bearbeitung einschließlich variabler Logohöhen. Auf kleineren Bildschirmbreiten werden Editor und Vorschau untereinander angeordnet. Benutzer ohne Layoutberechtigung sehen die Vorschau weiterhin neben ihren persönlichen Signaturwerten.

Die Karten in der zweispaltigen Signaturverwaltung verwenden jeweils ihre tatsächliche Inhaltshöhe. Die Bereiche der linken und rechten Spalte werden nicht künstlich auf die Höhe der längsten Spalte oder eines benachbarten Bereichs gestreckt.

Die Höhe der Live-Vorschau folgt automatisch der Höhe des gerenderten Mail-Designs. Änderungen an Texten und Blöcken sowie nachgeladene Bilder lösen eine erneute Größenberechnung aus; feste Desktop-, Tablet- oder Mobilhöhen werden nicht verwendet.

Der Newsletter verwendet für Microsoft Graph dieselbe Postfachauswahl wie die übrigen Systemmails. Bei `Angemeldeter Benutzer` wird das persönliche beziehungsweise als Standard definierte versandfähige Microsoft-Postfach dieses Benutzers verwendet; bei einem verknüpften Wenzel-Ansprechpartner entsprechend dessen Benutzerpostfach. Diese Auflösung gilt gleichermaßen für Testmail und Queue-Versand. Nur wenn kein personenbezogener Microsoft-Absender gewählt beziehungsweise verfügbar ist, greift der zentrale Systemabsender. Zugriffstokens werden ausschließlich unmittelbar beim Versand geladen und nicht im Kampagnensnapshot gespeichert. Für Shared Mailboxes bleiben die Microsoft-365-Rechte `Mail.Send.Shared` sowie `Send As` beziehungsweise `Send on behalf` erforderlich.

Die SQL-Migrationen 277 bis 279 sowie 282 und 283 sind der verbindliche Deploymentweg für Bildverwaltung, Absendersteuerung, geplante Versandtermine, vollständige Excel-Datenquellen und deren sichere Verwaltung. Der Editor führt beim Öffnen keine Datenbankmigrationen aus. Absenderoptionen, Empfängerlisten, Bildverwaltung und Vorschau werden unabhängig geladen; fällt eine dieser Quellen aus, bleibt der Editor mit einem Warnhinweis lesbar und protokolliert die betroffene Quelle im PHP-Error-Log.

## Ladezeitfenster im Bestellformular

Migration `296_customer_address_weekday_loading_windows.sql` ergänzt bei `customers` und `customer_addresses` den Wochenplan `default_loading_schedule_json`. Die Pflege erfolgt im Kundenstamm sowohl für die Hauptadresse als auch bei jeder Zusatzadresse. Für Montag bis Freitag können je Tag bis zu acht Viertelstunden-Intervalle hinterlegt werden. Im öffentlichen Bestellformular werden nach Auswahl des Abhol- beziehungsweise speziellen Lieferdatums nur die Zeitfenster des passenden Wochentags eingeblendet; der Kunde übernimmt eines davon in die weiterhin manuell editierbaren Von-/Bis-Felder.

Bestehende Werte aus `default_loading_time_from` und `default_loading_time_to` bleiben erhalten. Solange noch kein Wochenplan gespeichert ist, gelten sie als identisches Fallback für Montag bis Freitag. Beim nächsten Speichern der Adresse wird der strukturierte Wochenplan geschrieben und das erste gültige Intervall zusätzlich in den Legacy-Feldern gehalten. Dadurch bleiben ältere Auswertungen und Bestellzugänge kompatibel. Für Samstag und Sonntag werden bewusst keine administrierten Vorschläge angeboten.

Header, Footer und Logoanzeige werden unter `/admin/settings/newsletters` gepflegt. Unterstützte Variablen sind `{vorname}`, `{nachname}`, `{firma}`, `{email}`, `{jahr}`, `{absender}`, `{absender_email}`, `{absender_telefon}` und `{absender_signatur}`. Inhalt, Betreff und Mail-Design der Firmenvorstellung werden in der Newsletter-Systemvorlage „Firmenvorstellung“ verwaltet. Dort fügt `{briefanrede}` die formelle Briefanrede des gewählten Kundenkontakts aus Anrede, Titel und Nachname ein; `{anrede}` bleibt als Alias gültig. Fehlen einzelne Angaben, wird kontrolliert auf den vollständigen Namen beziehungsweise „Sehr geehrte Damen und Herren“ zurückgefallen. Bereits gepflegte Vorlagen mit „Guten Tag {vorname} {nachname}“ werden beim Öffnen einer Firmenvorstellung ebenfalls automatisch in die System-Briefanrede überführt. Falls Migration 288 noch nicht verfügbar ist, dienen die bisherigen Vorstellungstexte aus den Newsletter-Einstellungen als kontrollierter Fallback. Der Versand kann direkt im Kundendetail im Tab „Leads“ gestartet werden. Nach Auswahl eines Empfängers mit gültiger E-Mail-Adresse öffnet WeConnect die Vorlage als vorbereitete persönliche Info-Mail. Erst die erfolgreiche Übergabe an die Versandqueue legt den offenen Mail-Lead samt Protokolleintrag an. Der eigentliche Versand erfolgt nach Kontrolle weiterhin über Testmail beziehungsweise Newsletter-Queue; Anhänge können dort ergänzt werden.

Argument:

```text
--key=<System-Cron-Schlüssel>
```

Der häufige Aufruf der Monatsprüfung ist beabsichtigt: Die Fachlogik entscheidet, ob im aktuellen Monat tatsächlich ein Lauf nötig ist. Nach Rotation des Schlüssels müssen alle Aufgaben sofort aktualisiert werden.

## OneDrive-Backup

`tools/backup-to-onedrive.sh` erzeugt je Lauf:

- `JJJJMM_TTHHMMSS_backup-files.zip`
- `JJJJMM_TTHHMMSS_backup-database.zip`
- `JJJJMM_TTHHMMSS_backup-sha.txt`
- `JJJJMM_TTHHMMSS_backup-report.txt`

Das Dateiarchiv enthält Projekt, `.env`, `vendor`, `storage` und versteckte Betriebsdateien, aber nicht `.git`. Es enthält damit hochsensible Zugangsdaten. Der Datenbankdump enthält Trigger, Routinen und Events.

Voraussetzungen:

- `bash`, `mariadb-dump`/`mysqldump`, `zip`, `unzip`, SHA-256-Werkzeug
- `rclone` und OneDrive-Remote
- `.backup.env` Modus 600. Die Konfigurationsanzeige unter Einstellungen → Backups ist nur bei exakt `600` grün; abweichende oder nicht ermittelbare Dateirechte werden rot angezeigt. Der tatsächliche Modus wird neben „Schreibbar“/„Nur lesbar“ ausgegeben. Die Schreibbarkeit steuert weiterhin unabhängig davon die Bearbeitung.
- `rclone.conf` möglichst außerhalb von `httpdocs`, Modus 600
- Arbeits- und lokales Backupverzeichnis außerhalb des Projekts

Einrichtung:

```bash
cp tools/backup-to-onedrive.env.example .backup.env
chmod 600 .backup.env
chmod 700 tools/backup-to-onedrive.sh
rclone config
rclone lsd onedrive:
tools/backup-to-onedrive.sh --local-only
tools/backup-to-onedrive.sh
```

Auf Plesk ohne Root kann `tools/install-rclone-private.sh` nach `../private/bin/rclone` installieren. Die offizielle Prüfsumme wird dabei geprüft.

Der Berichts-Endpunkt muss per HTTPS in `.backup.env` gesetzt sein:

```dotenv
BACKUP_REPORT_URL=https://<weconnect-domain>/cron/backup-report
```

Die Authentisierung wird aus `APP_KEY` abgeleitet und im Header übertragen; `APP_KEY` selbst verlässt den Server nicht.

Beispiel für einen täglichen Backup-Cron um 23:00 Uhr:

```cron
0 23 * * * /ABSOLUTER/PFAD/weconnect/tools/backup-to-onedrive.sh >> /ABSOLUTER/PFAD/weconnect-backup.log 2>&1
```

Der Cron muss unter demselben Betriebssystembenutzer laufen, der `rclone.conf`, `.backup.env`, Projektdateien und Datenbankzugang lesen darf. Die Logdatei muss außerhalb des Webroots liegen und in die Speicherüberwachung einbezogen werden.

Standardaufbewahrung:

- täglich 14 Tage
- wöchentlich 56 Tage
- monatlich 370 Tage
- jährlich 3650 Tage

## Wiederherstellung

1. Gewünschte Vierergruppe vollständig aus OneDrive herunterladen.
2. Prüfsummen prüfen.
3. In ein leeres Ziel entpacken.
4. Datenbank importieren.
5. Dateirechte, Webroot und PHP-Version herstellen.
6. Unveränderten `APP_KEY` und gegebenenfalls weitere Schlüssel aus der gesicherten `.env` verwenden.
7. Migrationstatus prüfen, aber keine Baseline blind ausführen.
8. Mail, Microsoft, Cronjobs und öffentliche Links testen.

```bash
sha256sum -c JJJJMM_TTHHMMSS_backup-sha.txt
unzip JJJJMM_TTHHMMSS_backup-files.zip -d /restore
unzip JJJJMM_TTHHMMSS_backup-database.zip -d /restore/database
mysql --host=DB_HOST --user=DB_USERNAME --password DB_DATABASE < /restore/database/JJJJMM_TTHHMMSS_backup-database.sql
```

Bei macOS `shasum -a 256 -c` statt `sha256sum -c` verwenden. Importbefehl an Hostrichtlinien anpassen und Passwort nicht in Shell-Historie schreiben.

## Log- und Speicherorte

- Webserver-/PHP-FPM-Fehlerlog: hostabhängig, in Plesk meist Domain-Protokolle
- Anwendung: viele technische Fehler über PHP `error_log()`
- Audit: `audit_logs`
- allgemeine Datenänderungen: `change_logs`
- Mailprotokolle: `offer_mail_log`, `lead_mail_log`, `tender_mail_log`
- „Mail an Kunde“ bietet eine optionale Livesuche „Bezugnahme auf Angebot“. Sie nutzt die bestehende kundenbezogene Angebotsauswahl (bis zu 100 aktuelle Angebote) mit Suche nach Nummer/Titel. Der Bezug wird in `leads.offer_id` gespeichert und bleibt beim Wiederöffnen sowie Test- und Kundenversand erhalten. Neue Mails aus einem Lead übernehmen dessen Angebot; Entfernen löscht den Bezug ausdrücklich, ein Kundenwechsel setzt die Auswahl zurück. Der Server prüft Kundenzuordnung und im Mandantenbetrieb den Angebotslesezugriff. `{offer.number}` im Nachrichtentext wird beim Versand ersetzt. Service, View und JavaScript gemeinsam bereitstellen, offene Mailformulare neu laden; keine Migration erforderlich.
- Kundenmail-Leads werden vor dem Versand mit `source=weconnect_mail_draft` und Status `open` gespeichert. Eine Testmail wird mit Präfix `[TEST]` ausschließlich an die gültige E-Mail-Adresse des angemeldeten Benutzers gesendet, verwendet den aktuellen Entwurfsinhalt, die Signatur, den gewählten Absender und die gespeicherten Anhänge, übernimmt aber weder Kundenempfänger noch CC/BCC. Sie wird als `test_sent` beziehungsweise `test_failed` im Lead-Mailprotokoll und zusätzlich im Auditlog erfasst, ohne Status oder Quelle des Entwurfs zu ändern. Der getrennte Kundenversand setzt `source=weconnect_mail` und Status `completed`; Migration `300_lead_customer_mail_drafts.sql` ergänzt BCC im Lead-Mailprotokoll. Beide Versandarten verwenden denselben Outlook-kompatiblen Info-Mail-Rahmen wie das Newslettersystem und damit auch dessen zentrale Einstellung `newsletter_mail_width`; Inhalt und persönliche Signatur werden innerhalb dieser Fläche ausgegeben.
- Die globale Fußzeile im allgemeinen Systemmail-Rahmen wird unter `/admin/settings/mail` administriert. Der Standardwert lautet `wenzel-logistics.com`; Migration `301_system_mail_footer_website.sql` ersetzt nur den historischen unveränderten WeConnect-Hinweis und überschreibt keine individuell gepflegte Fußzeile.
- WeMail verwendet dieselbe PHP-Anwendung, Anmeldung, Datenbank und Microsoft-Graph-Konfiguration wie WeConnect. Die interne Route lautet `/mail`; für `wemail.wenzel-logistics.com` sind DNS, TLS-Zertifikat und ein Webserver-VHost auf dasselbe `public/`-Verzeichnis erforderlich. Der VHost soll `/` auf `/mail` umleiten und alle übrigen Anwendungspfade unverändert an denselben Frontcontroller reichen. Vor Produktivsetzung sind Session-Cookie-Domain, Microsoft-Redirect-URIs und CSP/Trusted-Host-Konfiguration für den zusätzlichen Host zu prüfen.
- Cron-/Importstatus: jeweilige Run-/Status-Tabellen und Adminseiten
- Dokumente und Archive: `storage/`
- Importarchive/Fehler: `import/.../archive` und `import/.../error`

Keine Logs mit Tokens oder Secrets an Tickets anhängen. Vor Weitergabe personenbezogene und geschäftliche Daten minimieren.

## Diagnose- und Importqueues

Der Shipping.net-Cron reiht Dateien ein; der separate minütliche Worker verarbeitet sie. Private Queue-/Vorschauablage `storage/shippingnet-companies-queue/` in Rechte-, Speicher- und Backup-Prüfung aufnehmen ([Kapitel 21](21-shippingnet-unternehmen.md)). Globale PHP-500-Berichte liegen in `storage/system-error-reports/` und werden durch `tools/process-system-errors.php` an aktive Sysadmins versendet. Dieser lokale CLI-Cron benötigt kein Schlüsselargument. Einrichtung, Ausfallzustellung, Aufbewahrung und Grenzen: [Kapitel 23](23-globale-fehlerberichte.md).


## Ausschreibungsportale: Login-Erinnerungen

Die Portalübersicht zeigt je Eintrag zunächst nur Portalbezeichnung und Kunde. Ein Klick auf die Zeile oder Enter/Leertaste auf der fokussierten Zeile klappt Status, Portal-Link, Zugangsdaten, Zuständigkeit, Login-Erinnerung und Aktionen auf. Die Einträge starten eingeklappt; das Aufklappen lädt kein Passwort. Die gesonderte berechtigungspflichtige Aktion „Passwort anzeigen“ bleibt erforderlich.

Bei `internal_server_error` beim Anzeigen/Kopieren eines Ausschreibungs-Passworts mit `CustomerAccessCipher::key(): ... PDO, null given` die Korrektur vom 21.09.2026 in `TenderCredentialService` und `TenderController` gemeinsam ausliefern. Ursache ist eine fehlende Datenbankverbindung beim Entschlüsseln. Keine Schlüssel zurücksetzen oder Passwörter neu speichern; bestehende verschlüsselte Werte bleiben verwendbar. Regression: `php tests/tender_credentials_test.php` sowie die Varianten `reveal`, `copy`, `missing`, `corrupt`, `denied` und `csrf` als Argument.

Beim Anlegen oder Bearbeiten einer Ausschreibung wird ein eingetragener HTTP-/HTTPS-Ausschreibungslink automatisch in die Portalliste aufgenommen, auch ohne Benutzername oder Passwort. Pro Kunde, Portal-Host (einschließlich nicht standardmäßigem Port) und exakt gleichem Benutzernamen entsteht nur ein Eintrag; unterschiedliche Ausschreibungspfade auf demselben Portal erzeugen keine weiteren Einträge. Neue Einträge übernehmen den vollständigen Link, den Host als bearbeitbaren Namen und vorhandene Zugangsdaten verschlüsselt. Zuständig ist der aktive Eigentümer der Ausschreibung, ersatzweise der speichernde aktive Benutzer. Login-Erinnerungen sind zunächst ausgeschaltet.

Vorhandene Einträge werden nicht überschrieben, reaktiviert oder beim Entfernen eines Ausschreibungslinks gelöscht. Änderungen an bestehenden Portalpasswörtern und Erinnerungen weiterhin in der Portalliste pflegen. Bestehende Ausschreibungen werden beim nächsten Speichern übernommen; kein automatischer Massenimport. Ausschreibung und Portal werden gemeinsam gespeichert: ungültige Links oder eine fehlende Portaltabelle führen zu einem Formularfehler ohne teilweise gespeicherte Daten. Ohne Link ist keine Portaltabelle erforderlich. Regression: `php tests/tender_portal_registration_test.php`.

Die Portalliste liegt unter Ausschreibungen → Portalliste. Pro Kundenzugang werden Portal-Link, Benutzername, Passwort, zuständiger Benutzer und optional Intervall/Nächstes-Login-Datum gepflegt. Die Verbindung zum Kunden wird beim Speichern validiert. Inaktive Portale bleiben in der Liste, erzeugen aber keine Erinnerungen. Öffnen des Portals bestätigt noch keinen Login; erst „Login durchgeführt“ setzt den nächsten Termin und entfernt die Dashboard-Erinnerung.

Der bestehende System-Mailtransport versendet eine Erinnerung je fälligem Termin. Zugangsdaten werden nicht versendet. Die Benutzerpräferenz „Login-Erinnerungen für meine Ausschreibungsportale“ steuert E-Mail, nicht den Dashboard-Hinweis. Bei deaktivierter Präferenz wird täglich erneut geprüft. Nach einem Versandfehler wird frühestens nach einer Stunde wieder versucht; die Liste zeigt eine neutrale Fehlermeldung. Zuständigen Benutzer, aktive E-Mail-Adresse und System-Mailtransport prüfen. Eine 15-minütige Datenbank-Lease verhindert parallele Verarbeitung; bei Prozessabbruch nach Mailübergabe, aber vor Verbuchung, kann technisch eine erneute Zustellung auftreten. Ein erfolgreicher Cron-Aufruf ersetzt keine Portal-Anmeldung.

Cron-Endpunkt: `/cron/tender-portal-reminders`, alle 15 Minuten, Authentisierung mit dem vorhandenen System-Cron-Schlüssel im Header. Statusdatei über die bestehende Cron-Statusverwaltung unter Schlüssel `tender_portal_reminders`. Dashboard-Erinnerungen werden direkt aus den Fälligkeiten berechnet und sind unabhängig vom Cron sichtbar. Benutzer benötigen `tenders.view`, Pflege/Bestätigung zusätzlich `tenders.edit`, Passwortanzeige zusätzlich `tenders.credentials.reveal`. Es erfolgt kein automatischer Login beim Fremdportal.

Passwörter sind mit AES-256-GCM verschlüsselt. Der bereits vorhandene Schlüssel `customer_request_access_crypto_secret` in `offer_settings` darf nicht neu erzeugt oder gelöscht werden. Datenbank und Schlüssel konsistent sichern/wiederherstellen. Neue Portal-Daten liegen in `tender_portals`; Anzeige und Änderung werden ohne Passwortinhalt auditiert. Leeres Passwortfeld beim Bearbeiten behält den bisherigen Wert, „Hinterlegtes Passwort entfernen“ entfernt ihn ausdrücklich. Bei paralleler Bearbeitung verhindert eine Revisionsprüfung das Überschreiben einer neueren Fassung.

## Einmalige Bereinigung unverknüpfter Kunden (Migration 328)

Migration `328_deactivate_unlinked_customers.sql` deaktiviert bestehende aktive Kunden, wenn in keiner der Tabellen `offers`, `leads`, `tenders` und `customer_contacts` ein Datensatz mit ihrer `customer_id` existiert. Archivierte Ansprechpartner, ausgeblendete Angebote und logisch gelöschte Leads zählen weiterhin als Verknüpfung. Kunden mit anderen Statuswerten bleiben unverändert. Die Regel hat keine Altersgrenze; auch neu angelegte aktive Kunden ohne diese Verknüpfungen sind betroffen. Umsätze und andere Verknüpfungsarten sind entsprechend dem Bereinigungsauftrag kein Ausschlusskriterium. Es werden keine Daten gelöscht und keine Kunden reaktiviert. Die Migration ist keine laufende automatische Deaktivierung.

Vor der produktiven Ausführung Schreibzugriffe/Importjobs im Wartungsfenster pausieren, ein Datenbankbackup erstellen und die betroffenen IDs samt bisherigem Status und `updated_at` geschützt exportieren. Vorschau:

```sql
SELECT c.id, c.status, c.updated_at
FROM customers c
WHERE c.status = 'active'
  AND NOT EXISTS (SELECT 1 FROM offers o WHERE o.customer_id = c.id)
  AND NOT EXISTS (SELECT 1 FROM leads l WHERE l.customer_id = c.id)
  AND NOT EXISTS (SELECT 1 FROM tenders t WHERE t.customer_id = c.id)
  AND NOT EXISTS (SELECT 1 FROM customer_contacts cc WHERE cc.customer_id = c.id);
```

Anschließend den regulären Migrationslauf nach Prüfung aller ausstehenden Migrationen ausführen (siehe Deploymentkapitel). Dieselbe Vorschau muss danach null Zeilen liefern. Die Zahl der zuvor exportierten IDs ist die erwartete Anzahl deaktivierter Kunden. Für eine Rücknahme ausschließlich diese IDs anhand des gesicherten Status/Zeitstempels wiederherstellen, bevor Schreibzugriffe wieder freigegeben werden; niemals pauschal alle inaktiven Kunden aktivieren. Nach späteren Fachänderungen Rücknahme je Kunde prüfen.

Lokale Prüfung: `php tests/customer_unlinked_deactivation_test.php` (SQLite; ersetzt keine MySQL-Abnahme). Am 15.09.2026 war die konfigurierte Datenbank aus der Entwicklungsumgebung nicht erreichbar; die Migration wurde hier nicht produktiv ausgeführt.

## Frei konfigurierbare UID-Prüfpläne

Voraussetzung ist Migration `330_monthly_vat_country_scopes.sql`. Unter `/admin/settings/monthly-vat-check` können beliebig viele benannte Prüfpläne angelegt werden. Ein Plan enthält ein oder mehrere EU-Länder, einen Prüftag (1–28), eine eigene Aktivierung und eigene Berichtsempfänger (Benutzer und optional zusätzliche E-Mail-Adressen). Mehrere eigene Pläne dürfen dieselben Länder prüfen, beispielsweise an verschiedenen Tagen oder für unterschiedliche Empfänger. Der globale Aktivierungsschalter, das Nachtfenster und die Begrenzung pro Cron-Aufruf gelten weiterhin für alle Pläne.

Die Vorbelegung enthält Österreich, Deutschland und Rest EU. Ohne bereits gespeicherte Pläne übernehmen diese Vorlagen den bisherigen Prüftag und die bisherigen Berichtsempfänger. Konfigurationen stehen als JSON im Schlüssel `monthly_vat_check_plans`; keine Änderung an `.env` und kein neuer Cron sind erforderlich. Der bestehende Cron `public/cron/monthly-vat-check/index.php` legt jeden fälligen Plan separat an und verarbeitet gespeicherte Läufe weiter. Ein erfolgreicher Italien-Lauf verhindert nicht den Österreich-Lauf desselben Monats. Starts desselben Plans werden über eine Datenbanksperre gegen parallele Cron-/Browser-Aufrufe geschützt.

Genau ein Plan ist vom Typ **Rest EU**. Seine Länder werden aus allen EU-Ländern abzüglich der Länder sämtlicher eigener Pläne ermittelt. Auch deaktivierte eigene Pläne behalten ihre Zuordnung: Eine pausierte Italien-Prüfung wird daher nicht unerwartet im Rest-EU-Lauf ausgeführt. Wird ein eigener Plan entfernt, fallen dessen Länder in künftigen Rest-EU-Läufen wieder in die Restmenge, sofern kein anderer eigener Plan sie abdeckt. Die bestehende Länder-Blacklist hat weiterhin Vorrang. Zuordnung nach normalisiertem UID-Präfix, ersatzweise Unternehmensland; `EL` gehört zu Griechenland. Großbritannien, Nordirland und andere Nicht-EU-Länder gehören nicht zu Rest EU.

Beim Start speichert jeder Lauf Plan-ID, Planname, die tatsächlich zugeordneten Länder und Berichtsempfänger. Spätere Planänderungen oder Löschungen verändern weder laufende Prüfungen noch historische Berichte. Eine leere Restmenge beendet den Lauf ohne externe UID-Anfrage. Ein Lauf ohne gültige Empfänger bleibt als Bericht abrufbar, sendet aber keine Mail. Benutzer müssen beim Versand weiterhin aktiv sein; ihre bestehenden Einstellungen für Betriebsberichte bleiben wirksam. Globale Berichtsempfänger sind ausschließlich für alte Läufe und manuelle Gesamtprüfungen vorgesehen und werden nicht zusätzlich an eigene Planberichte angehängt. Der konfigurierte allgemeine Mailarchiv-BCC bleibt unverändert.

Manuelle Starts bieten eine Auswahl der gespeicherten Pläne; ein bereits laufender Plan wird fortgesetzt. Die zusätzliche Gesamtprüfung „Alle Länder“ bleibt einschließlich HMRC/GB verfügbar. Nach Migration 330 werden automatisch die EU-Prüfpläne ausgeführt, keine neue länderübergreifende Gesamtprüfung; bereits laufende alte Gesamtprüfungen behalten ihren bisherigen Umfang. Berichtsübersicht, Bericht und Mailbetreff zeigen den Plannamen. Der Betreff unterstützt zusätzlich `{scope}`.

### UID-Queue oder einzelnen Prüflauf abbrechen

In den UID-Einstellungen und der Berichtsübersicht steht **Gesamte UID-Queue abbrechen** zur Verfügung. Laufende Prüfläufe lassen sich außerdem einzeln über **Prüflauf abbrechen** in der Fortschrittsanzeige, Laufübersicht oder im Bericht stoppen. Beide Aktionen sind ausschließlich für Superadmins per CSRF-geschütztem POST zugänglich.

Der Status wechselt auf `cancelled` / **Abgebrochen**. Der Zeitpunkt steht in `finished_at`, die Aktion wird als `monthly_vat_check.cancelled` bzw. `monthly_vat_check.queue_cancelled` mit Benutzer protokolliert. Bereits geprüfte Unternehmen und ihre Ergebnisse bleiben erhalten. Eine bereits gestartete VIES-/HMRC-Anfrage kann noch abgeschlossen und als letztes Ergebnis gespeichert werden; vor der nächsten Anfrage prüft der Worker den Abbruchstatus. Abschluss und Fehlerbehandlung überschreiben einen Abbruch nicht. Es wird keine automatische Abschlussmail versendet; der Teilbericht bleibt abrufbar und kann bei Bedarf ausdrücklich manuell versendet werden.

Der Cron startet einen abgebrochenen Plan im selben Monat nicht erneut. Über die manuelle Planauswahl kann bewusst ein neuer Lauf gestartet werden; der abgebrochene Lauf bleibt als eigener Bericht erhalten. Die Planaktivierung für Folgemonate bleibt bestehen. **Gesamte UID-Queue abbrechen** betrifft alle zum Zeitpunkt der Aktion wartenden/laufenden Läufe, nicht erst später fällige Pläne. Für eine dauerhafte Pause zusätzlich die automatische Prüfung bzw. den betreffenden Prüfplan deaktivieren. Es ist keine zusätzliche Datenbankmigration für den Abbruch erforderlich.


### Backup-Protokolle in der Administration

Die eigene Seite `/admin/settings/backups/logs` zeigt alle dauerhaft gespeicherten Läufe, neueste zuerst, mit 50 Einträgen pro Seite und Navigation zu älteren Berichten. Der Link steht am Ende der Backup-Einstellungen. Es gibt keine Begrenzung auf 20 Tage und keine automatische Löschung. Maßgeblich ist die Laufkennung des Backup-Skripts in dessen konfigurierter Zeitzone. Pro Lauf sind Ergebnis, Ziel, Mailversand sowie aufklappbar Exit-Code, Fehlerzeile und Archiv-/Protokolldateinamen sichtbar. Die Ansicht lädt keine Archive oder Dateien aus OneDrive und zeigt keine Zugangsdaten.

Der authentifizierte Reporting-Endpunkt schreibt die Rückmeldung vor dem Mailversand und aktualisiert anschließend dessen Ergebnis. Die Tabelle `backup_report_history` wird beim ersten Bericht automatisch erstellt; der Datenbankbenutzer benötigt dafür `CREATE TABLE`. Laufkennung und Ziel bilden den eindeutigen Schlüssel, Wiederholungen aktualisieren denselben Datensatz. Die bisherige letzte Cron-Rückmeldung bleibt als Fallback sichtbar und wird vor dem nächsten Lauf übernommen. Frühere, nicht gespeicherte Läufe können nicht nachträglich rekonstruiert werden. Scheitert bereits der Aufruf des Reporting-Endpunkts, entsteht kein Historieneintrag; dann das Plesk-/Shell-Protokoll prüfen.

`BackupReportHistoryService`, `BackupHistoryController`, beide bestehenden Backup-Controller, Routentabelle sowie die Backup-Views gemeinsam ausliefern. Die neue lesende Route ist explizit auf Superadmins beschränkt; es gibt keine neue Einstellung. Die Cron-Authentifizierung bleibt bestehen. Die bestehende Berichts-E-Mail wird weiterhin ausschließlich vom tatsächlichen Backup-Lauf ausgelöst.

### Variablen direkt im Editor

„Textvorschlag Kooperationsvereinbarung“ in der Bausteinverwaltung bietet denselben vollständigen Variablenkatalog wie „Einleitender Standardtext / Inhalt vor der Struktur“, einschließlich eigener aktiver Variablen. Die bisherigen Platzhalter {offer_number}, {customer_name} und {offer_title} bleiben verfügbar. Weitere Platzhalter bleiben im Entwurf sichtbar und werden bei der PDF-Ausgabe mit dem Angebotskontext aufgelöst.

Für Angebotstexte und Angebots-Mails stehen unter „Wenzel“ die Variablen `{wenzel_aussendienst_name}`, `{wenzel_aussendienst_funktion}`, `{wenzel_aussendienst_anrede}`, `{wenzel_aussendienst_nachname}` und `{wenzel_aussendienst_vorname}` bereit. Sie verwenden den zugeordneten Kundenbetreuerkontakt; die Anrede enthält beispielsweise „Herr“ oder „Frau“, keine Briefanrede. Ohne Kundenbetreuer gilt der bestehende Innendienst-/Verfasser-Fallback, fehlende Einzelangaben bleiben leer. Auch doppelte Klammern werden unterstützt. Keine Migration erforderlich; nach Bereitstellung der Services offene Editoren neu laden.

- Unterstützte Jodit- und Editor.js-Felder bieten in ihrer Werkzeugleiste **„{ } Variablen“**. Der Dialog sucht in Bezeichnungen, Platzhaltern, Gruppen und Erklärungen. Klick oder Enter fügt den Platzhalter an der Cursorposition ein und ersetzt eine Markierung; Escape schließt ohne Änderung. Die Platzhalter bleiben beim Bearbeiten sichtbar und werden wie bisher beim Versand bzw. Rendern ersetzt.
- Die Auswahl ist pro Feld festgelegt: Lead- und Angebotsmails, zentrale Mailvorlagen einschließlich Einladungen/Reminder/Freigaben/Preisanfragen, Ausschreibungs-Ergebnisversand, Angebotsbausteine/Mustertexte, Kooperationsvorlagen, Briefe, Signaturlayouts und Newsletter. Newsletter ergänzen die Felder der aktuellen Empfängerauswahl; Signaturblöcke erhalten ihre eigenen Signaturvariablen. Freie WeMail-Nachrichten und andere Felder ohne Variablenverarbeitung erhalten keinen irreführenden Button. Schreibgeschützte Felder bieten keine Einfügung.
- Zentrale Zuordnung: `app/Services/EditorVariableCatalogService.php`; explizite Feldmetadaten über `data-editor-variables`. Neue Platzhalter nur in den Katalog des tatsächlich unterstützenden Renderers aufnehmen. Die Auswahl liefert Bezeichnungen und Schlüssel, keine aufgelösten Kundendaten oder Geheimnisse. Eigene Textvariablen werden ausschließlich im Angebots-Textkontext angeboten.
- Bereitstellung: Katalogservice, betroffene Views, `app/Admin/Layout.php` sowie `editor-variables.js/.css`, `editorjs-init.js`, `lead-mail-compose.js` und `newsletters.js` gemeinsam ausliefern. Offene Editorseiten anschließend neu laden. Keine Migration, zusätzliche Berechtigung oder neue externe Runtime-URL erforderlich.
- Regressionen: `php tests/editor_variable_catalog_test.php` und `node tests/editor_variables_browser_test.js` (lokale Playwright-Installation erforderlich). Die Browserprüfung verwendet die mitgelieferten Editor-Bibliotheken und prüft Markierung, Cursor, Formularwert, Rückgängig, mehrere Editoren, Kontexttrennung, Tastatur und schmale Ansichten.

### Globaler Inhaltsfokus (25.09.2026)

Die gemeinsame Komponente `wc-focus-surface` hebt zentrale fachliche Informationen hellblau hervor. Hintergrund und Rahmen verwenden `--wc-color-record-highlight` und `--wc-color-record-accent`; Aktionsflächen behalten ihren dunklen Verlauf. Verbindliche Definition: `_docs/grafik-und-designregeln.md`, Abschnitt „Fokusbereiche“; sichtbare Beispiele unter `/system/settings/design-system` sowie `/system/settings/design-patterns#bereich-fokus` (mit Sprunglink und Verwendungsregeln).

Bei Bereitstellung `public/assets/design-system/wc-design-system.css`, `public/assets/admin/leads.css` und `app/Views/settings/design-system.php` gemeinsam aktualisieren. Offene Seiten neu laden. Stichproben: enthaltene Leistung im Laufzeiten-Baustein, Lead-Überblick und Newsletter-Status; jeweils dunkle, lesbare Texte auf Hellblau und unveränderte Bedienelemente. Keine Migration oder neue Einstellung erforderlich.

### Klärungsbelege für Angebotsversände

Mit Migration `053_local_tenant_offer_delivery_reconciliation.sql` gehören die Klärungsfelder in `tenant_offer_deliveries`, `tenant_offer_workflow_audit`, die referenzierten `offer_documents` und `storage/offer_pdf_archive` zu einem gemeinsamen Sicherungsstand. Nach Restore stichprobenartig einen geklärten Versandverlauf und den zugehörigen unveränderlichen Archivdownload über die Anwendung prüfen. Status `sending` älter als 15 Minuten und `uncertain` überwachen; diese Zeilen nicht automatisiert erneut senden oder direkt in der Datenbank umstellen. Die fachliche Entscheidung erfolgt mit Scope `offers.delivery.reconcile`, Pflichtbegründung und Audit über die Angebotsoberfläche.

### Angebots-Kundenlinks

**Ergänzung zum zentralen Mail-Log (30.09.2026):** Der fachliche Versandnachweis bleibt inhaltlich unverändert. Das neue, ausschließlich Superadmins zugängliche [Mailarchiv](40-mail-log.md) speichert auf ausdrücklichen Auftrag vollständige versendete Nachrichten, damit gegebenenfalls auch enthaltene Kundenlinks. `storage/mail-log` beziehungsweise `MAIL_LOG_DIRECTORY` zusätzlich zur Tabelle `mail_logs` sichern, private Dateirechte erhalten und Speicherbedarf überwachen. Allgemeine PHP-, Audit- und Diagnoseprotokolle erhalten weiterhin keine Nachrichtentexte oder Linktokens. Bei Indexstörungen `php tools/reindex-mail-log.php` ausführen; es werden keine Nachrichten versendet.

Ab Migration 054 müssen `tenant_offer_customer_links`, `tenant_offer_customer_link_accesses`, die referenzierten `offer_documents`/`tenant_offer_approval_documents` und `storage/offer_public_documents` konsistent gesichert werden. Migration 055 ergänzt `tenant_offer_customer_link_deliveries`; diese Versand- und Klärungsnachweise gehören in denselben Sicherungsstand. Ein Datenbankstand ohne zugehörige Datei liefert absichtlich keinen Download; eine Datei ohne Linkdatensatz darf nicht öffentlich erreichbar sein. Nach Restore einen aktiven synthetischen Link über die Mandanten-Einstiegsdomain öffnen, das PDF herunterladen und SHA-256 sowie Zugriffszähler prüfen. Linktokens nie protokollieren oder exportieren; sie liegen in der Datenbank nur gehasht vor und können nicht wiederhergestellt werden. Nachrichtentexte werden ebenfalls nicht im Versandnachweis gespeichert. Bei Verlust oder bestätigt fehlgeschlagenem Versand einen neuen Link erzeugen und den alten widerrufen.

Status `sending` ab 15 Minuten und `uncertain` in `tenant_offer_customer_link_deliveries` überwachen. Nie automatisch erneut senden: Das Token ist nach dem einmaligen Bildschirm nicht wiederherstellbar und ein Versuch kann extern bereits angenommen worden sein. Unter Angebot → Kundenlinks mit `offers.delivery.reconcile` und Pflichtbegründung klären. „Als versendet bestätigen“ archiviert erneut den geprüften PDF-Stand und setzt `sent`, ohne eine Nachricht auszulösen. „Als nicht versendet bestätigen“ setzt `failed`; für den nächsten Versuch ist ein neuer Kundenlink erforderlich.


### Ausschreibungs-Mailfreischaltung nach bestätigtem Transporttest

`TenantTenderDelivery` wählt Microsoft Graph ausdrücklich aus dem Mandantenprofil; SMTP und PHP-Mail bleiben eigene Optionen. Der freigegebene ZIP-Inhalt wird unverändert versendet und sein SHA-256 im Abgabenachweis gebunden. Ein unklarer Transport bleibt klärungspflichtig; keine automatische Wiederholung.

`tools/activate-tenant-tender-mail.php` ist eine eng begrenzte Wenzel-Freischaltung nach dem Test `WZ-MAIL-20260930-01`. Die Vorschau sendet keine Mail und erneuert keine Tokens:

```sh
/opt/plesk/php/8.5/bin/php tools/activate-tenant-tender-mail.php --internal-log=11 --external-log=13 --mail-revision=1 --json
```

Schreibmodus ergänzt `--apply --actor=15 --receipt-confirmed --confirm=ACTIVATE_WENZEL_TENDER_MAIL_V1`. Die Empfangsbestätigung darf nur nach tatsächlicher Bestätigung beider Empfänger gesetzt werden; diese liegt für den genannten Test vor. Bei verändertem Profil zuerst Ursache prüfen, keine Revision auf Verdacht ersetzen. Voraussetzungen: aktiver primärer Wenzel-Mandant und Workspace, neun aktive Fachbereiche, konsistente Mailbereiche, vollständige mandanteneigene Graph-Geheimnisse und Mail.Send, passende angenommene interne/externe SQL- und private Archivbelege. Keine Rollenwerte oder Benutzerzuweisungen werden geändert.

Die Freischaltung setzt ausschließlich `tenders.delivery` und `tenders.delivery.reconcile` in einer serialisierbaren Transaktion mit Sysadmin-Prüfung, Aktivierungssperre und Registry-Audit auf 1. Private Nachweise liegen unter `../private/tenant-tender-mail-activation-*/` (`before.json`, `after-before-commit.json`, `committed.json`). Ein Fehler vor Commit rollt zurück; bei fehlender Abschlussdatei nach Commit den lesenden Status prüfen, nicht aus der Fehlermeldung auf eine Rücknahme schließen. Wiederholungen ändern nichts und duplizieren kein Audit.

Rücknahme: beide genannten Scopes für den protokollierten Mandanten gemeinsam transaktional auf 0 setzen und Vorher/Nachher im Registry-Audit dokumentieren. Bereits laufende/unklare Versandversuche und bestehende Abgabenachweise bleiben erhalten; Abschalten ersetzt keine Versandklärung und kann einen bereits begonnenen Transport nicht zurückholen. Keine Mail-, Freigabe- oder Angebotsdaten löschen. Den initialen Aktivierer `activate-tenant-tenders.php` nach Mailfreischaltung nicht erneut verwenden: dessen Sollzustand ist bewusst `active_without_mail`.

Lokale Prüfung: `tests/tenant_customer_tenders_mariadb_test.php` einschließlich Graph-HTTP-Simulation und `tests/tenant_tender_mail_activation_mariadb_test.php` (Nachweismismatch, Mandant/Sysadmin, fehlende Empfangsbestätigung, Teilfreigabe, Rollback und Wiederholung). Synthetische Daten, keine externen Nachrichten.

## Budgetplanung: Erinnerungen (17.11.2026)

Täglicher Cronjob (empfohlen 07:30 Europe/Vienna) aus dem Projektverzeichnis. Vorher die Vorschau prüfen:

```sh
/opt/plesk/php/8.5/bin/php tools/budget-reminders.php --preview
/opt/plesk/php/8.5/bin/php tools/budget-reminders.php --send
```

Erinnerungen gehen X Tage vor dem Abgabetermin des Planjahres und, wenn eingestellt, täglich nach Fristablauf an die Bearbeiter offener Budget-Abteilungen, in Kopie an die Verständigungsadresse. Der Versand läuft über das Systempostfach des Mandanten. `budget_reminder_deliveries` verhindert Doppelversand. Einstellungen: Einstellungen → Controlling → Budgetplanung. Details: [budgetplanung.md](budgetplanung.md).

## Ausschreibungsportale und Erinnerungen im Mandantenbetrieb (01.10.2026)

Die bestehende Portalverwaltung bleibt unter `/system/tenders/portals`. Portale, verschlüsselte Zugangsdaten, Loginbestätigungen und Zuständigkeiten sind mandantengebunden. Unternehmen bleiben gemeinsame Stammdaten. Ein Ausschreibungslink kann beim Speichern ein Portal desselben Mandanten anhand Unternehmen, Host/Port und Benutzername wiederverwenden oder anlegen. Bereits gespeicherte Portalpasswörter werden dadurch nicht überschrieben. Die Ausschreibung behält ihren eigenen verschlüsselten Zugang. Keine automatische Anmeldung oder Dokumentenübertragung an Fremdportale.

Lesen und Schreiben verwenden die bestehenden Rechte `tenders.view`/`tenders.edit` und den Mandantenbereich `tenders`; Passwortanzeige zusätzlich `tenders.credentials.reveal`. Aktive globale Sysadmins benötigen keine Mitgliedschaft oder Einzelgrants. Gesperrte Konten und entzogene Rollen werden live geprüft. Signierte Formulare binden Mandant, Arbeitsbereich, Objekt, Versionsstand und Einmalanforderung. Passwortwerte werden weder in Listen noch in Formularnachweisen ausgegeben.

### Installation und Sicherung

Aus dem Projektverzeichnis mit PHP 8.5 ausführen:

```sh
/opt/plesk/php/8.5/bin/php tools/install-tenant-tender-portals.php
/opt/plesk/php/8.5/bin/php tools/install-tenant-tender-portals.php --apply --confirm=WENZEL_PORTALS
```

Der Installer führt ausschließlich Migration 367 aus. Bestehende Portale ohne Mandant werden Wenzel zugeordnet; vorhandene Zuordnungen, Zugangsdaten und Termine bleiben erhalten. Vorher schreibt er Portalbestand, Tabellendefinition und Migration mit Prüfsumme nach `../private/tenant-tender-portals-<Zeit>-<Zufall>/` (Ordner 0700, Dateien 0600), danach Datenerhaltsnachweis und Ergebnis. Sicherungen enthalten verschlüsselte Zugangsdaten und bleiben außerhalb des Webroots. Eine Wiederholung ist zulässig. MariaDB-DDL ist nicht transaktional: bei Abbruch Ursache prüfen und den idempotenten Installer wiederholen; keine Tabellen löschen. Rollen, Mandantenaktivierung und Versandfreigabe ändert dieses Werkzeug nicht.

### Vorschau und Zeitsteuerung

```sh
/opt/plesk/php/8.5/bin/php tools/tender-reminders.php --kind=portal --tenant=1 --preview
/opt/plesk/php/8.5/bin/php tools/tender-reminders.php --kind=deadline --tenant=1 --preview
```

Die Vorschau zählt tatsächlich fällige, berechtigte Empfänger ohne Nachricht. `--tenant` schränkt einen Lauf ein; ohne Angabe werden alle aktivierten Mandanten separat geprüft. `--send` versendet nur mit `TENANT_TENDER_REMINDERS=1` in der Serverkonfiguration. Ohne diesen Wert ist der Versand deaktiviert. Vorschau und Versand können nicht zusammen angegeben werden. Keine Portalpasswörter in Erinnerungsmails.

Empfohlene Zeitsteuerung: täglich 08:00 Europe/Vienna Portal-Loginprüfung, werktags 08:05 Fristerinnerungen. In Plesk als Kommando aus dem Projektverzeichnis `tools/tender-reminders.php --kind=portal --send` beziehungsweise `--kind=deadline --send` mit absolutem PHP-/Projektpfad aufrufen. Bei bestehenden HTTP-Cronjobs die vorhandenen authentifizierten Pfade `/cron/tender-portal-reminders` und `/cron/tender-reminders` beibehalten; niemals parallel einen zweiten Zeitplan hinzufügen. Der Cron-Schlüssel bleibt erforderlich und gehört nicht in Dokumentation oder öffentliche Logs. CLI-Versand läuft unter dem berechtigten Systemkonto. Bestehende Cronstatus-Protokolle zeigen bei deaktivierter Freigabe `disabled`.

Portal-Login-Mails gehen an den eingetragenen verantwortlichen Benutzer. Intervall, nächste Fälligkeit, Aktivstatus, heutige Rechte und persönliche Benachrichtigungseinstellungen gelten. Eine bestätigte Anmeldung setzt die nächste Fälligkeit. Fristerinnerungen verwenden die vorhandenen Regeln und die Kontakt-Benutzer-Zuordnung für Innendienst/Kundenbetreuer. Abgeschlossene und eingereichte Ausschreibungen erhalten keine Abgabeerinnerung; Folgejahr-Regeln bleiben eigenständig. Am Wochenende erfolgt kein Fristversand. Maßgebend ist Europe/Vienna, auch wenn die CLI standardmäßig UTC nutzt. Deaktivierte oder gelöschte individuelle Regeln lassen keinen Standard-Reminder wiederaufleben.

### Versandkontrolle und unklare Transportantworten

`tenant_tender_reminder_deliveries` reserviert jeden Versand dauerhaft je Mandant, Objekt, Fälligkeitszyklus und Benutzer. Bereits bestätigte Empfänger werden auch bei Teilfehlern nicht erneut angeschrieben. Die Regel zählt erst dann als versendet, wenn alle zu diesem Zyklus gehörenden aktuellen Empfänger bestätigt sind. `sent` bedeutet bestätigte Transportübergabe, nicht bestätigte Zustellung beim Empfänger.

Bei Timeout/Abbruch bleiben `uncertain` beziehungsweise `sending` zur Klärung stehen. Automatischer Wiederholversand ist gesperrt; das verhindert doppelte Mails nach bereits angenommener Transportübergabe. Im Fehlerprotokoll stehen nur die Versuch-ID und die Fehlerklasse. Der Administrator prüft den zentralen Mail-Log und das Mailprovider-Protokoll. Die Reservierung keinesfalls blind löschen oder auf „nicht gesendet“ setzen. Für Erinnerungen gibt es noch keine eigene manuelle Wiederhol-/Klärungsoberfläche; einen belegten Einzelfall vor Änderung der Versandhistorie technisch klären. Portalpasswörter sind hierfür nicht erforderlich.

### Nachweise und Bereitstellungsstand

Lokal bestanden: isolierter MariaDB-Gesamttest einschließlich Portal-/Regel-CRUD, Fremdmandant, aktiver Sysadmin ohne Mitgliedschaft, Kontosperre/Rollenentzug, Formularkonflikte, Audit-ID-Ermittlung, Portalzuordnung, Terminen, Empfängerpräferenzen, Unsicherheitsblock und Wiederholschutz. Installer mit echter Vorschau, Anwendung, privater Sicherung, Datenerhalt und Wiederholung getestet. Mailtransport ausschließlich simuliert. Portalverwaltung am Desktop und bei 390 px geprüft; neue Portal-Feldgruppe verwendet `Ui::textField` und `wc-form-grid`, Desktop visuell geprüft. Die erneute mobile Formularprüfung konnte bisher wegen wirkungslosem Browser-Viewportwechsel nicht bestätigt werden.

Historischer Erstabgleich: `tools/install-tenant-tender-portals.php` war zunächst noch nicht vorhanden. Bereitstellung und Migration sind inzwischen nachgewiesen; den aktuellen Aktivierungsstand beschreibt „Produktiver Stand der Portal-/Reminder-Erweiterung“ weiter unten. Eine tatsächliche automatische Mailzustellung ist getrennt nachzuweisen.

Kategorie-Nachtrag: Das mandantenbezogene Anlage-/Bearbeitungsformular bietet wieder den vorhandenen Ausschreibungskatalog an. Die Kategorie bleibt ein mandantenbezogener Wert der Ausschreibung; die Katalogpflege wird weiterverwendet. Inaktive Kategorien dürfen nur bei bereits bestehender Zuordnung erhalten bleiben. Für diese Formularergänzung ist bei vorhandenem Kategorieschema keine zusätzliche Migration erforderlich.


### Ausschreibungsformular und Mehrfachkontakte (01.10.2026)

Migration `368_tenant_tender_customer_contacts.sql` ergänzt ausschließlich die geordnete Zuordnungstabelle. Bestehende Einzelkontakte bleiben in `tenders.customer_contact_id` und werden beim Lesen berücksichtigt. Installationswerkzeug: `php tools/install-tender-form.php` (Vorschau), `php tools/install-tender-form.php --apply` (privater Nachweis und additive, wiederholbare Installation). Auf diesem Plesk-Server PHP explizit über `/opt/plesk/php/8.5/bin/php` aufrufen. Das Werkzeug aktiviert weder Versand noch Mandantenrechte und ändert keine bestehenden Ausschreibungen. Produktiver Nachweis: `../private/tender-form-368-20261001-070359-26190622/`.

Anlage/Bearbeitung verwendet gemeinsame Unternehmens-/Kontakt-Livesuchen; mehrere Kundenkontakte sind zulässig, der erste bleibt Hauptkontakt. Beim Unternehmenswechsel Kontakte und Portal neu wählen. Innendienst verwendet aktive, fachlich geeignete interne Kontakte; normale Benutzer benötigen zusätzlich die Mandantenzuordnung des Kontakts. Globaler aktiver Sysadmin bleibt ohne Einzelzuordnung berechtigt. Zustands-, Konto- und Formularprüfungen gelten weiter.

Vorhandene Portale werden nach Unternehmen und Mandant angeboten. Bei Auswahl wird das vorhandene Portal verknüpft, ohne dessen Stammzugangsdaten im Browser offenzulegen. Ausschreibungsspezifischer Link bleibt separat bearbeitbar. Manuelle Erfassung registriert den Portaleintrag beim Speichern. Passwortänderungen an einem verknüpften Stammportal erfolgen in der Portalverwaltung; die Ausschreibung übernimmt bei Auswahl die verschlüsselten Zugangsdaten als eigenen Stand.

Formular-JavaScript und -CSS tragen Inhaltsversionen. Bei Bereitstellung im Browser die tatsächlichen Asset-URLs und vollständig initialisierten Livesuchen prüfen; keine Fertigmeldung allein aufgrund erfolgreicher Dateiprüfung. Verbindliche Abnahmekriterien stehen in `AGENTS.md`. Produktives Formular 128 auf Desktop und bei 390 px vollständig visuell geprüft; fünf Feldpaare ohne Versatz, kein horizontaler Überlauf. Funktionale Speichertests ausschließlich in isolierter MariaDB durchgeführt.

### Produktiver Stand der Portal-/Reminder-Erweiterung

Die 26 Laufzeitdateien des Portalpakets und Migration 367 wurden am 01.10.2026 produktiv verifiziert. Dateisicherung: `../private/tender-portals-deploy-20261001-064828-85f97743/`; Migrationsnachweis: `../private/tenant-tender-portals-20261001-064842-9931781b/`. Zwei vorhandene Portale blieben erhalten. Die erste produktive Vorschau ergab 0 fällige Login- und 5 fällige Fristerinnerungen. Beim Aktivierungsabgleich waren es 0 beziehungsweise 6; die Vorschau versendet keine Nachrichten.

Am 01.10.2026 um 09:31 Uhr Wiener Zeit wurden die beiden Plesk-Aufgaben eingerichtet und `TENANT_TENDER_REMINDERS=1` nach privater Sicherung atomar gesetzt und zurückgelesen. Zuvor gab es keine Ausschreibungs-Cronjobs. Portalprüfung täglich 08:00, Fristprüfung Montag–Freitag 08:05, jeweils Europe/Vienna. Erster regulärer Lauf nach Einrichtung: 02.10.2026. Beide Vorschauen wurden über Plesk unter dem tatsächlichen Aufgabenbenutzer erfolgreich ausgeführt; das Wenzel-Mailprofil wurde ohne Transport geprüft. Eine echte automatische Zustellung ist noch nicht nachgewiesen.

Der Server verwendet UTC. Die Plesk-Cronausdrücke lauten `0 6,7 * * *` (Portal) und `5 6,7 * * 1-5` (Frist). Jeder Befehl prüft vor dem Worker mit PHP `DateTimeImmutable`/`Europe/Vienna`, ob die lokale Stunde `08` ist; der jeweils andere UTC-Termin endet ohne Verarbeitung. Damit bleibt die Uhrzeit über Sommer-/Winterzeit hinweg gleich. Beide Umstellungstage sowie Sommer und Winter wurden geprüft. Keine globale Server-/Cron-Zeitzone ändern: das würde andere Zeitpläne verschieben.

Die Befehle verwenden `/opt/plesk/php/8.5/bin/php -r`, laden nach der Zeitprüfung den absoluten Projektpfad `tools/tender-reminders.php` und übergeben `-- --kind=portal --send` beziehungsweise `-- --kind=deadline --send`. Protokolle mit Zeitstempel und JSON-Ergebnis liegen außerhalb des Webroots unter `../private/tender-portal-reminders.log` und `../private/tender-deadline-reminders.log` (0600). Diese CLI-Aufgaben schreiben ihre Laufnachweise in diese Dateien; den HTTP-Cronstatus nicht als Nachweis dieser CLI-Läufe verwenden. Für den Erstlauf außerdem `tenant_tender_reminder_deliveries` und Mailprotokoll prüfen; `sent` bestätigt die Transportübergabe, nicht den Eingang im Postfach.

Sicherung und Aktivierungsnachweis: `../private/tender-reminder-activation-20261001-072923/` (0700), darin `env.before`, `crontab.before`, `crontab.after` und `activation.json` (0600). Sicherungen enthalten Konfiguration bzw. bestehende Cron-Schlüssel und dürfen nicht veröffentlicht werden. Zum Stoppen `TENANT_TENDER_REMINDERS=0` setzen oder genau diese beiden Plesk-Aufgaben deaktivieren. Beim Rückbau nur den Reminder-Schalter und diese Aufgaben ändern; keine vollständige alte `.env`/Crontab über zwischenzeitliche Änderungen anderer Bereiche kopieren.
