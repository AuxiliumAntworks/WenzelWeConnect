# Microsoft 365 / Office 365

> Adressumstellung vom 22.09.2026: Anwendungslinks verwenden jetzt `/system`; alte `/admin`-Links bleiben kompatibel. Microsoft-Redirect-URIs bleiben registriert wie bisher. Siehe [Kapitel 34 – Systemadressen](34-system-adressen.md).

## WeMail: HTTP 411 beim Antworten (22.09.2026)

`Length Required` beim Antworten kann durch POST-Aktionen ohne Nutzdaten und ohne Längenangabe entstehen. `CurlGraphHttpTransport` sendet für solche Aufrufe jetzt ausdrücklich `Content-Length: 0`. Das betrifft unter anderem `createReply`, `createReplyAll`, `createForward` und das anschließende `send`. JSON-Nutzdaten werden weiterhin durch cURL mit ihrer tatsächlichen Byte-Länge übertragen.

Für die Bereitstellung die aktualisierte Datei `app/Services/CurlGraphHttpTransport.php` ausliefern. Keine Migration, neue Konfiguration oder erneute Microsoft-Autorisierung erforderlich. Der lokale Regressionstest `php tests/graph_empty_post_test.php` benötigt Python 3, PHP-cURL und Loopback-Sockets; er prüft echte HTTP-Anfragen einschließlich wiederverwendeter Verbindungen ohne Zugriff auf Microsoft. Bei einem bereits gemeldeten unklaren Versandstatus vor erneutem Senden das Outlook-Postfach kontrollieren.

## WeMail: eingebettete Bilder und Graph-Drosselung (15.09.2026)

`Application is over its MailboxConcurrency limit` bedeutet, dass das Anwendung-/Postfachlimit paralleler Microsoft-Graph-Abrufe erreicht wurde. WeMail startet Bilddetails über `GraphClient::multiGet` in Gruppen von höchstens zwei parallelen Requests. Erfolgreiche Antworten werden nicht erneut angefordert. Die Begrenzung gilt pro Aufruf/PHP-Prozess; weitere Benutzer, Cronläufe oder andere Anwendungen können weiterhin Drosselung auslösen. Es gibt keine globale, prozessübergreifende Postfachsperre.

JSON-GETs bei HTTP 429 oder 503 erhalten bis zu zwei Wiederholungen. `Retry-After` (Sekunden oder HTTP-Datum) wird vollständig respektiert; fehlt der Header, gelten 1 und 2 Sekunden Wartezeit. Ein Wiederholungsfenster von acht Sekunden (bei parallelen Abrufen für den gesamten Aufruf, bei Einzel-GET ab erster Antwort) und eine gegebenenfalls kürzere Cron-Deadline begrenzen Wartezeit und Retry-Timeout. Passt die Wartezeit nicht hinein, wird nicht vorzeitig erneut angefragt. Das Fenster ersetzt nicht den normalen Timeout der ersten HTTP-Anfrage. Nach dauerhaftem 429 werden folgende Abrufgruppen ausgelassen; bereits erfolgreiche Bilder bleiben erhalten. Nutzer erhalten den Hinweis, nach kurzer Wartezeit erneut zu versuchen. In diesem Fall die Mail später erneut öffnen; keine Neuautorisierung nur wegen dieses Limits erforderlich.

Schreibaktionen (insbesondere Mailversand, Entwurfserstellung, Änderungen und Löschen), Netzwerkfehler ohne bestätigten HTTP-Status sowie rohe MIME-/Binärabrufe erhalten durch diese Änderung keine automatische Wiederholung. Keine Queue, Migration oder neue Einstellung. `GraphClient.php`, `GraphHttpTransport.php`, `CurlGraphHttpTransport.php` und `GraphReadRetryService.php` gemeinsam bereitstellen. Quellen: [Microsoft Graph: Outlook-Limits](https://learn.microsoft.com/en-us/graph/throttling-limits#outlook-service-limits), [Drosselung und Retry-After](https://learn.microsoft.com/en-us/graph/throttling).

Prüfung: `php tests/graph_read_throttling_test.php` nutzt kontrollierte Antworten und virtuelle Wartezeiten; prüft auch die WeMail-Inbox/Vorschau mit neun Bildern. `php tests/graph_curl_throttling_test.php` benötigt Python 3, cURL und lokale Loopback-Sockets; startet ausschließlich einen kurzlebigen HTTP-Testserver auf `127.0.0.1`, ohne Microsoft-Zugriff. Bestehende `graph_client_mail_transport_test.php`, `wemail_surface_test.php` und `wemail_compose_service_test.php` mit ausführen.

## Inline-Bilder in ausgehenden Mails

Direkt in den Nachrichtentext eingefügte PNG-, JPEG-, GIF- und WebP-Bilder werden nicht als Data-URL an Microsoft Graph übergeben. WeConnect extrahiert sie vor dem Versand, ersetzt die HTML-Quelle durch eine eindeutige `cid:`-Referenz und überträgt jedes Bild als `fileAttachment` mit `isInline=true` und passender `contentId`. Es gelten 3 MB je Bild, maximal zehn Inline-Bilder und 15 MB Gesamtgröße. Bei ungültigen oder zu großen Bilddaten wird der Versand mit einer verständlichen Fehlermeldung abgebrochen.

Öffentliche Newsletter-Bilder und Download-Links müssen auch im Cron-/CLI-Versand über die externe HTTPS-Adresse erreichbar sein. Der Newsletter-Service verwendet dafür `app_base_url`; ist dort keine gültige HTTPS-Adresse hinterlegt, greift der feste WeConnect-Fallback. `localhost` oder der interne Cron-Host dürfen niemals in einem an Empfänger versendeten HTML-Inhalt stehen.

## Überblick: drei getrennte Integrationen

„Office 365“ ist nicht eine einzige Verbindung. WeConnect verwendet drei getrennte technische Pfade:

| Pfad | Zweck | Konfiguration/Token |
| --- | --- | --- |
| Microsoft Login und persönliche Graph-Verbindungen | Login, Profil, Kalender, Kontakte, Mailimport und benutzerbezogener Versand | zentrale Entra-App unter `/admin/system/oauth-login`; persönliche Tokens in M365-Tabellen |
| Systemmail über Graph | automatische Systemmails und zentraler technischer Absender | separate Einstellungen unter `/admin/settings/mail` |
| OneDrive-Backup | Datei-/Datenbankbackups | `rclone` und geschützte `rclone.conf`, unabhängig von Graph-Code der Anwendung |

Die Verbindungen dürfen bei Fehlersuche nicht verwechselt werden. Ein funktionierender Microsoft-Login sagt nichts über Systemmail oder OneDrive aus.

## A. Microsoft Login und persönliche Verbindungen

### Onboarding neuer Benutzer (ab 30.09.2026)

1. Unter `/system/users/edit` Benutzername, Namen und die E-Mail des freigegebenen Microsoft-365-Kontos erfassen, Rollen und benötigte Mandantenzuordnungen vergeben. Es gibt kein WeConnect-Passwortfeld und keine zusätzliche TOTP-Einrichtung.
2. Unter **Geräte-Authentifizierung** je Benutzer **Aktiviert** (Standard) oder **Deaktiviert** wählen und speichern. Bei deaktivierter Prüfung genügt Microsoft 365 auch außerhalb des Firmennetzwerks. Für externe Anmeldung mit aktivierter Prüfung im Bereich **Geräte** einen Registrierungslink erzeugen und sicher an den Benutzer übergeben. Auf dem vorgesehenen Gerät öffnen und den Passkey mit Face ID, Fingerabdruck oder Geräte-PIN registrieren. Weitere Geräte werden über denselben bestehenden administrativen Ablauf registriert.
3. Bei Verwendung des Status **eingeladen** die Einladung aus der Benutzerliste senden. Der einmalige Aktivierungslink führt nach Bestätigung direkt zur Microsoft-365-Anmeldung. Bereits aktive Konten bleiben beim erneuten Einladen aktiv. Gesperrte, deaktivierte oder gelöschte Konten können durch Einladungen nicht freigeschaltet werden.
4. Anmeldung außerhalb des Firmennetzwerks prüfen: Microsoft 365, anschließend Bestätigung eines registrierten Geräts. Bei aktivierter Geräte-Authentifizierung bleibt der externe Login ohne registriertes Gerät gesperrt. Innerhalb einer aktiven Standort-IP-Regel entfällt die Geräteprüfung. Keine zusätzliche TOTP-Abfrage.

Die Gerätepflicht wird über `users.device_authentication_required` gesteuert. Fehlende Spalte und alle Werte außer ausdrücklich `0` bedeuten Gerätepflicht. Migration `371_user_device_authentication_policy.sql` ergänzt die Spalte additiv mit Standard `1`; alte, bisher ignorierte `device_pairing_required=0`-Werte werden nicht als Ausnahmen übernommen. Benutzerverwalter (`users.manage`) können die Einstellung ändern; Sysadmin-Konten bleiben Sysadmins vorbehalten. Kontoaktivität und Rechte werden innerhalb der Speichertransaktion erneut geprüft; ein veralteter Formularstand wird zurückgewiesen. Alte offene Formulare ohne neues Feld erhalten den aktuellen Wert. Änderungen werden mit Akteur und Vorher-/Nachherwert protokolliert. `two_factor_enabled` steuert den normalen Login nicht mehr. Beim Speichern werden die Kompatibilitätswerte auf Gerätepflicht=1 und TOTP=0 gesetzt; historische TOTP-Secrets werden weder angezeigt noch neu erzeugt. Die technisch noch erforderliche `password_hash`-Spalte erhält bei Neuanlage einen Hash eines zufälligen, nicht ausgegebenen Werts. Übermittelte alte Passwort-/TOTP-Felder und der Altparameter `device_pairing_required` werden serverseitig ignoriert. Die neue Benutzer-Ausnahme benötigt Migration 371.

Bei deaktivierter Geräte-Authentifizierung bleibt die Kontoprüfung aktiv; die Ausnahme gilt sofort auch für laufende Sitzungen. Beim Wiedereinschalten ist beim nächsten geschützten externen Aufruf wieder ein Gerätebeleg erforderlich.

Die aktuelle Standort-IP-Freigabe wird für Sitzungen ohne Gerätebeleg bei jedem geschützten Aufruf erneut geprüft. Ein Wechsel aus dem Firmennetzwerk oder das Deaktivieren der IP-Regel erzwingt eine erneute Anmeldung mit Gerät. Bei aktivierter Geräte-Authentifizierung beenden widerrufene Geräte weiterhin laufende Sitzungen. Berechtigte Benutzer-Impersonation prüft die Geräteeinstellung und gegebenenfalls den Gerätebeleg des ursprünglichen aktiven Administrators; die Ausnahme des Zielkontos gewährt keinen Umgehungsweg. Der bereits vorhandene, ausdrücklich erzeugte und zeitlich/IP-gebundene **Browser-Testzugang** bleibt als gesonderter administrativer Testweg bestehen; seine Widerrufs- und Ablaufprüfungen bleiben erhalten.

Einladungsmails verwenden die vorhandenen Vorlagen, Absender und Versandwege. Die beiden bisher ausgelieferten Standardformulierungen zum Passwortfestlegen werden beim Versand und im Vorlageneditor auf Microsoft 365 umgestellt; individuelle Begrüßungen und Abschlüsse bleiben erhalten. Freie, selbst formulierte Passwortanweisungen in eigenen Vorlagen unter `/system/settings/mail-templates` prüfen. Bereits versendete, noch gültige Einladungslinks öffnen ebenfalls die neue passwortlose Aktivierung. Es werden keine echten Einladungen automatisch versendet.

Vor Bereitstellung registrierte Geräte für extern arbeitende Bestandsbenutzer und aktive Standort-IP-Regeln prüfen. Die Regel greift auch bei bestehenden Sitzungen ohne Gerätebeleg. Rollen, Mandantenzugriff, OAuth-Domainprüfung und CSRF bleiben unverändert. Die bestehenden technischen Passwort-/TOTP-Altendpunkte werden in diesem Arbeitspaket nicht vollständig entfernt; neue Standardanmeldungen erzeugen keine TOTP-Sitzung.

### Konto eines weiteren Mandanten mit freigegebenem Postfach (ab 09.11.2026)

Hat eine Person für einen weiteren Mandanten nur ein **freigegebenes Postfach** (z. B. `a.goedl@wecombi-intermodal.com` zum Microsoft-Konto `a.goedl@wenzel-logistics.com`), gibt es dafür keine eigene Microsoft-Anmeldung. Ein Sysadmin trägt beim Benutzer dieses Mandanten im Abschnitt **Mandant** das Feld **Microsoft-Anmeldekonto** mit der persönlichen Microsoft-Adresse ein. Die Anmeldung wählt bei mehreren Konten zur selben Microsoft-Adresse das Konto, das auf der aufgerufenen Domain zugelassen ist. Mandanten-, Geräte- und MFA-Prüfung laufen danach unverändert. Das Postfach wird anschließend unter „Microsoft verbinden“ wie andere freigegebene Postfächer ausgewählt. Konten mit eigenem Postfach und eigener Anmeldung brauchen keinen Eintrag. Details: `microsoft-anmeldekonto.md`.


### Fehler 500 beim Öffnen der Microsoft-Login-Einstellungen

Bei `/admin/system/oauth-login` wurde eine fehlende lokale PDO-Initialisierung in `SystemAdministrationController::oauthLogin()` behoben. Vor dem Aufbau von Kalenderverbindung, Webhook-URL und Einstellungssnapshot wird nun dieselbe Datenbankverbindung initialisiert und übergeben. Der frühere Fehler ließ sich als `Undefined variable $pdo` reproduzieren und konnte anschließend beim typisierten Serviceaufruf zum HTTP-500 führen.

Zur Bereitstellung genügt der aktualisierte Controller; keine Migration und keine Änderung an Entra, Secrets oder bestehenden Verbindungen erforderlich. Prüfung: `php tests/oauth_login_page_test.php` rendert die echte View mit lokalen Testdaten für Benutzer mit/ohne Kalenderverbindung und prüft Zugriffsrechte sowie die Geheimhaltung des Client-Secrets. Nach Deployment die Seite mit `system.view` öffnen. Bei weiterem 500 die neue Fehlerreferenz im geschützten Serverbericht prüfen.



### Entra-App

Unter Microsoft Entra ID eine App-Registrierung als Web-Anwendung verwenden. In WeConnect werden Client ID, Client Secret **Value**, Tenant ID und erlaubte Maildomains unter:

```text
/admin/system/oauth-login
```

gespeichert. Zwei Web Redirect URIs sind erforderlich:

```text
https://<weconnect-domain>/admin/login/microsoft/callback
https://<weconnect-domain>/admin/leads/microsoft/callback
```

Microsoft-Login auf Mandantendomains (09.11.2026): Wird der Login auf einer eingetragenen Einstiegs- oder Zusatzdomain
eines Mandanten gestartet (`app_tenants.entry_domain`, `tenant_domains.domain`), leitet Microsoft auf dieselbe Domain
zurück, weil nur dort die Sitzung mit dem OAuth-State liegt. Für jede solche Domain zusätzlich in derselben
App-Registrierung unter Authentifizierung → Web eintragen, z. B.
`https://weconnect.wecombi-intermodal.com/admin/login/microsoft/callback`. Fehlt der Eintrag, meldet Microsoft
AADSTS50011. Alle anderen Hosts verwenden unverändert `APP_URL`.

Die Verbindung persönlicher Mailkonten („Microsoft-Mailkonten“, Profil) verwendet eine eigene Callback-URI der
aktuellen Domain, solange in den Einstellungen keine `app_url` gesetzt ist: `https://<domain>/admin/leads/microsoft/callback`.
Für jede Mandantendomain diese URI zusätzlich eintragen, z. B.
`https://weconnect.wecombi-intermodal.com/admin/leads/microsoft/callback`. Die Mailkonten-Seite ist in jedem Mandanten erreichbar
(Grundfunktion, 09.11.2026, `_manual/mailkonten-mandanten.md`).

Keinen Slash anhängen. `APP_URL` und die in den Einstellungen gespeicherte `app_url` müssen zur öffentlich erreichbaren HTTPS-Domain passen.

### Login

Login-Scopes:

```text
openid email profile User.Read
```

Microsoft-Login legt keinen Benutzer automatisch an. Die Microsoft-Adresse muss einem aktiven bestehenden WeConnect-Benutzer entsprechen; optional werden erlaubte Domains eingeschränkt. Einen lokalen Notfalllogin beibehalten.

### Persönlicher Kalender

Jeder Benutzer verbindet sein eigenes Microsoft-Konto. WeConnect verwaltet die Kalender „Wenzel WeConnect“ für Termine und „Wenzel WeLead“ für andere aktivierte Leadarten.

Seit 09.09.2026 enthält jede aus WeConnect übertragene Lead-Terminbeschreibung zusätzlich einen kompakten Kontaktblock: Unternehmensname, Anschrift, Telefon/E-Mail und Website sowie Titel/Name, Position/Abteilung, Telefon, Mobilnummer und E-Mail der im Lead zugeordneten Ansprechperson. Vorhandene Werte werden ausgegeben; fehlende Zuordnungen werden benannt. Links führen zum Unternehmen, zum Ansprechpartner und zum Lead. Die Basis stammt aus `app_url`, ersatzweise aus dem bisherigen Request-Host. Die Links erfordern weiterhin die jeweiligen WeConnect-Berechtigungen.

Der Block wird bei Neuanlage und Aktualisierung sowie bei Angebotsversand-Einträgen und Wiedervorlagen übertragen. Bei eingeladenen Teilnehmern ist er Teil der gemeinsamen Outlook-Terminbeschreibung. Die frühere Entfernung interner Links aus Kundenterminen ist damit auf ausdrücklichen Fachwunsch aufgehoben. Bestehender Beschreibungstext und Angebotslinks bleiben erhalten. Ansprechpartnerdaten werden nur aus der dem Lead zugeordneten Firma geladen; fremde Kontakte werden nicht übernommen.

Ein Wechsel der Ansprechperson zählt als terminrelevante Änderung. Bestehende Outlook-Termine erhalten den Block bei der nächsten tatsächlichen Übertragung, etwa nach einer Terminänderung oder der bewussten Neuerstellung am Lead. Der bisherige Schutz vor erneuten Teilnehmermails bei unveränderten Terminen und beim Massen-Resync bleibt bestehen; dieses Arbeitspaket führt keine nachträglichen Outlook-Schreibaktionen aus.

Implementierung: `LeadCalendarContactService`, `LeadCalendarDescriptionRenderer`, beide Lead-Kalendersynchronisationsdienste und `LeadAppointmentSnapshotService` gemeinsam ausliefern. Keine Migration oder neue Konfiguration. Regressionen prüfen erzeugte POST-/PATCH-Payloads mit kontrolliertem Graph-Transport, Umlautdaten, fehlende/fremde Kontakte, Wiedervorlagen und Änderungserkennung.

Das Standardprofil enthält derzeit:

```text
openid profile email offline_access User.Read Mail.Read Mail.ReadWrite Calendars.ReadWrite MailboxSettings.ReadWrite
```

Der UI-Hinweis nennt teilweise eine reduzierte Kalenderliste; maßgeblich ist der tatsächlich in `wenzel_lead_m365_scope_standard()` erzeugte Scope. Änderungen an Scopes müssen in Entra, Anwendung und diesem Handbuch gemeinsam nachvollzogen werden.

Der Cronjob `lead-calendar-sync` erneuert Subscriptions, führt Delta-/Vollabgleiche aus und dient als Sicherheitsnetz für Webhooks. Öffentlicher Webhook:

```text
https://<weconnect-domain>/webhooks/microsoft/lead-calendar
```

### Persönliche Mailkonten

Unter `Leads → Microsoft-Mailkonten` kann ein Benutzer mehrere Konten verbinden. Das Profil für ein zusätzliches persönliches Mailkonto fordert gezielt:

```text
openid profile email offline_access User.Read Mail.Read Mail.ReadWrite Mail.Send
```

Mailkonto, lesbares Postfach, Ordner und Versandabsender sind getrennte Auswahlen. Ein Konto kann lesen, senden oder beides, abhängig von den tatsächlich gewährten Scopes.

`Mail.ReadWrite` wird für die WeMail-Aktionen „Verschieben in Ordner“ und „Löschen“ benötigt; bei Shared Mailboxes gilt entsprechend `Mail.ReadWrite.Shared` und zusätzlich Exchange „Full Access“. Bestehende Verbindungen, deren Token nur `Mail.Read` enthält, müssen einmalig neu autorisiert werden. WeMail erkennt den fehlenden Schreibumfang vor dem Löschen und bietet direkt in der Fehlermeldung „WeMail-Schreibzugriff freigeben“ an. Die Microsoft-Anmeldung fordert den erweiterten Consent ausdrücklich an und führt anschließend zur zuvor geöffneten Nachricht zurück. Das Lesen und die Anhangzuordnung bleiben davon unabhängig nutzbar.

Die rekursiv geladene WeMail-Ordnerstruktur wird je Postfach 90 Sekunden in der angemeldeten PHP-Session zwischengespeichert. Der Aktualisieren-Button übergibt einmalig `refresh=1` und umgeht den Cache; nach dem automatischen Anlegen von `» ERLEDIGT` wird der betreffende Postfachcache sofort verworfen. Bei Fehleranalysen zu neu angelegten oder umbenannten Outlook-Ordnern deshalb zuerst „Aktualisieren“ auslösen, bevor Token oder Exchange-Rechte geprüft werden.

„Antworten“, „Allen antworten“ und „Weiterleiten“ erzeugen über Microsoft Graph zunächst einen nativen Outlook-Entwurf, aktualisieren darin Empfänger, Betreff, HTML-Inhalt, persönliche Signatur und optionale neue Dateianhänge und senden den Entwurf erst nach der ausdrücklichen Bestätigung. Dafür sind `Mail.ReadWrite` und `Mail.Send` erforderlich. Neue Anhänge werden über den einfachen Graph-Dateianhang-Endpunkt übertragen und sind deshalb auf zehn Dateien mit jeweils maximal 3 MB begrenzt; beim nativen Weiterleitungsentwurf bleiben vorhandene Originalanhänge erhalten. Scheitert die Vorbereitung vor dem Versand, entfernt WeMail den angelegten Entwurf wieder. Bei einem unklaren Fehler nach ausgelöstem `/send` bleibt der Entwurf zur manuellen Kontrolle in Outlook bestehen, damit keine unbeabsichtigte Doppelzustellung ausgelöst wird.

### Shared Mailboxes

Microsoft Graph liefert keine vollständige Liste aller delegierten Postfächer. Shared Mailboxes werden deshalb manuell unter `Leads → Microsoft-Mailkonten` eingetragen.

Nur die ausdrückliche Freigabe der Shared-Mailbox-Funktionen fordert zusätzlich:

```text
Mail.Read.Shared Mail.ReadWrite.Shared Mail.Send.Shared
```

Zusätzlich zu Graph-Consent benötigt das verbundene Benutzerkonto in Exchange Online:

- `Full Access` für Lesezugriff
- `Send As` oder `Send on behalf` für Versand

WeConnect prüft Lesezugriff beim Einrichten. Die Sendeberechtigung wird letztlich von Exchange beim echten Versand bestätigt. Änderungen in Exchange können Replikationszeit benötigen. Shared Mailbox und persönliches Konto müssen zum ausgewählten Tenant passen.

Für Verschieben und Löschen in einer Shared Mailbox sind zusätzlich `Mail.ReadWrite.Shared` und weiterhin das Exchange-Recht `Full Access` erforderlich. Nach einer Scope-Erweiterung muss das verbundene Konto erneut zustimmen.

Für Antworten und Weiterleiten aus einer Shared Mailbox werden zusätzlich `Mail.ReadWrite.Shared`, `Mail.Send.Shared`, `Full Access` sowie `Send As` oder `Send on behalf` benötigt.

### WeMail-Postfachwechsel (05.10.2026)

Unter `/mail` erscheint bei mindestens zwei aktuell lesbaren Postfächern **Postfach wechseln** oben in der bestehenden linken Ordnerleiste. Die native Auswahl verwendet den gemeinsamen `uk-select`-Stil und globale Abstands-/Farb-Tokens. Persönliche Postfächer und Shared Mailboxes können auch aus mehreren eigenen Microsoft-Verbindungen stammen; Name, Adresse, Postfachtyp und gegebenenfalls Verbindungskonto sind in den Optionen angegeben. Auf Mobilgeräten zuerst die Postfachleiste öffnen. Die sichtbare Ergänzung wurde am 05.10.2026 ausdrücklich beauftragt; übrige Darstellung und Abläufe bleiben erhalten.

Der Wechsel führt per GET zum Posteingang des gewählten Postfachs. Konto- und Postfachkennung werden gemeinsam übertragen; alte Ordner-, Nachrichten-, Such- und Seitenparameter werden nicht mitgenommen. Die bestehende letzte Auswahl wird nach erfolgreichem Laden weiterhin gespeichert. Standard-Eingang und Versandabsender werden nicht geändert. Ohne JavaScript stehen direkte Postfachlinks bereit. Bei keinem oder nur einem lesbaren Postfach entfällt die zusätzliche Auswahl.

Die Einträge stammen ausschließlich aus der bestehenden benutzereigenen `M365SelectionService`-Auswahl und werden mit `M365MailboxService::canRead()` gefiltert. Deaktivierte, getrennte, reine Versandpostfächer und Verbindungen ohne passenden Lesescope erscheinen nicht. Bestehende Anmeldung, Sysadmin-/Ansichtsregeln, Eigentumsprüfung und Microsoft-Zugriffsprüfung bleiben unverändert; es werden keine Microsoft-Rechte erteilt.

**Serververgleich:** Der produktive Ablauf wurde im Browser aufgenommen. Der zusätzliche FTPS-Dateiabgleich scheiterte am 05.10.2026 trotz erfolgreicher TLS-Anmeldung zweimal am Datenkanal-Timeout; ein vollständiger Serverdateivergleich und eine Serversicherung liegen daher nicht vor. Vor Upload die beiden bestehenden PHP-Dateien serverseitig sichern und auf zwischenzeitliche Änderungen abgleichen. Parallele lokale Änderungen wurden unverändert erhalten.

**Bereitstellung:** Sechs Laufzeitdateien gemäß `wemail-postfachwechsel-upload.json` im normalen Projektordner. Zuerst die vier neuen Dateien (Service, Teilansicht, CSS, JavaScript), dann `WeMailInboxService.php`, zuletzt `mail/inbox.php` hochladen. Keine Migration, Einstellung oder neue externe Runtime-URL erforderlich. CSS und JavaScript werden per Inhalts-Hash versioniert. Rückweg: die beiden geänderten Bestandsdateien aus der vor dem Upload gezogenen Sicherung gemeinsam wiederherstellen; neue Dateien dürfen unreferenziert liegen bleiben. Keine Datenbank zurückspielen.

**Prüfung:** Isolierte synthetische Tests für Leserechte, mehrere Konten, selektiertes Postfach, leere/einzelne Auswahl, Escaping, vollständige Zielparameter und Asset-Versionen bestanden. Bestehende Mailbox-/Verbindungs-, WeMail-View-, Angebotsquell- und Ausschreibungsquell-/Controllerregressionen bestanden. Browservergleich vor/nachher bei 1440 × 900 und 390 × 844, lange Namen, Hin-/Rückwechsel, zweites Konto, Neuladen, Tastatur und Graph-Fehlerzustand geprüft. Design-Audit erfolgreich; Grafikprüfung weiterhin 467 Bestandswarnungen. Unveränderte mobile Überlappung am WeConnect-Link bleibt außerhalb dieses Auftrags.

**Status:** Lokal geprüft und für Nutzerupload bereitgestellt; neue Auswahl noch nicht hochgeladen oder produktiv abgenommen. Der bestehende reale Sales-Lesezugriff wurde am 05.10.2026 unter Werner Moritz über die vorhandene Postfachauswahl und anschließend in WeMail erfolgreich bestätigt. Nach Upload: normales Neuladen, Auswahl persönlich ↔ Sales, Ordner/Nachrichten und neue Asset-URLs auf Desktop/Mobil im Zielsystem prüfen. Keine produktiven Schreib-/Versandtests durchführen.

### Kontakt-/Adressbuch-Synchronisierung

Für den bewussten Kontaktabgleich wird `Contacts.ReadWrite` ergänzt. Die Queue läuft über `customer-contact-address-book-sync` minütlich. Nicht pauschal allen Benutzern zusätzliche Scopes erteilen.

Beim Anlegen und Bearbeiten eines Kundenkontakts wird nach dem Speichern sofort die Queue für genau diesen Kontakt verarbeitet (bis 100 zugeordnete Benutzer). Die bestehende Kundenbetreuer-Zuordnung und persönliche Freigabe bleiben Voraussetzung. Ist der Queue-Worker bereits aktiv oder schlägt die Übertragung fehl, übernimmt weiterhin der minütliche Cronjob mit den bestehenden Wiederholungen. Der lokale Kontakt bleibt gespeichert; Outlook-Ausfälle dürfen keine erneute Kontaktanlage erfordern. Der Speichervorgang kann durch den unmittelbaren Microsoft-Aufruf länger dauern.

Die Kontaktliste kennzeichnet den Status im **persönlichen Outlook-Adressbuch** auch in Livesuchergebnissen: grün „Synchronisiert“, gelb „Ausstehend“ bzw. „Änderungen ausstehend“, rot „Fehler“ sowie „Nicht synchronisiert“, „Nicht zugeordnet“ oder bei fehlgeschlagener Statusabfrage „Status unbekannt“. Der Status ist keine globale Bestätigung für alle Benutzer. Änderungen nach dem letzten Übertragungszeitpunkt gelten als ausstehend. Die Anzeige wird beim erneuten Laden bzw. Suchen aktualisiert. Fehlerdetails und Wiederholungen sind weiterhin unter der Adressbuch-Synchronisierung prüfbar. Keine Migration oder neue Berechtigung erforderlich.


### Tokenverwaltung

Das neue Mehrkontenmodell speichert Access-/Refresh-Tokens AES-256-GCM-verschlüsselt in `user_m365_connections`. Der Schlüssel wird aus dauerhaftem Anwendungsschlüsselmaterial abgeleitet. Refresh-Anfragen senden absichtlich keinen neuen Scope und können Rechte dadurch nicht still erweitern.

Die ältere Kompatibilitätstabelle `user_m365_calendar_connections` besitzt historische Tokenfelder. Altbestände können dort unverschlüsselt liegen. Datenbank- und Backupzugriff daher streng beschränken; mittelfristig sollten alle aktiven Verbindungen im verschlüsselten Mehrkontenmodell liegen.

## B. Systemmail über Microsoft Graph

Unter `/admin/settings/mail` wird als Versandart `Microsoft Graph OAuth / Systemmail-Adresse` gewählt. Diese Verbindung ist unabhängig von persönlichen Benutzerpostfächern.

Redirect URI:

```text
https://<weconnect-domain>/admin/settings/mail/oauth/callback
```

Der Code fordert derzeit:

```text
openid email offline_access User.Read Mail.Send Mail.Send.Shared
```

Die verbundene Microsoft-Adresse muss zur technischen Absenderadresse passen. Ein frei abweichender From-Header führt bei Microsoft typischerweise zu `SendAsDenied`.

Client Secret, Tenant-Hinweis und Konto werden unter `/admin/settings/mail` gepflegt. Das Systemmail-Client-Secret wird in der aktuellen Implementierung AES-256-GCM-verschlüsselt gespeichert; das Werkzeug `tools/migrate-offer-mail-m365-secret.php` migriert einen historischen Klartextwert. Vor Nutzung auf Altinstallationen den Migrationsstatus prüfen.

Alternativen zum Graph-Systemmail:

- SMTP, typischerweise `smtp.office365.com:587` mit STARTTLS und tenant-/postfachseitig erlaubtem SMTP AUTH
- PHP `mail()`, nur wenn der Host einen zuverlässig konfigurierten Mail Transfer Agent besitzt

Graph ist für Microsoft 365 im Regelfall vorzuziehen. Testmail und Protokoll befinden sich auf derselben Einstellungsseite.

## C. OneDrive-Backup

Das Backup nutzt nicht Microsoft Graph aus PHP, sondern `rclone`. Die Anmeldung und Tokens liegen in einer separaten `rclone.conf`, idealerweise außerhalb von `httpdocs`, Modus 600 und unter demselben Betriebssystembenutzer wie der Backup-Cronjob.

Die OneDrive-Verbindung wird mit `rclone config` beziehungsweise bei einem Server ohne Browser mit `rclone authorize "onedrive"` auf einem Browser-Rechner eingerichtet. Details stehen in `04-betrieb-und-backup.md`.

## Entra-/Exchange-Übergabedaten außerhalb des Repositories

Im Passwortmanager oder Betriebsregister müssen mindestens dokumentiert sein:

- Tenant-Name und Tenant-ID
- App-Registrierungsname(n), Application/Client IDs und Eigentümer
- Ablaufdatum der Client Secrets und Rotationsverantwortlicher
- exakte Redirect URIs
- delegierte API-Berechtigungen und Admin-Consent-Status
- Systemmail-Adresse
- Shared Mailboxes und zugeordnete `Full Access`-/`Send As`-/`Send on behalf`-Rechte
- OneDrive-Konto/Remote und dessen Wiederherstellungsverantwortlicher

Keine Secret Values in dieses Handbuch schreiben.

## Typische Fehler

| Symptom | Prüfung |
| --- | --- |
| `redirect_uri_mismatch` | URI in Entra exakt mit WeConnect vergleichen; HTTPS, Host, Pfad und fehlenden Endslash prüfen |
| `invalid_client` | Client ID, Secret **Value**, Ablaufdatum und Tenant prüfen |
| `consent_required` / fehlender Scope | Verbindung über den passenden Modus erneuern; gegebenenfalls Admin Consent |
| falsches Konto beim Erneuern | exakt dasselbe Microsoft-Konto auswählen; WeConnect verhindert Überschreiben durch anderes Konto |
| Shared Mailbox gefunden, Store nicht lesbar | Exchange `Full Access`, replizierte Rechte, Mailboxbereitstellung und verbundenes Konto prüfen |
| `SendAsDenied` | technische From-Adresse, verbundenes Konto und Exchange-Sendeberechtigung prüfen |
| Token nach Serverwechsel ungültig | vollständige Datenbank plus unveränderten `APP_KEY` wiederherstellen; sonst Konten neu verbinden |
| Kalender läuft nur manuell | Cron `lead-calendar-sync`, System-Cron-Schlüssel, Webhook-Erreichbarkeit und letzte Fehler prüfen |
| Systemmail geht, Benutzerpostfach nicht | getrennte Verbindung; unter `Leads → Microsoft-Mailkonten` prüfen |
| OneDrive-Backup fehlschlägt | `rclone.conf`, Remote, Hostbenutzer, CA-Zertifikate und `.backup.env` prüfen |

## Codeaufteilung und Übergabe nach Paket 08 (07.09.2026)

- `M365ConnectionSchemaService` führt die bisherigen Tabellen-/Spaltenprüfungen aus; es gibt keine neue Migration. `M365ConnectionService`, `M365ConnectionTokenService`, `M365MailboxService`, `M365SelectionService`, `M365FolderService` und `M365SenderService` erhalten PDO und die WeConnect-Benutzer-ID. Profilfreigaben und Legacy-Kalenderverbindungen sind eigene Dienste.
- Verschlüsselung über `M365TokenCipher` behält AES-256-GCM, das Präfix `v1.`, Schlüsselableitung und Kontext bei. Verschlüsselte Spalten im vereinheitlichten Benutzermodell, bisherige Klartext-Übergänge im Legacy-Modell und die bisherige Systemmail-Tokenablage in `offer_settings` bleiben kompatibel. Diese Auslagerung ist keine Umverschlüsselung. Den bestehenden Schlüssel bei Deployment/Restore unverändert übernehmen.
- Benutzer-Refresh sendet weiterhin keinen `scope`-Parameter; fehlende neue Refresh-Tokens/Scopeangaben erhalten die gespeicherten Werte. Reine Profilfreigabe überschreibt keine erweiterten Mail-/Kalender-Tokens. Systemmail verwendet weiterhin ihre eigenen Einstellungen und ihr bestehendes Scopeprofil.
- `LeadMicrosoftOAuthController` koordiniert State, Anmeldung und Redirect; Speicherung und Prüfung des erneut gewählten Kontos liegen im Verbindungsdienst. `LeadMailAccountController` prüft Berechtigung/CSRF, `LeadMailAccountService` führt die benutzerbezogenen Änderungen aus. Lesen und Senden sowie Postfach- und Absenderauswahl bleiben unabhängig. Scheitert die Leseprüfung einer bewusst auch zum Senden eingerichteten Shared Mailbox, bleibt der dokumentierte Modus mit deaktiviertem Lesen erhalten.
- `GraphClient` verwendet `GraphHttpTransport` / `CurlGraphHttpTransport`; JSON, Roh-MIME, Fotos, parallele GETs, wiederverwendete Verbindung, Kalender-Zeitzone und explizites Cron-Zeitbudget bleiben erhalten. `M365FolderService` behält den Sitzungscache (90 Sekunden), Pagination und Rekursionsgrenzen.

Alle Klassen und Aufrufer gemeinsam bereitstellen. Der entfernte `LeadMicrosoftOAuthService` wird nicht mehr benötigt. Lokale Tests verwenden SQLite und einen kontrollierten HTTP-Adapter; eine echte Microsoft-/Exchange-Abnahme wurde in diesem Paket nicht ausgeführt. Es gab weder neue Berechtigungsanforderungen noch Änderungen an Entra-Redirects oder Runtime-URLs.


## Zentrale Signaturen nach Paket 10 (07.09.2026)

Die vorhandenen Seiten `/admin/signature` und `/admin/settings/signatures` bleiben bestehen. `UserSignatureSchemaService` kapselt die bestehende Tabellen-/Spalteninitialisierung; `UserSignatureService` speichert erlaubte lokale Felder und aktualisiert die bisherige Textsignatur des Benutzers. `SignatureM365ProfileService` importiert ausschließlich nichtleere Werte aus als AD-Quelle konfigurierten Feldern. Firmenwerte und lokale Ergänzungen behalten ihre Rückfallregeln.

`SignatureAdWritebackService` verwendet weiterhin die System-App per Client-Credentials. Eine konkrete Tenant-ID und die bisherigen Application Permissions sind erforderlich. Zulässige Attribute bleiben `jobTitle`, `officeLocation`, `businessPhones` und `mobilePhone`; Telefonnummern verwenden die bisherige Graph-Datenform. Bei ausdrücklich fehlenden Rollen wird das Systemtoken einmal erneuert und erneut geprüft. Lokale Werte werden erst durch die bestehende administrative Queue-Aktion nach Microsoft geschrieben.

Die Queue unterscheidet weiterhin lokale, freizugebende, zu synchronisierende, importierte, synchronisierte und fehlgeschlagene Werte. Erfolgreiches Schreiben entfernt den vorgemerkten Wert; ein Graph-Fehler bleibt mit dem vorgemerkten Wert sichtbar. „Ablehnen“ entfernt die Vormerkung ohne Microsoft-Schreibzugriff. Der ausführende Akteur wird explizit übergeben. Tokenablage, Verschlüsselung und Konfigurationsschlüssel ändern sich durch die Auslagerung nicht.

Lokal mit kontrollierten Graph-Antworten geprüft; keine Produktivwerte geändert. Vor einer Auslieferung die zusammengehörigen Signaturklassen, Views und alle Aufrufer gemeinsam übernehmen. Neue Migrationen oder externe Runtime-URLs sind nicht erforderlich.


### WeMail-Zuordnung: Firmen-Livesuche und Mail-Erkennung (09.09.2026)

Unter `/mail/assign` und dem bisherigen Anhang-Zuordnungslink wird die Firma per Livesuche gewählt. Gesucht wird nach Name, Kundennummer, Ort/PLZ, UID und E-Mail. Die Suche beginnt ab zwei Zeichen; pro Abruf erscheinen höchstens 20 Treffer. Bei mehr Treffern die Firmensuche eingrenzen. Nach Firmenwahl erscheinen ausschließlich deren nicht gelöschte Leads; Betreff/Leadnummer sind durchsuchbar und weitere Treffer können nachgeladen werden. Die bisherige globale Liste der letzten 300 Leads entfällt.

Die ausgewählte Microsoft-Nachricht wird einschließlich Absender und An/CC-Empfängern geladen. Ein Treffer über Ansprechpartner-/Firmen-E-Mail oder eine eindeutige Firmendomain belegt die Firma vor. Bei Nachrichten vom ausgewählten eigenen Postfach werden stattdessen die Empfänger ausgewertet. Öffentliche Mailprovider werden nicht über die Domain geraten; bei mehreren erkannten Empfängerfirmen oder fehlender Zuordnung bleibt die Suche manuell. Die Vorbelegung ist sichtbar und änderbar. Eine bereits bewusst gewählte Firma beziehungsweise ein vorgegebenes Leadziel hat Vorrang. Der Lead wird weiterhin bewusst ausgewählt.

Jede Änderung des Firmensuchtexts verwirft die vorherige Firma und das Leadziel sofort. Verspätete Suchantworten können keine alte Auswahl zurücksetzen. Vor einem Import prüft der Server Firma, Leadzugehörigkeit und Löschstatus. Nachricht, Verbindung, Postfach und Ordner bleiben im Formular erhalten; bei Zuordnungsfehlern werden Firma/Ziel für den erneuten Versuch mitgeführt.

Der neue lesende Endpunkt `/mail/assign/search` verlangt wie die Zuordnung `customers.edit` und eine Anmeldung. Suchabfragen lesen ausschließlich lokale Stammdaten; sie lösen keine Microsoft-Schreibaktionen aus. Services `WeMailAssignmentSelectionService`/`WeMailAssignmentService`, Lookup-/Inbox-Controller, Routentabelle, `mail/assign.php` und `public/assets/admin/wemail-assignment.js` gemeinsam ausliefern. Keine Migration, neue Einstellung oder externe Runtime-Quelle. Lokale PHP-Regressionen und JavaScript-Interaktionstests mit kontrollierten Antwortfolgen; kein Deployment oder produktiver Mailimport durch dieses Arbeitspaket.

Bei der Zuordnung zu einem bestehenden Lead kann zusätzlich dessen **Ansprechpartner** gewählt werden. Die Liste enthält nur aktive, nicht gelöschte Kontakte des gewählten Unternehmens. Eine eindeutige genaue E-Mail-Übereinstimmung belegt den Kontakt vor; bei eigenen gesendeten Nachrichten werden An/CC ausgewertet. Mehrere passende Kontakte werden nicht automatisch entschieden. Ein ausdrücklich vorgegebenes Leadziel kann ohne Mailtreffer seinen bisherigen Ansprechpartner vorbelegen. Die Auswahl ist vor dem Import änderbar und wird im Lead hinterlegt; **Bisherigen Ansprechpartner beibehalten** verändert dessen Zuordnung nicht.

Ein Firmenwechsel setzt die Kontaktliste zurück und lädt die Kontakte der neuen Firma. Manipulierte, fremde oder inzwischen deaktivierte Kontakt-IDs werden vor dem Import abgewiesen. Mail-Verlauf und Kontaktänderung werden in derselben Datenbanktransaktion gespeichert; Kontaktänderungen erscheinen im Audit als `lead.mail_contact_assigned`. Die Zuordnung von Anhängen direkt zu einem Unternehmen ändert keinen Leadkontakt. Die bestehende Berechtigung `customers.edit` und der CSRF-Schutz gelten weiter. Keine Migration erforderlich; `LeadMailContactService`, angepasste Import-/Zuordnungsdienste, Controller, View und `wemail-assignment.js` gemeinsam bereitstellen.

## Lead-Mitteilungen und Termineinladungen

Automatische Lead-Änderungsmails sind ausschließlich interne Zusammenfassungen (fünf Minuten nach der letzten Änderung). Kundenadressen, Kundenansprechpartner und externe Teilnehmer werden daraus nicht benachrichtigt. Outlook erhält Teilnehmer nur bei der Leadart **Termin** und nur aus der ausdrücklich gespeicherten Teilnehmerliste. Die reine Zuordnung eines Unternehmens oder Kundenansprechpartners ist keine Einladung.

Änderungen an Termindatum, Uhrzeit, Teilnehmern und Ort werden weiterhin unmittelbar mit Outlook synchronisiert; die eingetragenen Teilnehmer erhalten die entsprechenden Outlook-Aktualisierungen. Unverändertes Speichern und reine Status-, Ergebnis- oder Verlaufsänderungen dürfen keine Terminaktualisierung auslösen. Die Fünf-Minuten-Wartezeit gilt nicht für Outlook-Einladungen, Terminänderungen oder Absagen.


## HTML-Darstellung importierter Lead-Mails

Im Bearbeitungsverlauf wird die gespeicherte HTML-Mail mit Betreff, Absender, Empfängern und Datum angezeigt. Die Zuordnung erfolgt ausschließlich innerhalb desselben Leads über den vollständigen unveränderten Importtext. Dadurch profitieren auch ältere Importe mit vorhandenem `body_html`; bearbeitete Verlaufstexte und Importe ohne gespeichertes HTML bleiben als Text sichtbar. Die unveränderte Beschreibung eines aus Outlook angelegten Leads verwendet dieselbe Darstellung, wenn die Nachrichten-ID übereinstimmt. PDF und Benachrichtigungen verwenden weiterhin den vorhandenen Text.

Die Darstellung liegt in einem isolierten iframe ohne Skript- oder Parent-Zugriff; aktive Elemente, Weiterleitungen und unsichere Links werden entfernt. Inline-Styles und Tabellen bleiben erhalten. HTTPS-Bilder können beim Anzeigen vom Browser geladen werden. Bei neuen Importen werden CID-Bilder über den bestehenden Microsoft-Anhangdienst eingebettet (PNG/JPEG/GIF/WebP/BMP, maximal 5 MB je Bild und 15 MB insgesamt); dafür sind keine zusätzlichen Berechtigungen erforderlich. Bereits früher ohne Bilddaten gespeicherte CID-Bilder werden erst durch einen erneuten Mailimport ergänzt. EML-/Anhangimporte löschen einen bereits gespeicherten Mailtext nicht mehr.

`LeadImportedMailService`, `LeadImportedMailRenderer`, Importdienst, Lead-Controller, beide Lead-Views und `public/assets/admin/lead-imported-mail.css` gemeinsam ausliefern. Keine Migration, neue Einstellung oder neue externe Runtime-URL. Tests verwenden lokale Mail-Fixtures und kontrollierte Graph-Antworten; kein produktiver Mailabruf für diese Änderung.
