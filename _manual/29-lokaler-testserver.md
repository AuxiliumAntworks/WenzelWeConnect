# Lokaler WeConnect-Testserver (MariaDB und Web)

Stand: 17.09.2026. Installiert ist MariaDB **10.11.18** über [Homebrew mariadb@10.11](https://formulae.brew.sh/formula/mariadb%4010.11). Produktiv wurde **10.11.14** ausgelesen: gleiche Versionsreihe, unterschiedlicher Patchstand und unterschiedliches Betriebssystem. Vorhandenes CLI-PHP: **8.5.7**. Zusätzlich läuft eine getrennte lokale Webkopie mit synthetischem Schema und eigenen Zugangsdaten. Die Kernseiten sind geprüft; externe Integrationen und vollständige fachliche Abläufe sind damit nicht abgenommen.

## Isolation und Ablage

- Eigene Instanz unter `/private/tmp/weconnect-mariadb-<UID>/`, Verzeichniszugriff nur für den Betriebssystembenutzer. UID wird automatisch aus `id -u` bestimmt.
- Nur Unix-Socket `mysql.sock`, **kein TCP-Port**, kein LAN-Zugriff. Anmeldung mit lokalem Betriebssystemkonto per Socket; keine Produktivzugangsdaten.
- Eigene Systemtabellen und Testdaten. Der von Homebrew zusätzlich initialisierte Standardpfad `/opt/homebrew/var/mysql` wird für diese Tests nicht gestartet/verwendet.
- MariaDB-Events sind `OFF`, Binärlog und `local_infile` deaktiviert. Kein Autostart über `brew services` eingerichtet.
- Die Testskripte laden keine `.env`, keinen Anwendungsbootstrap, keine Mail-/Microsoft-Anbindungen und keine Cronjobs. Die Produktivkonfiguration im Checkout bleibt unverändert.
- `/private/tmp` ist temporär und kann vom Betriebssystem bereinigt werden. Testdaten sind aus dem Fixture reproduzierbar; hier keine wertvollen oder produktiven Daten lagern. SQL-/JSON-Belege und Tests bleiben im Repository.

Die macOS-Dateisystemumgebung verwendet bei dieser Instanz `lower_case_table_names=2`; Linux-Produktivverhalten, Last und Sperrzeiten sind damit nicht vollständig reproduziert. Für die spätere Gesamtfreigabe ist ein Linux-Probelauf mit passender Konfiguration nötig.

## Start, Status, Zugriff, Ende

Im Projektverzeichnis, erstes Terminal:

```bash
bash tools/local-test/mariadb.sh start
```

Der Startbefehl wartet auf den laufenden Prozess. In einem zweiten Terminal:

```bash
bash tools/local-test/mariadb.sh status
bash tools/local-test/mariadb.sh client
bash tools/local-test/mariadb.sh stop
```

`stop` beendet nur diese separate Instanz; Daten bleiben bis zur temporären Verzeichnisbereinigung vorhanden. Die Binärdateien bleiben installiert. `start` initialisiert fehlende Systemtabellen erneut. Ein zweiter Start bei bereits laufender Instanz startet keinen weiteren Server. `server.log`, `launcher.log` und `init.log` liegen im Laufzeitverzeichnis.

In einer Codex-Sandbox können Socket-Anlage und Socket-Zugriff eine Ausführung außerhalb der Sandbox benötigen. Das ist unabhängig von Datenbankrechten; es wird kein Netzwerkzugriff auf die Produktion benötigt.

## Reproduzierbarer Reparaturtest

```bash
php tests/legacy_schema_repairs_mariadb_test.php
```

Jeder Lauf erzeugt eine neue zufällig benannte Datenbank `weconnect_repair_test_<Zufall>` und entfernt genau diese anschließend. Der Test lehnt andere Datenverzeichnisse, TCP-Server, aktive Events und eine andere MariaDB-Versionsreihe ab. Mit `--keep` bleibt ausschließlich ein erfolgreich getesteter synthetischer Bestand erhalten:

```bash
php tests/legacy_schema_repairs_mariadb_test.php --keep
```

Der Datenbankname erscheint im JSON-Ergebnis. Am 17.09.2026 wurde ein erfolgreicher Bestand behalten; Name und Prüfergebnis stehen im [Testbeleg](../_docs/mandantenfaehigkeit/reparaturtest-2026-09-17.json).

Fixture: vollständige Live-DDL von `customers`, `offers`, `newsletter_deliveries`, ohne Fachdaten. Historische AUTO_INCREMENT-Zähler werden für das Fixture entfernt, phpMyAdmin-Einrückungen normalisiert. Drei referenzierte Elterntabellen (`customer_addresses`, `newsletter_campaigns`, `newsletter_recipients`) sind minimale ID-Stubs. Die Fremdschlüssel der drei Zieltabelle bleiben aktiv. Es werden ausschließlich künstliche Kunden, ein Angebot und eine Newsletter-Zustellung mit `example.invalid` angelegt.

Ausgeführt werden nur die unveränderten Migrationen **085, 289 und 303**, in ein temporäres Verzeichnis kopiert. Der Runner erhält niemals das vollständige Produktiv-Migrationsverzeichnis. Die Test-Protokolltabelle entsteht ausschließlich innerhalb der neu erstellten Testdatenbank. [Paketmanifest](../tools/local-test/repair-manifest.json) und Ergebnis halten die Prüfsummen fest.

Geprüft und bestanden:

- Ausführung aller drei Originaldateien; Erhalt sämtlicher ursprünglicher Werte und Zeilenzahlen vor fachlichen Teständerungen.
- Alle fünf neuen Spalten starten für Bestandszeilen mit `NULL`.
- Drei Indizes mit korrekter Spaltenreihenfolge.
- Shipping.net-Auftragsnummer über den tatsächlichen `OfferOperationalDataService` speichern, lesen und leeren; Downloadzeitpunkt als SQL-Roundtrip.
- Newsletter-Kunden-Fremdschlüssel weist unbekannte Kunden zurück und setzt die Referenz bei Kundenlöschung auf `NULL`.
- Zweiter Lauf über das Test-Migrationsprotokoll führt nichts erneut aus.
- Ungeprüfte direkte Wiederholung von Migration 289 scheitert erwartungsgemäß am vorhandenen Spaltennamen. Das ist ein eigener Negativtest, keine Freigabe für Teilmigrationen.

Nicht nachgewiesen: gleichzeitige Bearbeitung, Online-DDL-Sperrzeiten, Produktionsmengen, vollständige Newsletter-/Download-Endpunkte, Server-/Worker-Deployment, Migrationen außerhalb des Pakets und Wiederaufnahme eines teilweise fehlgeschlagenen Produktivlaufs. Die Tests erlauben weder eine pauschale Baseline noch eine produktive Ausführung.

## Lokale Webanwendung

Einstieg: **http://127.0.0.1:8088/admin/customers**. Benutzer: `local-admin`. Das zufällig erzeugte Passwort liegt ausschließlich in `/private/tmp/weconnect-web-<UID>/ACCESS.txt` (nur Eigentümerzugriff). Keine Zugangsdaten ins Repository übernehmen. Chrome wurde mit der angemeldeten lokalen Kundenübersicht offen gelassen.

Die Instanz enthält 208 leere Strukturkopien der inventarisierten Tabellen (ohne 14 `zz_cleanup_*`-Sicherungstabellen), danach synthetische Fixtures: ein Testadministrator, zwei Kunden und ein Angebot. Die drei geprüften additiven Reparaturen 085/289/303 sind nur lokal angewendet. Die historische `schema_migrations`-Tabelle bleibt ohne pauschale Baseline-Einträge.

Die [Schemaergänzungen](../_docs/mandantenfaehigkeit/schema-ergaenzungen-2026-09-17.json) liefern Defaults aller 3.102 Spalten und 17 CHECK-Regeln. Der Fixture-Generator kombiniert sie mit der bisherigen Strukturaufnahme und übernimmt Spaltentypen, Nullbarkeit, Zeichensätze/Kollationen, Indizes und Fremdschlüssel. Es wurden keine fachlichen Datensätze, produktiven Einstellungswerte, Tokens, Trigger, Routinen oder Events kopiert. Tabellenkommentare, historische AUTO_INCREMENT-Stände und weitere physische Tabellenoptionen sind kein Bestandteil dieses Fixtures. Es ist kein vollständiger Restore-/Migrationsnachweis.

### Reproduzierbarer Aufbau

MariaDB muss bereits über `mariadb.sh start` laufen. Im Projektverzeichnis:

```bash
python3 tools/local-test/prepare-web-copy.py
php tools/local-test/prepare-web-database.php
bash tools/local-test/web.sh start
```

Die ersten beiden Schritte verweigern das Überschreiben einer bereits eingerichteten Instanz. `prepare-web-copy.py` kopiert ausschließlich freigegebene Code-/Assetpfade aus dem aktuellen Checkout und installierte Composer-Abhängigkeiten; neue, nicht ignorierte Quelldateien sind enthalten. `.env`, `.git`, Imports und operative Dateiablagen werden nicht übernommen. Lokales Branding verwendet ein neutrales „LOKAL“-SVG.

`prepare-web-database.php` prüft Socket-Instanz, Datenverzeichnis und ausgeschalteten Event-Scheduler, erstellt eine neue zufällig benannte Testdatenbank samt eigenem Datenbankbenutzer und schreibt eine frische `.env`. Dieser Benutzer besitzt Rechte ausschließlich auf seiner eigenen Datenbank. Ein fehlgeschlagener Aufbau entfernt nur die gerade neu angelegte Datenbank und den dafür neu erzeugten Benutzer. Die bestehende Installation und der Reparaturtestbestand bleiben erhalten.

Code, lokale Konfiguration, Sitzungen, Logs und Testdateien liegen getrennt unter `/private/tmp/weconnect-web-<UID>/`. Auch diese Ablage ist temporär. Der Webprozess nutzt den eigenen Sessionnamen `WECONNECTLOCAL` und die kopierten Original-Controller/Services. Produktiv-Bootstrap und Geschäftslogik wurden für den lokalen Start nicht verändert.

Der Startbefehl läuft im Vordergrund, **Stoppen mit Ctrl-C im Startterminal**. Ein erneuter Start verwendet die vorhandenen synthetischen Daten. Datenbank und Webserver sind separate Prozesse; keine Autostart-Dienste eingerichtet.

### Änderungen am Code übernehmen

Webserver zuerst stoppen, dann:

```bash
python3 tools/local-test/prepare-web-copy.py --refresh
bash tools/local-test/web.sh start
```

Der Refresh aktualisiert Code und Hilfsrouter, erhält lokale `.env`, Zugangsdaten, Datenbank und operative Testdateien und entfernt nur zuvor im Kopiermanifest aufgeführte, inzwischen entfallene Quelldateien. Es gibt keine automatische Live-Synchronisierung oder produktiven Upload. Datenbankschemaänderungen separat auf dem lokalen Testbestand durchführen; der Refresh führt keine Migration aus.

### Isolation

Der Start nutzt `sandbox-exec` mit dem Profil `tools/local-test/web-sandbox.sb`. Das auf diesem Mac geprüfte Profil erlaubt dem Webprozess ausschließlich den eigenen MariaDB-Socket als ausgehende Verbindung; IP-Verbindungen sind gesperrt. Es erlaubt nur Loopback-Eingang für Port 8088 und Lesezugriff auf die Codekopie und benötigte System-/Homebrew-Bibliotheken. Schreibzugriff ist auf das eigene Weblaufzeitverzeichnis begrenzt. Der Originalcheckout und seine `.env` sind nicht zugänglich.

Zusätzlich: leere Prozessumgebung mit ausschließlich lokalen Parametern; PHP-URL-Streams, Mailfunktion und Shell-/Unterprozessfunktionen deaktiviert. Der lokale Hilfsrouter erlaubt nur die erwarteten Hostnamen, prüft Origin und Fetch-Metadaten, sperrt Cron-/Webhook-/OAuth-Einstiege und liefert statische Dateien nur aus expliziten Assetfamilien aus. `Content-Security-Policy` beschränkt Browserinhalte und Verbindungen auf die lokale Herkunft, Formulare auf dieselbe Herkunft. `Referrer-Policy: same-origin` erhält lokale Formularherkunft und unterdrückt externe Referrer. Die Anwendung führt weiterhin ihre echten Login-/Rechte-/CSRF-Prüfungen aus.

Die Sandbox ist macOS-spezifisch und muss nach Betriebssystem-/PHP-Updates erneut geprüft werden; ohne erfolgreiches Profil startet das Skript keine ungeschützte Ersatzinstanz. Dies ist eine lokale Entwicklungsumgebung, kein öffentlicher Server.

### Verifikation und bekannte Grenzen

[Prüfbeleg vom 17.09.2026](../_docs/mandantenfaehigkeit/lokaler-webtest-2026-09-17.json):

- Echte Passwortanmeldung mit Testadministrator, einschließlich Chrome-Sichtprüfung.
- Kunden-, Angebots-, Lead- und Ausschreibungslisten mit HTTP 200; synthetische Kunden sichtbar.
- Auftragsnummer am Testangebot über den echten HTTP-Controller geändert; ungültiger CSRF-Token verändert das Angebot nicht.
- `.env`-Abruf, Pfadtraversal, Job-/Microsoft-Loginpfade sowie fremder Host/Origin abgewiesen.
- Sandboxprobe: Original-`.env` nicht lesbar, Originalcheckout nicht beschreibbar, ausgehendes TCP mit `EPERM` blockiert, eigener DB-Zugriff möglich, `mysql.user` für das App-Konto gesperrt.
- Code-Refresh erhält lokale Konfiguration, Zugangsdaten und Datenbankidentität (Hashvergleich).

Tests:

```bash
php tests/local_schema_fixture_test.php
python3 tests/local_web_smoke_test.py
```

Der Isolationstest `tests/local_web_isolation_probe.php` wird als `isolation-probe.php` ins Weblaufzeitverzeichnis kopiert und unter demselben Sandboxprofil ausgeführt. Er liefert nur Prüfergebnisse, keine Secretwerte. Die HTTP-Prüfung schreibt ausschließlich die Auftragsnummer des synthetischen Angebots ID 1.

**Dashboard:** Der unveränderte `DashboardController` leitet Benutzer mit Kunden-Bearbeitungsrecht ohne Microsoft-Verbindung zur Mailkontoeinrichtung weiter. Das ist lokal sichtbar und kein bestandener Dashboard-Inhaltstest. Deshalb ist die Kundenübersicht der Einstieg; kein Microsoft-Konto verbinden. Die gesamte Netzsperre bleibt bestehen.

Leads/Ausschreibungen und viele Referenzkataloge sind zunächst leer; es werden keine produktiven Katalog-/Konfigurationswerte behauptet. Vollständige End-to-End-Abnahme aller Fachmodule, produktionsnahe Datenmengen, Mehrbenutzerbetrieb, Microsoft-/Mail-/Importtests und Linux-Deployment bleiben weitere Arbeitspakete. Diese Installation implementiert noch keine Mandantentrennung.

## Mandantenbasis: lokaler Prototyp (17.09.2026)

Nach Einrichtung der synthetischen Webdatenbank ausführen:

```sh
php tests/tenant_foundation_mariadb_test.php
php tools/local-test/prepare-tenant-foundation.php
python3 tools/local-test/prepare-web-copy.py --refresh
python3 tests/local_web_smoke_test.py
```

Der Installer prüft Runtime-Marker, Eigentümer, Datenbankname, Datenverzeichnis, Socket-Betrieb und abgeschaltete Events. Er führt ausschließlich `tools/local-test/tenant-foundation.sql` über ein eigenes temporäres Migrationsverzeichnis aus. Ein zweiter Lauf überspringt die protokollierte SQL-Datei; bestehende Zugehörigkeiten werden nicht überschrieben. Keine historische Baseline und kein pauschaler Migrationslauf. Ein DDL-Teilabbruch ist nicht automatisch reparierbar; die synthetische Umgebung dann gezielt untersuchen beziehungsweise neu aufbauen.

`app_tenants` enthält stabile eindeutige Codes `wenzel`, `globalmind`, `wecombi`. Alle haben `access_enabled=0`. `user_tenant_memberships` verbindet Benutzer und Mandant eindeutig, standardmäßig deaktiviert, mit Fremdschlüsseln und Löschschutz. Nur der lokale Testadministrator erhält explizit eine aktive Wenzel-Zugehörigkeit. Das aktiviert noch keinen Mandantenzugriff. Namen sind Anzeigenamen, keine vollständigen rechtlichen Firmenprofile.

`App\Tenancy\TenantAccess` ist eine separat getestete Zugehörigkeitsprüfung, noch ohne HTTP-Anbindung. Sie verlangt explizite Benutzer-/Mandanten-IDs, prüft bei jedem Aufruf erneut und kennt keinen automatischen Standardmandanten oder Sysadmin-Bypass. Fehlendes Schema beziehungsweise Datenbankfehler führen zu einer Exception, nicht zur Freigabe. Sie ersetzt weder Login/2FA noch Modulberechtigungen oder mandantenbezogene SQL-Filter.

Die bestehende Webanwendung arbeitet weiterhin im bisherigen Wenzel-Modus. Noch keine Tenant-Spalten oder Bestandszuordnungen in operativen Tabellen, keine Mandantenauswahl, keine Rollenübernahme, keine Microsoft-Änderungen. Bestehende operative Daten bleiben fachlich Wenzel zugeordnet; der technische Backfill folgt erst mit abgesicherten Schreibpfaden. Die WeCombi-Firmenauswahl ist unverändert keine Eigentumsquelle.

Nächster Umsetzungsschritt: mandantenbezogene Rollen und explizite Benutzer-Ausnahmen modellieren, anschließend einen vollständigen operativen Ablauf mit stabiler Formular-Mandanten-ID und Lese-/Schreibfiltern anbinden. Fremde Mandanten bleiben bis zum Abschluss der Daten-, Datei-, Export-, Link- und Job-Isolation gesperrt. Produktive Migrationen benötigen den noch offenen Betriebs-/Backfill-Nachweis.
