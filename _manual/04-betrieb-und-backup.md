# Betrieb, Cronjobs und Backups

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

## Cronjobs

Alle Anwendungscronjobs verwenden einen gemeinsamen System-Cron-Schlüssel. Er wird unter `/admin/system/cron-jobs` verwaltet. Schlüssel nie in URLs oder Webserver-Access-Logs verwenden; bevorzugt direkte CLI-Aufrufe über Plesk „PHP-Skript ausführen“.

Aktueller Sollplan:

| Aufgabe | Skript | Zeitplan |
| --- | --- | --- |
| Kalenderabgleich | `public/cron/lead-calendar-sync/index.php` | `*/5 * * * *` |
| Adressbuch-Queue | `public/cron/customer-contact-address-book-sync/index.php` | `* * * * *` |
| Newsletter-Versandqueue | `public/cron/newsletters-process/index.php` | `* * * * *` |
| MSSQL-Adressjobs | `public/cron/mssql-address-jobs/index.php` | `* * * * *` |
| Kontaktdaten-Prüfung | `public/cron/contact-data-completion/index.php` | `15 3 * * *` |
| Monatliche UID-/VAT-Prüfung | `public/cron/monthly-vat-check/index.php` | `*/5 * * * *` |
| BMD-UID-Import | `public/cron/address0-bmd-import/index.php` | `*/5 * * * *` |
| Umsatzimport | `public/cron/revenue-import/index.php` | `*/15 * * * *` |
| Außendienst-Reminder | `public/cron/sales-reminders/index.php` | `0 7 * * *` |

### Newsletter-Versandqueue

Newsletter werden nach der Freigabe nicht im Browser vollständig versendet, sondern als einzelne Zustellungen in `newsletter_deliveries` eingereiht. Beim Einreihen kann optional ein Versanddatum mit Uhrzeit in der lokalen Anwendungszeitzone festgelegt werden. Ohne Termin ist die Kampagne beim nächsten Queue-Lauf freigegeben; mit Termin bleibt sie bis `newsletter_campaigns.scheduled_at` vollständig gesperrt. Der Queue-Lauf verarbeitet nur fällige Kampagnen in zeitlicher Reihenfolge und beachtet immer das globale rollierende Stundenlimit.

- Administration: `/admin/settings/newsletters`
- Standard: 100 E-Mails pro Stunde, 10 E-Mails pro Queue-Lauf
- Empfohlenes Intervall: jede Minute
- Authentisierung: gemeinsamer System-Cron-Schlüssel als `Authorization: Bearer …` oder `X-Cron-Key`
- Status: Newsletter-Übersicht und `cron_status_newsletter_queue`

Der URL-Parameter `key` bleibt technisch kompatibel, soll wegen möglicher Access-Logs im Betrieb aber nicht verwendet werden. Bei einem Fehler bleiben nicht verarbeitete Zustellungen in der Queue; ein neuer Lauf setzt die Verarbeitung fort. Abmeldungen werden in `newsletter_suppressions` global gespeichert und vor jedem Kampagnenversand berücksichtigt.

Absender- und Signaturauflösung erfolgen vor dem Öffnen der Queue-Transaktion. Kompatibilitätsprüfungen der Audit-Struktur führen innerhalb einer fachlichen Transaktion niemals DDL aus, weil MySQL solche Transaktionen sonst implizit beendet. Dadurch darf beim Einreihen keine PDO-Meldung `There is no active transaction` auftreten.

Geplante oder bereits angelaufene Kampagnen können in der Newsletter-Übersicht oder direkt in der Kampagne über „Versandqueue abbrechen“ gestoppt werden. Dabei wechselt die Kampagne auf `cancelled`; Zustellungen mit `pending` oder `sending` werden ebenfalls als `cancelled` markiert und vom Cron nicht mehr berücksichtigt. Bereits als `sent` protokollierte E-Mails bleiben unverändert. Eine im selben Moment bereits an Microsoft Graph beziehungsweise den Mailserver übergebene E-Mail kann technisch nicht zurückgerufen werden. Der Queue-Prozessor beansprucht jede Zustellung atomar und überspringt sie, wenn sie zwischen Auswahl und Versand abgebrochen wurde.

Nach dem terminalen Queue-Status `sent`, `failed` oder `cancelled` versendet das System genau eine Statusmail. Standardempfänger ist `weconnect@wenzel-logistics.com`; die Adresse wird unter `/admin/settings/newsletters` im Feld „Statusmail nach Queue-Ende“ administriert. Die Mail nennt Kampagne, Betreff, Gesamtzahl sowie versendete, fehlgeschlagene, unterdrückte und abgebrochene Zustellungen und verlinkt die Kampagne. `completion_notification_claimed_at` verhindert Doppelversand bei parallelen Cron-Läufen. Nach erfolgreicher Übergabe wird `completion_notified_at` gesetzt. Bei einem Fehler wird die Meldung in `completion_notification_error` abgelegt und der nächste minütliche Cron-Lauf versucht die Statusmail erneut.

Kampagnen können als klassischer Newsletter, kompakter Newsletter oder Info-Mail erstellt werden. Newsletter enthalten immer den technischen Abmeldelink und beachten die globale Sperrliste. Info-Mails besitzen keinen Abmeldelink und sind ausschließlich für notwendige, reguläre Information vorgesehen. Alle Designs können definierte Kunden-/Excel-Listen oder direkte Empfänger verwenden. Kampagnenanhänge liegen außerhalb des Webroots unter `storage/newsletters/<Kampagnen-ID>/`; maximal fünf Dateien, 15 MB je Datei und 30 MB je Kampagne. Wiederverwendbare Newsletter-Bilder liegen unter `storage/newsletters/images/`; erlaubt sind JPG, PNG, WEBP und GIF bis 8 MB. Mailprogramme laden sie über eine öffentliche, nicht erratbare Token-URL. Das gesamte Verzeichnis `storage/newsletters/` muss in Backup und Restore enthalten sein. Das Ausblenden eines Bildes entfernt es nur aus der Verwaltungsauswahl und löscht weder die Datei noch bestehende Kampagnenreferenzen.

Der Kampagneneditor ermittelt die Personalisierungsfelder aus der gewählten Empfängerquelle. Bei Kundenlisten werden die unterstützten Kundendatenfelder angeboten. Bei Excel-Listen wird jede benannte Spalte vollständig in `newsletter_recipients.custom_fields_json` gespeichert und als Variable angeboten; beispielsweise werden „Ausstellername“ zu `{ausstellername}`, „Datensatz-ID“ zu `{datensatz_id}` und „Warengruppen“ zu `{warengruppen}`. Umlaute werden ausgeschrieben, Sonderzeichen durch Unterstriche ersetzt und doppelte Spaltennamen eindeutig nummeriert. Kollisionen mit globalen Systemvariablen erhalten das Präfix `daten_`. Zusätzlich stehen die kanonischen Variablen `{email}`, `{vorname}`, `{nachname}`, `{firma}`, `{land}`, `{sprache}` und `{abteilung}` sowie `{jahr}` als Systemvariable bereit. Beim Wechsel der Liste aktualisiert sich die Anzeige unmittelbar.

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

Header, Footer, Logoanzeige und die Texte für Newsletter und Info-Mail werden unter `/admin/settings/newsletters` gepflegt. Unterstützte Variablen sind `{vorname}`, `{nachname}`, `{firma}`, `{email}`, `{jahr}`, `{absender}`, `{absender_email}`, `{absender_telefon}` und `{absender_signatur}`. Der Versand einer Firmenvorstellung wird über den vorbereiteten Einstieg „Firmenvorstellung senden“ im Newsletter-Modul als Info-Mail mit Anhang ausgeführt.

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
- `.backup.env` Modus 600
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
- Cron-/Importstatus: jeweilige Run-/Status-Tabellen und Adminseiten
- Dokumente und Archive: `storage/`
- Importarchive/Fehler: `import/.../archive` und `import/.../error`

Keine Logs mit Tokens oder Secrets an Tickets anhängen. Vor Weitergabe personenbezogene und geschäftliche Daten minimieren.
