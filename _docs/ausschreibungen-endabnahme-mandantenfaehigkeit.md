# Ausschreibungen – Umsetzungs- und Abnahmenachweis

## Aktueller Abnahmestand – 01.10.2026, 09:38 Europe/Vienna

Diese Übersicht fasst die unten belegten Ergebnisse und das Betriebshandbuch zusammen. Die älteren Einzelprotokolle bleiben als Historie erhalten; deren damalige Aussagen „offen“ gelten nicht automatisch als heutiger Arbeitsstand.

| Bereich | Belegter Stand | Verbleibende Abnahmegrenze |
| --- | --- | --- |
| Wenzel-Fachablauf | Produktiver Test 127: finale Unterlage, Vorprüfung, interne Freigabe, Paketdownload, Mailversand und Empfang, automatischer Abgabenachweis, simulierter Verlustabschluss und geprüftes Abschlussarchiv bestanden. | Nachweis gilt für diesen Testfall mit einem Prüfer und Regel „1 von X“. Weitere produktive Varianten sind nicht pauschal abgenommen. |
| Formular und Zuordnungen | Gemeinsame Livesuchen, Mehrfachkontakte, Innendienst, Kategorie und Unternehmensportal umgesetzt; Produktivdarstellung auf Desktop und Mobil geprüft. Speichern/Neuladen und Grenzen in isolierter MariaDB geprüft. | Keine zusätzlichen operativen Datensätze für produktive Schreibtests verändert. |
| Dokumente und Notizen | Produktiver Mehrfachupload und Notizbearbeitung mit eingebettetem Bild bestätigt; Paket-/Archivinhalt bytegleich geprüft. | Löschen und negative Rechtefälle bislang durch lokale Regression, nicht durch produktive Manipulationen belegt. |
| Portalverwaltung | Mandantenbezogene Portalverwaltung und Verknüpfung bereitgestellt, Migration 367 und Erhalt der beiden vorhandenen Portale bestätigt; CRUD-/Zugriffsregression lokal bestanden. | Kein automatischer Fremdportal-Login oder Dokumenttransfer beauftragt. |
| Automatische Erinnerungen | Zwei Plesk-Aufgaben und Versandfreigabe aktiv; tatsächlicher Aufgabenbenutzer, Vorschau und Wiener Zeitsteuerung geprüft. Vorschau zuletzt 0 Portal-/6 Fristerinnerungen. | Erster regulärer Lauf am 02.10.2026 um 08:00/08:05; Transportübergabe und Postfacheingang noch unbestätigt. |
| Wiedereröffnung und weitere Kundenrunde | Laut `_manual/ausschreibungsworkflow.md` Laufzeitstand produktiv abgeglichen und Ansichten bei 1440/390 px geprüft; Schreibabläufe in isolierter MariaDB geprüft. | Kein produktiver Statuswechsel und keine Kundenrunde allein zur Abnahme angelegt. |
| Berechtigungen und Mandantengrenzen | Lokale Regression umfasst normale Rechte, Fremdmandant, Sysadmin ohne Mitgliedschaft, Kontosperre und Rollenentzug. | Keine produktiven Rollen-/Kontomanipulationen als Negativtest. |

**Auf Nutzerwunsch später prüfen:** Die Echtbetriebsabnahme der Erinnerungen wird als **OP-001** in der [zentralen Liste offener Punkte](projektauftrag-mandantenfaehigkeit.md#offene-punkte--laufende-arbeitsliste) geführt. Die aktivierten Jobs bleiben bestehen; der Prüftermin ist offen. Nach einem regulären Lauf die privaten Reminder-Protokolle und `tenant_tender_reminder_deliveries` mit dem zentralen Mailprotokoll vergleichen. `sent` bestätigt die Transportübergabe; den tatsächlichen Eingang getrennt bestätigen. Unklare Ergebnisse nicht automatisch wiederholen. Die technische Klärung ist dokumentiert, besitzt derzeit keine eigene Bedienoberfläche.

## 01.10.2026 – Korrigierte Freigabe-Auswahl produktiv nachgewiesen

Nach erneuter Plesk-Anmeldung den Server ausschließlich lesend geprüft. `app/Tenancy/TenantTenderApproval.php` war bereits bytegleich mit dem lokal getesteten neuen Stand: SHA-256 `de1fe70aa2584efae2b4845bd1e9d1392c2d1abf4473459d9a029b5a7a92ea8f`. Auch `app/Auth/SysadminAccess.php` stimmt mit lokal überein (`0b570651c82181489e0d4e13fae87ca1d26ac08ff6bdcdf47893ea943b6b0952`). Deshalb keine erneute Dateiänderung oder Sicherung durch diesen Prüfschritt. Der Übertragungsweg des bereits vorhandenen Standes wurde nicht ermittelt.

Produktive PHP-CLI **8.5.11**: Syntaxprüfung bestanden. In expliziter `READ ONLY`-Transaktion die tatsächlichen Methoden `people()` und `decisionAllowed()` für Testausschreibung **126**, Mandant **1**, ausgeführt: **11** zulässige Prüfer, aktiver globaler Sysadmin auswählbar und entscheidungsberechtigt. Der vorhandene produktive Sysadmin besitzt eine Mandantenmitgliedschaft; die Variante ohne Mitgliedschaft sowie Sperre/Rollenentzug bleiben durch die isolierte lokale Regression nachgewiesen. Keine künstlichen Konten, Mitgliedschaften oder Rollenänderungen im Produktivbestand.

Zusätzlich produktive Webansicht `/system/tenders/approval-workflow?tenant=1&id=126` geladen: dieselben elf Prüfer einschließlich WeConnect Admin sichtbar, beide Regeln „1 von X“/„X von X“ verfügbar, weiterhin **0 Freigaberunden**. Kein Formular abgeschickt. Damit ist der zuvor offene Serverabgleich dieser Korrektur abgeschlossen. Keine neue Freigabe, Nachricht oder Änderung am Testentwurf ausgelöst.

## 01.10.2026 – Freigabeprüfer: globalen Sysadmin ohne Mitgliedschaft berücksichtigen

`TenantTenderApproval::people()` erzwang eine aktive Mandantenmitgliedschaft, obwohl `decisionAllowed()` einen aktiven globalen Sysadmin bereits korrekt zuließ. Die Kandidatenabfrage verwendet jetzt die gemeinsame SQL-Regel `SysadminAccess::USER_SQL` oder eine aktive Mitgliedschaft; die anschließenden fachlichen Freigabe-/Dokumentprüfungen bleiben wirksam. Keine zusätzlichen Mitgliedschaften oder Einzelgrants erforderlich.

Regression zunächst mit „Global sysadmin without membership missing from approver candidates“ reproduziert. Danach `php tests/tenant_customer_tenders_mariadb_test.php` vollständig auf der isolierten MariaDB 10.11 bestanden: Auswahl ohne Mitgliedschaft, persönliche Verweigerung beim Sysadmin, reguläre Benutzerrechte, gesperrtes Konto, Rollenentzug und Superadmin-Abgrenzung; direkte Freigabeanforderung und Entscheidung nach Sperre/Entzug blockiert. Eine Runde „X von X“ mit zwei Prüfern schließt erst nach beiden Zustimmungen ab. Bestehende Paket-, Versand-, Archiv-, Kundenlink- und Mandantentests ebenfalls bestanden; Mailtransport ausschließlich simuliert.

**Bereitstellung offen:** lokale Korrektur getestet, produktiver Server noch nicht abgeglichen. Der neu geöffnete Plesk-SSH-Zugang führt zur Anmeldung. Nur `app/Tenancy/TenantTenderApproval.php` ist Laufzeitänderung; keine Migration oder Konfigurationsänderung. Vor Bereitstellung Serverdatei abgleichen und sichern, anschließend Syntax und Prüferauswahl kontrollieren. Bestehende Oberfläche unverändert; keine neue visuelle Prüfung durchgeführt. Produktive Testausschreibungen 126/127 und Testkontakt 356 unverändert.

Stand: 01.10.2026. **Der mandantenbezogene Wenzel-Ausschreibungsbereich ist produktiv freigegeben. Das Wenzel-Mailprofil hat den echten internen und externen Versandtest bestanden; E-Mail-Einreichung und Versandklärung sind seit 30.09.2026 ebenfalls aktiv. Die produktive Ende-zu-Ende-Abnahme des Wenzel-Testfalls 127 ist einschließlich finalem Upload, interner Freigabe (1 von X, ein Prüfer), E-Mail-Versand, automatischer Abgabe, bestätigtem Empfang, bytegleichem Mailanhang, ausdrücklich simuliertem Verlustabschluss und heruntergeladenem, vollständig geprüftem Abschlussarchiv bestanden. Andere produktive Varianten sind dadurch nicht pauschal abgenommen.**

Versandtest `WZ-MAIL-20260930-01`: Am 30.09.2026 um 13:07:38 UTC wurden zwei ausdrücklich beauftragte Text-Testmails über `MailDeliveryService::forTenant(...,1,...)` an die bestätigte interne Wenzel-Systemadresse und die benannte externe Testadresse gesendet. Beide Microsoft-Graph-Aufrufe meldeten Annahme; der Nutzer bestätigte anschließend den Eingang beider Mails. SQL-Mail-Log IDs 11 und 13 und die zugehörigen privaten Archive stimmen jeweils bei `status=accepted`, `tenant_id=1`, Wenzel-Absender und Empfänger überein. Das eingestellte Archiv-BCC wurde angewendet. Keine Anhänge oder Ausschreibungsdaten wurden versendet. Der Test belegt den Mailtransport, noch nicht die vollständige Ausschreibungs-Paketkette. Nachweis: `../private/tenant-primary-mail-import-20260930-1440/test-WZ-MAIL-20260930-01.result.json`. Beide Mail-Scopes wurden anschließend erneut mit 0 gelesen.

Der Produktivnachweis umfasst 122 Wenzel-Ausschreibungen, 17/17 Fachablauftabellen, fünf Mandantenrollen mit 55 Rollenwerten und 19 aktuell aktive Wenzel-Mitglieder mit jeweils genau einer Ausschreibungsrolle. Neun Bereiche sind aktiv: Grundzugriff, Dokumente, Freigabe, Abgabe, Ergebnis, beide Korrekturwege, Abschlussarchiv und Kundenlink. `tenders.delivery` und `tenders.delivery.reconcile` wurden anschließend aktiviert (Nachweis unten). Produktiv lesend geprüft wurden Register mit 122 Datensätzen, ein bestehendes Ausschreibungsdetail und der Freigabeeingang. Der Arbeitsmandant Wenzel wird im Kopf angezeigt; die beiden Mail-Laufzeitaktionen werden mangels Scope nicht angeboten.

Der Ausschreibungsmodus ist von der noch getrennten Angebotsumstellung entkoppelt. Produktiv gelten `TENANT_WORKSPACE_UI=1` und `TENANT_TENDER_WORKFLOWS=1`; `TENANT_OFFER_READS` wurde nicht aktiviert. Der transaktionale Aktivierungslauf ist wiederholbar, auditiert und besitzt private Vorher-/Nachher-, Rollback- und SHA-256-Nachweise. Erster Lauf: `../private/tenant-tender-activation-20260930-114451-04d177/`; Wiederholung ohne Änderung: `../private/tenant-tender-activation-20260930-114848-5044ea/`; `.env`-Sicherung: `../private/tenant-tender-env-20260930-1220/.env.before`.

Mailfreischaltung am 30.09.2026: getesteter Aktivierer produktiv ausgeführt, `changed=true`, `state=active`, sämtliche elf Ausschreibungsbereiche aktiv. Audit-Akteur 15; Mailprofil Revision 1 und SQL-/Archivbelege 11/13 geprüft. Private Nachweise: `../private/tenant-tender-mail-activation-20260930-133401-621a3f/`. Bereitstellungspaket: `../private/tenant-tender-mail-release-20260930/package.tgz`, SHA-256 `815db25d174b010b34c2ce117117cd8f5e68bceab909c7b68eebf38ceb6215b3`. Produktive Graph-Auswahl entspricht dem lokal geprüften Stand. Keine neue Nachricht bei der Aktivierung versendet. Die vollständige lokale Fachablaufprüfung mit simuliertem Graph besteht; das ist noch kein produktiver Paket-Empfangsnachweis.

**Dokumentupload: seit 01.10.2026 produktiver Mehrfachupload bestätigt.** Das ursprüngliche Formular im Dokumentregister mit Bereich, mehreren Dateien, Notiz und Hochladen ersetzt den zwischenzeitlichen Weiterleitungsbutton. Mandantenbezogener Batch-Upload mit signiertem Kontext, aktuellen Rechten, Fachstatusprüfung, atomarem Audit, vollständigem Fehler-Rollback und Wiederholschutz ist in der synthetischen MariaDB geprüft. Browserfixture mit Mehrfachauswahl/Drag-and-drop und Multipart-Übermittlung sowie Darstellung bei 1440/390 px geprüft. Produktiver Nachweis: Testausschreibung 126, drei gemeinsam gespeicherte synthetische Dateien (Dokumente 135–137) mit gemeinsamer Notiz `Testupload`; vom Nutzer bestätigt und in der Oberfläche kontrolliert. Versionierungs-/Entfernungsverwaltung bleibt erreichbar. Bereitstellung siehe `_manual/04-betrieb-und-backup.md`.

**Notizen: seit 01.10.2026 Anlage und Bearbeitung mit eingebettetem Bild produktiv bestätigt.** `TenantTenderNotes` und `TenantTenderNoteController` binden die bestehenden Notizformulare und Bildrouten mandantenbezogen an. Anlage, Bearbeitung, Löschen und eingebettete Bilder verwenden aktuelle konfigurierbare Ausschreibungsrechte, signierten Arbeitsmandanten-/Versionsbezug, CSRF, transaktionales Audit und Wiederholschutz. Angefügte Bilder sind nur über dieselbe Ausschreibung lesbar; fremde Dokumente, Notizen, Uploads und externe Bildquellen werden abgewiesen. Aktiver globaler Sysadmin funktioniert ohne Mitgliedschaft; Konto-/Rollenentzug und technische Abschaltung bleiben wirksam. Es werden keine Rollenstandards oder Betriebsfreigaben geändert.

Die neue MariaDB-Notizregression besteht einschließlich Bildlebenszyklus, Rechte-/Mandantengrenzen, Audit-Rollback und verlorener Upload-Commit-Bestätigung. Bestehende Detail-/Legacy-Notiztests bestehen. Browserprüfung des vorhandenen Editors bei 1440/390 px mit simuliertem Upload: Signaturübermittlung, Bildeinfügung, Bearbeitungsansicht und Nur-Lese-Zustand. Bestehende mobile Titel-/Buttonumbrüche und die Position „Zum Notizverlauf“ wurden gemäß Bestandsschutz nicht umgestaltet. Produktiver Schreibtest in Testausschreibung 126: Notiz 79 mit PNG-Bild 22 und Dokumentbezug 137 angelegt, Text und Status bearbeitet, nach Neuladen unverändert erhaltenes Bild (160 × 80 px), Text und Bezug visuell geprüft. Löschen und negative Rechtefälle produktiv nicht geprüft. Bereitstellungsumfang und genauer Nachweis in `_manual/04-betrieb-und-backup.md`.

Produktivabgleich 01.10.2026: Sämtliche 13 Dateien des Upload-/Notizpakets und 11 gemeinsame Abhängigkeiten stimmen per SHA-256 mit Commit `a65dc1bb02ee0b35e106732d2596b8f5cd726a25` überein. Der Stand war bereits vorhanden; kein erneutes Deployment. Detail 125 im Arbeitsmandanten Wenzel öffnet ohne TypeError, ursprünglicher Upload und Notizeditor einschließlich Bildauswahl sind sichtbar. Bei diesem vorausgehenden Dateiabgleich noch kein produktiver Schreibvorgang; danach folgte der oben dokumentierte Upload-/Notiztest. Kein Versand ausgeführt. Tatsächliche Browserbreite 1800 px; mobile Größenumschaltung wirkungslos, daher mobile Darstellung weiterhin nur lokal nachgewiesen. Prüfsummen und Umfang siehe Betriebshandbuch 04.

Produktiver Test `WZ-UPLOAD-20261001-01`: Ausschreibung 126 bleibt als gekennzeichneter Entwurf erhalten, Nutzerupload 134 unverändert. Download 137 durch Browserereignis belegt; für Download 136 nur der Klick, kein bestätigtes Abschlussereignis. Lokaler Bytevergleich beider synthetischer Textdateien durch macOS-Zugriffsschutz verhindert; vollständige Download-Integrität daher noch nicht nachgewiesen. Bestehende UI-Komponenten unverändert verwendet, Desktop visuell geprüft, Mobil weiterhin nur lokal. Keine Rechte-/Flagänderung oder Mail in diesem Test.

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

## 01.10.2026 – Produktive Paketvorprüfung und interne Testfreigabe bestanden

Separater Vorgang **127**, `[TEST] WZ-PAKET-20261001-01 – Freigabe und Paketprüfung`, Wenzel/Kunde 1424, ohne Frist oder Empfänger angelegt. Uploadtest 126 bleibt als Entwurf unverändert. Einziges finales Dokument **138**, Version 1: `WZ-PAKET-20261001-01.txt`, 211 Byte, ausschließlich synthetischer Text ohne Kundendaten, Preise oder Zusagen. Lokale Originalprüfsumme SHA-256 `09791f66596760d1d462bcb3f121a6f2152876d1fb229b954445477f15e5d080`.

Produktive Freigabevorprüfung: Datei und Uploadbeleg geprüft, Voraussetzungen erfüllt. Zuvor wurde am Test 126 ohne finale Unterlagen der erwartete Blocker bestätigt. Interne Runde **1** für Vorgang 127 mit Regel **1 von X** und einzigem Prüfer **WeConnect Admin** gestartet; Oberfläche zeigt **Offen** und die Dokumentsperre. Kein Mailversand. Die automatische Aktionsprüfung verweigerte den anschließenden Klick auf `Freigeben`, weil die Testautorisierung den konkreten Freigabestatuswechsel nach ihrer Bewertung nicht ausdrücklich einschließt. Die anschließend konkret angefragte interne Testfreigabe wurde vom Nutzer mit „weiter“ bestätigt und am 01.10.2026 um 06:19 erfolgreich ausgeführt. Die Oberfläche zeigt Runde 1 als **Freigegeben**, den einzigen Prüfer WeConnect Admin und die ausdrücklich als technisch gekennzeichnete Begründung; weiterhin nicht eingereicht. Der Downloadlink für das freigegebene Paket wird angeboten. Noch kein Paketdownload-, Versand-, Ergebnis- oder Archivnachweis. Prüfseite: `/system/tenders/approval-workflow?tenant=1&id=127`.

## 01.10.2026 – Paketdownload des intern freigegebenen Tests noch offen

Testausschreibung 127, Runde 1, ist intern freigegeben; keine E-Mail oder Abgabe ausgeführt. Der native Browserablauf „Link speichern unter“ wurde mit Ziel `/private/tmp/weconnect-paket-abnahme-20261001/WZ-PAKET-20261001-01-approved.zip` vorbereitet; anschließend existierte dort keine ZIP-Datei. Der direkte Aufruf von `/system/tenders/approval-package?tenant=1&id=127&round=1` zeigte Chrome **ERR_BLOCKED_BY_CLIENT**. Die zusätzlich versuchte Browser-Downloadübersicht wurde von der Werkzeug-URL-Richtlinie abgewiesen; keine Umgehung oder Änderung von Browserschutz vorgenommen. Daraus lässt sich kein serverseitiger Paketfehler ableiten. Paketinhalt, CRC und Bytegleichheit sind produktiv noch nicht nachgewiesen. Nutzer um manuelles Herunterladen über „Freigegebene Unterlagen herunterladen“ gebeten; die Freigabeseite bleibt geöffnet. Der lokale Originalprüfwert steht im vorangehenden Nachweis.

Die nachfolgenden Abschnitte dokumentieren den schrittweisen Aufbau. Aussagen wie „lokaler Pilot“, „keine Produktivbereitstellung“ oder frühere offene Fachabläufe sind historische Zwischenstände; maßgeblich sind der vorstehende Produktivstand und ausdrücklich als noch lokal gekennzeichnete Ergänzungen.

## Nachgewiesen

| Ablauf | Umsetzung / Nachweis |
| --- | --- |
| Register, Suche, Anzahl, Detail | `TenantTenderWorkspace`, exakte Mandantenbindung und aktuelles `tenders`-Leserecht; keine Portalgeheimnisse in der Projektion |
| Anlage | Gemeinsame Firmen, ausschließlich deren aktive Ansprechpartner; Mandant aus geprüftem Arbeitsbereich; Titel, Beschreibung, Priorität, Status, Einreichfrist |
| Bearbeitung | Signierter Formularbezug einschließlich Arbeitsbereichsrevision, CSRF, aktuelle Rechte, Versionskonflikt; Kundenzuordnung bleibt erhalten |
| Doppelte Übermittlung | Transaktionaler Beleg je Mandant, Benutzer und Request; identische Wiederholung liefert dieselbe ID, andere Nutzdaten ergeben Konflikt |
| Schreibnachweis | Daten und Audit in derselben Transaktion; Protokollfehler hinterlassen keine angelegte Ausschreibung |
| Status | Aktiver Statuskatalog; `approval`, `done`, `submitted` nicht manuell setzbar; bestehende Stände in diesen Phasen nicht über das Basisformular veränderbar |
| Oberfläche | Gemeinsame Design-System-Komponenten, Firmen-/Kontakt-Livesuche, Desktop und Mobil, Einstieg aus Unternehmensdetail |
| Abschlussarchiv | Unveränderliches ZIP je Ergebnis mit freigegebenen Unterlagen, Freigabe-, Abgabe-, Ergebnis- und Korrekturbeleg; alte Version bleibt nach Korrektur erhalten |
| Einreichung per E-Mail | Freigegebenes ZIP über ausschließlich mandanteneigene Maileinstellungen; dauerhafter Versuch vor Transport, automatischer Abgabenachweis nach Bestätigung und begründungspflichtige Klärung ungewisser Ausgänge |
| Kundenlink zum Freigabepaket | Widerrufbarer, ablaufender Bearer-Link auf eine unveränderliche Kopie der genehmigten ZIP-Datei; Mandanten-Domain, Empfänger, Zugriffsnachweis und Einmalanzeige des Tokens sind nachgewiesen |
| Ungeprüfte Wege | Lokale HTTP-Grenze für alte Ausschreibungs-, Portal-, öffentliche Token- und Cronrouten; zusätzliche Servicesperren für bisherige Schreib-/Detail-/Mail-/Reminder-Einstiege |

Rechte werden über die vorhandenen konfigurierbaren Datenrechte `tenders` ausgewertet: Lesen ab Stufe 2, Bearbeiten ab Stufe 3, zusätzlich bestehende HTTP-Berechtigungen `tenders.view`/`tenders.edit`. Keine festen Rollennamen, keine automatisch vergebenen Rechte. Die vollständige feinere Aktionsmatrix ist mit den nachfolgenden Fachabläufen zu verbinden.

## Historischer Ausgangsstand vor der Endabnahme

| Fachablauf | Erforderlicher Nachweis / betroffene Bereiche |
| --- | --- |
| Vollständiges Fachformular | Kategorie, interne Zuständigkeit/Vertrieb, Potential, Portalzuordnung und Zugangsdaten: gültige Mandantenressourcen, getrennte Rechte und vollständiges Speichern |
| Dokumente und Versionen | Gruppen-ZIP, Entfernen, fachliche Versionierung und Antwortanhänge; Mandant und Ausschreibung entlang jeder Verknüpfung, Dateipfade und Rollback (`TenderDocumentService`) |
| Notizen / Bilder | Anlage, Bearbeitung, Entfernen und eingebettete Dateien mit eindeutiger Ausschreibungsbindung (`TenderNoteService`) |
| Preisabfragen | Empfängerauswahl, Anlage/Änderung, Dokumentfreigabe, Antworten und Ergebnisübernahme (`TenderController`, `TenderPublicRequestActionService`) |
| Portalübertragung | Mandanteneigene Portalintegration, technische Empfangsbestätigung und Fehlerklärung; E-Mail-Einreichung und widerrufbarer Kundenlink des freigegebenen Pakets sind lokal nachgewiesen |
| Weitere öffentliche Rückmeldungen | Alte Preisabfrage-, Antwort- und Ergebnislinkwege aus `TenderPublicService` bleiben gesperrt, bis ihre konkreten Freigaben, Antworten und Anhänge durchgängig mandantengebunden sind |
| Hintergrundjobs / Portale | Mandantenspezifische Aufträge, Empfänger und Einstellungen; Wiederholungs-/Widerrufstest (`TenderReminderService`, `TenderPortalReminderService`, `TenderPortalService`) |
| Auswertungen / Exporte | Potential, Statistik und Excel unter identischer Mandanten- und Rechteprüfung |

Diese Punkte waren zu Beginn des lokalen Piloten offen. Die nachfolgenden, datierten Ergänzungen dokumentieren ihre schrittweise Umsetzung und Prüfung; für den aktuellen Stand gilt ausschließlich der Produktivnachweis am Anfang dieses Dokuments. Alte ungescopte Routen bleiben auch nach der Freigabe gesperrt.

## Ausgeführte Prüfungen

- `php tests/tenant_customer_tenders_mariadb_test.php`: isolierte synthetische MariaDB, zwei Mandanten mit gemeinsamer Firma; Lesen/Schreiben, unzugeordnete/fremde Datensätze, Rechtewiderruf, Kontaktzugehörigkeit, ungültige Termine/Statuswerte, Suche, Replay, Konflikte, Audit-Rollback.
- `tests/tenant_tender_write_browser_test.js`: tatsächlicher lokaler Login, Firmen-Livesuche, Anlage → Detail → Bearbeitung → Suche; Datum, HTML-Escaping, signierte Formulare, alte URLs, Desktop/Mobil. Lokaler Cron-Schutz antwortet bereits vor dem Anwendungsrouter mit 503.
- `tests/tenant_route_policy_test.php`: freigegebene Controller, geschlossene Standardrouten, öffentliche Aliaswege und Cron sowie direkte Legacy-Servicegrenze.
- Bestehende Portalregistrierungs-, Portalreminder-, Edit-Fehler- und Statuskonsistenztests: Regression für den unveränderten Legacy-Modus; **keine** Mandantenendabnahme dieser Bereiche.

Diese Prüfnotiz beschreibt den damaligen Pilotstand ohne produktive Daten, externe E-Mails oder produktive Bereitstellung. Der spätere Produktivnachweis steht am Anfang dieses Dokuments.


## Ergänzung: Dokumente (23.09.2026)

Lokaler Pilot jetzt mit Dokumentliste, Einzelupload und Einzel-Download über `TenantTenderDocuments` und `TenantTenderDocumentController`. Einstieg über „Dokumente“ an der Ausschreibung. Voraussetzung neben dem Ausschreibungsrecht: `tenders.documents` ab Stufe 2 für Liste/Download, Stufe 3 für Upload; Upload zusätzlich Ausschreibungs-Schreibrecht. Keine automatischen Rollenfreigaben.

- Arbeitsmandant, Ausschreibung und Dokument werden gemeinsam geprüft. Signierte Uploadformulare binden Benutzer, Mandant, Arbeitsbereichsrevision, Ausschreibung und Version.
- Neue Dateien werden unter zufälligem Namen im vorhandenen privaten Dokumentenspeicher geschrieben. Uploadbeleg enthält Mandant, Ausschreibung, Dokument, Benutzer, Request- und Inhaltsprüfsumme. Identische Wiederholungen erzeugen keine Duplikate; abweichende Wiederholung endet mit Konflikt.
- Nur bekannte Dokumentgruppen und serverseitig erkannte Dateitypen; maximal 20 MiB je Datei. Downloads immer als Anhang mit `nosniff`. Verzeichnisausbruch und Symlinks werden abgewiesen. Neue Dateien werden zusätzlich über SHA-256 geprüft; bei bestehenden Dateien ohne Uploadbeleg sind nur Pfadbindung und Größe nachweisbar.
- Freigabe-/Abgabestände erlauben keine Uploads. Scheitert die Speicherung des Belegs, werden Datenbankänderung und unreferenzierte neue Datei zurückgenommen; bei unklarer Commit-Bestätigung bleibt eine eventuell referenzierte Datei erhalten.
- Jeder Upload ist ein eigener Eintrag. Keine automatische Ersetzung oder fachliche Versionsfolge. ZIP-Gruppendownload, Entfernen, Antwortanhänge und weiterführende Freigabe-/Versandabläufe bleiben offen und gesperrt.

Nachweis: erweiterter isolierter MariaDB-Test einschließlich Rechteentzug, fremdem/abweichendem Elternobjekt, Replay, Pfadmanipulation, Symlink, Inhaltsveränderung, Audit-Rollback und Abgabesperre. Browser: echter Multipart-Upload, bytegleicher Download, Replay ohne Duplikat, Mandantengrenze und responsive Dokumentseite; Desktop/Mobil zusätzlich visuell geprüft. Lokale Migration 039, kein Produktionsrollout.


## Ergänzung: ZIP-Gruppendownload (23.09.2026)

Der zuvor offene Gruppendownload ist im lokalen Mandantenpilot jetzt freigegeben. Auf der Dokumentseite erscheint je vorhandener Gruppe eine ZIP-Schaltfläche. Es gelten dieselben aktuellen Ausschreibungs- und Dokumentleserechte wie beim Einzel-Download, ohne feste Rollenfreigaben. Alle Dokumente stammen aus genau einer Ausschreibung und der ausdrücklich gewählten Gruppe.

Die gemeinsame Dateiprüfung kontrolliert Pfadzuordnung, Symlinks, Größe und vorhandene Inhaltsprüfsumme. Fehler führen zum vollständigen Abbruch statt zu unvollständigen Archiven. Dokument-IDs vor den bereinigten Originalnamen verhindern Überschreiben bei Namensgleichheit. Grenzen: 100 Dateien, 32 MiB unkomprimierter Inhalt; Einzellimit weiterhin 20 MiB. ZIP-Ausgabe zusätzlich auf 33 MiB begrenzt. Temporäre ZIP-Dateien werden auch bei Fehlern entfernt; kein öffentlich erreichbarer Archivpfad.

Nachweise: MariaDB-Test prüft entpackte Inhalte, doppelte Namen, Gruppentrennung, fremde Mandanten, Rechtewiderruf und reinen Lesezugriff, leere/ungültige Gruppen, Mengen-/Größenlimits, beschädigte Dateien und Aufräumen. Browser prüft echten ZIP-Download samt Content-Type, Mandantengrenze, ungültiger Gruppe und Desktop-/Mobilansicht. Keine neue Migration. Löschen, fachliche Versionierung, Antwortanhänge sowie Freigabe und Versand bleiben offen.


## Ergänzung: Dokumente entfernen (23.09.2026)

Im lokalen Pilot können ungenutzte, mit dem neuen Uploadbeleg angelegte Dokumente aus der aktiven Ablage entfernt werden. Die Datei und der ursprüngliche Datensatz werden nicht gelöscht. Ein transaktionaler Entfernungsbeleg bindet Mandant, Ausschreibung, Dokument, Benutzer, Formularschlüssel und Dokumentstand. Die Dokumentliste, Einzel-Downloads und ZIP-Gruppen schließen entfernte Einträge aus.

Voraussetzung sind weiterhin Ausschreibungs-Schreibrecht und `tenders.documents` Stufe 3 sowie das bisherige HTTP-Bearbeitungsrecht. Signierter Formularbezug und CSRF sichern den POST; die Arbeitsbereichsrevision verhindert Speichern nach Mandantenwechsel. Gleiche Wiederholung bleibt idempotent, eine andere Ziel-ID mit demselben Schlüssel wird abgewiesen. Versionsvergleich verhindert Entfernen nach zwischenzeitlicher Änderung.

Geschützt bleiben Ergebnis-/Archivdokumente, Quellen aus Antwortanhängen, Dokumentverknüpfungen in Preisabfragen, Nachrichtenanhängen und Notizen sowie Ausschreibungen in Freigabe-/Abgabephasen. Altbestände ohne neuen Uploadbeleg bleiben von diesem Entfernungsablauf ausgeschlossen. Verknüpfungen werden niemals automatisch gelöst. Physische Löschung, Wiederherstellungsoberfläche und fachliche Versionierung sind nicht Bestandteil dieses Pakets.

Nachweis: isolierte MariaDB prüft Rechte, fremde Ausschreibungen, Versionskonflikt, Verwendungen, Auditfehler/Rollback, Replay, Erhalt der Datei sowie Ausschluss aus Einzel-/ZIP-Download. Browser prüft Entfernen, leere aktive Liste, gesperrten Direktdownload, Replay und ungültige Signatur. Lokale Migration 040; keine Produktivbereitstellung.


## Ergänzung: Dokumentversionierung (23.09.2026)

Der lokale Pilot bietet für zulässige Dokumente „Neue Version“. Das Uploadformular bindet den Vorgänger signiert an Benutzer, Mandant, Ausschreibung und Arbeitsbereich. Die Dokumentgruppe bleibt unverändert. V2, V3 usw. erhalten eigene Dateien, Uploadbelege und eine unveränderliche Verknüpfung zum Vorgänger und zum ersten Stand. Alle Stände bleiben in der Dokumentliste sichtbar, Vorversionen sind gekennzeichnet und direkt abrufbar. Gruppen-ZIPs enthalten ausdrücklich auch die Vorversionen.

Nur der neueste Stand einer linearen Folge kann fortgeschrieben werden. Der transaktionale Versionsvergleich und die eindeutige Vorgänger-/Versionszuordnung verhindern Verzweigungen; ein bereits verwendetes Formular bleibt idempotent. Datenbankbeleg, neue Datei und Versionsverknüpfung werden gemeinsam erfolgreich angelegt oder zurückgenommen. Kein bestehendes Dokument und keine frühere Datei werden überschrieben.

Geschützt bleiben Dokumente in Freigabe-/Abgabeständen, Ergebnis-/Archivgruppen, Antwortquellen und bereits über Preisabfragen, Nachrichtenanhänge oder Notizen verwendete Dokumente. Alte Dokumente ohne neuen Uploadbeleg sind noch nicht freigegeben. Dokumente, die Teil einer Versionsfolge sind, können über den bisherigen Entfernen-Ablauf nicht ausgeblendet werden; auch ein vor Versionsanlage geöffnetes Entfernen-Formular umgeht das nicht. Wiederherstellung, Verwerfen ganzer Versionsfolgen und Fortschreiben bereits fachlich verwendeter Stände bleiben offen.

Nachweise: isolierte MariaDB mit V1/V2/V3, unveränderten Bytes, Gruppen-/Ausschreibungsbindung, Replay und Verzweigungsschutz, Lese-/Schreibrechten, geschützten Zuständen, vollständigem ZIP-Verlauf sowie Rollback bei fehlerhafter Versionsverknüpfung. Browser: V1 anlegen, „Neue Version“, V2 speichern, V1 unverändert herunterladen, veralteten Zweitversuch abweisen; Desktop/Mobil geprüft. Lokale Migration 041; keine Produktionsfreigabe.


## Ergänzung: interne Preisabfrage-Entwürfe (23.09.2026)

An der Ausschreibung führt „Preisabfragen“ jetzt zur mandantenbezogenen Entwurfsliste und Anlage. Ein Entwurf enthält einen internen Benutzer als Empfänger, Betreff, Anfragetext, Rückmeldefrist und ausdrücklich ausgewählte Dokumentstände. Die Empfängersuche verwendet die gemeinsame Livesuche; Kandidaten benötigen aktive Mandanten-/Arbeitsbereichsfreigabe und Ausschreibungsleserecht. Namen und E-Mail sind durchsuchbar. Keine festen Rollenstandards oder automatischen Berechtigungen.

Anlage erfordert Ausschreibungs-Schreibrecht und das bestehende HTTP-Recht `tenders.edit`. Für Dokumentauswahl gilt zusätzlich `tenders.documents` ab Lesestufe. Nur sichtbare, nicht entfernte Dokumente derselben Ausschreibung sind auswählbar. Die Anfrage referenziert genau diese Dokument-IDs, ohne sie später automatisch auf neue Versionen umzuhängen. Vorgemerkte Stände sind dadurch gegen Entfernen geschützt. Die Liste zeigt die ausgewählten Dokumentstände nur mit Dokumentleserecht als Downloadlinks.

Signierter Bezug, CSRF, Arbeitsbereichsrevision, aktuelles Empfängerrecht, Versionsprüfung und transaktionaler Schreibbeleg sichern die Anlage. Gleiche Wiederholung erzeugt keinen zweiten Entwurf, andere Nutzdaten ergeben Konflikt. Auditfehler rollen Anfrage und Dokumentverknüpfungen gemeinsam zurück. Die Liste projiziert keine Zugangstoken.

**Teilumfang:** Status ist ausschließlich „Entwurf – nicht versendet“. Kein E-Mail-Versand, keine Benachrichtigung, keine öffentliche Linkfreigabe. Bearbeitung/Stornierung von Entwürfen, mehrere Empfänger/Infoempfänger, Kontakt-Empfänger ohne Benutzerkonto, Antworten, Antwortanhänge, Ergebnisübernahme und Übergang in den Versand bleiben offen. Bestehende Legacy-Anfragen werden nicht über diese neue Entwurfsliste freigegeben. Vollständige Preisabfrage-Endabnahme bleibt ausstehend.

Nachweis: isolierte MariaDB für Empfänger-/Dokumentzuordnung, Rechte, Fristen, Version, Replay, Verwendungsbindung und Rollback. Browser für Livesuche, Anlage, genaue Dokumentauswahl, Status, HTML-Escaping, Wiederholung, Mandantengrenze und Desktop/Mobil. Lokale Migration 042, keine Produktionsbereitstellung.


## Ergänzung: Entwürfe bearbeiten und stornieren (23.09.2026)

Lokale Preisabfrage-Entwürfe lassen sich über die Entwurfsliste bearbeiten oder stornieren. Bearbeitung übernimmt Betreff, Text, Frist, Empfänger und ausgewählte Dokumentstände in das Formular. Empfänger und neue Dokumentauswahl werden erneut gegen aktuelle Rechte geprüft. Hat ein Entwurf Dokumentverknüpfungen, verhindert fehlendes Dokumentleserecht auch ein stilles Entfernen der Auswahl.

Nur lokal belegte Anfragen im Status `draft` ohne Versandprotokoll und ohne Antwortnachrichten sind zugelassen. Die Ausschreibung muss weiterhin bearbeitbar sein. Signierter Entwurfsbezug, CSRF, Arbeitsbereichsrevision und ein Versionswert aus Ausschreibung, Anfrage, Dokumentzuordnung und Änderungsfolge schützen den POST. Auch Änderungen innerhalb derselben Sekunde werden durch die fortlaufenden Änderungsbelege erkannt.

Bearbeitung und Storno protokollieren Benutzer, Operation und Vorher-/Nachher-Daten atomar. Fehler in der Protokollierung setzen Status, Inhalt und Dokumentlinks zurück. Identische Wiederholung verändert den Entwurf nicht erneut. Storno setzt `cancelled`, erhält Anfrage und genaue Dokumentzuordnung; erneute Bearbeitung, Wiedereröffnung und physische Löschung sind nicht freigegeben. Versand-/Antwortvorgänge werden nicht zurückgenommen.

Nachweis: MariaDB prüft Bearbeitung, Storno, Wiederholung, veraltete Formulare, Widerruf, Versand-/Antwortschutz und Audit-Rollback. Browser prüft vorausgefülltes Formular einschließlich Empfänger und Dokumentauswahl, Änderung, Konfliktantwort, Storno und wiederholten POST. Lokale Migration 043. Versand, Antworten/Anhänge, Ergebnisübernahme und sichtbare Historienoberfläche bleiben offen. Keine Produktionsbereitstellung.


## Ergänzung: interne Bereitstellung und Textantworten (23.09.2026)

Lokale Preisabfrage-Entwürfe können über „Intern bereitstellen“ in `internal_open` überführt werden. Dies ist ein interner Arbeitszustand, keine E-Mail-Zustellung. Die Bereitstellung prüft erneut Mandanten-/Empfängerzugang sowie bei vorgemerkten Dokumenten die bestehenden Dokumentleserechte von Bearbeiter und Empfänger. Dokumente werden exakt referenziert; es werden keine Zugriffsrechte erweitert. Der Entwurf ist danach gegen Bearbeitung und Entwurfsstorno gesperrt.

„Antworten ansehen“ zeigt die interne Unterhaltung unter dem aktuellen Ausschreibungsleserecht. Nur der zugeordnete Empfänger mit aktuellem Ausschreibungs-Schreibrecht und bestehendem HTTP-Bearbeitungsrecht kann eine Textantwort anlegen. Namen und Texte werden escaped ausgegeben. Antworten sind append-only; Änderung/Löschung von Antworten ist nicht freigegeben.

Bereitstellung und Antwort sind an signierte Anfrage-/Mandanten-/Arbeitsbereichs- und Versionsbezüge gebunden. Gesprächsstand und Änderungshistorie fließen in die Versionsprüfung ein. Transaktionale Belege verhindern doppelte Antworten und rollen den Geschäftsvorgang bei Protokollierungsfehlern zurück. Ersteller oder andere Benutzer können nicht im Namen des zugeordneten Empfängers antworten.

Nachweis: MariaDB mit getrenntem Ersteller/Empfänger, Dokumentrechtsentzug beim Empfänger, Aktivierungsrollback, Antwortberechtigung, falscher Ausschreibungszuordnung, veraltetem Gespräch, Replay und Antwortrollback. Browser: Entwurf → intern bereitstellen → Textantwort, Klartext-Escaping, Wiederholung ohne Duplikat und Desktop/Mobil. Keine neue Migration; vorhandene Schreib-/Änderungsbelege und Nachrichtentabelle werden genutzt.

Weiter offen: Benachrichtigung/Empfängerposteingang, E-Mail-Versand, öffentliche Rückmeldungen, Antwortanhänge, Ergebnisübernahme sowie Abschluss/Widerruf intern bereitgestellter Anfragen. Ohne Benachrichtigung erfolgt der Einstieg über die Ausschreibungs-Preisabfrageliste. Keine Produktionsbereitstellung.


## Ergänzung: Ergebnis aus interner Antwort übernehmen (23.09.2026)

In einer intern bereitgestellten Anfrage kann ein Benutzer mit aktuellem Ausschreibungs-Schreibrecht eine konkrete Antwort des zugeordneten Empfängers als Ergebnis übernehmen. Formular, Anfrage und Nachrichten-ID sind signiert gebunden. Der aktuelle Gesprächsstand wird vor der Übernahme erneut geprüft; neue Antworten oder andere Änderungen machen ein altes Formular ungültig.

Die Transaktion markiert genau die gewählte Nachricht als Ergebnis und speichert `accepted_message_id`, `accepted_by`, `accepted_at` sowie Status `accepted`. Der Änderungsbeleg enthält den bisherigen Anfragestand und die Ergebniszuordnung samt Prüfsumme des Antworttexts. Antwort anderer Anfrage/anderem Absender, fehlendes Schreibrecht und nachträglicher Austausch eines bereits übernommenen Ergebnisses werden abgewiesen. Identische Übermittlungen bleiben idempotent.

Die abgeschlossene Unterhaltung bleibt lesbar. Ergebnis ist gekennzeichnet; weitere Antworten, Entwurfsbearbeitung und erneute Ergebniswahl sind gesperrt. Die Übernahme verändert weder Angebotskalkulation noch Ausschreibungsstatus und versendet keine Nachricht. Wiedereröffnung/Korrektur und Widerruf sind nicht freigegeben.

Nachweis: isolierte MariaDB prüft Nachrichtenzuordnung, Rechte, veralteten Gesprächsstand, atomaren Rollback einschließlich Ergebnisflag, Replay und Antwortsperre nach Abschluss. Browser prüft Bereitstellung → Antwort → Ergebnisübernahme, Ergebniskennzeichnung, verschwundene Schreibaktionen, gesperrtes altes Antwortformular und wiederholte Übernahme. Bestehende Tabellen reichen aus, keine neue Migration. Antwortanhänge, externe Zustellung, öffentliche Rückmeldungen und Wiedereröffnung bleiben offen; keine Produktivbereitstellung.


## Ergänzung: feste Anhänge an internen Antworten (23.09.2026)

Eine neue Textantwort kann bis zu zehn bereits hochgeladene Dokumentstände derselben Ausschreibung referenzieren. Neue Dateien werden zuerst auf der Dokumentseite hochgeladen und anschließend im Antwortformular ausgewählt; direkter Datei-Upload im Antwortformular ist noch nicht enthalten. Zulässig sind nur aktive Dokumente mit lokalem Uploadbeleg und gültiger Datei samt Prüfsumme. Aktuelle Ausschreibungs-Schreibrechte und Dokumentleserechte bleiben erforderlich.

Antwort, genaue Dokument-IDs, SHA-256 und Änderungsbeleg werden in einer Transaktion gespeichert. Die Zuordnung bleibt unveränderlich und wird in die Gesprächsversion einbezogen. Verwendete Dokumentstände sind gegen Entfernen und weitere Versionierung geschützt. Downloadlinks erscheinen nur unter aktuellem Dokumentleserecht; der Download prüft Mandant und Ausschreibung erneut. Bei Ergebnisübernahme werden auch Dokumentrechte, Dateiintegrität und die gespeicherten Prüfsummen der gewählten Antwort geprüft.

Nachweis: isolierte MariaDB prüft fremde Ausschreibung, Rechteentzug bei Antwort und Ergebnisübernahme, beschädigte Datei, unveränderliche Verwendung, Replay und Audit-Rollback. Browser prüft Auswahl, Antwort, bytegleichen Download und Ergebnisübernahme sowie Desktop/Mobil. Lokale Migration `044_local_tenant_tender_reply_documents.sql`; keine Produktivbereitstellung. Externe Zustellung, öffentlicher Rückmeldeweg, direkter Antwort-Upload und Wiedereröffnung bleiben offen.


## Ergänzung: Dateien direkt mit interner Antwort hochladen (23.09.2026)

Das Antwortformular erlaubt nun zusätzlich die direkte Auswahl neuer Dateien. Vorhandene Dokumentstände und neue Dateien dürfen kombiniert werden; insgesamt maximal zehn Anhänge, neue Dateien maximal 20 MiB einzeln und 32 MiB zusammen. Zusätzlich gelten die im Formular angezeigten PHP-Grenzen. Neue Dateien benötigen aktuelles Dokument-Schreibrecht (`tenders.documents` Stufe 3), bestehende Dokumentstände weiterhin Dokumentleserecht. Die Antwortberechtigung bleibt beim zugeordneten Empfänger mit Ausschreibungs-Schreibrecht.

Neue Dateien verwenden dieselbe Inhaltsprüfung, Namensnormalisierung, zufällige geschützte Ablage und Uploadbelege wie die Dokumentseite. Sie werden als Dokumentgruppe `request` angelegt und fest mit der Antwort verbunden. Dokumente, Uploadbelege, Antwort, Links und Workflowbeleg liegen in einer gemeinsamen Datenbanktransaktion. Bei abgefangenen Fehlern werden zurückgerollte neue Dateien nach Prüfung auf verbliebene Datenbankreferenzen entfernt. Ein unklarer Commit-Ausgang darf keine bereits referenzierte Datei löschen. Wiederholte Übermittlung erzeugt weder zweite Antwort noch zweite Datei; geänderte Dateiinhalte im selben Formular werden abgewiesen.

Nachweise: MariaDB für gemischte Anhänge, Upload-Schreibrechte, Anzahl/Einzel-/Gesamtgröße, ungültigen zweiten Dateityp, Audit-Rollback mit Dateibereinigung, Replay und bytegleichen Download. HTTP-Eingang separat gegen fehlerhafte Arrays, Teilübertragung und vorgetäuschte lokale Dateien geprüft. Browser: direkter Multipart-Upload, bestehender und neuer Anhang, Wiederholung, Download und Ergebnisübernahme; Uploadformular auf Desktop/Mobil geprüft. Keine neue Migration und keine Produktionsbereitstellung. Externe Zustellung, öffentliche Rückmeldungen und Wiedereröffnung bleiben offen.


## Ergänzung: persönlicher Preisabfrage-Posteingang (23.09.2026)

Unter Ausschreibungen → „Meine Preisabfragen“ und über denselben Einstieg an der Preisabfrageliste sind persönlich zugeordnete interne Anfragen erreichbar. Standardansicht ist „Offen“ (`internal_open`); „Ergebnis übernommen“ (`accepted`) zeigt abgeschlossene Vorgänge. Entwürfe, stornierte Anfragen, fremde Empfänger und Anfragen ohne passenden lokalen Schreibbeleg sind ausgeschlossen. Suche umfasst Betreff, Ausschreibung und Unternehmen. Sortierung nach Rückmeldefrist, bei gleicher Frist nach Anfrage-ID; 25 Einträge je Seite.

`TenantTenderInbox` bindet Daten und Zählung an den Mandanten der Ausschreibung, denselben Mandanten/Elternbezug im Schreibbeleg, den aktuellen Empfänger und den gemeinsamen Leserechtefilter. Der Controller nutzt den zentralen Arbeitsmandantenkontext und `tenders.view`; die neue GET-Route `/system/tenders/inbox` ist ausdrücklich als mandantenfähig registriert. Kein Empfängerparameter und keine zusätzliche Rollenfreigabe. Die Liste enthält weder Zugangstoken noch Dokumentinformationen. Der Link öffnet die bestehende Unterhaltung, deren Schreib- und Dokumentrechte weiterhin separat geprüft werden.

MariaDB-Nachweis: Empfänger-/Mandantengrenzen, abweichender Elternbezug, Statusfilter, Rechteentzug, reines Leserecht, maskierte Suchzeichen und Seitennavigation. Browsernachweis: Einstieg, Suche, Unterhaltung, Abschlusswechsel, ungültiger Filter, fremder Mandant und Desktop/Mobil. Keine neue Migration; lokaler Pilot, keine Produktivbereitstellung. Automatische Benachrichtigungen, externe Zustellung, öffentliche Rückmeldungen und Wiedereröffnung bleiben offen. „Offen“ bedeutet bis zur Ergebnisübernahme offen, auch wenn bereits Antworten vorliegen; keine Ungelesen-Markierung.


## Ergänzung: sichtbare Ereignishistorie der Preisabfrage (23.09.2026)

Jede lokal belegte Preisabfrage bietet „Historie“, einschließlich Entwürfen und Stornos. Die Ansicht zeigt Anlage, Bearbeitung, Storno, interne Bereitstellung, Antwort und Ergebnisübernahme mit Zeitpunkt und handelndem Benutzer. Neueste Ereignisse zuerst, bei gleicher Mikrosekunde stabile Reihenfolge anhand der Beleg-ID; 25 Einträge je Seite. Benutzernamen stammen aus dem aktuellen Benutzerstamm, nicht aus einem historischen Namenssnapshot.

`TenantTenderRequestHistory` projiziert ausschließlich Aktion, Zeitpunkt und heutigen Benutzernamen aus bestehenden Schreib-/Änderungsbelegen. Keine Rohdaten, Antworttexte, Dokumentinformationen, Zugangstoken, Formularschlüssel oder Prüfsummen werden ausgegeben. Ausschreibung, Anfrage und Belege müssen denselben Mandanten-/Elternbezug haben. Aktuelles Ausschreibungsleserecht und `tenders.view` genügen; Schreibrechte werden nicht benötigt oder erteilt. Controller und GET-Route `/system/tenders/request-history` verwenden den zentralen Mandantenkontext und ausdrückliche Routenfreigabe.

MariaDB prüft Ereignisreihenfolge, unveränderte Anzahl bei Replay, Stornohistorie, Rechteentzug, reines Leserecht, fremde Mandanten/Eltern, Payload-Ausschluss und Pagination. Browserprüfung umfasst Einstieg nach Ergebnisübernahme, vier Ereignisse, Mandantensperre, ungültige Seite und Desktop/Mobil. Keine neue Migration und keine Produktivbereitstellung. Historische Vorher-/Nachher-Feldvergleiche, automatische Benachrichtigungen, externe Zustellung und Wiedereröffnung bleiben offen.


## Ergänzung: interne Arbeitshinweise auf dem Schreibtisch (23.09.2026)

Der persönliche Schreibtisch zeigt im lokalen Mandantenpilot die Gruppe „Preisabfragen · Antwort ausstehend“. Grundlage sind eigene intern bereitgestellte Anfragen ohne Antwort des zugeordneten Empfängers. Sie erscheinen unabhängig davon, ob die Frist bereits erreicht ist; künftige Fristen werden mit tatsächlichem Datum ausgegeben. Nach eigener Antwort verschwindet der Hinweis, während die Anfrage bis zur Ergebnisübernahme im offenen Posteingang bleibt.

Die Hinweise werden aus dem aktuellen Workflowstand abgeleitet; es gibt keine Benachrichtigungs- oder Gelesen-Tabelle und keine doppelten Einträge durch Aktivierungs-Replay. `TenantTenderInbox::attention()` verwendet dieselben Empfänger-, Mandanten-, Eltern-/Schreibbeleg- und Lesefilter wie der Posteingang. Maximal 20 Hinweise pro Abruf; weitere Vorgänge stehen im Posteingang. `WorkspaceController` prüft zusätzlich `tenders.view`, aktuellen Arbeitsbereich und Pilotmodus. Bei Ladefehlern wird die Teilübersicht als unvollständig markiert. Das Öffnen der Unterhaltung führt weiterhin die dortigen Prüfungen aus.

Keine zusätzlichen Anheft-/Drag-Aktionen für Preisabfragen; bestehende Vorgangsarten behalten diese Funktionen. Keine E-Mail, Push-Zustellung, Ungelesen-Markierung oder automatische Aktualisierung im Hintergrund. Aktualisierung erfolgt beim Laden der Tagesübersicht oder über deren Aktualisieren-Schaltfläche.

Nachweise: MariaDB für Zuordnung, Rechteentzug, Begrenzung und Entfernen nach Antwort bei erhaltenem Posteingangseintrag; Controller für Pilot-/Modulrecht und veralteten Arbeitsbereich; echter HTTP-Ablauf Bereitstellung → Hinweis → Antwort → kein Hinweis. Browserdesign auf 1920/1440/768/390 Pixel einschließlich Zukunftsdatum, Escaping und unveränderter bestehender Aktionen geprüft. Keine neue Migration oder Produktivbereitstellung. Externe Zustellung, öffentliche Rückmeldungen und Wiedereröffnung bleiben offen.


## Ergänzung: Rückmeldungen für Anfrageersteller (23.09.2026)

Der Schreibtisch zeigt dem Ersteller einer intern bereitgestellten Preisabfrage „Preisabfragen · Ergebnisübernahme ausstehend“, sobald mindestens eine Antwort des zugeordneten Empfängers vorliegt. Ersteller ist der Benutzer des unveränderlichen Anlagebelegs, nicht der letzte Bearbeiter. Mehrere Antworten ergeben einen Hinweis je Anfrage. Nach Ergebnisübernahme entfällt er. Bei Ersteller und Empfänger in Personalunion wechselt derselbe Vorgang von „Antwort ausstehend“ zu „Ergebnisübernahme ausstehend“.

Im Posteingang ergänzt „Meine Anfragen mit Antwort“ die vollständige Liste dieser selbst erstellten offenen Vorgänge mit Suche und Seitennavigation. Bestehende Ansichten „Offen“ und „Ergebnis übernommen“ bleiben auf empfangene Anfragen bezogen. Mandant, Eltern-/Schreibbeleg, aktueller Benutzer und Leserecht werden gemeinsam geprüft; fremde Absendernachrichten lösen keinen Ergebnishinweis aus. Angezeigt werden keine Antwortinhalte oder Dokumentdaten. Zum Übernehmen gelten weiterhin die bestehenden Schreib- und Dokumentrechte. Es wird keine ausschließliche Ergebniszuständigkeit des Erstellers eingeführt.

Je Hinweisgruppe werden maximal 20 Vorgänge geladen, der Posteingang bietet 25 pro Seite. MariaDB prüft Ersteller-/Mandantenzuordnung, Rechteentzug, Leserecht, mehrere Antworten, Pagination und Wegfall nach Abschluss. Browser prüft beide Schreibtischgruppen sowie den HTTP-Ablauf Antwort → neue Ansicht → Ergebnisübernahme → kein Hinweis. Keine Migration, E-Mail-/Push-Zustellung oder Produktivbereitstellung.


## Ergänzung: interne Preisabfrage begründet zurückziehen (24.09.2026)

Intern bereitgestellte offene Preisabfragen lassen sich in der Unterhaltung über „Interne Preisabfrage zurückziehen“ abschließen. Voraussetzung sind die bestehenden Ausschreibungs-Schreibrechte und `tenders.edit`; es wird keine feste Rolle oder Erstellerbeschränkung eingeführt. Die Begründung ist Pflicht (1–1.000 Zeichen). Entwürfe behalten ihren eigenen Stornoablauf, bereits übernommene Ergebnisse sind ausgeschlossen. Geschützte Ausschreibungsstände bleiben schreibgesperrt.

Der signierte Anfrage-/Mandanten-/Arbeitsbereichsbezug und die Gesprächsversion sichern den POST. Neue Antworten machen ein altes Rückzugsformular ungültig. Status `withdrawn` und Änderungsbeleg mit Begründung werden atomar gespeichert; Auditfehler rollen den Status zurück. Identische Wiederholung bleibt idempotent, veränderte Begründung mit demselben Formular wird abgewiesen. Aktuelle Schreibrechte gelten auch bei Wiederholung.

Unterhaltung, genaue Anhänge, Dateien und Historie bleiben erhalten und unter den bestehenden Leserechten zugänglich. Rückzugsgrund, Zeitpunkt und heutiger Benutzername erscheinen in der Unterhaltung; die Ereignishistorie zeigt „Intern zurückgezogen“. Weitere Antworten und Ergebnisübernahme sind gesperrt. Aktive Schreibtischhinweise entfallen, Empfänger finden den Vorgang im Posteingang unter „Zurückgezogen“ wieder. Keine Wiedereröffnung, nachträgliche Änderung der Begründung oder physische Löschung.

Nachweise: MariaDB für Pflichtgrund, Rechte-/Mandanten-/Elternbezug, veraltetes Formular, Audit-Rollback, Replay, Erhalt von Antwort/Anhang und geschlossene Schreibwege. Browser prüft Formular, Klartext-Escaping, Signaturmanipulation, Konflikt nach neuer Antwort, Rückzug, alte Antwortformulare und lesenden Posteingang sowie Desktop/Mobil. Bestehende Tabellen genügen, keine neue Migration. Nur lokaler interner Pilot; kein Versandwiderruf für externe Anfragen und keine Produktivbereitstellung.


## Ergänzung: Browserabnahme mit getrennten normalen Benutzern (24.09.2026)

`tests/tenant_tender_multiuser_browser_test.js` prüft den internen Preisabfrageablauf mit drei getrennten Browserkontexten und temporären synthetischen Benutzern: normaler Ersteller, normaler Empfänger und Benutzer mit ausdrücklich gesperrtem Mandantenscope. Ersteller/Empfänger besitzen ausschließlich die erforderlichen globalen Ausschreibungsrechte und gezielte lokale Mandantenrechte, keine Sysadmin-/Superadminrolle.

Erfolgreich geprüft: Ausschreibung/Anfrage anlegen, intern bereitstellen, persönlicher Empfängerposteingang, Ersteller kann nicht als Empfänger antworten, Mandantengrenze, gesperrter Benutzer, direkter Antwortanhang, bytegleicher Download durch Ersteller, Downloadverweigerung für gesperrten Benutzer, Erstelleransicht mit Rückmeldung, Ergebnisübernahme und anschließende Antwortsperre. Die Historie zeigt die beiden unterschiedlichen handelnden Benutzer.

Zusätzliche Sitzungsnachweise: Kopiertes fremdes Formular scheitert mit 419 am CSRF-Schutz; mit eigenem gültigem CSRF-Wert scheitert dessen fremder signierter Benutzerbezug mit 403. Ein bereits geöffnetes Empfängerformular wird nach Rechteentzug in derselben Sitzung sofort gesperrt. Nach Wiederherstellung der Testrechte ist der berechtigte Ablauf möglich.

Der Test legt fehlende globale Rechtedefinitionen ausschließlich im synthetischen Bestand an und bereinigt Vorgänge, Dateien, Konten, Rollen und eigens erzeugte ungenutzte Rechte. Keine Produktivdaten, externen Zustellungen oder realen Benutzer betroffen. Dies ergänzt die Abnahme des internen lokalen Ablaufs; externe Preisabfragen, Ausschreibungsfreigabe/Abgabe und produktiver Rollout sind damit nicht freigegeben.


## Ergänzung: lesende Freigabevorprüfung (24.09.2026)

Die Ausschreibungsdetailseite bietet unter aktuellem Dokumentleserecht „Freigabevorprüfung“. Die Seite kontrolliert finale Dokumentstände anhand Uploadbeleg, Dateizuordnung, Größe und Prüfsumme sowie den Abschluss der Preisabfragen. Fehlende finale Unterlagen, nicht verifizierbare Dateien, offene Anfragen und nicht lokal belegte Altanfragen verhindern ein positives Prüfergebnis. Bei `accepted` müssen Ergebnisnachricht, zugeordneter Absender, Ergebnisflag, Bearbeiter und Übernahmezeit vorhanden sein. Stornierte beziehungsweise zurückgezogene lokale Anfragen gelten als beendet. Geschützte Freigabe-/Abgabestände werden nicht als bereit für einen neuen Vorgang ausgegeben.

`TenantTenderApprovalReadiness` arbeitet rein lesend in einer Transaktion. Maximal 100 finale Dokumente werden geprüft; darüber ist der beabsichtigte Umfang zu klären. `tenders.view`, aktueller Mandantenkontext, Ausschreibungs- und Dokumentleserecht werden benötigt. Die ausdrückliche GET-Route `/system/tenders/approval-check` erteilt keine Freigabe, sperrt keinen Stand und sendet keine Nachricht. Ein positives Ergebnis ist eine Momentaufnahme; beim späteren Freigabevorgang sind alle Voraussetzungen erneut zu prüfen und unveränderliche Belege anzulegen.

Befund zum Bestand: `TenderMailService::sendForApproval()` versendet eine Nachricht und setzt nach erfolgreicher Zustellung `approval`. Daraus ist keine vollständige Genehmigen-/Ablehnen-Entscheidung mehrerer Prüfer ableitbar. Die bestehende Hilfe beschreibt weitergehendes Sollverhalten. Inzwischen fachlich festgelegt: Die Regel wird je Angebot beziehungsweise Ausschreibung ausgewählt, entweder „1 von X“ oder „X von X“. Umsetzung und Nachweise siehe folgende Ergänzung.

Nachweise: MariaDB prüft fehlende/korrekte/geänderte finale Dateien, offene Anfragen, unbelegte Legacy-Abschlüsse, fehlende Ergebnisantwort, Rechte, Mandantengrenze und unveränderten Workflow. Browser prüft Einstieg, Blocker, finalen Upload, positives Prüfergebnis und Desktop/Mobil. Keine neue Migration, keine echte Freigabeentscheidung und keine Produktivbereitstellung.


## Ergänzung: Freigaberegel je Ausschreibung (24.09.2026)

Unter „Ausschreibung → Freigabe“ werden berechtigte Prüfer per Livesuche und die Regel für die jeweilige Runde ausgewählt. `any` / **1 von X**: Erste Zustimmung erteilt die Freigabe; erst die letzte Ablehnung aller Prüfer lehnt ab. `all` / **X von X**: Alle müssen zustimmen; die erste Ablehnung beendet die Runde. Weitere offene Entscheidungen werden dann „Nicht mehr erforderlich“. Ablehnungen benötigen eine Begründung. Nach Ablehnung wird der frühere bearbeitbare Status wiederhergestellt; eine neue Runde darf eine neue Regel und Prüferliste haben. Frühere Runden bleiben gespeichert.

`TenantTenderApproval` bindet die Runde an den Mandanten, die Ausschreibung, ausgewählte Benutzer, den fachlichen Stand, abgeschlossene Preisabfragen und ein Manifest der finalen Dokumentversionen mit Prüfsummen. Start und Entscheidung sind transaktional, gegen veraltete Formulare und abweichende Wiederholungen geschützt. Aktuelle Rechte und Dateiintegrität werden erneut geprüft. Während einer offenen oder erteilten Freigabe bleiben Bearbeitung und Dokumentänderungen gesperrt. Eine erteilte interne Freigabe hält den technischen Status `approval`; sie setzt ausdrücklich keinen Abgabe-/Versandstatus.

Lokale Migration `046_local_tenant_tender_approvals.sql`: Tabellen `tenant_tender_approvals`, `tenant_tender_approval_decisions` und Scope `tenders.approval`, ohne automatische Rollen- oder Benutzerfreigaben. Start: Ausschreibungs-Schreibrecht und global `tenders.edit`. Entscheidung: ausgewählter Prüfer mit `tenders.approval` Stufe 3, Ausschreibungs-/Dokumentleserecht und global `tenders.view`; kein pauschales Ausschreibungs-Schreibrecht erforderlich. Ansicht-als-/Impersonationssitzungen dürfen keine Freigaben verändern.

Nachweise: MariaDB prüft beide Mehrprüferregeln einschließlich früher Zustimmung/Ablehnung, neue Runde nach Ablehnung, Berechtigungsentzug, Mandantengrenzen, geänderte Dateien, veraltete Formulare, Wiederholungen, Rollback sowie Bearbeitungs-/Dokumentsperren. Der lokale Browsertest prüft Livesuche, Auswahl, CSRF, Fremdmandant, Start, unveränderliche Regel, Zustimmung und Desktop/Mobil. Angebotsfreigaben mit bestehenden `any`/`all`-Regeln ebenfalls regressionsgeprüft; deren Bezeichnungen und Anzeige der gespeicherten Regel vereinheitlicht.

Weiter offen: produktiver Rollout, Prüferbenachrichtigungen, externe Ausschreibungsabgabe und deren Fachabnahme. Keine externe Nachricht wurde versendet.


## Mehrbenutzer-Abnahme der Freigaben (24.09.2026)

`tests/tenant_tender_multiuser_browser_test.js` prüft nun zusätzlich zwei Freigaberunden mit getrennten Sitzungen normaler Benutzer ohne Administratorrolle. Beide Prüfer werden per Livesuche ausgewählt. „X von X“ bleibt nach der ersten Zustimmung offen; eine begründete Ablehnung des zweiten Prüfers beendet die Runde. Anschließend startet der Ersteller „1 von X“: Die Zustimmung des zweiten Prüfers genügt, die erste Entscheidung wird als nicht mehr erforderlich angezeigt. Die interne Freigabe bewirkt keine externe Einreichung.

Der zweite Prüfer besitzt während dieser Schritte nur Stufe 2 für Ausschreibungen und Dokumente, aber ausdrücklich Stufe 3 für Ausschreibungsfreigaben. Er kann entscheiden, jedoch keine neue Runde starten. Die normalen globalen Ausschreibungsrechte bleiben im Test vorhanden. Zusätzlich nachgewiesen: Fremdmandant und gesperrter Benutzer 403, fremde Sitzung 419, fremder signierter Benutzerbezug trotz eigenem CSRF 403, veraltete Entscheidung 409, fehlende Ablehnungsbegründung 422, Entzug des Freigaberechts bei geöffnetem Formular 403. Eine identische Wiederholung der abgeschlossenen Ablehnung verändert die folgende Runde nicht.

Der vollständige lokale Mehrbenutzertest einschließlich Preisabfrage, Antwortdatei, Ergebnisübernahme und Freigaben ist erfolgreich. Temporäre Rollenrechte, Konten, Vorgänge, Runden und Dateien werden bereinigt. Keine zusätzliche Laufzeitänderung, Migration, Produktivbereitstellung oder externe Nachricht.


### 24.09.2026 – Sichtbarer Freigabeverlauf für Ausschreibungen

Unter „Ausschreibung → Freigabe“ zeigt der Abschnitt „Freigabeverlauf“ die aktuelle und frühere Runden, neueste zuerst. Jede Runde lässt sich aufklappen: gespeicherte Regel (1 von X / X von X), Ergebnis, Anfordernder, Beginn/Abschluss, ausgewählte Prüfer, einzelne Entscheidungen, Begründungen und Entscheidungszeitpunkte. Benutzernamen entsprechen dem heutigen Benutzerbestand. Nach Ablehnung und erneuter Vorlage bleiben die getrennten Runden sichtbar.

`TenantTenderApprovalHistory` liefert eine rein lesende Projektion mit zehn Runden je Seite. Aktuelle Ausschreibungs- und Dokumentleserechte sowie der Mandanten-/Ausschreibungsbezug werden auch für ältere Runden geprüft; ein Entscheidungsrecht ist zum Lesen nicht notwendig. Anfragekennungen, interne Prüfsummen und Dokumentmanifeste werden nicht ausgegeben. Der Verlauf verändert keine Freigabe und ersetzt keinen externen Abgabenachweis.

MariaDB-Regression deckt Reihenfolge, frühere Regeln/Entscheidungen/Zeitpunkte, Mandanten-/Objektgrenzen, Rechteentzug, Ausschluss technischer Daten, Seitengrenzen und unveränderten Workflow ab. Der Mehrbenutzer-Browsertest öffnet die frühere abgelehnte Runde nach erfolgreicher neuer Freigabe und prüft Benutzer, Begründung, Zeitangaben sowie Desktop/Mobil. Keine neue Migration oder Berechtigungsvergabe; lokale Webkopie aktualisiert. Keine Produktivbereitstellung.


### 24.09.2026 – Meine Freigaben für Ausschreibungen

Die Ausschreibungsübersicht und die Freigabeseite bieten „Meine Freigaben“ (`/system/tenders/approvals`). Angezeigt werden persönlich zugewiesene, noch offene Entscheidungen der neuesten offenen Runde im aktiven Mandanten. Voraussetzung sind aktuelle Mandantenmitgliedschaft, Ausschreibungs-/Dokumentleserecht, Freigaberecht Stufe 3 sowie global `tenders.view`. Entzogene Dokument- oder Freigaberechte entfernen die Einträge auch aus Trefferzahl und Suche. Bereits abgegebene Entscheidungen und abgeschlossene Runden erscheinen nicht mehr.

Suche nach Ausschreibung/Unternehmen, 25 Treffer je Seite, Sortierung nach Einreichfrist (ohne Frist zuletzt). Der Link öffnet den bestehenden Freigabevorgang mit Dokumentzugriff und Verlauf; dort werden Rechte und Stand erneut geprüft. Keine Nachrichten, Lesebestätigungen oder Statusänderungen beim Öffnen der Übersicht. Keine neue Migration oder Rollenvergabe.

Nachweise: MariaDB prüft persönliche Zuordnung, Mandantengrenzen, aktuelle Rechte, offene Zustände, wörtliche Suchzeichen, Seitengrenzen und rein lesendes Verhalten. Mehrbenutzer-Browserprüfung deckt Einstieg, Öffnen der eigenen Entscheidung, Rechteentzug, Verschwinden abgeschlossener Entscheidungen sowie Desktop/Mobil ab. Lokale Webkopie aktualisiert; kein Produktivrollout.


## 24.09.2026 – Freigabehinweise im Schreibtisch

Offene persönliche Ausschreibungsentscheidungen sind jetzt in „Heute dran“ eingebunden. `TenantTenderApprovalInbox::attention()` verwendet die bestehende berechtigte Freigabeübersicht, begrenzt auf 20 Hinweise. Aktueller Arbeitsbereich, globales Ausschreibungsleserecht und lokaler Mandantenpilot bleiben Voraussetzung. Hinweise tragen die Regel, Einreichfrist und den direkten Link zum Freigabevorgang. Abgegebene Entscheidungen oder entzogene Rechte verschwinden bei erneuter Abfrage.

Nachweise: MariaDB prüft Empfängerbindung, Obergrenze/Mehranzeige und Rechteentzug. Der Mehrbenutzer-Browsertest ruft die echte lokale Schreibtisch-API vor und nach Entzug sowie abgeschlossener Freigabe ab. Die isolierte Frontendregression prüft eine eigene Gruppe, zukünftige/fehlende/überfällige Fristen, keine doppelten Einträge, HTML-Escaping, fehlende Anheft-/Drag-Aktionen und vier Bildschirmbreiten. Keine zusätzliche Migration oder externe Nachricht.


### 25.09.2026 – Paket der freigegebenen Ausschreibungsunterlagen

Nach erteilter interner Freigabe steht unter „Ausschreibung → Freigabe“ der Link „Freigegebene Unterlagen herunterladen“ zur Verfügung. Die GET-Route `/system/tenders/approval-package?id=<Ausschreibung>&tenant=<Mandant>&round=<Runde>` liefert ein ZIP mit den finalen Dokumenten der aktuellen genehmigten Runde. Der Dateiname enthält Ausschreibungs- und Runden-ID; die enthaltenen Dateien tragen Dokument-ID und ursprünglichen Dateinamen, sodass gleiche Dateinamen nichts überschreiben.

Vor Erstellung werden aktuelle Ausschreibungs-/Dokumentleserechte, Mandanten- und Rundenbezug, Genehmigungsstatus, gesperrter Ausschreibungsstatus sowie der gespeicherte fachliche Fingerabdruck und das Dokumentmanifest erneut geprüft. Offene, abgelehnte oder alte Runden sind kein gültiger Freigabedownload. Veränderte Dateien, Metadaten oder fachliche Inhalte verhindern das gesamte Paket. Die bestehenden ZIP-Grenzen gelten: maximal 100 Dateien und insgesamt 32 MiB unkomprimierte Dokumente. ZIP-Erstellung und Validierung erfolgen innerhalb einer gemeinsamen Transaktion; temporäre Dateien werden auch bei Fehlern entfernt.

Es gelten dieselben Leserechte wie beim vorhandenen Dokumentdownload; Freigabe- oder Schreibrechte werden zum Herunterladen nicht zusätzlich verlangt. Das Paket enthält nur finale Dokumente, keine internen Freigabebegründungen, Benutzerlisten oder technischen Manifeste. Der Download erteilt keine neue Freigabe, verändert keinen Status und bestätigt weder Versand noch Einreichung.

MariaDB-Prüfung: bytegleiche freigegebene Datei im ZIP, Runden-/Mandanten-/Objektgrenzen, entzogene Dokumentrechte, reine Leser, offene/abgelehnte Runden, manipuliertes Manifest, veränderter fachlicher Stand und Dateiintegrität, unveränderter Workflow sowie Transaktionsbesitz. Mehrbenutzer-Browserprüfung: Download durch berechtigten Leser, ZIP-/Attachment-Header, gesperrter Benutzer, Fremdmandant und ungültige Runde. Keine neue Migration oder Produktivbereitstellung; externer Versand/Abgabenachweis bleibt separat offen.

## 28.09.2026 – Dokumentation einer extern erfolgten Abgabe

Nach erteilter interner Freigabe kann ein ausdrücklich berechtigter Benutzer auf derselben Seite eine bereits außerhalb von WeConnect erfolgte Einreichung dokumentieren. Erfasst werden Abgabeweg (Portal, E-Mail oder sonstiger Weg), Ziel, externer Nachweis beziehungsweise Referenz, tatsächlicher Zeitpunkt und eine optionale interne Notiz. Die Oberfläche weist ausdrücklich darauf hin, dass sie keine Dateien versendet und keine Portalübertragung ausführt.

`TenantTenderSubmission` verlangt global `tenders.edit`, Mandanten-Schreibrecht für Ausschreibungen, Dokumentleserecht und den neuen Scope `tenders.submission` auf Stufe 3. Die lokale Migration `047_local_tenant_tender_submissions.sql` legt den unveränderlichen Nachweis und den neuen administrierbaren Scope an; vorhandene Rollen oder Benutzer erhalten keine automatische Freigabe. Ansicht-als- und Impersonationssitzungen bleiben schreibgeschützt.

Vor Speicherung werden die aktuelle genehmigte Runde, der noch nicht abgegebene Status, der signierte Arbeitsbereich, der freigegebene fachliche Fingerabdruck, das Dokumentmanifest und die Dateien erneut geprüft. Der erzeugte freigegebene ZIP-Stand wird mit SHA-256 am Nachweis festgehalten. Erst die atomare Speicherung des Nachweises setzt die Ausschreibung auf `submitted`. Scheitert Nachweis oder Statuswechsel, bleibt der vorherige Freigabestand vollständig erhalten. Identische Formularwiederholungen sind wirkungslos; abweichende Wiederverwendung wird abgewiesen.

Der gespeicherte Nachweis ist mit aktuellem Ausschreibungs- und Dokumentleserecht sichtbar. Er enthält Bearbeiter, Kanal, Ziel, externe Referenz, Abgabezeitpunkt und Notiz. Freigabepaket, Freigabeverlauf und Abgabenachweis bleiben nach dem Statuswechsel lesbar; Bearbeitung und Upload bleiben gesperrt. Eine automatische E-Mail-, Portal- oder Microsoft-Übertragung und eine technische Bestätigung des Fremdsystems sind weiterhin separate Integrationen.

Nachweise: MariaDB prüft ausdrückliche Rechte, Runden-/Mandantenbindung, Eingabe- und Zeitgrenzen, atomaren Rollback, Wiederholungsschutz, Statussperre, erhaltenen Paketdownload und Leserechte. Der Mehrbenutzer-Browsertest prüft fremde Benutzerbindung, reinen Prüfer, Speicherung und Anzeige, Statuswechsel, Paketdownload nach Abgabe sowie Desktop/Mobil. Keine externe Nachricht oder Produktivbereitstellung.

## 28.09.2026 – Ausschreibungsergebnis nach dokumentierter Abgabe

Eine Ausschreibung im belegten Status `submitted` kann unter Ausschreibung → Freigabe verbindlich als **Gewonnen** oder **Verloren** abgeschlossen werden. Erfasst werden externer Nachweis beziehungsweise Referenz, tatsächlicher Entscheidungszeitpunkt, optionale interne Notiz und bei „Verloren“ zwingend eine Begründung. Der Abschluss setzt den Fachstatus atomar auf `won` oder `lost`; diese Statuswerte können im Mandantenformular nicht manuell umgangen werden.

`TenantTenderResult` verlangt global `tenders.edit`, Mandanten-Schreibrecht für Ausschreibungen, Dokumentleserecht und den neuen Scope `tenders.result` auf Stufe 3. Die lokale Migration `048_local_tenant_tender_results.sql` speichert den unveränderlichen Ergebnisbeleg mit Mandant, Ausschreibung, dokumentierter Abgabe, Benutzer und Wiederholungsschutz. Bestehende Rollen oder Benutzer erhalten keine automatische Freigabe. Lesen des Belegs folgt den aktuellen Ausschreibungs- und Dokumentleserechten.

Vor Speicherung werden Status, signierter Arbeitsbereich, dokumentierte Abgabe, zugehörige genehmigte Runde, fachlicher Freigabestand, Dokumentmanifest und jede finale Datei erneut geprüft. Die bei der Abgabe gespeicherte ZIP-Prüfsumme bleibt der Nachweis des damals erzeugten Containers; die erneute Prüfung verwendet das fachliche Manifest und die einzelnen Dateiprüfsummen, da neu erzeugte ZIP-Container abweichende Archivmetadaten enthalten können. Ergebnisbeleg und Statuswechsel werden gemeinsam zurückgerollt, wenn ein Teil fehlschlägt.

Abgabe-, Ergebnis- und Freigabebelege sowie das freigegebene Paket bleiben nach Abschluss lesbar. Bearbeitung, Preisabfragen, Uploads und ein erneuter Ergebnisabschluss sind gesperrt. Fachliche Korrektur oder Widerruf eines falsch dokumentierten Ergebnisses bleiben vor einer Produktivaktivierung separat festzulegen.

Nachweise: isolierte MariaDB prüft ausdrückliche Rechte, Abgabe-/Mandantenbindung, Pflichtbegründung, Zeitgrenzen, atomaren Rollback, Wiederholungsschutz, geschützten Endstatus und erhaltenen Paketdownload. Der Mehrbenutzer-Browsertest prüft fremde Benutzerbindung, reinen Prüfer, Ergebnisabschluss, veränderte Wiederholung, Anzeige und Status sowie Desktop/Mobil. Keine externe Nachricht oder Produktivbereitstellung.

## 28.09.2026 – Begründete Korrektur von Ergebnis und Abgabe

Falsch dokumentierte Ergebnisse und Abgaben werden nicht überschrieben oder gelöscht. Ein Ergebnis kann unter dem eigenen Scope `tenders.result.correction` mit Pflichtbegründung zurückgenommen werden. Der Status kehrt atomar von `won` beziehungsweise `lost` zu `submitted` zurück; danach kann ein neuer Ergebnisbeleg angelegt werden. Eine Abgabe kann unter `tenders.submission.correction` erst zurückgenommen werden, wenn kein aktives Ergebnis mehr besteht. Der Status kehrt dann zu `approval` zurück und eine neue Abgabe kann zur unveränderten genehmigten Runde dokumentiert werden.

Die lokale Migration `049_local_tenant_tender_corrections.sql` legt `tenant_tender_result_withdrawals` und `tenant_tender_submission_withdrawals` an. Die bisherigen Eindeutigkeiten je Ausschreibung werden durch normale Fremdschlüsselindizes ersetzt, damit nach einer belegten Rücknahme ein neuer Datensatz entstehen kann. Gleichzeitig verhindern Ausschreibungssperre, Elternzeilensperre, aktueller Fachstatus und der jeweils aktive, noch nicht zurückgenommene Nachweis parallele Doppelbuchungen. Alle früheren Nachweise bleiben append-only erhalten.

Beide Korrekturrechte benötigen Stufe 3, global `tenders.edit`, Ausschreibungs-Schreibrecht und Dokumentleserecht. Es gibt keine automatische Rollenvergabe. Signierter Benutzer-, Mandanten-, Arbeitsbereichs- und Datensatzbezug, aktuelle Freigabeversion, Pflichtgrund und Wiederholungsschlüssel sichern die Formulare. Das Ergebnis muss vor der Abgabe zurückgenommen werden. Ansicht-als- und Impersonationssitzungen bleiben schreibgeschützt.

Die Freigabeseite zeigt aktive Belege getrennt vom Korrekturverlauf. Der Verlauf enthält zurückgenommenen Typ, ursprünglichen Nachweis, Begründung, Zeitpunkt und handelnden Benutzer, jedoch keine Formularschlüssel, Payload-Hashes oder Dokumentmanifeste. Lesen folgt weiterhin den Ausschreibungs- und Dokumentleserechten; ein Korrekturrecht ist dafür nicht erforderlich. Das freigegebene Paket bleibt während und nach dem gesamten Korrekturzyklus verfügbar.

Nachweise: MariaDB prüft Pflichtgrund, getrennte Rechte, Mandantenbindung, Reihenfolge, Audit-Rollback, unveränderte Wiederholung, abweichende Wiederholung, Ergebnisrücknahme, Abgaberücknahme, Ersatzabgabe, korrigiertes Ergebnis und erhaltenes Paket. Der Mehrbenutzer-Browsertest prüft fremde Benutzer, reine Leser, beide Rücknahmeformulare, erneute Anlage bis zum korrigierten Status `lost`, Korrekturverlauf und responsive Darstellung bei 1440/390 Pixel. Keine Produktivbereitstellung.

## 28.09.2026 – Unveränderliches Abschlussarchiv je Ergebnis

Nach einem aktiven Ergebnis `won` oder `lost` kann ein ausdrücklich berechtigter Benutzer unter Ausschreibung → Freigabe ein Abschlussarchiv erzeugen. Das ZIP enthält das erneut verifizierte Paket der finalen Unterlagen, einen maschinenlesbaren JSON-Nachweis und eine lesbare Textzusammenfassung. Der Nachweis bindet Ausschreibung, Mandant, Freigaberunde samt Entscheidungen, dokumentierte Abgabe, Ergebnis, Paketprüfsumme und den bis dahin vorhandenen Korrekturverlauf. Technische Formularschlüssel, Payload-Hashes und das interne Freigabe-Dokumentmanifest werden nicht ausgegeben.

`TenantTenderArchive` verlangt für die Erstellung den neuen Scope `tenders.archive` auf Stufe 3, global `tenders.edit`, Ausschreibungs-Schreibrecht und Dokumentleserecht. Migration `050_local_tenant_tender_archives.sql` legt die Metadaten- und Integritätstabelle an; Rechte werden keiner Rolle automatisch erteilt. Lesen und Herunterladen folgen den aktuellen Ausschreibungs- und Dokumentleserechten, ohne das Erstellungsrecht zu verlangen. Die neue GET-Route `/system/tenders/archive-download` ist mandantenfähig registriert.

Je Ergebnisdatensatz ist genau ein Archiv zulässig. Datei und Datenbankbeleg werden gemeinsam transaktional angelegt; ein fehlgeschlagener Datenbankeintrag entfernt die noch nicht referenzierte Datei. Gespeichert wird unter `storage/tender_archives/JJJJ/MM/<Ausschreibung>/<Zufallsname>.zip` mit SHA-256, Größe und Dateirechten 0440. Downloads prüfen Pfad, Symlinks, Größe, ZIP-Kennung und Prüfsumme erneut. Wird ein Ergebnis später begründet zurückgenommen, bleibt sein Archiv unverändert abrufbar und erscheint als durch Korrektur ersetzt. Für das neue aktive Ergebnis kann eine weitere Archivversion entstehen.

Nachweise: MariaDB prüft ausdrückliche Rechte, Mandanten-/Ergebnisbindung, vollständige ZIP-Inhalte, Ausschluss interner Wiederholungsdaten, atomaren Rollback samt Dateibereinigung, Replay, Einmaligkeit je Ergebnis, Manipulationserkennung, Leserrechte und zwei erhaltene Archivversionen nach Korrektur. Die Mehrbenutzer-Browserabnahme prüft Ersteller, reinen Leser, fremden Benutzer-/Mandantenbezug, ZIP-Download und responsive Darstellung bei 1440/390 Pixel. Keine externe Übertragung oder Produktivbereitstellung.

## 28.09.2026 – Mandanteneigene Einreichung per E-Mail

Eine genehmigte, noch nicht abgegebene Ausschreibung kann über `/system/tenders/delivery` als freigegebenes ZIP-Paket an einen aktiven Ansprechpartner des zugeordneten Unternehmens gesendet werden. Die Empfängerauswahl verwendet die gemeinsame Kontakt-Livesuche; freie oder fremde Adressen werden nicht akzeptiert. Vor dem Transport werden Arbeitsmandant, Rechte, Ausschreibung, Unternehmen, Ansprechpartner, genehmigte Runde, fachlicher Freigabestand, Dokumentmanifest und jede finale Datei erneut geprüft.

`TenantTenderDelivery` verwendet ausschließlich `TenantMailDelivery` und damit Absender, Antwortadresse, Archiv-BCC und SMTP/PHP-Transport des aktiven Mandanten. Es gibt keinen Rückfall auf globale Mail- oder Microsoft-Konten. Der Scope `tenders.delivery` auf Stufe 3, global `tenders.edit`, Ausschreibungs-Schreibrecht und Dokumentleserecht sind erforderlich. Migration `051_local_tenant_tender_deliveries.sql` legt das dauerhafte Versandprotokoll an; vorhandene Rollen und Benutzer erhalten keine automatische Freigabe.

Der Versandversuch wird vor jedem externen I/O als `sending` festgehalten. Erst ein bestätigter Transport erzeugt atomar einen Abgabenachweis mit Kanal E-Mail, Empfänger, Versandreferenz und SHA-256 des gesendeten Pakets und setzt `submitted`. Identische Formularwiederholungen senden nicht erneut. Bei Transportausnahme oder Fehler nach möglicher Annahme bleibt der Versuch `uncertain`; neue Versuche sind gesperrt. Eine automatische Wiederholung findet nicht statt.

Die getrennte Berechtigung `tenders.delivery.reconcile` erlaubt nach externer Prüfung die begründungspflichtige Festlegung „versendet“ oder „nicht versendet“. „Versendet“ erzeugt den Abgabenachweis ohne erneuten Transport; „nicht versendet“ hält die Klärung fest und gibt einen neuen, ausdrücklich ausgelösten Versuch frei. Hängende `sending`-Versuche werden erst nach 15 Minuten klärbar. Rücknahmen eines erzeugten Abgabenachweises bleiben über den bestehenden Korrekturablauf möglich; der Versandbeleg bleibt erhalten.

Nachweise: MariaDB mit reinem In-Memory-Transport prüft Mandantenabsender, Empfänger-/Unternehmensbindung, exakt freigegebenes ZIP, deaktivierte Maileinstellungen, Speicherung vor Transport, automatischen Abgabenachweis, Replay, ungewissen Ausgang, Wiederholungssperre, Rollback der Klärung, beide Klärungsergebnisse und frischen Versand nach bestätigt fehlgeschlagenem Versuch. Der Mehrbenutzer-Browser prüft Route, fremden Mandanten, reinen Leser, Kontakt-Livesuche, signierte Benutzerbindung, lokale Echtversandsperre und responsive Darstellung bei 1440/390 Pixel. Es wurde keine reale Nachricht versendet und keine Produktivbereitstellung vorgenommen.

## 28.09.2026 – Widerrufbarer Kundenlink zum freigegebenen Paket

Unter Ausschreibung → Freigabe → Kundenlinks kann ein ausdrücklich berechtigter Benutzer einen aktiven Ansprechpartner des zugeordneten gemeinsamen Unternehmens und eine Laufzeit von 7 bis 90 Tagen wählen. `TenantTenderPublicLink` prüft Arbeitsmandant, Schreib- und Dokumentrechte, aktuellen genehmigten Freigabestand, Kontaktzugehörigkeit und E-Mail-Adresse erneut. Der Scope `tenders.public_link` benötigt Stufe 3; vorhandene Rollen und Benutzer erhalten durch Migration `052_local_tenant_tender_public_links.sql` keine automatische Freigabe.

Für jeden Link wird eine eigene unveränderliche Kopie des genehmigten ZIP-Pakets unter `storage/tender_public_packages/JJJJ/MM/<Ausschreibung>/` mit Dateirechten 0440 gespeichert. Tabelle und Datei halten Größe und SHA-256 fest; der öffentliche Download prüft Pfad, Symlinks, Größe, ZIP-Kennung und Inhalt erneut. Änderungen am späteren Quelldokument können den bereits freigegebenen Kundenstand damit nicht verändern.

Das zufällige 256-Bit-Token wird nur einmal nach der Anlage angezeigt. In `tenant_tender_public_links` steht ausschließlich sein SHA-256-Hash. Der versandte URL trägt das Geheimnis im Fragment `#token=…`; Fragmente werden bei einem HTTP-Aufruf nicht an Webserver oder Proxy übertragen. Die öffentliche Seite entfernt das Fragment sofort aus der Browserhistorie und tauscht das Token per POST gegen eine 30 Minuten gültige, sitzungsgebundene Downloadfreigabe. Seiten- und Download-URL enthalten damit kein Bearer-Token in protokollierbaren Querystrings. Der Zugriff verlangt zusätzlich aktive Mandanten- und Arbeitsbereichsfreigabe, die gespeicherte Einstiegsdomain, eine weiterhin genehmigte Runde, noch nicht erreichten Ablauf und fehlenden Widerruf. Seite, Austausch und Download senden `no-store`, `no-referrer`, `noindex` und `nosniff` für die ZIP-Ausgabe. Ungültige, fremde, abgelaufene oder widerrufene Zugangsdaten liefern neutralen Fehlertext.

`tenant_tender_public_link_accesses` protokolliert Seitenaufruf beziehungsweise Download, Zeitpunkt und ein aus IP/Browserkennung mit dem Token-Hash abgeleitetes pseudonymisiertes Merkmal. Rohe IP-Adresse und Browserkennung werden nicht gespeichert. Die interne Historie zeigt Empfänger-Snapshot, Freigaberunde, Paketprüfsumme, Ablauf, Zugriffsanzahl, letzten Zugriff und einen begründungspflichtigen Widerruf. Der geheime Link kann aus der Historie nicht rekonstruiert werden.

Nachweise: MariaDB prüft explizites Recht, Mandanten-/Domain-/Unternehmens-/Kontaktbindung, Einmal-Token, Rollback mit Dateibereinigung, Replay, Ablauf, Paketmanipulation, Zugriffsnachweis und Widerruf. Der Mehrbenutzer-Browser prüft fremden Mandanten, reinen Leser, Kontakt-Livesuche, Benutzerbindung, anonymen Seitenaufruf, bytegültigen ZIP-Download, Sicherheitsheader, Einmalanzeige, Zugriffsanzahl, Widerruf und responsive Darstellung bei 1440/390 Pixel. Die unsicheren Legacy-Routen `/tender/final-documents` und `/tender/final-document` bleiben im Mandantenpilot gesperrt. Keine Produktivbereitstellung oder externe Nachricht.

## 30.09.2026 – Produktionsschema kontrolliert vorbereitet

Die bisher getrennten lokalen Schemabausteine wurden als eine reproduzierbare Stagingreferenz zusammengeführt. Sie umfasst die Mandantenbindung von `tenders` und 17 Tabellen für Audit, Dokumente, Preisabfragen, Freigabe, Abgabe, Ergebnis, Korrektur, Archiv, Versand und Kundenlink. Die 17 Tabellen besitzen auf MariaDB 10.11 geprüfte Struktursignaturen.

Die Referenz übernimmt keine Altzeile und aktiviert kein Recht. Vorhandene Ausschreibungen behalten bei der reinen Schemaanlage zunächst `tenant_id=NULL`; sämtliche Workflowtabellen beginnen leer. Die in älteren Pilotdateien enthaltenen Scope-Aktivierungen wurden entfernt. Unternehmen, Ansprechpartner, Adressen und Beziehungen bleiben gemeinsam. `customer_id` verweist auf `customers(id)`; ein optionales Profil in `customer_tenant_relations` ist keine Zugangsvoraussetzung. `tenant_id` trennt ausschließlich den operativen Ausschreibungsvorgang.

`TenantTenderRolloutCheck` und `tools/check-tenant-tender-rollout.php` prüfen ausschließlich lesend vier Grundlagen an `tenders`, die 17 Tabellensignaturen, vorhandene Migrationsnachweise, alle erforderlichen Schlüsseltypen, gemeinsame Kundenreferenzen und getrennte Aktivierungszähler. Der isolierte MariaDB-Test belegt Bestandsschutz, gemeinsame Unternehmen ohne Pflicht-Zusatzprofil, Fremdmandantensperren, leere Workflowstarts, unveränderte Rechte, Wiederholbarkeit und Drift-Erkennung.

Der produktive Nur-Lese-Abgleich vom 30.09.2026 bestätigt 120 Ausschreibungen und 120 gültige gemeinsame Kundenreferenzen; es gibt keine verwaiste `customer_id`. Alle sieben Abhängigkeitstabellen, Engines und Schlüsseltypen passen. Noch nicht vorhanden sind `tenders.tenant_id`, der eindeutige Schlüssel `(tenant_id,id)`, die Fremdschlüssel zu `app_tenants` und `customers` sowie alle 17 Workflowtabellen. Ausschreibungs-Scopes und bereite Workspaces stehen weiterhin auf 0. Bericht: `../private/tenant-tender-rollout-20260930-0700/check-shared-correct.json`, SHA-256 `b221c61ce8a6045a78b34ad098fc4893ac539b01ac4db38b7eb53e843e5cc601`. Keine Fach- oder Schemadaten wurden geändert.

Die anschließende, bestätigungspflichtige Strukturinstallation wurde nach einer frischen Vorschau ausgeführt. Zu diesem Zeitpunkt waren 121 Ausschreibungen vorhanden; alle 121 Kundenreferenzen waren gültig. 20 SQL-Anweisungen ergänzten die vier Ausschreibungsgrundlagen und 17 Workflowtabellen. Der Installer und der unabhängige Prüfer bestätigen 17/17 Sollsignaturen, einen passenden Migrationsnachweis und den unveränderten SHA-256-Fingerabdruck `d36da1120596eb1542cb22dd2c14575bc062eabb24294cefae46b8b344ae9103` aller bisherigen Ausschreibungsfelder. Alle 121 Altzeilen bleiben `tenant_id=NULL`; sämtliche Workflow-, Rechte- und Arbeitsbereichszähler bleiben 0. Der Wiederholungsschutz lehnt eine zweite Installation ab.

Private Sicherungs- und Prüfnachweise: `../private/tenant-tender-schema-20260930-052834-c6bbe1/` und `../private/tenant-tender-schema-deploy-20260930-0725/`; SHA-256 des Deployment-Manifests `b2da84ff231b3b9996388192d33fe502b1a1fb73f59e75673420033f3798a0bf`. Die Struktur ist damit produktiv vorhanden. Fachliche Wenzel-Zuordnung, Rollen-/Benutzerrechte und Arbeitsbereichsaktivierung sind noch offen und wurden nicht vorweggenommen.

## 30.09.2026 – Historische Wenzel-Zuordnung getrennt abgesichert

Für die ausdrücklich Wenzel zugeordnete operative Historie liegt ein eigener Vorschau-/Ausführungslauf vor. Er setzt ausschließlich `tenders.tenant_id` bislang unzugeordneter Ausschreibungen. Gemeinsame Unternehmen, Ansprechpartner, Adressen und Beziehungen sowie alle übrigen Ausschreibungsfelder bleiben unverändert. Vorhandene Fremdmandantenzuordnungen werden nicht überschrieben, sondern sperren den gesamten Lauf.

Voraussetzungen sind der eindeutige primäre Mandant Wenzel, 17/17 passende Workflowtabellen, vollständige gemeinsame Kundenreferenzen und jeweils null aktive Ausschreibungs-Scopes, bereite Arbeitsbereiche und Workflowzeilen. Der Schreibmodus verwendet einen benannten Datenbank-Lock und eine serialisierbare Transaktion. Private JSON-/SQL-Sicherungen, ein begrenztes Rollback-Script, Vorher-/Nachher-Berichte und SHA-256 aller Nicht-Mandantenfelder belegen den Datenerhalt. Die Wiederholung ist idempotent.

Der isolierte MariaDB-Test bestätigt die vollständige Erstzuordnung, unveränderte Fachdaten und Rechte, leere Workflowtabellen, private Manifestnachweise, einen wirkungslosen zweiten Lauf sowie Abbruch bei Fremdmandant oder aktivem Ausschreibungs-Scope. Die produktive Ausführung ist an dieser Stelle noch nicht dokumentiert; Rechtevergabe und Arbeitsbereichsaktivierung bleiben ausdrücklich getrennt.

Die produktive Zuordnung ist abgeschlossen. Die Vorschau wies 121 unzugeordnete und keine fremdzugeordnete Ausschreibung aus. Der transaktionale Lauf ordnete 121/121 Wenzel zu; alle Nicht-Mandantenfelder blieben unter SHA-256 `a75876b0b186a3d69599922b09ee8a31e10371e1876001613628da9d27470e1c` unverändert. Der unabhängige Prüfer bestätigt 17/17 Tabellen, 121 gültige gemeinsame Kundenreferenzen, 0 verwaiste Referenzen und 0 unzugeordnete Datensätze. Sämtliche 17 Workflowtabellen, Ausschreibungs-Scopes und bereiten Arbeitsbereiche blieben leer beziehungsweise 0. Ein bestätigter Wiederholungslauf änderte keine Zeile.

Private Nachweise: Erstzuordnung `../private/tenant-tender-assignment-20260930-072529-f04f96/`, Wiederholung `../private/tenant-tender-assignment-20260930-072701-202fdf/`, Deployment `../private/tenant-tender-assignment-deploy-20260930-072356/`; SHA-256 des Deployment-Manifests `434ede7db97e3cf79b8fd15042afae209b98ffd2fdefbef629fe4e072ea29a5b`. Alle Manifestzeilen wurden mit `OK` geprüft. Diese Zuordnung erteilt weiterhin kein Recht und aktiviert keinen Ausschreibungsarbeitsbereich.

## Ausschreibungs-Rechtekatalog vorbereitet (30.09.2026)

Die elf vom Fachablauf tatsächlich geprüften Mandantenbereiche sind in `TenantTenderPermissionCatalog` zentral erfasst: Grundzugriff, Dokumente, Freigabe, Abgabe, Ergebnis, beide Korrekturwege, Abschlussarchiv, E-Mail-Einreichung, Versandklärung und Kundenlink. Globale Bestandsrechte wie `tenders.view`, `tenders.edit`, Analytics, Zugangsdatenanzeige und Vertriebspotenzial bleiben getrennt und werden nicht als Mandanten-Scopes dupliziert.

Der bestätigungspflichtige Installer ergänzt nur fehlende Katalogzeilen für Wenzel mit `is_enabled=0`. Er lehnt unzugeordnete oder fremde Ausschreibungen, aktive oder unbekannte Ausschreibungs-Scopes, vorhandene Ausschreibungsrechte, einen bereiten Arbeitsbereich und einen abweichenden Primärmandanten ab. Rollenstandards, Benutzer-Ausnahmen, Administratorfreigaben und Arbeitsbereichsstatus bleiben unverändert. Die zentrale Rechteverwaltung zeigt vorbereitete Bereiche dem Sysadmin mit verständlichen Bezeichnungen und dem Status **Vorbereitet, operativ gesperrt** an.

Der isolierte MariaDB-Test belegt vollständige deaktivierte Registrierung, Sichtbarkeit, fehlende implizite Rechte, private Nachweise, Wiederholbarkeit und Konfliktstopps. Die Oberflächenregression belegt die Statusdarstellung. Produktive Bereitstellung und Ausführung sowie die fachliche Festlegung konkreter Rollenwerte bleiben in diesem Stand offen; der Katalog allein erlaubt keinen Ausschreibungszugriff.

Die produktive Registrierung ist abgeschlossen. Die erste Vorschau erkannte die nach der historischen 121er-Zuordnung neu angelegte, noch unzugeordnete Ausschreibung 125 und führte keine Katalogänderung aus. Nach der getrennten, gesicherten Wenzel-Zuordnung dieser einen Zeile bestätigten Vorschau und unabhängiger Prüfer 122/122 Wenzel-Ausschreibungen, 17/17 passende Workflowtabellen und keine fremde oder verwaiste Zuordnung. Der Kataloglauf legte elf deaktivierte Bereiche an; Rechtezuordnungen, bereite Arbeitsbereiche und alle Workflowzähler blieben 0. Die bestätigte Wiederholung legte 0 Zeilen an und endete mit Rückgabecode 0. Deployment-Nachweis: `../private/tenant-tender-permission-catalog-deploy-20260930-081914/`, Manifest-SHA-256 `03e2c4de77dede66227f5769c089ab82f1b392bf543a09a9b0bfa27ed73a0452`. Der Katalog ist sichtbar vorbereitet und aktiviert keinen Fachablauf. Die Rollenwerte wurden im nachfolgenden Schritt vorbereitet; ihre operative Aktivierung bleibt offen.

## Ausschreibungs-Rollenstandards vorbereitet (30.09.2026)

Die Rollenmatrix unter `mandantenfaehigkeit/rollenmatrix-ausschreibungen-wenzel.md` bildet die elf Bereiche auf Administrator, Innendienst, Außendienst, Lesender Zugriff und Disponent ab. Sie verwendet ausschließlich die vorhandenen Datenstufen 0, 2 und 3; Zuständigkeiten, globale Rechte und Fachzustände bleiben zusätzliche Bedingungen. Ausnahmebehandlungen für Korrekturen und ungewisse Versandfälle sind zunächst Administrator vorbehalten.

Der Installer erzeugt bei leerem Ausgangsstand fünf Mandantenrollen und 55 auditierte Rollenwerte, aber keine Benutzerzuordnung, persönliche Ausnahme, Administratorfreigabe, Scope-Aktivierung oder Arbeitsbereichsfreigabe. Vorhandene abweichende Werte werden nicht überschrieben. Ein aktiver globaler Sysadmin muss als Audit-Akteur ausdrücklich angegeben werden. Der isolierte MariaDB-Test belegt Matrix, Audit, Nachweise, begrenztes Rollback, Wiederholungsschutz und Konfliktstopps.

Die produktive Vorbereitung ist abgeschlossen. Der erste Schreibversuch wurde nach einer Fremdschlüsselverletzung vollständig zurückgerollt; die anschließend korrigierte Rollen-ID-Ermittlung liest jede eingefügte Rolle eindeutig über Mandant und Code zurück. Nach erneut bestandenem MariaDB-Test legte der bestätigte Lauf fünf Rollen, 55 Rollenwerte und 55 Auditzeilen an. Die Stufenverteilung lautet 25/4/26 für 0/2/3. Der Wiederholungslauf erzeugte 0/0 neue Datensätze. Unabhängig bestätigt sind 17/17 Tabellen, 122/122 zugeordnete Ausschreibungen und gültige Kundenbezüge sowie jeweils 0 aktivierte Ausschreibungsbereiche, Benutzerrollen, persönliche Ausnahmen, Rechteadministratoren, bereite Arbeitsbereiche und Workflowzeilen. Bereitstellungsnachweis: `../private/tenant-tender-role-standards-deploy-20260930-1045/`, Manifest-SHA-256 `5e3506cfb075998c1d5454ea4c8920fc6915654cb20a8bf1683b39d821763d33`. Der Ausschreibungsbetrieb bleibt bis zur getrennten Benutzerzuordnung und Aktivierung gesperrt.

## 30.09.2026 – Mandantengebundene Wenzel-Mailverbindung vorbereitet

Das zuvor leere Mailprofil des Primärmandanten Wenzel verwendet produktiv Microsoft 365 / Graph mit dem vorhandenen Wenzel-Absender. Der Einmalimport prüft Primärmandant, aktive Wenzel-Domain, vollständige globale Quelle, leeres beziehungsweise identisch importiertes Ziel und die weiterhin deaktivierten Mailbereiche. Client Secret und OAuth-Tokens wurden nicht als gespeicherte Geheimtexte kopiert, sondern entschlüsselt und mit der mandanten- und zweckgebundenen Verschlüsselung des Zielprofils neu gespeichert. Audit und Werkzeugausgabe enthalten keine Geheimnisse.

Die produktive Oberfläche zeigt das verbundene Konto, die Wenzel-Absenderadresse, die produktive Entra-Rücksprungadresse und den Übernahmebeleg. Ein serverseitiger Absenderabruf bestätigte verfügbare Berechtigungsangaben und ein nutzbares Token, ohne eine Nachricht auszulösen. Der MariaDB-Test `tests/tenant_primary_mail_import_mariadb_test.php` bestätigt Quellenprüfung, Sysadmin-Sperre, Neuverschlüsselung, Audit-Geheimnisschutz, deaktivierte Fachbereiche und idempotente Wiederholung.

Der Ausschreibungsbetrieb bleibt bis zur letzten Abnahme `active_without_mail`: `tenders.delivery=0` und `tenders.delivery.reconcile=0`. Offen sind ein echter kontrollierter Testversand an eine ausdrücklich benannte Adresse, die Prüfung von Transportantwort und zentralem Mail-Log sowie anschließend die gesicherte, getrennte Freigabe beider Bereiche. Es wurde in diesem Schritt keine Nachricht versendet.

## 01.10.2026 – Portalverwaltung und Erinnerungen erweitert

Vom Nutzer bestätigt: bestehende Portalverwaltung und Erinnerungen, keine automatische Fremdportal-Übertragung. Mandantenbezogene Portalpflege, Zugangsdaten, Ausschreibungszuordnung und Loginbestätigung sowie Regelbearbeitung und Frist-/Loginversand sind lokal implementiert und auf isolierter MariaDB geprüft. Globaler Sysadmin, Sperre/Rollenentzug, Fremdmandanten, Audit-IDs, Datenerhalt beim Installer, Empfängerpräferenzen und dauerhafter Wiederholschutz eingeschlossen. Die bestehenden produktiven Abnahmen für Paket/Freigabe/Versand/Archiv bleiben erhalten.

Produktive Bereitstellung der 26 Dateien und Migration 367 sind bestätigt; zwei Portale erhalten. Am 01.10.2026 sind zusätzlich beide Plesk-Zeitpläne eingerichtet und `TENANT_TENDER_REMINDERS=1` zurückgelesen: Portal täglich 08:00, Frist Montag–Freitag 08:05 Europe/Vienna, Sommer-/Winterzeit berücksichtigt. Vorschauen über den tatsächlichen Plesk-Aufgabenbenutzer bestanden: 0 Portal-/6 Fristerinnerungen, kein Versand. Privater Sicherungs-/Aktivierungsnachweis unter `../private/tender-reminder-activation-20261001-072923/`. Erster regulärer Lauf am 02.10.2026; tatsächliche automatische Transportübergabe und Zustellung bleiben bis dahin unbestätigt. Manuelle Versandklärung hat derzeit keine eigene Oberfläche. Betriebsdetails: `_manual/04-betrieb-und-backup.md`, Abschnitt „Ausschreibungsportale und Erinnerungen im Mandantenbetrieb“.

Kategorie-Nachtrag auf Nutzerhinweis: Auswahl und Speicherung in Anlage/Bearbeitung ergänzt, aktive/inaktive/ungültige Kategorien im MariaDB-Gesamttest geprüft. Produktiv verfügbar; im nachfolgenden Formularpaket unter der Beschreibung angeordnet.


## 01.10.2026 – Formularabnahme nach Nutzerkorrekturen

Unternehmen und Ansprechpartner als nebeneinanderliegende Standard-Livesuchen, geordnete Mehrfachkontakte, Innendienst-Livesuche, Kategorie unter Beschreibung und nach Unternehmen/Mandant gefilterte Portalzuordnung umgesetzt. Neue manuelle Portalangaben werden über die automatische Registrierung mit Unternehmen und Ausschreibung verknüpft. Migration 368 additiv und wiederholbar; bestehende Einzelkontakte bleiben erhalten. Mehrfachkontakte werden gespeichert, wieder geladen und in der Detailansicht angezeigt. Aktive Sysadmins benötigen keine Kontakt-Einzelfreigabe; normale Benutzer bleiben an Mandanten- und Fachberechtigungen gebunden.

Die zunächst fehlerhafte produktive Darstellung (alte JS-Cacheversion und gemischte Grid-Spans) ist ausdrücklich korrigiert. Vollständige produktive Desktop-/Mobilprüfung am Formular 128, 390 px ohne horizontalen Überlauf, fünf Feldpaare mit exakt gleichen Oberkanten und jeweils 44 px Höhe. JS/CSS werden per Inhalts-Hash geladen. Lokale Mehrfach-/Tastatur-/Wechseltests sowie der isolierte MariaDB-Gesamttest für Speichern, Rechte, Fremdbezüge, Replay, Konflikte und Installationswiederholung bestanden. Keine Teständerung an operativen Ausschreibungsdaten gespeichert. Verbindliche Regel zur künftigen Qualitätsabnahme in `AGENTS.md` ergänzt. Automatischer Reminderbetrieb ist inzwischen separat aktiviert; sein erster regulärer Versandnachweis bleibt offen.
