# Zentrales Mail-Log

Stand: 30.09.2026. Einstieg: **Einstellungen → Protokollierung → Mail-Log** (`/system/settings/mail-log`). Übersicht, Details und Anhangdownloads sind ausschließlich für Superadmins verfügbar, auch bei direkten URL-Aufrufen. Der Menüeintrag stammt aus dem gemeinsamen Einstellungskatalog für Übersicht, Desktop und Mobil.

## Erfasste Nachrichten

Ab Bereitstellung werden die tatsächlichen Versandversuche von WeConnect über PHP-Mail, SMTP und Microsoft Graph archiviert: Angebote, Leads, Newsletter, Systembenachrichtigungen, Mandantenversand sowie WeMail-Antworten und Weiterleitungen. Reine Verbindungstests und vor dem Transport abgewiesene Formulare erzeugen keinen Eintrag. Historische Nachrichten sowie Mails, die außerhalb von WeConnect direkt in Outlook versendet werden, werden nicht rückwirkend importiert.

Jeder Versuch erhält einen eigenen Schlüssel. Gespeichert werden Zeitpunkt in UTC, Transport, Benutzer-/Mandanten-ID soweit verfügbar, Quellpfad ohne Queryparameter, tatsächlicher Absender, Reply-To, sämtliche An-/Cc-/Bcc-Empfänger, Betreff, vollständiger Text-/HTML-Inhalt und Dateianhänge einschließlich eingebetteter Bilder. Mandanteneigene Archiv-Bcc-Adressen sind enthalten. WeMail liest vor der Übergabe den fertig bearbeiteten Graph-Entwurf und dessen Anhänge einschließlich übernommener Weiterleitungsanhänge und weiterer Ergebnisseiten. Outlook-Element-/Verweisanhänge werden in der von Graph gelieferten JSON-Darstellung erhalten; verlinkte externe Dateien werden nicht zusätzlich heruntergeladen.

Die Detailseite zeigt eine lesbare Textfassung und bei HTML-Mails zusätzlich den unveränderten HTML-Quelltext. Mail-HTML wird nicht ausgeführt, externe Bilder und Trackingpixel werden nicht geladen. Dateianhänge werden als Download mit `application/octet-stream` ausgeliefert; Outlook-Element-/Verweisanhänge als JSON. Antworten des SMTP-Servers, OAuth-Tokens, Kennwörter, Authentifizierungsbefehle und Exception-Texte gehören nicht zum Mail-Log. **Nachrichteninhalte selbst werden vollständig gespeichert und können vertrauliche Informationen oder Zugangslinks enthalten.**

## Bedeutung der Statuswerte

| Status | Bedeutung |
| --- | --- |
| Versand offen (`pending`) | Nachricht ist archiviert, aber noch kein Abschlussstatus gespeichert. Nach einem Prozessabbruch bleibt dieser Status erhalten. |
| An Mailserver übergeben (`accepted`) | Transport hat die Nachricht angenommen. Keine Zustell-, Lese- oder Empfangsbestätigung. |
| Nicht angenommen (`rejected`) | Transport hat ausdrücklich `false` zurückgegeben. |
| Versand ungewiss (`uncertain`) | Transport hat eine Exception ausgelöst; konservativ keine Aussage über eine mögliche Annahme. |

Offene oder ungewisse Versuche anhand des Postfachs und Mailserverprotokolls prüfen. Das Mail-Log wiederholt niemals automatisch einen Versand und ersetzt keine fachlichen Klärungsabläufe.

## Bereitstellung

1. Migration `_database/migrations/365_mail_logs.sql` über den regulären Migrationsablauf einspielen. Die neue Tabelle `mail_logs` ist ein wiederherstellbarer Suchindex ohne kaskadierende Benutzer-/Mandanten-Fremdschlüssel.
2. Anwendungsdateien, neue Views, Routen und gemeinsame Navigation zusammen bereitstellen. Der neue `MailLogService` muss vor oder gleichzeitig mit den geänderten Transporten vorhanden sein.
3. PHP-/Worker-Benutzer benötigt Schreibrecht auf **`storage/mail-log`**. Alternativ kann `MAIL_LOG_DIRECTORY` einen absoluten privaten Pfad außerhalb des Webroots vorgeben. Web und CLI müssen denselben Pfad verwenden. Neu angelegte Verzeichnisse erhalten 0700, Dateien 0600; bei vorab angelegten Verzeichnissen Rechte und Eigentümer selbst passend setzen. Keine öffentliche Webserver-Freigabe dieses Archivs einrichten.
4. Bei Bedarf Suchindex mit `php tools/reindex-mail-log.php` vollständig aufbauen. Für den laufenden Abgleich beispielsweise alle fünf Minuten als denselben Betriebssystembenutzer `php /absoluter/projektpfad/tools/reindex-mail-log.php --since-days=2` ausführen. Rückgabecode 1 bedeutet mindestens einen nicht lesbaren/nicht indizierbaren Eintrag. Nach längeren Störungen immer den vollständigen Lauf ohne Zeitgrenze verwenden. Das Werkzeug lädt die Projekt-`.env`; nicht gegen eine andere Installation ausführen.
5. Mit einer autorisierten Testnachricht An, Cc, Bcc, Text/HTML, Anhang, Status und Superadmin-Zugriff kontrollieren. Die Entwicklungstests verwenden ausschließlich synthetische Daten und kontrollierte Transportadapter.

Vor jedem tatsächlichen Transport wird die vollständige Nachricht atomar in einer privaten JSON-Datei mit Base64-Dateiinhalten gespeichert. Schlägt diese erste Archivierung fehl, wird **nicht gesendet**. Nach dem Transport wird der Status aktualisiert. Scheitert erst diese Aktualisierung, bleibt der offene Snapshot erhalten; das ursprüngliche Transportergebnis wird nicht in einen erneuten Versand auslösenden Fehler verwandelt.

Der SQL-Index wird außerhalb fachlicher Transaktionen geschrieben. Läuft beim Versand eine Transaktion, erfolgt der Indexabgleich im Request-/Prozessnachlauf. Ist der Index oder die Migration nicht verfügbar, bleiben Nachrichten im Archiv erhalten; bis zum erfolgreichen Abgleich fehlen diese Einträge gegebenenfalls in der Übersicht oder zeigen noch einen älteren Status. Die Detailansicht verwendet stets den archivierten Stand. PHP-Logmeldungen mit `Mail-Log:` überwachen; sie enthalten keine Nachrichtentexte oder Empfänger. Lange laufende Worker und abgebrochene Prozesse werden durch den regelmäßigen Indexabgleich abgedeckt.

## Backup, Aufbewahrung und Wiederherstellung

**`storage/mail-log` beziehungsweise `MAIL_LOG_DIRECTORY` muss in die Sicherung aufgenommen werden.** Eine reine SQL-Sicherung enthält nur Suchmetadaten und keine Inhalte oder Anhänge. Bei abweichendem Archivpfad die bestehende Dateisicherung ausdrücklich erweitern. Verzeichnisrechte auch auf Sicherungen erhalten. Das Archiv enthält vollständige Kommunikation und ist wie die ursprünglichen Nachrichten zu schützen.

Es gibt absichtlich keine automatische Löschung und keine Löschaktion in der Oberfläche. Speicherbedarf und vereinbarte Aufbewahrung überwachen; Dateianhänge benötigen durch Base64 ungefähr ein Drittel mehr Platz. Nach Restore zuerst Archivdateien und Rechte prüfen, anschließend `php tools/reindex-mail-log.php` ohne Zeitgrenze ausführen. Der Lauf ist idempotent und sendet keine Mail. Offene Statuswerte nicht pauschal auf erfolgreich setzen. Kein automatischer Versand historischer Einträge.

## Prüfungen und Grenzen des lokalen Nachweises

Neue Tests: `mail_log_service_test.php`, `mail_log_controller_test.php`, `mail_log_mariadb_test.php` und `mail_log_browser_test.js`. Ergänzt sind die bestehenden WeMail- und Einstellungsnavigationstests. Geprüft werden vollständige Inhalte/Bcc/Binärdaten, Zustände, Fehler beim Archivieren/Indizieren, kein Verlust durch fachlichen Rollback, Indexwiederaufbau, Filter vor Pagination, Route-/Rollenschutz, passive HTML-Ausgabe und Anhangdownload.

Die echten Views werden mit synthetischen Daten und globalen Assets bei 320, 390, 768 und 1440 px geprüft: lange Empfänger, Betreff und Dateinamen, Leer-/Fehlerzustand, Zeilenlinks und Tastaturbedienung des gemeinsamen Akkordeons. Header, Filter, Tabellen, Formularraster und Pagination verwenden vorhandene globale Komponenten; keine neuen Styles. Die vollständige angemeldete Shell und echte Graph-/SMTP-/PHP-Mailanbieter sind nicht Bestandteil dieser lokalen Prüfung. Keine produktive Bereitstellung oder reale Nachricht wurde durch dieses Arbeitspaket ausgelöst.


## Annahme-Mail: gegliederter Kopf (01.10.2026)

Bei Kundenannahme steht im bestehenden Badge „Angebot angenommen“. Darunter folgen Angebotsnummer, Angebots-/Auftragsname (`offers.title`) und Kundenunternehmen als drei getrennte Zeilen der bestehenden großen Überschrift; fehlende Werte erzeugen keine Leerzeile. Betreff, Empfängerermittlung, Antwortadresse, Textinhalt, PDF-/Angebotslink sowie Ablehnung und Änderungsanforderung bleiben erhalten. Bei deaktivierter Systemmailvorlage bleibt die Klartextmail unverändert.

Bereitgestellt: `app/Services/OfferPortalNotificationService.php` und `app/Views/SystemMailRenderer.php`. Keine Migration, keine Konfigurations- oder Assetänderung. Gemeinsamer Systemmail-Rahmen mit vorhandenen Stilen; nur optionaler mehrzeiliger Titel ergänzt. Die abweichende produktive `SystemMailTemplateService.php` wurde bewusst erhalten. Beide Zieldateien per verschlüsseltem FTPS vor Austausch verglichen, lokal gesichert, temporär hochgeladen, umbenannt und vollständig zurückgelesen. Sicherung/Manifest: `/private/tmp/weconnect-acceptance-mail-20261001/`. Rückweg: ausschließlich die beiden gesicherten PHP-Dateien nach erneutem Paralleländerungsabgleich zurückspielen; kein Datenbank-Restore.

Isoliert geprüft: neue Kopf-/Versandregression mit Recording-Transport und SQLite, bestehende Portalüberschrift-/Shared-Mailbox-/Template-/Versandtests sowie Syntax. HTML-Escaping, fehlender Titel, deaktivierte Vorlage und unveränderte übrige Portalaktionen geprüft. Desktop (1440 px) und Mobil (390 px) vor/nachher visuell verglichen; gemeinsame Stile unverändert. Design-Audit unverändert 17 Bestandsmeldungen für mailtypische Inline-Stile, Grafikprüfung durchgeführt. Bekannte Bestandsabweichung: lange PDF-Tokenlinks verbreitern die Mail auf schmalen Bildschirmen; nicht Bestandteil der beauftragten Kopfänderung. Kein echter Mailversand ausgelöst. Die Darstellung einer nach Bereitstellung tatsächlich versendeten Mail im Ziel-Mailclient ist noch nicht abgenommen; Abschlusskriterium ist die Prüfung einer regulär erzeugten Annahme-Mail.


### Ergänzung: Buttons statt sichtbarer URLs (01.10.2026)

Auf Folgeauftrag werden in der HTML-Annahme-Mail die beiden URL-Ausgaben durch „Angebots-PDF öffnen“ und „Angebot in WeConnect öffnen“ ersetzt. Bestehendes Mail-Buttonmuster aus `PublicRequestMailRenderer` mit zentraler Systemmail-Primärfarbe, 44-px-Klickhöhe und unveränderten Linkzielen; PDF-Hinweis „Ohne WeConnect-Anmeldung“ bleibt sichtbar. Ohne verfügbaren PDF-Link erscheint kein PDF-Button. Bei deaktivierter Systemmailvorlage bleiben Klartextlinks erhalten; andere Portalaktionen unverändert.

Die beiden bereits genannten PHP-Dateien erneut isoliert vorbereitet und nach Produktivvergleich per FTPS bereitgestellt/zurückgelesen. Aktuelle Sicherung, Manifest und Vorschauen: `/private/tmp/weconnect-acceptance-buttons-20261001/`. Kein Schema-/Assetwechsel. Kopf-, Buttonziel-, Escaping-, Fehlend-PDF-, Klartext-, Shared-Mailbox-, Mailtemplate- und Versandregressionen bestanden. Desktop/Mobil (1440/390 px) visuell geprüft; sichtbare URLs entfallen, der zuvor dokumentierte horizontale Überlauf tritt in der Annahme-Mailvorschau nicht mehr auf. Design-/Grafikprüfung durchgeführt: sechs zusätzliche Meldungen für die übernommenen mailtypischen Inline-Stile, keine neuen individuellen Farben. Externe Bilder in der synthetischen Vorschau blockiert. Kein Mailversand ausgelöst; echte Ziel-Mailclient-Abnahme bleibt offen.

### Autorisierter Testversand (01.10.2026, 15:52 Europe/Vienna)

Eine synthetische Testmail an den ausdrücklich freigegebenen Empfänger `weconnect@wenzel-logistics.com` wurde über den produktiven Mailtransport angenommen (`accepted`, 13:52:13 UTC). Betreff: `[TEST] Angebot angenommen – neue Mailansicht mit Buttons`. Der ausgelieferte Renderer erzeugte Kopf und Buttons mit Testnummer, Testauftrag und Musterunternehmen; beide Buttons führen als gekennzeichnete Demolinks zur Angebotsübersicht. Keine operative Angebotsannahme oder Datensatzänderung ausgelöst. Transportannahme bestätigt, Posteingang und Darstellung im Ziel-Mailclient noch nicht geprüft.

Ausführung einmalig per Plesk „Jetzt ausführen“ vor dem Speichern, danach Formular abgebrochen; weiterhin 12 geplante Aufgaben. Temporäres CLI-Skript außerhalb des Webroots anschließend entfernt. Wiederholungsschutz und Ergebnis verbleiben unter `private/acceptance-testmail-20261001/acceptance-testmail-send-state.json`; lokale Ergebniskopie unter `/private/tmp/weconnect-acceptance-buttons-20261001/send-result.json`. Kein dauerhafter Job und kein öffentlicher Testendpunkt angelegt.
