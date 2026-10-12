# Kompaktes Änderungsprotokoll – 07.10.2026

Nutzerentscheidung: `change_logs` speichert künftig Benutzer, Zeitpunkt, Datensatzbezug, Aktion und betroffene Feldnamen. Keine Feldinhalte, Vorher-/Nachher-Stände, SQL-Parameter, Requestdaten oder Wiederherstellungsdaten. Aufbewahrung: 30 Tage. `audit_logs` und fachliche Spezialprotokolle bleiben unverändert.

## Bereitstellungsstand

**Produktiv aktiviert und bereinigt am 07.10.2026.** Nutzerupload bestätigt; alle acht Serverdateien gegen das geprüfte Paket verifiziert. Kompakte Speicherung, regelmäßige 30-Tage-Bereinigung und Online-Neuaufbau ausgeführt. Vollprüfung: keine Feldinhalte, Request- oder Wiederherstellungsdaten mehr im Restbestand. Daten und Indizes zusammen von 18.337.415.168 auf 72.024.064 Byte reduziert (17,1 GiB → 68,7 MiB; rund 99,6 %). Kein regulärer Schema-Migrationslauf erforderlich; bestehende nullable Spalten bleiben kompatibel erhalten.

Lesende Produktivaufnahme am 07.10.2026: MariaDB 10.11.14, InnoDB mit `innodb_file_per_table=1`; `change_logs` 18.036.555.776 Byte Daten plus 300.859.392 Byte Indizes (rund 17,1 GiB), geschätzte 2.311.141 Zeilen. Frühester Eintrag 16.06.2026. Keine eingehenden Fremdschlüssel; Datumsindex `idx_change_logs_created` vorhanden. Die Kennzahlen sind eine Momentaufnahme, keine exakte Zeilenzählung. Fünf betroffene Ausgangsdateien wurden per SFTP gelesen und stimmten lokal überein. Die Produktivansicht wurde lesend aufgenommen; Wiederherstellen-Buttons waren sichtbar, wurden aber nicht betätigt.

## Uploadumfang und Reihenfolge

Die acht Laufzeitdateien aus `change-logs-kompakt-upload.json` gehören zusammen. Zuerst die neuen Klassen bereitstellen, danach Audit-/PDO-Dateien, Controller, View und CLI. Der Nutzer startet den Upload selbst. Keine `.env`, keine Testdatenbank, keine Vorschau-Fixtures und keine privaten SFTP-Nachweise hochladen. Tests und Dokumentation sind keine zusätzlichen produktiven Einstiegspunkte.

Der zentrale Schreiber verwendet `CompactChangeLog`. Alle bisherigen `Audit::change()`- und zentralen SQL-Protokollpfade bleiben angeschlossen. Datensatz-IDs von INSERTs werden vor Hilfsabfragen erfasst und weitergereicht; erfolglose `INSERT IGNORE` ohne Änderung erzeugen kein Änderungsprotokoll. Fehlt `change_logs`, werden große Snapshots nicht ersatzweise nach `audit_logs` geschrieben. Bestehende `Audit::log()`-Ereignisse bleiben erhalten.

Die Protokollansicht zeigt bei alten und neuen Einträgen nur Feldnamen. Wiederherstellungsaktion und -spalte entfallen entsprechend der Entscheidung; alte POST-Formulare werden mit HTTP 409 abgewiesen, direkte `Audit::restore()`-Aufrufe liefern `false`. Bestehende Anmeldung und `logging.view`/`logging.revert`-Prüfungen bleiben wirksam. Die bestehende Suche verwendet nun unterschiedliche SQL-Platzhalter für native vorbereitete Abfragen.

## Aktivierung und Bereinigung

1. Nach Nutzerupload Dateien erneut gegen das Paket vergleichen. Protokollseite nach normalem Neuladen prüfen und neue Einträge aus regulärem Betrieb lesend auf kompakte Daten prüfen. Keine operativen Teständerungen auslösen. Laufende alte Requests auslaufen lassen; anschließend den Altbestands-Wasserstand erfassen.
2. Auf dem Server im Projektordner `php tools/change-log-maintenance.php` ausführen. Ohne `--apply` werden nur Kennzahlen, Stichtag und obere ID ausgegeben. Kein Vollscan der 17 GiB für eine Vorschau.
3. **Abgelaufene Einträge löschen:** `php tools/change-log-maintenance.php --apply --batches=10 --batch-size=100`. Nur `created_at < NOW() - INTERVAL 30 DAY` wird gelöscht. Wiederholen, bis `expired_remaining=false`. Bei unauffälliger Last bis 500 Zeilen je Batch möglich; bei Sperren/Timeouts kleinere Batches verwenden.
4. **Jüngeren Altbestand kompaktieren:** `php tools/change-log-maintenance.php --apply --compact-existing --after-id=0 --batches=10`. Die Ausgabe enthält `through_id` und nach jedem abgeschlossenen Batch einen `checkpoint`. Fortsetzung mit `--after-id=LETZTER_CHECKPOINT --through-id=URSPRÜNGLICHE_OBERE_ID`, bis `compact_done=true`. Maximal 50 Zeilen pro Kompaktierungsbatch. Feldnamen historischer JSON-Objekte werden auf dem Server extrahiert; Werte werden nicht heruntergeladen. Unlesbare Formate werden ohne Feldliste erhalten, ihre Inhalte aber entfernt. Neue Einträge jenseits der oberen ID bleiben unberührt. Nach auslaufenden alten Prozessen erneut auf nachträglich entstandene Altformate prüfen.
5. **Regelmäßige Aufbewahrung:** im vorhandenen Server-Scheduler alle fünf Minuten `php /var/www/vhosts/weconnect.wenzel-logistics.com/httpdocs/tools/change-log-maintenance.php --apply --batches=10 --batch-size=500` einrichten, mit `/opt/plesk/php/8.5/bin/php`. Der allgemeine Serverbefehl `php` zeigt auf 8.3.6 und ist für diesen Projektjob nicht zu verwenden. Jobstatus/Fehlerausgabe überwachen. Die 30-Tage-Regel ist erst mit laufendem Job aktiv; Zeitüberschreitungen oder ein größerer Rückstand benötigen Wiederholung. Die tägliche Entfernungskapazität dieser Einstellung beträgt höchstens 1,44 Millionen Zeilen.

Das Werkzeug verwendet normales PDO, keinen Anwendungsbootstrap und keine Nebenprotokollierung. Pro Lauf höchstens 20 Sekunden zuzüglich einer laufenden Abfrage; Abfragelimit fünf Sekunden, InnoDB-Sperrwartezeit zwei Sekunden, Pause zwischen Batches. Eine Datenbank-Advisory-Lock verhindert überlappende Werkzeugläufe. Keine Wartungssperre und keine Abmeldung. Abbruch rollt nur den aktiven Kompaktierungsbatch zurück; bereits bestätigte Batches bleiben abgeschlossen. Stichtage werden mit der bestehenden Geschäftszeitzone berechnet.

## Tatsächliche Speicherfreigabe

DELETE und das Leeren der LONGTEXT-Felder reduzieren die gespeicherten Inhalte, verkleinern aber nicht automatisch die InnoDB-Datei. Nach abgeschlossener Bereinigung die verbleibende Größe, freien Speicher auf Daten-/Temporärdateisystem, lange Transaktionen und Sperren prüfen. Erst danach gesondert:

```sql
SET SESSION lock_wait_timeout=2;
ALTER TABLE change_logs FORCE, ALGORITHM=INPLACE, LOCK=NONE;
```

Kein automatischer Neuaufbau im Cronjob. Der explizite Algorithmus/Lock-Modus verhindert einen stillen Rückfall auf eine blockierende Tabellenkopie. Kurze Metadatensperren und Ressourcenbedarf bleiben möglich; bei nicht erfüllbaren Voraussetzungen abbrechen, nicht auf eine stärkere Sperre wechseln. Danach Daten-/Indexgröße, erhaltene kompakte Einträge, neue reguläre Einträge und Protokollansicht prüfen. Quelle: [MariaDB – ALTER TABLE](https://mariadb.com/docs/server/reference/sql-statements/data-definition/alter/alter-table), [Online-DDL mit INPLACE](https://mariadb.com/docs/server/server-usage/storage-engines/innodb/innodb-online-ddl/innodb-online-ddl-operations-with-the-inplace-alter-algorithm).

Die freigegebene Bereinigung entfernt alte Protokolle beziehungsweise deren Inhalte unwiderruflich. Sie verändert keine Fachdatensätze. Die Standard-Backupeinstellungen schließen `change_logs` aus; daher keine vorhandene Sicherung dieser Tabelle behaupten. Kein Datenbank-Restore als Rückweg. Bei einem Codeproblem die kompakte Speicherung beibehalten und vorwärts korrigieren; ein Rückbau auf den alten Schreiber würde das Wachstum erneut verursachen. Vorbereitete Serverquellen sind lokal außerhalb des Uploadkontexts gesichert.

## Prüfungen und Grenzen

- Native MariaDB-Regression mit echtem `AuditedPDO`: INSERT/UPDATE/DELETE, unveränderte Felder, ignorierte INSERTs, 1,4-MB-Testinhalt, manuelle Protokollierung, keine Inhalts-/Metadatenlecks, separate Ereignisprotokolle, Insert-IDs, atomarer Rollback, gesperrtes Restore, exakte 30-Tage-Grenze, kleine Batches, Fortsetzung, obere ID, fehlschlagende Kompaktierung und Online-Neuaufbau mit unveränderten IDs.
- Bestehende native Mailfußzeilen-Regression mit echtem Audit-Layer bestanden. Sensitivitäts-, URL- und Paginierungsprüfungen bestanden. CLI-Vorschau, Kompaktierung und Aufbewahrung auf synthetischen Daten ausgeführt.
- HTTP-Regressionsprüfung des echten Controllers mit synthetischer Datenbank: Suche, Bereich/Aktion/Datum, Pagination, leere Treffer, historische/neue Feldformate, keine Werte, alte Restore-POSTs. Der Berechtigungsadapter dieses HTTP-Tests ist simuliert; keine neue produktive Rechteabnahme daraus ableiten. Berechtigungslogik wurde nicht erweitert.
- Originalview mit bestehenden `w-log-*`-/UIkit-/Design-System-Komponenten lokal bei 1440 und 390 CSS-Pixeln geprüft, einschließlich langer Namen, geöffneter Feldliste, Suche und Seitenende. Keine CSS-/JS-Änderung, keine neue Assetversion nötig. Vorschau-Rahmen ist synthetisch; die ergänzende Zielsystemprüfung ist unten dokumentiert.
- Die lokale Fixture hatte eine horizontale mobile Tabelle; die vollständig initialisierte Produktivansicht verwendet dagegen die vorhandenen mobilen Karten. Bestandsabweichungen wie teils ungünstige Wortumbrüche, Paginierungsposition und bestehender Inline-Abstand am Einträge-Wähler bleiben erhalten. Design-Audit meldet diesen unveränderten Inline-Stil. Keine darüber hinausgehende Neugestaltung beauftragt.
- `tests/audited_pdo_last_insert_id_test.php` scheitert bereits im unveränderten Projekt an einer veralteten Quelltext-Erwartung zu `TenderController`; für dieses Paket unverändert gelassen. Die tatsächliche ID-Übergabe ist durch die oben genannten nativen Tests abgesichert.

Reproduktion: `bash tools/local-test/compact-logs-mariadb.sh start`, dann `php tests/compact_change_log_mariadb_test.php`. Lokale UI-Fixture: `php tests/compact_log_prepare_ui.php`; `php -S 127.0.0.1:8958 -t public tests/support/compact_log_router.php`; anschließend `python3 tests/compact_log_http_test.py`. Die Fixture nutzt ausschließlich die markierte Socket-Testinstanz mit Suffix `-compactlogs`, keine Projekt-`.env`.

## Produktive Aktivierung und Abnahme – 07.10.2026

Nutzerupload bestätigt; alle acht SHA-256 stimmen. Normal neu geladene Ansicht zeigt Feldnamen und keine Wiederherstellungsbuttons. Die letzten 20 regulären Einträge waren kompakt, ohne Inhalts-/Requestdaten. Produktive Desktopansicht (1600 CSS-Pixel) und Mobilansicht (433 CSS-Pixel) gelesen: die vollständig initialisierte mobile Oberfläche verwendet die bestehende Kartenaufbereitung, ohne Seitenüberlauf. Die horizontale Tabelle der lokalen Fixture war daher keine vollständige Abbildung der produktiven Initialisierung.

Exakte lesende Ausgangszählung: 2.993.294 Einträge älter als 30 Tage; die zuvor genannte Tabellenzeilenzahl war nur eine ungenaue InnoDB-Schätzung. Rund 36 GiB freier Platz auf Daten-/Temporärdateisystem. Löschung seriell in maximal 500er-Batches mit vorhandenen Zeitlimits. EXPLAIN bestätigt den Datumsindex, keine Volltabellensuche für DELETE.

Cronjob alle fünf Minuten unter dem vorhandenen SFTP-/SSH-Benutzer installiert, vorhandene Crontab gesichert und erhalten. PHP 8.5 explizit ausgewählt. Ausgabe wird in der privaten `change-log-retention.last-run.log` pro Lauf ersetzt. Ein tatsächlicher Scheduleraufruf und das Überspringen bei laufender manueller Bereinigung sind nachgewiesen. Private technische Laufnachweise liegen unter `/private/tmp/weconnect-compact-logs-20261007/activation/`; keine Zugangsdaten in dieses Handbuch übernehmen.

### Fortsetzbare Erstbereinigung

Für den großen Altbestand wurde zusätzlich `tools/change-log-initial-cleanup.php` isoliert geprüft (synthetische MariaDB: nicht chronologische IDs, exakte Altersgrenze, obere ID, Wiederholung, Wiederaufnahme und Rollback). Es löscht ausschließlich Einträge älter als 30 Tage, seriell mit Primärschlüssel-Cursor, höchstens 500 Zeilen je Transaktion (während großer Datensätze vorübergehend auf 100 reduziert), 20 ms Pause, fünf Sekunden Abfrage- und zwei Sekunden Sperrlimit. Jeder bestätigte Batch meldet einen Checkpoint; bei Abbruch mit diesem `--after-id` und ursprünglichem `--through-id` fortsetzen. Vorschau ohne `--apply`. Ausführung im Aktivierungslauf per SSH-Standardeingabe; kein zusätzlicher Anwendungsupload nötig. Der regelmäßige Cronjob bleibt unverändert.

### Abgeschlossene Bestandsbereinigung und Speicherfreigabe

- Ausgangszählung: 2.993.294 bereits abgelaufene Einträge; zusätzlich während der Laufzeit neu abgelaufene Zeilen entfernt. Der Datumsindex-Abschlusslauf bestätigte `expired_remaining=false`. Zeitweise erreichte ein Batch das Fünf-Sekunden-Abfragelimit; bestätigte Batches blieben erhalten, Fortsetzung mit gespeichertem Cursor und kleineren Batches. Keine stärkeren Sperren oder angehobenen Abfragelimits für die Löschung.
- 260.990 jüngere Einträge bis zur erfassten oberen ID wurden mit dem hochgeladenen `ChangeLogMaintenance` verarbeitet. Nach lesender Lastkontrolle die Pause nur für den Einmallauf per SSH-Standardeingabe von 100 auf 20 ms verkürzt; maximal 50 Zeilen pro Transaktion und alle Abfrage-/Sperrlimits unverändert. Der produktive CLI- und Croncode blieb unverändert.
- Vor dem Neuaufbau Vollprüfung aller verbleibenden Zeilen auf NULL in `before_data`, `after_data`, `meta_data`, `url`, `method`, `ip_address`, `user_agent`, `reverted_by`, `reverted_at` sowie auf reine JSON-Feldlisten. Während der Kompaktierung abgelaufene Restzeilen anschließend entfernt. Keine Inhalte oder Wiederherstellungsdaten übrig.
- `ALTER TABLE change_logs FORCE, ALGORITHM=INPLACE, LOCK=NONE` dauerte rund 2,53 Sekunden. 261.063 Zeilen unter der festen oberen ID 3.255.593 waren davor und danach identisch nach Zeilenzahl, ID-Summe und Inhalts-Prüfsumme. Neu hinzukommende reguläre Einträge waren ausdrücklich außerhalb dieses Vergleichs. Keine Fachdatensätze geändert.
- Daten danach 37.289.984 Byte, Indizes 34.734.080 Byte. Freier Dateisystemplatz direkt vor/nach Neuaufbau: 38.089.712 → 57.283.684 KiB; rund 18,3 GiB tatsächlich zurückgewonnen. Der Unterschied zur vorherigen logischen Tabellengröße entsteht durch bereits freien Platz innerhalb der alten Tabellendatei und Rundung; `df` ist eine Momentaufnahme des gemeinsam genutzten Dateisystems.
- Vollprüfung nach Neuaufbau um 13:27:06: 261.278 vorhandene Zeilen, null Inhaltsdaten, null unpassende Feldlisten; größte Feldliste 848 Byte. Auch die neuesten 20 regulären Einträge waren kompakt. Zwischen Jobläufen neu über die Grenze gerückte Einträge werden beim nächsten Fünf-Minuten-Lauf entfernt; die Regel ist keine sekundengenaue physische Löschung.
- Produktive Oberfläche normal neu geladen: Suche mit leerem Ergebnis, anschließendes Entfernen des Prüffilters, 25 aktuelle Einträge, Feldliste ohne Werte, ältere Seite und Rücksprung auf Neueste erfolgreich geprüft. Vorhandenes `w-log-*`-/UIkit-/Design-System-Muster erhalten. Desktop und Mobil produktiv visuell geprüft; temporäre Browsergröße zurückgesetzt. Keine operativen Schreibtests.

Weitere Anwendungsuploads oder Schemaaktivierungen sind für diesen Auftrag nicht nötig. Reproduktionswerkzeug, Tests und aktualisiertes Handbuch liegen im normalen Projektordner. Private Laufnachweise bleiben außerhalb des Uploadkontexts.

Abschließender Scheduler-Nachweis: automatischer Lauf am 07.10.2026 um 13:30:01 (Europe/Vienna), neun inzwischen abgelaufene Einträge gelöscht, `expired_remaining=false`, kein Fehler. Damit sind Aufbewahrung und Überlappungsschutz auch durch tatsächliche Cronläufe nachgewiesen.
