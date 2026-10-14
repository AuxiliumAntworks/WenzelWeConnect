# Angebotsversand: Absender- und Empfängervorbereitung

Stand 06.10.2026: `TenantOfferMailParties` isoliert implementiert, fachlich geprüft und für Nutzerupload bereitgestellt. **Noch nicht an den HTTP-Controller angeschlossen.** Kein bestehendes Formular, Layout oder Versandablauf wird durch diese Bereitstellung umgeschaltet. Keine produktive Abnahme oder Aktivierung.

## Vorbereiteter Datenbaustein

`data(actor, tenant, offerId, input)` liefert die vorhandenen Formulardatenschlüssel `offer`, `toDefault`, `ccDefault`, `senderOptions` und `senderSelected` in einem rein lesenden Datenbankstand. Gemeinsame `TenantOfferAccess`- und `TenantM365SenderAccess`-Prüfungen sichern Angebotsrecht, Mandant und eigene freigegebene Postfächer. Keine alternative Rechteimplementierung, Tokenauffrischung, Schemaanpassung, automatische Postfachfreigabe oder Kundenlinkanlage beim Lesen.

Hauptempfänger bleibt der Angebots-Ansprechpartner, bei fehlendem Ansprechpartner oder leerer Kontaktmail die Unternehmensadresse. CC berücksichtigt wie bisher ausschließlich weitere zugeordnete Ansprechpartner desselben Unternehmens mit aktiviertem E-Mail-Empfang, bestehender Sortierung, gültiger Adresse und Dublettenentfernung. Defekte Hauptkontakt-/Unternehmensbezüge werden ausdrücklich gemeldet; die fehlende notwendige CC-Tabelle führt nicht stillschweigend zu einer leeren Empfängerliste. Gemeinsame Unternehmen und Kontakte werden nicht künstlich einem Mandanten exklusiv zugeordnet.

Für die Absendervorbelegung gilt die bisherige Reihenfolge innerhalb der erlaubten Auswahl: zuletzt verwendetes beziehungsweise gespeichertes Standardpostfach, markierter Standard, erstes verfügbares Postfach. Ein inzwischen unzulässiges gespeichertes Postfach wird nicht angezeigt. Eine ausdrücklich übergebene ungültige/fremde/widerrufene Auswahl ist ein Fehler und fällt nicht auf ein anderes Konto zurück. Ohne erlaubtes persönliches Postfach bleiben Optionen leer und Auswahl null; der Baustein erfindet kein Ersatzkonto. Ob der vorhandene Systemversand benutzt wird, entscheidet weiterhin der bestehende Versanddienst.

Aktiver globaler Sysadmin sieht seine eigenen sendefähigen Postfächer ohne Einzelgrant/Mitgliedschaft; fremde Microsoft-Verbindungen bleiben ausgeschlossen. Konto-/Rollenentzug und Postfachwiderruf werden beim nächsten Lesen berücksichtigt. Nur die vom bestehenden `M365MailboxRenderer::senderSelect()` benötigten Daten gelangen in die Auswahl; keine Tokens oder interne Freigabemetadaten.

## Prüfung

Native isolierte MariaDB: `tests/tenant_offer_mail_parties_mariadb_test.php` führt die vorhandene vollständige Angebotsworkflow-/persönliche Absenderregression mit neuen Formularfällen aus. Zusätzliche bestehende Regression `tests/m365_mailbox_selection_test.php` erfolgreich; vier PHP-Dateien syntaxgeprüft. Der Test vergleicht Hauptempfänger/CC gegen den Bestand und das HTML der vorhandenen Absenderkomponente bytegleich. Ganze Datenbestände und Tabelleninventar bleiben bei erfolgreichen und abgelehnten Leseaufrufen unverändert. Kein OAuth-Aufruf, Linkanlegen oder Versand. Kein visueller Desktop-/Mobilabnahmestand behauptet: Views und Assets sind unverändert, der Controlleranschluss steht noch aus.

Getestet: Hauptkontakt/Unternehmensfallback, Mehrfachkontakte/Opt-out/Dubletten/Reihenfolge, fremde Kontaktzuordnungen, explizite/letzte/Standardauswahl, leere Liste, widerrufene/fremde/veraltete Postfächer, Sysadmin-Ausnahme, Rollenentzug, Kontosperre, falscher Mandant und fehlende CC-Tabelle. Isolierter Arbeitsordner `/private/tmp/weconnect-offer-mail-parties-h05luop5`; Protokoll, Ausgangshashes und Übergabenachweis unter `evidence/`.

Am 06.10.2026 wurden drei tatsächliche Serverreferenzen vollständig lesend abgeglichen: `OfferMailPageService.php`, `M365SenderService.php`, `OfferCustomerContactService.php`. Hashgleich mit der Ausgangsbasis, Editor jeweils ohne Speichern verlassen. Keine operativen Versandformulare zum Test geöffnet.

## Upload

Eine neue Laufzeitdatei: `app/Tenancy/TenantOfferMailParties.php`. Kumulatives Manifest `_manual/angebotsversand-backend-upload.json` enthält jetzt 47 Laufzeitdateien. Nutzer lädt hoch. Kein neues SQL, kein Controllerwechsel und keine Betriebsfreigabe. Ohne späteren Controlleranschluss bleibt die neue Klasse ungenutzt; damit verändert dieser Upload den laufenden Versand nicht. Kein Zurückspielen von Datenbank oder Archiven als Rückweg.

## Nächste Abhängigkeit: bestehendes Kundenportal

Die folgenden Befunde betreffen den **vorbereiteten lokalen Mandantenpfad**, nicht eine Behauptung über aktuell aktivierte Produktivfunktionen:

- `OfferMailTemplateDataService::values()` erzeugt auch bei PDF-Mailvorlagen Portalvariablen. Der alte Tokenservice kann dabei beim Öffnen einen Link anlegen. Im Mandantenpilot liefert er ausdrücklich einen leeren Token; allgemeine Angebotslinkvariablen würden dadurch auf einen internen Verwaltungslink zurückfallen.
- `TenantPublicOfferController::index()` sperrt im Mandantenpfad bisher alle Kundenrückmeldungen per POST. Die reduzierte Portalansicht ersetzt nicht den bisherigen fachlichen Kundenportalablauf.
- Alte `?token=`-Links lassen sich zwar separat registriert lesen, `download()` verlangt jedoch den neuen `link`- und Sitzungsfreigabeweg. Der bisherige Downloadpfad ist damit nicht vollständig erhalten.
- Kontaktbilder sind im Mandantenpfad bisher ausdrücklich gesperrt.

**OP-009 bleibt Aktivierungsblocker:** bestehenden Portalinhalt, Download, Kontaktbilder und Kundenrückmeldungen mit unveränderten Linkzielen/Workflows mandantengebunden nachweisen. Historische Links nicht durch neue Laufzeiten oder einen reduzierten PDF-Link ersetzen. Keine automatische Linkanlage oder Rückmeldung an operativen Angeboten als Test. Danach Vorlagen/Signaturen, unverändertes vollständiges Versandformular, Kopiehistorie und Rückkehransicht anschließen sowie Desktop/Mobil und autorisierte Zielsystemabnahme durchführen. Diese Regeln folgen dem bestehenden Auftrag zum Workflow-/Designschutz; keine neue Entscheidung des Nutzers wird daraus abgeleitet.

## Ergänzung 06.10.2026 – bestehendes Versandformular

Formulardaten, signierte Übernahme und Historie gemeinsam lokal geprüft und bereitgestellt. Die normale Bestandsausgabe bleibt unverändert; „ungeklärt“/Klärungslink wurden ausdrücklich genehmigt. HTTP-Anschluss ist wegen belegter Abweichungen der Kundenbetreuerinformation weiterhin offen. Aktuelle Nachweise und nächster Schritt: `angebotsversand-formularbindung.md`.
