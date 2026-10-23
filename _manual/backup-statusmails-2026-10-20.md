# Backup-Statusmails – Betriebsstörung vom 20.10.2026

## Befund

Letzter vor der Reparatur gespeicherter Lauf: 28.09.2026, 04:00:01 Wiener Zeit; Abschluss im privaten Serverlog um 04:02:18, Mailstatus in WeConnect „Versendet“. Danach enthielten weder dieses Log noch die Backup-Historie weitere Läufe. Das ist kein Nachweis, dass an anderer Stelle keine Sicherungen existieren.

Plesk-Aufgabe **65** ist vorhanden und aktiv, täglich **02:00 in der Systemzeitzone UTC** (Sommerzeit Wien 04:00, Winterzeit 03:00). Ihr alter Befehl verwendete `/httpdocs` und `/private`. Auch acht Pfadangaben in `.backup.env` verwendeten diese Chroot-Pfade. Der aktuelle Abonnementbenutzer `wenzel_weconnect_user` verwendet `/bin/bash`; `/httpdocs` und `/private` existieren außerhalb des Webspace-Chroots nicht. Die unveränderte Konfiguration scheiterte bei `--check` reproduzierbar mit `WeConnect-Verzeichnis nicht gefunden: /httpdocs`. Dieselbe Prüfung bestand mit vollständigen Pfaden.

Die erste SSH-Prüfung mit `crontab -l` war allein nicht aussagekräftig: `wenzelftp_u` und `wenzel_weconnect_user` besitzen beide UID 10000. Die Namensauflösung zeigte den alten Benutzer; seine Crontab enthielt keinen Backupjob. Die Plesk-Aufgabenansicht bestätigte die weiterhin aktive Aufgabe 65. Benutzerkonten und andere Aufgaben wurden nicht geändert.

Die globale Plesk-Cron-Shell ist weiterhin `/bin/bash (chrooted)`. Eine explizite Shell des Abonnements hat laut [Plesk-Dokumentation](https://docs.plesk.com/en-US/obsidian/administrator-guide/server-administration/scheduling-tasks/scheduled-tasks-shell-setting.78064/) Vorrang. Keine Shell- oder Sicherheitsfreigabe für diese Reparatur geändert. Zeitpunkt und Verursacher der ursprünglichen Umstellung wurden nicht festgestellt.

## Freigegebene und ausgeführte Korrektur

Der Nutzer hat am 20.10.2026 ausdrücklich die Pfadkorrektur und einen vollständigen Backup-Lauf einschließlich OneDrive-Upload, bisheriger Aufbewahrungsbereinigung und Statusmail an `weconnect@wenzel-logistics.com` freigegeben.

Serverwurzel: `/var/www/vhosts/weconnect.wenzel-logistics.com`.

In `.backup.env` wurde ausschließlich diesen acht bisherigen Pfaden die Serverwurzel vorangestellt:

| Schlüssel | Bisheriger Pfad |
| --- | --- |
| `WECONNECT_ROOT` | `/httpdocs` |
| `ENV_FILE` | `/httpdocs/.env` |
| `BACKUP_WORK_DIR` | `/private/weconnect-backup-work` |
| `RCLONE_BIN` | `/private/bin/rclone` |
| `RCLONE_CONFIG_FILE` | `/private/rclone.conf` |
| `RCLONE_CA_CERT` | `/private/certs/cacert.pem` |
| `MYSQL_DUMP_BIN` | `/private/bin/mariadb-dump` |
| `LOCAL_BACKUP_DIR` | `/private/weconnect-backups` |

Die Originalkonfiguration wurde außerhalb des Webroots gesichert. Austausch atomar mit Modus 0600 und anschließend bytegenauer Rückleseprüfung; unverwandte Werte unverändert. Privater Nachweis:

`../private/backup-path-repair-20261020-100607-4af794c8/`

Darin `backup.env.before`, `plan.json` und `applied.json`; Verzeichnis 0700, Dateien 0600. Die Originalkonfiguration nicht veröffentlichen oder in Git übernehmen.

Prüfsummen der Konfiguration:

- Vorher: `dac2c1576535df76187809fc55b53089d32519c5b5ef452e6bd30aae8ee999a4`
- Nach erster Pfadkorrektur: `ce748c965d557ca45265bf6955332fe1b2c32113f7f86ff2bd7cc4283957b8ce`
- Endgültig nach Dump-Korrektur: `02145ac4e97bd66c70bf9b9e19497af5a550f2d2c67d08f7f59f810cf04825fd`

Der erste Wiederanlauf um 12:07:24 erreichte den Datenbankexport, scheiterte aber am privaten Dump-Wrapper: Dieser enthielt selbst fest eingetragene `/private/lib/mariadb-runtime`- und `/private/libexec`-Pfade. **Endgültiger Wert für `MYSQL_DUMP_BIN`: `/usr/bin/mariadb-dump`.** Das vorhandene native Programm meldet MariaDB 10.11.14 und unterstützt die bisherigen Dump-Optionen einschließlich `--skip-ssl`, Transaktion, Triggern, Routinen und Events. Keine Softwareinstallation und kein Umbau des alten Wrappers. Eine zweite private Originalsicherung vor dieser einzelnen Pfadänderung liegt unter `../private/backup-dump-repair-20261020-100959-8611cacd/`.

In der vorhandenen Plesk-Aufgabe 65 ausschließlich den Befehl ersetzt:

```sh
/bin/bash /var/www/vhosts/weconnect.wenzel-logistics.com/httpdocs/tools/backup-to-onedrive.sh >> /var/www/vhosts/weconnect.wenzel-logistics.com/private/weconnect-backup.log 2>&1
```

Vorheriger Befehl für die Nachvollziehbarkeit:

```sh
/bin/bash /httpdocs/tools/backup-to-onedrive.sh >> /private/weconnect-backup.log 2>&1
```

Zeitplan, Aktivstatus, Plesk-Fehlerbenachrichtigung, OneDrive-Ziel, Berichtsempfänger, Aufbewahrungsfristen und ausgeschlossene Protokolltabellen erhalten. Kein zusätzlicher Cronjob, keine Migration und kein Anwendungscode-Upload.

## Prüfungen und aktueller Status

- Lokale Reparaturprüfung mit synthetischer Konfiguration: schreibfreie Vorschau, genau acht Pfade, Erhalt übriger Werte, private Originalsicherung, Modus 0600, Wiederholbarkeit und Abbruch ohne Teiländerung bei unerwartetem Bestandswert.
- Backup-Skript und Mail-Controller auf Server und lokal identisch; keine Änderung dieser Dateien.
- Serverseitiges `--check` nach gespeicherter Korrektur, ohne Umgebungsüberschreibungen: erfolgreich am 20.10.2026 um 12:06:39 Wiener Zeit. Kein Backup und keine Mail durch diese Prüfung.
- Plesk bestätigte die Aktualisierung der Aufgabe 65; anschließend wurde der freigegebene Lauf über „Jetzt ausführen“ gestartet.
- Der erste Lauf endete am privaten Dump-Wrapper. Die produktive WeConnect-Historie bestätigt für 20.10.2026 12:07:24 „Fehlgeschlagen / OneDrive / Versendet“: Der Statusmailtransport funktioniert bereits. Nach Umstellung auf das geprüfte native Dump-Programm wurde der vollständige Lauf erneut über Plesk gestartet.
- **Produktiver Abschluss bestätigt:** zweiter Lauf 20.10.2026 12:10:36 bis 12:14:07 Wiener Zeit, Plesk meldet erfolgreich nach 213 Sekunden. Datenbankexport, beide ZIP-Integritätsprüfungen, OneDrive-Upload und bisherige Aufbewahrungsbereinigung erfolgreich. Erfolgsbericht um 12:14:07 ausgelöst.
- Nach normalem Neuladen zeigt die produktive Backup-Historie für den Lauf 12:10:36 **„Erfolgreich / OneDrive / Versendet“**; auch visuell kontrolliert. Damit ist die Mailtransportübergabe nachgewiesen, nicht der Eingang im Empfängerpostfach.
- Die vier Dateien wurden anschließend direkt in `Onedrive:WeConnect-Backup/daily/2026/10` lesend bestätigt:

| Datei | Größe in Bytes |
| --- | ---: |
| `202610_20121036_backup-database.zip` | 48.781.478 |
| `202610_20121036_backup-files.zip` | 1.262.256.609 |
| `202610_20121036_backup-report.txt` | 429 |
| `202610_20121036_backup-sha.txt` | 201 |

Kein erneuter vollständiger Download der Archive; die ZIP-Prüfungen erfolgten durch den Backup-Lauf vor dem Upload. Ein Restore wurde nicht ausgeführt. Der nächste reguläre Nachtlauf ist als künftiger Betriebsnachweis am 21.10.2026 um 02:00 UTC / 04:00 Wien zu kontrollieren.

Die vorhandene lokale `.backup.env` wurde ebenfalls ausschließlich in denselben acht Pfaden korrigiert, um eine Rücknahme durch einen späteren Projektupload zu vermeiden. Ihre endgültige SHA-256 entspricht exakt der Serverkonfiguration. Lokale Originalsicherung: `/private/tmp/weconnect-backup-local-before-bzu7isku/backup.env.before` (Verzeichnis 0700, Datei 0600). Die lokale Konfiguration bleibt von Git ausgeschlossen. Produktive Reparatur und Abnahme sind ausgeführt; kein weiterer Anwendungscode-Upload erforderlich.

## Rückweg und Betrieb

Bei Problemen nur diese acht Pfade und Aufgabe 65 anhand des privaten Vorherstands prüfen. Einen alten Gesamtstand von `.backup.env` nur dann zurückspielen, wenn die Nachher-Prüfsumme noch übereinstimmt; bei zwischenzeitlichen Einstellungen ausschließlich betroffene Werte zurücknehmen. Die alten Kurzpfade sind in der heutigen Shell nicht funktionsfähig; ihr Zurücksetzen allein ist keine Wiederherstellung des Backupbetriebs. Keine alten Crontabs, `.env`-Dateien oder Datenbanken pauschal zurückspielen.

Das Backup bricht bei Fehlern vor Registrierung seines EXIT-Handlers ohne eigenen Statusbericht ab; insbesondere verhindert ein fehlerhaftes Logziel schon den Skriptstart. Daher regelmäßig **Datum des letzten erfolgreichen Backup-Laufs** prüfen, nicht nur das Ausbleiben einer Fehlermail. Eine zusätzliche unabhängige Überwachung ist in diesem begrenzten Reparaturauftrag nicht implementiert.

Das bisherige Chroot-Beispiel auf der Backup-Einstellungsseite ist kein Beleg für den aktuellen Hostkontext. Für diese Installation den oben dokumentierten, produktiv geprüften vollständigen Plesk-Aufruf verwenden. Die Oberfläche wurde im Rahmen dieser Betriebsreparatur nicht geändert.

Keine zusätzliche Datenbanklast durch die Pfadkorrektur. Der ausdrücklich freigegebene vollständige Lauf verwendet den vorhandenen Dump-, Archiv-, Upload- und Aufbewahrungsablauf. Es wird keine Performanceverbesserung behauptet.

## Sicherheits- und Betriebsgrenzen

Relevanter Sicherheitsaspekt ist die Wiederherstellbarkeit einschließlich Backup-Management ([NIS2, Art. 21 Abs. 2 Buchst. c](https://eur-lex.europa.eu/legal-content/EN-DE/TXT/?from=EN&uri=CELEX%3A32022L2555)). HTTPS, bisherige Tokenableitung, Dateirechte, Zugriffsprüfungen und bestehende Backup-Inhalte werden nicht abgeschwächt. Keine Secrets oder Cron-Schlüssel in diesem Nachweis.

Offizielle österreichische Grundlage: [NISG 2026 im RIS](https://ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065&ShowPrintPreview=True). Laut [Bundesamt für Cybersicherheit](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) seit 01.10.2026 vollständig in Kraft; [§ 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html) regelt Inkrafttreten und Übergänge. Die konkrete rechtliche Einordnung des Unternehmens und etwaige Vorfallmeldepflichten bleiben bei den betrieblich Verantwortlichen zu klären; diese rein betriebliche Wiederherstellung bestehender Backups setzt keine neue rechtliche Einordnung voraus. Eine Pfadreparatur belegt keine NIS2-Konformität. Die Sicherungslücke anhand der verfügbaren Backupbestände bewerten und nötigenfalls nach dem Betriebshandbuch eskalieren. Ein Restore-Test ist nicht Bestandteil dieses Auftrags.
