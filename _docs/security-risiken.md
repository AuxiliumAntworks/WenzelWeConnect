# Sicherheitsrisiken und Umsetzungsanweisungen

Stand: 2026-09-15 (nachfolgende ältere Befundliste bleibt als Historie erhalten)

## Nachprüfung vom 15.09.2026 – lokaler Stand, Deployment ausständig

| Befund | Umsetzung / verbleibende Arbeit |
| --- | --- |
| TASK-011 | Login, 2FA und Geräteprüfung geben nur eine AUTH-Fehlerreferenz aus; Details ausschließlich im Serverlog, auch bei APP_DEBUG. |
| NEW-SEC-01 | Gemeinsamer Uploadservice prüft Größe/Inhalt und bereinigt SVGs. Bestehende SVGs über Kontakt-Asset- und Kundenlogo-Route ebenfalls bereinigt; statische SVG-Sandbox in beiden Apache-Konfigurationen. Tatsächliche Server-/CDN-Header nach Deployment prüfen. |
| NEW-SEC-03 | Neue Installationen verwenden APP_KEY-Ableitung, vorhandene Schlüssel werden zum Erhalt bestehender Codes/Integrationstokens mit APP_KEY verpackt. Kontrolliertes Upgrade erforderlich; ältere Backups/Logs können weiter Klartextschlüssel enthalten. |
| NEW-SEC-02 / DUP-01 | Gemeinsame CSRF-Klasse ersetzt doppelte Prüfung. Leere Tokens auf Authentifizierungspfaden abgelehnt; Sitzungsablauf-Ausnahme bleibt nur für geschützte Admin-Routen erhalten. |
| NEW-SEC-04 | Teilweise behoben: strukturelle CSP erzwungen. Strikte Skriptpolicy weiterhin offen; Inline-Skripte/Ereignisattribute müssen zuerst migriert werden. Ressourcenpolicy bleibt Report-Only ohne zentralen Report-Empfänger. |

Regressionen und verbindliche Betriebs-/Rollback-Schritte: [_manual/05-deployment-und-updates.md](../_manual/05-deployment-und-updates.md), Schutzgrenzen: [_manual/07-sicherheit-und-notfall.md](../_manual/07-sicherheit-und-notfall.md). Keine produktive Umstellung oder Datenmigration durch diese lokale Prüfung.

Diese Liste priorisiert die aktuell erkennbaren Sicherheitsrisiken der
Codebasis nach Kritikalitaet. Sie ist als Arbeitsdokument gedacht: Jeder Punkt
enthaelt Risiko, betroffene Stellen, konkrete Umsetzung und Pruefkriterium.

## Kritikalitaetsstufen

| Stufe | Bedeutung |
| --- | --- |
| Kritisch | Kann unmittelbar zu Accountuebernahme, Datenabfluss oder Systemkompromittierung fuehren |
| Hoch | Kann sensible Daten offenlegen oder wichtige Schutzmechanismen umgehen |
| Mittel | Erhoeht Angriffsoberflaeche oder erschwert sicheren Betrieb |
| Niedrig | Haertet das System und reduziert langfristige Risiken |

## 1. Kritisch: Oeffentlich erreichbares Admin-Setup-Script

### Risiko

`public/work/create_admin.php` kann ueber Webzugriff einen Admin-Benutzer mit
fest hinterlegten Zugangsdaten anlegen und gibt danach Passwort, TOTP-Secret
und Authenticator-URI aus. Das ist ein unmittelbares Accountuebernahme-Risiko.

### Betroffene Dateien

- `public/work/create_admin.php`
- `public/work/index.php`
- `.htaccess`

Die `.htaccess` routete zuvor explizit:

```apache
RewriteRule ^work/?$ public/work/index.php [QSA,L]
RewriteRule ^work/(.*)$ public/work/$1 [QSA,L]
```

### Sofortmassnahme

1. Erledigt am 2026-06-30: `public/work/create_admin.php` aus dem Deployment entfernt.
2. Erledigt am 2026-06-30: `public/work/index.php` aus dem Deployment entfernt.
3. Erledigt am 2026-06-30: Die beiden `work`-RewriteRules aus `.htaccess` entfernt.
4. Pruefen, ob auf dem Server `/work` und `/work/create_admin.php` noch
   erreichbar sind.

### Sichere Alternative

Falls ein Admin-Seed weiter gebraucht wird:

- nur als CLI-Script unter `_database/seeds/` oder `tools/`
- kein Webzugriff
- Passwort nur interaktiv oder ueber einmalige sichere Eingabe
- TOTP-Secret nicht im Browser ausgeben
- nach Ausfuehrung Passwortwechsel erzwingen

### Pruefkriterium

Diese URLs muessen `404` oder `403` liefern:

- `/work`
- `/work/`
- `/work/create_admin.php`
- `/public/work/create_admin.php`

## 2. Kritisch: Debug- und Installationsdateien im Public-Bereich

### Risiko

Debug- und Installationsseiten geben Systeminformationen, PHP-Version,
Document-Root, Tabellenstatus oder Datenbankfehler aus. Das hilft Angreifern
bei Reconnaissance und kann interne Struktur offenlegen.

### Betroffene Dateien

- `public/debug_500.php`
- `public/install_check.php`
- `public/admin/rewrite-test.php`
- `public/admin/_direct_bootstrap.php` wegen vormals aktivem `display_errors = 1`

### Umsetzung

1. Erledigt am 2026-06-30: `public/debug_500.php` geloescht.
2. Erledigt am 2026-06-30: `public/install_check.php` geloescht.
3. Erledigt am 2026-06-30: `public/admin/rewrite-test.php` geloescht.
4. Erledigt am 2026-06-30: In `public/admin/_direct_bootstrap.php` fuer Produktion gesetzt:

```php
ini_set('display_errors', '0');
error_reporting(E_ALL);
```

5. Erledigt am 2026-06-30: Fatal Errors werden per `error_log()` protokolliert und nicht im Browser mit Details angezeigt.
6. Erledigt am 2026-06-30: Alte Diagnose-URLs werden per Rewrite-Regel mit HTTP 404 blockiert; produktive Links auf `/debug_500.php` wurden entfernt.

### Pruefkriterium

Folgende URLs duerfen keine Systemdetails anzeigen:

- `/debug_500.php`
- `/install_check.php`
- `/admin/rewrite-test.php`

## 3. Kritisch: Deployment-Zugangsdaten in `.vscode/sftp.json`

### Risiko

`.vscode/sftp.json` enthaelt Serveradresse, FTP-Protokoll, Port und Username.
Auch ohne Passwort ist das eine sensitive Deployment-Konfiguration. Zusaetzlich
ist FTP unverschluesselt und damit fuer Zugangsdaten und Quellcode-Uploads
ungeeignet.

### Betroffene Datei

- `.vscode/sftp.json`

### Umsetzung

1. `.vscode/sftp.json` aus dem Repository entfernen.
2. `.gitignore` erweitern:

```gitignore
.vscode/
!.vscode/extensions.json
!.vscode/settings.example.json
```

3. Falls die Datei bereits committet wurde: Git-Historie auf Secrets pruefen.
4. FTP durch SFTP oder SSH-basiertes Deployment ersetzen.
5. Lokale persoenliche Deploy-Konfiguration nicht versionieren.

### Pruefkriterium

`git status` zeigt keine `.vscode/sftp.json` mehr als versionierte Datei.
Deployment erfolgt nicht mehr ueber unverschluesseltes FTP.

## 4. Hoch: `.env` und Secrets muessen konsequent ausserhalb von Git bleiben

### Risiko

`.env` enthaelt lokale und Remote-Datenbankzugangsdaten sowie weitere Secrets.
Die Datei steht zwar in `.gitignore`, muss aber trotzdem auf versehentliche
Versionierung und Weitergabe geprueft werden.

### Betroffene Dateien

- `.env`
- `.gitignore`
- alle generierten Dokumentationen unter `_docs`

### Umsetzung

1. Pruefen, ob `.env` jemals committet wurde:

```bash
git log --all -- .env
```

2. Falls ja: Zugangsdaten rotieren und Git-Historie bereinigen.
3. `.env.example` mit Platzhaltern anlegen, aber ohne echte Werte.
4. Dokumentationen duerfen nur Schluesselnamen nennen, keine Werte.
5. In `_docs` keine Hosts, Usernames, Tokens oder Passwoerter aufnehmen.

### Pruefkriterium

- `.env` ist nicht versioniert.
- `.env.example` existiert mit Platzhaltern.
- Keine echten Secrets in `_docs`, `_readme`, `.vscode` oder Git-Historie.

## 5. Hoch: Anzeige von TOTP-Secrets in Admin-UI

### Risiko

In der Benutzerverwaltung wird der aktuelle TOTP-Secret angezeigt. Wenn ein
Admin-Account oder eine Admin-Session kompromittiert ist, koennen 2FA-Secrets
anderer Benutzer offengelegt werden.

### Betroffene Stelle

- `public/index.php`, Bereich Benutzerverwaltung, Ausgabe:

```php
Aktueller TOTP-Secret
```

### Umsetzung

1. Erledigt am 2026-07-01: Bestehende TOTP-Secrets werden nicht mehr im Klartext angezeigt.
2. Erledigt am 2026-07-01: Nur Status anzeigen:

```text
2FA eingerichtet: ja/nein
```

3. Erledigt am 2026-07-01: Reset-Funktion anbieten:

- "2FA zuruecksetzen"
- neues Secret erzeugen
- Secret nur einmalig direkt nach Reset anzeigen
- Reset im Audit-Log protokollieren

4. Offen: Langfristig TOTP-Secrets verschluesselt speichern, nicht nur als Textwert.

### Pruefkriterium

In der Benutzerverwaltung ist kein bestehender TOTP-Secret im Klartext sichtbar.

## 6. Hoch: OAuth-/Mail-Secrets und Tokens in Datenbank-Einstellungen

### Risiko

Microsoft 365 Client Secrets, Access Tokens und Refresh Tokens werden ueber
Einstellungen und Tabellen verwaltet. Wenn diese Werte unverschluesselt in der
Datenbank liegen oder im Adminbereich versehentlich sichtbar werden, kann Mail-
oder Graph-Zugriff kompromittiert werden.

### Betroffene Bereiche

- Microsoft 365 OAuth Einstellungen
- `offer_mail_m365_client_secret`
- `offer_mail_m365_access_token`
- `offer_mail_m365_refresh_token`
- `auth_m365_client_secret`
- `user_m365_connections`
- `user_m365_mailboxes`

### Umsetzung

1. Secrets nie als Klartext in Formularwerten zurueckgeben.
2. Secrets beim Speichern verschluesseln.
3. Bestehende Klartextwerte migrieren.
4. Maskierte Anzeige verwenden:

```text
gesetzt / nicht gesetzt
```

5. Token-Zugriffe im Audit-Log protokollieren, aber Werte nie loggen.
6. Rechte pruefen: Nur Superadmin darf technische OAuth-Secrets setzen.

### Pruefkriterium

Kein OAuth Secret oder Refresh Token ist im HTML, Log oder Export im Klartext
sichtbar.

## 7. Hoch: Uploads und Dateiauslieferung haerten

### Risiko

Es gibt mehrere Upload- und Downloadpfade fuer Dokumente, Logos, PDFs,
Tender-Anhaenge, Lead-Dokumente und Branding-Dateien. Uploads koennen zu
Malware-Ablage, unerwarteten Dateitypen oder Pfadproblemen fuehren, wenn sie
nicht zentral validiert werden.

### Betroffene Stellen

- `public/index.php` Uploads mit `move_uploaded_file`
- Tender-Dokumente
- Lead-Dokumente
- Branding-Dateien
- Letterhead PDFs
- Destination Icons

### Umsetzung

1. Zentrale Upload-Policy anlegen, z. B. `app/Security/UploadPolicy.php`.
2. Pro Upload-Typ erlaubte MIME-Typen und Dateiendungen definieren.
3. Dateigroessenlimit serverseitig pruefen.
4. Dateinamen immer neu generieren, Originalnamen nur als Metadaten speichern.
5. Uploads ausserhalb von `public/` speichern.
6. Downloads nur ueber kontrollierte Controller ausliefern.
7. `X-Content-Type-Options: nosniff` bei Downloads setzen.
8. SVG-Uploads besonders streng behandeln oder deaktivieren, da SVG Script- und
   External-Reference-Risiken hat.

### Pruefkriterium

Ein `.php`, `.html` oder unerlaubtes `.svg` kann nicht hochgeladen und direkt
ausgefuehrt oder im Browser interpretiert werden.

## 8. Hoch: Fehlende zentrale Security Header

### Risiko

Einige Antworten setzen einzelne Header wie `X-Robots-Tag` oder
`X-Content-Type-Options`, aber es gibt keine klar erkennbare zentrale Policy
fuer alle HTML-Antworten.

### Umsetzung

Zentral in Layout/Frontcontroller setzen:

```php
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
```

Nur wenn HTTPS sicher aktiv ist:

```php
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
```

CSP vorsichtig einfuehren, zuerst report-only:

```php
header("Content-Security-Policy-Report-Only: default-src 'self'; report-uri /csp-report");
```

### Pruefkriterium

Admin-HTML-Antworten enthalten konsistente Security Header.

## 9. Hoch: Cron- und Webhook-Endpunkte absichern

### Risiko

Cron- und Webhook-Endpunkte koennen Aktionen ausloesen oder Daten synchronisieren.
Wenn sie ohne Token, IP-Einschraenkung oder Signatur erreichbar sind, koennen
sie missbraucht werden.

### Betroffene Pfade

- `public/cron/lead-calendar-sync/index.php`
- `public/cron/revenue-import/index.php`
- `public/cron/sales-reminders/index.php`
- Microsoft Graph Webhook-/Sync-Routen
- Tender Reminder Routen

### Umsetzung

1. Cron-Token in `.env` definieren, z. B. `CRON_SECRET`.
2. Cron-Endpunkte nur mit Header erlauben:

```text
X-Cron-Secret: ...
```

3. Alternativ nur CLI-Crons verwenden und Webzugriff sperren.
4. Webhooks mit Provider-Signatur oder Validierungstoken pruefen.
5. Rate-Limits fuer Cron-/Webhook-Endpunkte setzen.

### Pruefkriterium

Cron-URLs ohne gueltiges Secret liefern `403`.

## 10. Mittel: Login-Bruteforce und Session-Haertung pruefen

### Risiko

Sessions setzen bereits `httponly` und `samesite=Lax`; `secure` ist an HTTPS
gekoppelt. Es sollte zusaetzlich klar geprueft werden, ob Login-Versuche
begrenzt werden.

### Umsetzung

1. Login-Rate-Limit pro IP und pro Benutzer einfuehren.
2. Fehlversuche auditieren.
3. Session-ID nach Login und 2FA erneuern:

```php
session_regenerate_id(true);
```

4. In Produktion HTTPS erzwingen.
5. `APP_DEBUG=false` in Produktion erzwingen.

### Pruefkriterium

Mehrere falsche Loginversuche fuehren zu temporaerer Sperre oder Verzoegerung.

## 11. Mittel: Direkte SQL-Migrationen im Request-Lifecycle reduzieren

### Risiko

Viele Schema-Reparaturen laufen in Runtime-Code. Das kann bei normalen Requests
Schemaaenderungen ausloesen und Fehlerbilder erzeugen, die schwer kontrollierbar
sind.

### Umsetzung

1. Migration Runner einfuehren.
2. Runtime-`ALTER TABLE` schrittweise in Migrationen ueberfuehren.
3. Produktionsrequests sollen Schema nur lesen, nicht reparieren.
4. Tabelle `schema_migrations` einfuehren.

### Pruefkriterium

Normale Admin-Seiten fuehren keine `ALTER TABLE`-Statements mehr aus.

Status 20.07.2026: Der CLI-Migration-Runner samt `schema_migrations`, Baseline,
Checksum-Prüfung und Parallel-Lock ist eingeführt. Neue Schemaänderungen werden
als SQL-Migration über `tools/migrate.php` ausgerollt. Die schrittweise Entfernung
der historischen Runtime-Selbstheilungen bleibt ein separater Bereinigungspfad.

## 12. Mittel: Mail-Header-Injection absichern

### Risiko

Mails werden teilweise manuell mit Headern gebaut. Wenn Empfaenger, Reply-To,
CC, BCC oder Betreff nicht strikt normalisiert werden, besteht Risiko fuer
Header Injection.

### Umsetzung

1. Zentrale Mail-Adressvalidierung nutzen.
2. CR/LF aus Headerwerten entfernen.
3. Fuer To/CC/BCC nur `filter_var($email, FILTER_VALIDATE_EMAIL)` zulassen.
4. Betreff normalisieren und keine ungeprueften Header uebernehmen.
5. Langfristig Mailer-Bibliothek nutzen.

### Pruefkriterium

Mail-Felder mit `\r\nBcc:` werden abgelehnt oder neutralisiert.

Status 18.07.2026: umgesetzt. Die zentrale Bereinigung und der automatisierte Regressionstest
`tests/mail_header_injection_test.php` decken die Header-Konstruktion aller Versandwege ab.

## 13. Mittel: FTP durch SFTP/SSH ersetzen

### Risiko

FTP ueber Port 21 ist unverschluesselt. Zugangsdaten und Upload-Inhalte koennen
auf dem Transportweg mitgelesen werden.

### Umsetzung

1. Hosting auf SFTP/SSH-Zugang pruefen.
2. VS-Code-Deploy-Konfiguration auf `sftp` umstellen.
3. FTP-Zugang deaktivieren, falls moeglich.
4. Deployment nicht mehr ueber versionierte `.vscode`-Dateien steuern.

### Pruefkriterium

Deployment nutzt SFTP oder SSH, nicht FTP.

## 14. Mittel: Zugriff auf Dokumentations- und Projektdateien pruefen

### Risiko

Die `.htaccess` routet existierende Dateien/Ordner durch, bevor auf `public`
umgeschrieben wird. Wenn die Domain auf das Projektroot zeigt, koennen
Projektdateien ausserhalb von `public` erreichbar sein.

### Betroffene Datei

- `.htaccess`

Problematische Regel:

```apache
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [L]
```

### Umsetzung

1. Webserver-DocumentRoot idealerweise direkt auf `public/` setzen.
2. Falls nicht moeglich: Zugriff auf sensible Pfade explizit sperren:

```apache
RewriteRule ^(\.env|\.git|_docs|_database|_readme|storage|vendor|app|tools)(/|$) - [F,L]
```

3. Pruefen, ob `_docs`, `_database`, `.env`, `vendor` oder `app` per HTTP
   erreichbar sind.

### Pruefkriterium

Direkte Aufrufe wie `/_docs/changelogs.md`, `/.env`, `/app/bootstrap.php` und
`/_database/migrations/001_core.sql` liefern `403` oder `404`.

## 15. Niedrig: Security-Checkliste in Deployment aufnehmen

### Risiko

Einmalige Korrekturen koennen spaeter durch Deployments wieder verloren gehen.

### Umsetzung

Vor jedem Deployment pruefen:

- Keine Debug-/Setup-Dateien in `public`
- Keine echten Secrets in Git
- `.env` nicht versioniert
- FTP nicht verwendet
- Security Header aktiv
- Cron-Endpunkte geschuetzt
- Uploads validiert
- `APP_DEBUG=false`

### Pruefkriterium

Deployment erfolgt erst nach abgehakter Security-Checkliste.

## 16. Niedrig: mPDF-Annotation-Dateizugriff (FINDING-048 / TASK-055)

### Rechercheergebnis vom 20.07.2026

Die gemeldete Schwachstelle [CVE-2022-50897](https://nvd.nist.gov/vuln/detail/CVE-2022-50897)
betrifft manipulierte `<annotation file="...">`-Parameter. Der CVE-Eintrag wurde
erst im Januar 2026 veröffentlicht und nennt mPDF 7.0 als betroffen. Die
[offizielle mPDF-Dokumentation](https://mpdf.github.io/reference/html-control-tags/annotation.html)
beschreibt dagegen seit Version 7.0 eine standardmäßig deaktivierte
Dateieinbettung: `file` wird nur bei explizitem `allowAnnotationFiles=true`
verarbeitet. Ein eigener korrigierter Release wird im CVE nicht ausgewiesen.

Die Anwendung verwendet laut `composer.lock` mPDF 8.3.1. Im installierten Code
ist `allowAnnotationFiles=false` der Standard. Keine der drei mPDF-Instanzen in
`public/index.php` aktiviert die Option. Die dritte Instanz führt ausschließlich
bereits erzeugte PDF-Seiten zusammen und ruft `WriteHTML()` nicht auf.

Es existieren zwei anwendungsseitige HTML-Eingabepfade:

1. `wenzel_lead_pdf_binary()` schreibt CSS und den Leadbericht. Datenbanktexte
   werden escaped; Editor.js-Inhalte laufen über `editorjs_html()`.
2. `render_offer_pdf_mpdf()` übergibt das erzeugte Angebots- bzw.
   Kooperations-HTML segmentiert über `offer_mpdf_write_html_segmented()`.
   Freitexte und Editor.js-Ausgaben laufen über `offer_content_html_for_pdf()`
   und anschließend `editorjs_html()`.

`editorjs_html()` verwendet `editorjs_clean_inline_html()`. Dessen DOM-Allowlist
erhält nur `b`, `i`, `strong`, `em`, `u` und `br`, entfernt Attribute und wickelt
unbekannte Elemente aus. Ein eingeschleustes `<annotation>`-Element erreicht
`WriteHTML()` daher nicht. Im übrigen Anwendungscode gibt es kein
`<annotation>`-Tag und keine Aktivierung von `allowAnnotationFiles`.

### Manuelle Prüfung

- Ein Editor.js-Payload mit `<annotation content="x" file="/etc/passwd">`
  wurde zu `<p>beforeafter</p>` bereinigt.
- Ein lokaler Sentinel wurde mPDF 8.3.1 über ein direktes
  `<annotation file="...">` angeboten. Mit der in der Anwendung verwendeten
  Standardkonfiguration erschien der Sentinel nicht im erzeugten PDF.

### Bewertung

FINDING-048 ist über die geprüften Anwendungspfade **nicht ausnutzbar**. Dafür
müssten sowohl ein `<annotation file>` bis zu `WriteHTML()` gelangen als auch
`allowAnnotationFiles` aktiviert sein; beide Voraussetzungen sind nicht erfüllt.
Ein mPDF-Update oder eigener Fix-Task ist deshalb derzeit nicht erforderlich.

Bei künftigen Änderungen gilt: `allowAnnotationFiles` darf nicht aktiviert
werden, und neue direkte `WriteHTML()`-Aufrufe mit nicht vertrauenswürdigem HTML
müssen erneut sicherheitsgeprüft werden. URL-basierte Bildressourcen und damit
verbundene SSRF-Fragen sind ein separates Risiko und nicht Teil dieser
Annotation-RFI-Nachprüfung.

## Empfohlene Sofort-Reihenfolge

1. `public/work/*` entfernen und `.htaccess`-Work-Routen loeschen.
2. `public/debug_500.php`, `public/install_check.php`,
   `public/admin/rewrite-test.php` entfernen.
3. `.vscode/sftp.json` aus Git entfernen und FTP abloesen.
4. Webzugriff auf Projektordner ausserhalb `public/` sperren.
5. TOTP-Secret-Anzeige entfernen.
6. OAuth-/Mail-Secrets maskieren und verschluesseln.
7. UploadPolicy zentralisieren.
8. Security Header zentral setzen.
9. Cron-/Webhook-Schutz einfuehren.
10. Migration Runner planen.

## Abnahmeprotokoll

Hinweis: Diese Tabelle wurde zuvor nicht gepflegt und zeigte durchgehend
"offen", obwohl der Fließtext oben mehrere Punkte bereits als erledigt
dokumentiert. Die Statusspalte ist hier an die "Erledigt am"-Vermerke in den
jeweiligen Abschnitten angeglichen; bei jeder weiteren Umsetzung ist diese
Tabelle mitzupflegen, sonst verliert sie ihren Wert als Abnahmenachweis.

| Punkt | Status | Verantwortlich | Datum | Hinweis |
| --- | --- | --- | --- | --- |
| Public Work-Script entfernt | erledigt |  | 2026-06-30 | Punkt 4 (Serverpruefung `/work` real unerreichbar) noch zu bestaetigen |
| Debug-/Install-Dateien entfernt | erledigt |  | 2026-06-30 | `debug_500.php`, `install_check.php`, `rewrite-test.php` entfernt; Fatal Errors nur noch geloggt |
| FTP/SFTP-Konfiguration bereinigt | offen |  |  | `.vscode/sftp.json` und FTP-Ablösung laut Abschnitt 3/13 weiterhin offen |
| Projektpfade per HTTP gesperrt | offen |  |  | `.htaccess`-Haertung laut Abschnitt 14 weiterhin offen |
| TOTP-Secrets nicht sichtbar | erledigt |  | 2026-07-01 | Anzeige maskiert, Reset-Flow aktiv; Verschluesselung der Speicherung laut Abschnitt 5 Punkt 4 weiterhin offen |
| OAuth-Secrets maskiert/verschluesselt | offen |  |  | Laut Abschnitt 6 noch keine Maskierung/Verschluesselung umgesetzt |
| UploadPolicy umgesetzt | offen |  |  | Laut Abschnitt 7 noch keine zentrale UploadPolicy umgesetzt |
| Security Header aktiv | offen |  |  | Laut Abschnitt 8 noch keine zentrale Header-Policy umgesetzt |
| Cron/Webhook-Schutz aktiv | offen |  |  | Laut Abschnitt 9 noch kein Cron-Secret/Webhook-Schutz umgesetzt |
| Mail-Header-Injection abgesichert | erledigt |  | 2026-07-18 | Regressionstest `tests/mail_header_injection_test.php` deckt alle Versandwege ab (Abschnitt 12) |
| Migration Runner umgesetzt | erledigt |  | 2026-07-20 | `tools/migrate.php` inkl. Baseline/Checksum/Lock aktiv (Abschnitt 11, `_docs/migration-runner.md`); Rueckbau alter Runtime-Selbstheilung bleibt offen |
| mPDF-Annotation-Finding FINDING-048 geprueft | erledigt (kein Fix noetig) |  | 2026-07-20 | Als nicht ausnutzbar bewertet (Abschnitt 16); Regel `allowAnnotationFiles` bleibt Dauerauflage |


## 19.10.2026 – Originalmail am Angebot: Anschluss bereitgestellt, noch keine produktive Behebung

Der ausgelieferte GET-Schreibweg und die mögliche implizite Postfachauswahl wurden als Referenz gelesen. Der neue Mandantenweg bindet Quelle, Benutzer, Angebot und Workspace, verwendet POST/CSRF/Signatur und prüft nach dem Microsoft-Abruf die Live-Rechte erneut. Speicher-/Auditfehler, manipulierte Dateien und ungeklärte Commit-Ergebnisse sind isoliert geprüft. Der bisherige Produktionsweg bleibt unverändert; der allgemeine Angebotsmodus wurde nicht aktiviert. Die genehmigte Oberfläche ist lokal geprüft und das Paket bereitgestellt. Nutzerupload, Mandantenaktivierung und Zielabnahme bleiben offen. Wiederherstellungsverfahren: [_manual/angebots-originalmail-mandanten.md](../_manual/angebots-originalmail-mandanten.md). Kein Abschluss anderer älterer Befunde oder der gesonderten WeMail-Postfachabweichung.
