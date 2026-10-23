# Schemaprüfung: Request-Cache mit DDL-Invalidierung

Stand 19.10.2026 – lokal geprüft, im Projektordner bereitgestellt. Nicht hochgeladen, nicht produktiv abgenommen.

## Anlass

Rund 950 Code-Stellen prüfen über `DatabaseSchema::hasColumn()`, `columns()` und `tableExists()` bei jedem Aufruf erneut per `SHOW COLUMNS`/`SHOW TABLES`, ob Tabellen oder Spalten existieren. Auf den Hauptseiten waren das 15–144 Schemaabfragen pro Request, bis zur Hälfte aller Datenbankabfragen.

Die ungecachten Funktionen waren bewusst so gebaut: Die Schema-Dienste legen Tabellen und Spalten zur Laufzeit an (rund 295 `CREATE`/`ALTER TABLE` in 64 Dateien) und müssen das Ergebnis im selben Request sofort sehen. Die Aufrufstellen einfach auf `cached…` umzustellen, hätte nach einer Schemaänderung zu veralteten Ergebnissen führen können.

## Umsetzung

Die Änderung liegt zentral in drei Kerndateien; keine Aufrufstelle wurde geändert.

- `app/Core/DatabaseSchema.php`: `hasColumn()`, `columns()` und `tableExists()` verwenden die Ergebnisse je Request und Verbindung wieder, allerdings nur bei `AuditedPDO` (der gemeinsamen Verbindung `Database::pdo()`). Fehlgeschlagene Abfragen werden nicht gecacht. Neu sind `forget($pdo, ?$table)`, `changesSchema($sql)` und `forgetAfter($pdo, $sql)`.
- `app/Core/AuditedPDO.php` (`exec()`, `query()`) und `app/Core/AuditedPDOStatement.php` (`execute()`): Bei DDL wird der Cache invalidiert, auch wenn die Anweisung fehlschlägt.
  - Ein einzelnes `CREATE`/`ALTER`/`DROP TABLE` auf eine unqualifizierte Tabelle invalidiert nur diese Tabelle.
  - Jede andere DDL invalidiert den gesamten Verbindungscache: `RENAME`, mehrere Tabellen oder Anweisungen, Views, Indizes, qualifizierte Namen sowie Anweisungen, in denen mehr als ein DDL-Schlüsselwort vorkommt.
- Die `cached…`-Varianten folgen derselben Invalidierung. Bisher konnten sie nach DDL im selben Request veraltet sein.
- Andere PDO-Verbindungen (z. B. Tests, MSSQL) bleiben ungecacht.

Unverändert bleiben Oberfläche, Abläufe, Daten, Rechte und Mandantentrennung. Es gibt keine Migration und keine neue Einstellung.

Die verbindliche Regel steht in `AGENTS.md` unter „Globale Schemaprüfung zur Laufzeit“.

## Prüfnachweise

- **Isolierung:** Arbeitskopie (Git-Worktree) und synthetische MariaDB 10.11 außerhalb des Projektordners. 470 Migrationen eingespielt, synthetischer Sysadmin. Keine Produktivdaten und keine Produktivlast.
- **Serverabgleich:** Die drei Serverdateien wurden vor der Arbeit lesend per SFTP abgeglichen; sie waren identisch mit dem Git-Ausgangsstand.
- **`tests/database_schema_request_cache_test.php` (neu, SQLite):** prüft
  - Cache-Treffer; Fremdverbindungen ungecacht
  - Invalidierung über `exec`/`query`/`prepare` sowie bei fehlgeschlagener DDL
  - tabellengenaue Invalidierung
  - volle Invalidierung bei `RENAME`, mehreren Tabellen, qualifizierten Namen, Mehrfachanweisungen, Index und View
  - Bezeichner wie `created_at`/`drop_off` gelten nicht als DDL

  Der Test hat bei der Entwicklung einen Fehler aufgedeckt (`DROP TABLE IF EXISTS a, b` wurde als Tabelle `IF` erkannt); der Fehler ist behoben.
- **`tests/audited_pdo_sensitive_password_test.php`:** manuelles `require` der neuen Abhängigkeit ergänzt; bestanden.
- **Gesamte PHP-Testsuite, alt gegen neu (1321 Tests):** keine neuen Fehlschläge. Zwei Abweichungen im parallelen Lauf (PDF-Tests) bestehen einzeln in beiden Ständen. Die übrigen rund 435 Fehlschläge treten identisch im Ausgangsstand auf; sie brauchen nicht vorhandene Browser- bzw. MariaDB-Testumgebungen. `audited_pdo_last_insert_id_test.php` schlägt bereits im Ausgangsstand fehl.
- **Ausgabe:** Gerendertes HTML von 10 Hauptseiten alt gegen neu verglichen. Nach Normalisierung von CSRF-Token und Asset-Version ist es identisch; abweichend sind nur die Uhrzeit im Seitenfuß und der lokale Port in einem Link.

## Messung

Synthetische Datenbank, angemeldeter Sysadmin, 3. Aufruf (nach dem einmaligen Schema-Aufbau). Gezählt über MariaDB-Sitzungsstatus (`Com_show_fields`, `Com_show_tables`, `Questions`).

| Seite | Schemaabfragen vorher → nachher | Abfragen gesamt vorher → nachher |
|---|---|---|
| `/system` (Dashboard) | 42 → 34 | 72 → 64 |
| `/system/offers` | 119 → 65 | 236 → 179 |
| `/system/customers` | 21 → 15 | 115 → 110 |
| `/system/customer-contacts` | 56 → 43 | 161 → 149 |
| `/system/leads` | 45 → 28 | 169 → 153 |
| `/system/tenders` | 139 → 134 | 266 → 261 |
| `/system/settings/offers` | 25 → 15 | 121 → 111 |
| `/system/settings/contacts` | 144 → 81 | 280 → 217 |
| `/system/settings/design` | 15 → 10 | 120 → 115 |
| `/system/users` | 40 → 22 | 135 → 117 |
| **Summe** | **646 → 447 (−31 %)** | **1675 → 1476 (−12 %)** |

Laufzeiten lokal (eingeprozessiger PHP-Server, schwankend): zum Beispiel Angebote 369 → 196 ms und Ansprechpartner-Einstellungen 453 → 201 ms. Bei `/system/tenders` zeigte ein wiederholter Wechselvergleich nur Rauschen (Median alt 534–621 ms, neu 451–497 ms). Die Zeiten sind kein Produktivwert; auf dem Server hängt der Effekt von der Datenbanklatenz ab.

## Grenzen und offene Punkte

| Punkt | Status | Abschlusskriterium |
|---|---|---|
| Eigene Schemahelfer in rund 47 Dateien (z. B. `TenderSchemaService`: `SHOW COLUMNS … LIKE` je Spalte, 108 Abfragen auf `/system/tenders`) umgehen den Cache | offen, gesondert abzustimmen | Je Ablauf auf `DatabaseSchema::columns()` umgestellt, Abfragezahl vorher/nachher gemessen |
| Schema-Dienste führen bei jedem Request `CREATE TABLE IF NOT EXISTS` aus | offen, eigene Entscheidung (Eingriff in den Migrationsablauf) | Abgestimmtes Verfahren „einmal je Deployment“ mit Kompatibilitätsnachweis |
| Lange laufende CLI-Prozesse (Cron-Worker) sehen Schemaänderungen anderer Prozesse erst beim nächsten Lauf | akzeptierte Grenze | – |
| Produktive Messung | nicht durchgeführt | Nach Upload Antwortzeiten der Hauptseiten bei normalem Neuladen vergleichen |

## Upload

Laufzeitdateien in dieser Reihenfolge hochladen; siehe `_manual/schema-request-cache-upload.json`:

1. `app/Core/DatabaseSchema.php`
2. `app/Core/AuditedPDOStatement.php`
3. `app/Core/AuditedPDO.php`

Alle drei Dateien in einem Vorgang unmittelbar nacheinander hochladen, `DatabaseSchema.php` zuerst. Die PDO-Dateien rufen die neuen Methoden auf und würden mit dem alten `DatabaseSchema` einen Fehler auslösen.

Im kurzen Zeitfenster, in dem nur das neue `DatabaseSchema` auf dem Server liegt, wird bereits gecacht, aber bei DDL noch nicht invalidiert. Steht auf dem Server keine Schemaänderung aus, laufen die Laufzeit-DDL-Anweisungen (`CREATE TABLE IF NOT EXISTS`) ins Leere und ändern keine Prüfergebnisse. Das Fenster ist dann unkritisch, sollte aber trotzdem nur Sekunden dauern. Ob produktiv Schemaänderungen ausstehen, wurde nicht geprüft; das Paket nicht zusammen mit Migrationen oder schemaändernden Paketen hochladen.

- **Aktivierung:** entfällt. Keine Migration, keine Einstellung, kein Cache-Leeren nötig; die Änderung wirkt ab dem nächsten Request.
- **Rückweg:** die drei Dateien mit den in der JSON genannten vorherigen Ständen (Git `HEAD`) zurückspielen. Keine Datenbankänderung.
- **Nach dem Upload:** Hauptseiten aufrufen und auf Fehler prüfen, Fehlerprotokoll sichten. Bei Auffälligkeiten den Rückweg nutzen.
- Testdateien werden nicht hochgeladen.
