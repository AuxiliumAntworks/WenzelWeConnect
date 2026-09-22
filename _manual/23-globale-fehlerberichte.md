# 23 – Globale 500-Fehlerberichte an Sysadmins

## Einrichtung

`ServerErrorMonitor` wird vor dem Anwendungsbootstrap registriert. Unbehandelte Exceptions, fatale PHP-Fehler und durch PHP gesetzte HTTP-Antworten ab Status 500 werden als geschützte JSON-Berichte gespeichert. Benannte Controller für Angebote, Leads, Ausschreibungs-Reminder, Dokumente, Mail-Suche, Intermodal-Abfragen und System-Cron geben bereits abgefangene Exceptions ausdrücklich weiter, damit ihr Stacktrace erhalten bleibt.

Empfänger sind **alle aktiven Benutzer mit Rolle Sysadmin**, erkannt über Rollencode oder bisherigen Rollennamen. Die Rolle Superadmin allein genügt nicht. Benutzer-E-Mail und Aktivstatus müssen gepflegt sein. Optional können über `SYSTEM_ERROR_NOTIFICATION_EMAILS` zusätzliche, administrierte Notfalladressen gesetzt werden (Komma, Semikolon oder Leerraum getrennt). Es gibt keine fest eingebaute Empfängeradresse und keine Kopplung an Shipping.net-Berichtsempfänger.

Nach dem Anwendungsbootstrap wird ein Versand-Callback am Monitor registriert. Nach einer erfassten Fehlerantwort versucht die Anwendung den Versand direkt; unter PHP-FPM wird die Antwort vorher mit `fastcgi_finish_request()` abgeschlossen. Erfolgreiche Requests lösen keinen Versand aus. Die vorhandenen Dateisperren, Bündelung und Wiederholungsfristen gelten auch hier. Fehler vor abgeschlossenem Bootstrap bleiben in der Queue. Versandprobleme erzeugen keine neue Fehler-Mail. Ohne PHP-FPM kann der Versand die Beendigung des Requests verzögern.

Zusätzlich weiterhin die Plesk-Aufgabe **„PHP-Skript ausführen“**, minütlich (`* * * * *`), ohne Argument:

```text
httpdocs/tools/process-system-errors.php
```

Dieses Werkzeug ist ausschließlich lokal per PHP-CLI ausführbar; HTTP-Aufrufe erhalten 404. Es lädt weder den Frontcontroller noch den datenbankabhängigen System-Cron-Schlüssel. Betriebssystemrechte schützen den Aufruf. Derselbe Hosting-Benutzer wie PHP-FPM muss auf `.env` und die Queue zugreifen können. CLI-PHP benötigt dieselben Erweiterungen und Mailkonfiguration wie die Anwendung.

Der reguläre Versand nutzt die bestehende Systemmail-Konfiguration (`offer_mail_transport`: PHP mail, SMTP oder Microsoft Graph mit Systemverbindung). Die Diagnosemail ist Klartext ohne Anwendungstemplate. `SYSTEM_ERROR_MAIL_FROM` überschreibt optional die Systemmail-Absenderadresse. Bei nicht erreichbarer Datenbank sind **beide** Env-Werte `SYSTEM_ERROR_MAIL_FROM` und `SYSTEM_ERROR_NOTIFICATION_EMAILS` sowie funktionsfähiges lokales PHP `mail()` erforderlich. Fehlt diese Notfallkonfiguration, bleiben Berichte bis zur Wiederherstellung gespeichert. SMTP-/Graph-Konfiguration wird nicht in Queue-Dateien kopiert.

## Inhalt und Schutz

Ein Bericht enthält Referenz `ERR-…`, UTC-Zeitpunkt, HTTP-Methode und Pfad, freigegebene Objekt-IDs, angemeldete Benutzer-ID, Fehlertyp, bereinigte Meldung, Datei/Zeile, bis zu 40 Stackframes ohne Argumente, bis zu fünf verkettete Fehlerursachen, PHP-Version/SAPI, Build, Laufzeit und maximal belegten Speicher. Für bereits abgefangene 500-Antworten ohne weitergereichte Exception ist nur der Request-Kontext verfügbar; der Bericht verweist dann auf das PHP-Log. Fatale Fehler liefern Datei, Zeile und bereinigte Meldung; ihr argumenthaltiger Text-Stack wird nicht übernommen.

Objektwerte aus der Query und bei POST aus dem Formular werden ausschließlich für `id`, `customer_id`, `offer_id`, `lead_id`, `tender_id`, `request_id`, `document_id`, `run`, `job` und `page` mit begrenztem Zeichenformat aufgenommen. Lange Hex-Pfadsegmente werden maskiert. Keine Kopie von Request-Body, Uploads, Session, Cookies, Authorization-Headern oder Umgebung. Bekannte Secretwerte, Formular-/Cookiewerte ab vier Zeichen, URLs und typische Kennwort-/Tokenangaben werden aus Fehlermeldungen entfernt. Freitext-Exceptions dürfen grundsätzlich keine Nutzdaten oder Secrets enthalten; automatische Maskierung ersetzt diese Entwicklungsregel nicht.

Unbehandelte Fehler zeigen eine generische HTML-/JSON-Antwort mit Fehlerreferenz; die Referenz steht außerdem im PHP-Log und, solange Header noch möglich sind, in `X-Wenzel-Error-Reference`. Bereits bestehende fachliche Fehlerseiten behalten ihre Ausgabe. Es werden keine kompletten Serverlogs per Mail versendet.

## Queue, Wiederholung und Betrieb

- Standardablage `storage/system-error-reports/`, alternativ absoluter Pfad `SYSTEM_ERROR_REPORT_DIR`. Verzeichnis 0700, Berichtsdateien 0600, `.htaccess` mit `Require all denied`; bei Nginx direkten Zugriff separat sperren. Speicherplatz überwachen und Ablage in das geschützte Backup aufnehmen. Für Fehler vor dem Laden der `.env` gilt der Standardpfad, außer die Variable wird bereits durch die Prozessumgebung gesetzt.
- Dateien werden unter stabiler Dateisperre atomar ersetzt. Gleichartige Fehler nach Typ, Meldung, Datei/Zeile und Route werden gebündelt; Anzahl, erste und letzte Referenz sowie letzter Zeitpunkt bleiben erhalten. Nach einer Mail werden weitere Vorfälle frühestens nach zehn Minuten als Folgebericht gesendet.
- Pro Workeraufruf höchstens zehn Versandversuche. Fehler bleiben `pending`; Wiederholung nach einer Minute, anschließend exponentiell bis maximal einer Stunde. Es erfolgt keine Benachrichtigung über einen Benachrichtigungsfehler, um Schleifen zu vermeiden. Cron meldet Fehler per Exitcode und PHP-Log. Eine Unterbrechung nach Mailannahme, aber vor Speicherung kann eine doppelte Diagnosemail verursachen; Referenz erlaubt die Zuordnung.
- Bei ausbleibenden Mails: Plesk-Cronstatus, Dateirechte/freien Speicher, `status`, `attempts`, `next_attempt` und `last_error` der Queue sowie Mailtransport und aktive Sysadmin-Adressen prüfen. Nach Behebung läuft die Wiederholung automatisch weiter. Keine Queue-Dateien öffentlich anbieten.
- Aufbewahrung betrieblich festlegen, empfohlen 30 Tage nach bestätigtem Versand. Bereinigung bei gestopptem Worker und gesperrtem Webzugriff durchführen; ausschließlich alte `sent`-Berichte samt zugehöriger `.lock` löschen. Wartende Berichte nicht löschen.

Die Anwendung kann keine Fehler melden, bei denen PHP gar nicht startet (Webserver/Proxy, PHP-FPM-Ausfall, Syntaxfehler bereits im Frontcontroller vor Registrierung, Prozessabbruch durch das Betriebssystem). Dafür bleiben das Hosting-Monitoring und die Serverlogs erforderlich. Ist das Dateisystem nicht beschreibbar, verbleibt nur der Eintrag im PHP-Fehlerlog.

## Auslieferung und Prüfung

Monitor, `app/bootstrap.php`, Versandservices, M365-Serviceanpassung, Controller, `public/index.php` und CLI-Werkzeug gemeinsam ausliefern. Keine zusätzliche Migration für Fehlerberichte. Cron und Absender/Empfänger vor Aktivierung prüfen. Die Bootstrapänderung ist eine technische Ausnahme gemäß Repository-Regel und enthält keine Fachlogik.

Regressionen prüfen Empfängerrechte, Maskierung, Gruppierung, Versandfehler/Retry, CLI-Fehlercodes, echten lokalen HTTP-500 inklusive JSON, Datenbankausfall mit Testtransport sowie Versand ohne Frontcontroller-Helfer. Tests versenden keine echten Mails.

Die Sofortversand-Erweiterung benötigt keine neue Migration. `php tests/system_error_notification_test.php` prüft zusätzlich den echten Bootstrap-/Shutdown-Ablauf mit Testtransport: Exceptions, Fatals und HTTP 500 werden an aktive Sysadmins geschickt, erfolgreiche Requests bleiben still, POST-IDs werden aufgenommen und Secrets maskiert. Fehlgeschlagener Versand bleibt ohne Rekursion zur Wiederholung eingereiht. Produktive Empfänger, Mailtransport und Cron müssen nach Deployment auf dem Server geprüft werden.
# Darstellung der 500-Seite (22.09.2026)

`ServerErrorMonitor` setzt die maskierte Fehlerreferenz in den Platzhalter `<!-- WENZEL_ERROR_REFERENCE -->` innerhalb der Fehlerkarte. Die statischen Vorlagen bleiben auch ohne PHP nutzbar; ohne eingesetzte Referenz bleibt der Platzhalter unsichtbar. Das Wenzel-Logo ist als SVG direkt eingebettet und benötigt weder Datenbank noch Bildabruf. Die Referenz kann auf kleinen Bildschirmen umbrechen.

Gemeinsam ausliefern: `app/Core/ServerErrorMonitor.php`, `_error/500.html`, `_error/internal_server_error.html`, `public/errors/500.html` und `public/error-500.html`. Bei serverseitig vorgezogenen Kopien in übergeordneten `_error/`- oder `error_docs/`-Verzeichnissen auch diese durch die aktualisierte Vorlage ersetzen. Ältere Vorlagen ohne Platzhalter erhalten die Referenz ersatzweise vor `</main>` beziehungsweise `</body>`. Keine Migration erforderlich. Prüfungen: `node tests/server_error_http_test.js` und `node tests/error_page_browser_test.js` (Playwright).
