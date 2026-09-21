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
php tests/tenant_permissions_mariadb_test.php
php tests/tenant_permission_administration_mariadb_test.php
php tools/local-test/prepare-tenant-foundation.php
python3 tools/local-test/prepare-web-copy.py --refresh
python3 tests/local_web_smoke_test.py
```

Der Installer prüft Runtime-Marker, Eigentümer, Datenbankname, Datenverzeichnis, Socket-Betrieb und abgeschaltete Events. Er führt ausschließlich `tools/local-test/tenant-foundation.sql` , `tools/local-test/tenant-permissions.sql` und `tools/local-test/tenant-permission-administration.sql` über ein eigenes temporäres Migrationsverzeichnis aus. Ein zweiter Lauf überspringt die protokollierten SQL-Dateien; bestehende Zugehörigkeiten werden nicht überschrieben. Keine historische Baseline und kein pauschaler Migrationslauf. Ein DDL-Teilabbruch ist nicht automatisch reparierbar; die synthetische Umgebung dann gezielt untersuchen beziehungsweise neu aufbauen.

`app_tenants` enthält stabile eindeutige Codes `wenzel`, `globalmind`, `wecombi`. Nach dem Basis-Installer haben alle `access_enabled=0`; die optionale UI-Testfixture aktiviert ausschließlich Wenzel (siehe unten). `user_tenant_memberships` verbindet Benutzer und Mandant eindeutig, standardmäßig deaktiviert, mit Fremdschlüsseln und Löschschutz. Nur der lokale Testadministrator erhält explizit eine aktive Wenzel-Zugehörigkeit. Das aktiviert noch keinen Mandantenzugriff. Namen sind Anzeigenamen, keine vollständigen rechtlichen Firmenprofile.

`App\Tenancy\TenantAccess` ist eine separat getestete Zugehörigkeitsprüfung, noch ohne HTTP-Anbindung. Sie verlangt explizite Benutzer-/Mandanten-IDs, prüft bei jedem Aufruf erneut und kennt keinen automatischen Standardmandanten oder Sysadmin-Bypass. Fehlendes Schema beziehungsweise Datenbankfehler führen zu einer Exception, nicht zur Freigabe. Sie ersetzt weder Login/2FA noch Modulberechtigungen oder mandantenbezogene SQL-Filter.

Die bestehende Webanwendung arbeitet weiterhin im bisherigen Wenzel-Modus. Noch keine Tenant-Spalten oder Bestandszuordnungen in operativen Tabellen, keine Mandantenauswahl, keine Rollenübernahme, keine Microsoft-Änderungen. Bestehende operative Daten bleiben fachlich Wenzel zugeordnet; der technische Backfill folgt erst mit abgesicherten Schreibpfaden. Die WeCombi-Firmenauswahl ist unverändert keine Eigentumsquelle.

Nächste Umsetzungsschritte: die Verwaltungsdienste über geschützte Controller und Views anbinden sowie einen vollständigen operativen Ablauf mit stabiler Formular-Mandanten-ID und Lese-/Schreibfiltern anbinden. Fremde Mandanten bleiben bis zum Abschluss der Daten-, Datei-, Export-, Link- und Job-Isolation gesperrt. Produktive Migrationen benötigen den noch offenen Betriebs-/Backfill-Nachweis.

### Rollenstandards und persönliche Ausnahmen

Der lokale Prototyp enthält nun zusätzlich:

| Tabelle | Zweck |
|---|---|
| `tenant_permission_scopes` | Exakter Datenbereich je Mandant mit Freischaltung, standardmäßig gesperrt |
| `tenant_roles` | Benannte Rollen je Mandant |
| `tenant_role_permissions` | Rollenstandard je Mandant und Bereich |
| `tenant_user_roles` | Rollen einer bestehenden Benutzer-/Mandantenzugehörigkeit |
| `tenant_user_permission_overrides` | Persönliche Ausnahme je Zugehörigkeit und Bereich |

Zusammengesetzte Fremdschlüssel verhindern Rollenverknüpfungen zwischen unterschiedlichen Mandanten sowie Ausnahmen ohne Zugehörigkeit. Die Zugriffsstufen sind 0=kein Zugriff, 1=Info, 2=Lesen, 3=Schreiben; Datenbank-CHECKs begrenzen die gültigen Werte. Keine Datenbankzeile für eine Ausnahme bedeutet Vererbung, eine Zeile mit 0 bedeutet ausdrücklich kein Zugriff. Wiederherstellen des Standards entfernt die Ausnahme. Es werden keine bestehenden globalen Rollen, Rechte oder Administratorprivilegien übernommen und keine konkreten Fachrollen vorgegeben. In der lokalen Webdatenbank sind die neuen Rechtetabellen zunächst leer.

`TenantPermissionResolver::resolve(userId, tenantId, scope)` liefert Rollenherkunft, höchsten Rollenstandard, persönliche Ausnahme und wirksame Stufe. Benutzerstatus, Mitgliedschaft, Mandantenfreischaltung, Bereichsfreischaltung und Rechte werden gemeinsam in einer SQL-Abfrage gelesen. Eine persönliche Ausnahme ersetzt den höchsten Rollenstandard, kann jedoch keine Sperre übergehen. Keine Rechtezwischenspeicherung über Aufrufe hinweg; innerhalb einer länger laufenden Datenbanktransaktion gelten weiterhin deren Snapshot-/Isolationsregeln.

Bereiche werden exakt verglichen: `tenders.documents` erteilt kein Recht auf `tenders`, umgekehrt auch nicht. Es gibt keine Wildcards, automatische Bereichshierarchie oder globale Sysadmin-Ausnahme. `PermissionDecision::allows()` bildet Info/Lesen/Schreiben ab; Schreiben umfasst keine Lösch-, Freigabe- oder Administrationsaktion. Diese gesonderten Aktionen sind noch zu modellieren. Deaktivierte Funktionsmodule müssen später sämtliche zugehörigen Bereiche sperren; die Zuordnung zwischen Modulen und diesen exakten Bereichen ist noch nicht angebunden.

**Abgrenzung zur operativen Mandantentrennung:** Die Schreibdienste mit delegiertem Verwaltungsumfang und Änderungsprotokoll sind im folgenden Abschnitt beschrieben. Die lokale Verwaltungsoberfläche ist unten beschrieben; explizite firmenübergreifende Dokumentfreigaben folgen separat. Der Resolver dient ausschließlich Rechten innerhalb aktiver Mitgliedschaften und ersetzt diese besonderen Freigaben nicht. Vor einer Fachrouten-Anbindung müssen zusätzlich Login/2FA, sichere Formularbindung, mandantenbezogene Objektprüfung und SQL-Filter greifen. Ein einmal aufgelöstes Ergebnis darf nicht in einer Session oder einem verzögerten Job als dauerhafte Berechtigung gespeichert werden.

Geprüft auf isolierter MariaDB: vollständige Rollen-/Ausnahmenmatrix, höchste Rolle, Herkunft, automatische Info-/Lesefolgerechte, Vererbung nach Rollenänderung, Ausnahmeerhalt, Wiederherstellung, Mandanten-/Bereichstrennung, Rollenentzug, Benutzer-/Mitgliedschafts-/Mandanten-/Bereichssperren, ungültige Bereiche und Datenbankconstraints. Lokale Installation und zweite Ausführung ohne erneute Migration erfolgreich. Bestehende HTTP-Listen, Anmeldung, Angebotsspeicherung und CSRF-Abweisung erneut geprüft.

### Administrative Schreibdienste und Audit

`TenantPermissionAdministration` ergänzt den Backend-Prototyp um persönliche Ausnahmen und Rollenstandards. Beide Methoden verlangen den zuvor angezeigten Wert (`expected`); eine zwischenzeitliche Abweichung führt zum Konflikt statt zum Überschreiben. `null` entfernt die jeweilige Einstellung, `AccessLevel::None` speichert ausdrücklich keinen Zugriff. Unveränderte Werte erzeugen keinen Änderungsdatensatz.

Die separate Tabelle `tenant_permission_administrators` delegiert Verwaltung je Benutzer, Mandant und exaktem Bereich bis zu einer maximalen Stufe. Normales Schreibrecht und globale Administratorrollen reichen nicht aus. Es werden keine Delegationen automatisch angelegt; deren zentrale Vergabe und Entziehung sind noch ohne Verwaltungsoberfläche. Bearbeiter, Mitgliedschaft, Mandant und Bereich müssen aktiv sein. Ohne optionale UI-Testfixture sind in der gesperrten lokalen Webinstallation keine administrativen Änderungen möglich.

Eigene persönliche Ausnahmen und Standards einer dem Bearbeiter zugewiesenen Rolle dürfen nicht verändert werden. Fremde Mandanten, fremde Rollen und nicht delegierte Bereiche werden abgewiesen. Sowohl alter als auch neuer gespeicherter Wert müssen innerhalb der delegierten Höchststufe liegen. Beim Entfernen einer persönlichen Einschränkung wird auch das anschließend geerbte Rollenrecht gegen die Höchststufe geprüft. Diese konservative Grenze lässt Rechte oberhalb des Verwaltungsumfangs nur durch einen höher delegierten Verwalter ändern.

Die Methoden besitzen eine eigene Transaktion und sperren zuerst den Mandanten, dann die Verwaltungs-/Zieldatensätze. Gleichzeitige Änderungen über diesen Dienst werden je Mandant serialisiert. Bestehende Aufrufertransaktionen werden abgewiesen. Eine Änderung wird nur zusammen mit einem Eintrag in `tenant_permission_audit` bestätigt: Bearbeiter-ID, Mandant, Bereich, Änderungsart, Ziel-ID, gespeicherter Vorher-/Nachherwert und UTC-Zeitpunkt. Fehler beim Audit rollen die Rechteänderung zurück. Gescheiterte Versuche sind keine erfolgreichen Änderungen und erhalten keinen Eintrag in dieser Änderungshistorie.

Das Audit hat bewusst keine löschenden Fremdschlüssel auf Benutzer oder Rollen, damit historische IDs erhalten bleiben. Es ist eine transaktionale Anwendungshistorie, kein gegen privilegierte direkte Datenbankänderungen geschütztes Archiv. Änderungen an Delegationen, Rollenzuordnungen und Mitgliedschaften sind noch nicht durch diesen Dienst abgedeckt und benötigen eigene administrative Abläufe samt Audit.

Die unten beschriebene lokale Oberfläche bindet diese Methoden mit geprüfter Anmeldung, CSRF und signiertem Formularbezug an. Rollenanlage, Rollenzuordnung und Delegationsverwaltung stehen weiterhin aus. Die Datenbanktests prüfen erfolgreiche Änderungen und Wiederherstellung, verweigerte Selbst-/Fremdänderungen, Höchststufen, Sperren/Widerruf, veraltete Werte, unveränderte Wiederholung und künstlich ausgelösten Auditfehler mit vollständigem Rollback.

### Lokale Verwaltungsoberfläche

Aufruf: `http://127.0.0.1:8088/admin/tenant-permissions`. Die Seite listet ausschließlich delegierte, freigeschaltete Verwaltungsbereiche des angemeldeten Benutzers. Innerhalb eines Bereichs zeigt sie Benutzerrechte mit Rollenherkunft, persönliche Ausnahmen, wirksame Stufe, Rollenstandards und die letzten 50 Änderungen. Eigene Rechte/Rollen und Werte oberhalb des Verwaltungsumfangs sind nicht bearbeitbar. Pro Bereich werden höchstens 200 Benutzer beziehungsweise Rollen angezeigt; größere Bestände benötigen noch Suche/Paginierung. Gesperrte Benutzer erscheinen ohne bearbeitbare Formulare; ihre wirksamen Rechte sind gesperrt.

Aktivierung ausschließlich in der synthetischen lokalen Installation:

```sh
php tools/local-test/prepare-permission-ui.php
python3 tools/local-test/prepare-web-copy.py --refresh
php tests/permission_form_context_test.php
php tests/tenant_permission_administration_mariadb_test.php
python3 tests/tenant_permission_ui_http_test.py
```

Das Vorbereitungsskript verwendet die lokalen Sicherheitsprüfungen des Basis-Installers. Es aktiviert **nur Wenzel** für den Prototyp, legt den Bereich `offers`, eine explizite Verwaltungsdelegation für den lokalen Administrator, einen synthetischen Zielbenutzer und eine lokale Leserrolle an. Bestehende Ausnahmen/Rollenstandards werden nicht zurückgesetzt. Die erneute Vorbereitung schaltet Wenzel wieder frei; zum normalen Weiterarbeiten ist sie nicht erforderlich. GlobalMind und WeCombi werden nicht aktiviert. Der Zielbenutzer erhält ein zufälliges, nicht ausgegebenes Kennwort und ist kein zusätzliches Testlogin.

Die lokale `.env` erhält `TENANT_PERMISSION_UI=1`. Der Controller verlangt zusätzlich `APP_ENV=local`; sonst HTTP 404 vor Zugriff auf Prototyp-Tabellen. Zum Abschalten den UI-Schlüssel auf 0 setzen. Keine produktive Konfiguration ändern. Die beiden neuen GET-/POST-Routen stehen deklarativ in `app/Http/routes.php` mit Loginpflicht; die konkrete Verwaltungsdelegation wird zusätzlich im Lese-/Schreibdienst geprüft. Kein Frontcontroller oder Übergangs-Handler wurde erweitert.

Bearbeiter-ID stammt ausschließlich aus der Anmeldung; Ansichtswechsel und Benutzer-Impersonation sind gesperrt. CSRF schützt POST. Eine sitzungsgebundene HMAC-Signatur bindet jedes Formular eine Stunde lang an Bearbeiter, Mandant, Bereich, Aktion, Ziel und erwarteten vorherigen Wert. Die POST-Zielangaben werden nicht aus ungeschützten Feldern oder einem globalen Firmenwechsel übernommen. Mehrere offene Formulare behalten ihre ursprüngliche Zuordnung. Veraltete Werte liefern 409 mit der aktuellen Ansicht, manipulierte Bezüge 403, ungültige Stufen 422. Erfolgreiche Änderungen leiten per 303 zur aktualisierten Ansicht zurück.

HTTP-Tests bestanden: echte Anmeldung, Anzeige, Rollen-/Ausnahmespeicherung und Wiederherstellung, Auditansicht, CSRF-Abweisung, manipulierte Ziel-ID, ignorierte gefälschte Bearbeiter-/Mandantenfelder, veraltetes Formular, ungültige Stufe, fremder Mandant/Bereich und abgeschaltetes Feature. Bestehende Web-Smokes sind enthalten. Die Browserdarstellung mit synthetischen Daten wurde geprüft. Die Oberfläche ist noch nicht im allgemeinen Menü verlinkt; Einstieg über obige URL.

**Diese Oberfläche aktiviert keine operative Mandantentrennung.** Bestehende Kunden-, Angebots-, Datei-, Export- und Hintergrundjobzugriffe verwenden weiterhin das bisherige Modell. Die neuen Rechte dürfen erst nach vollständiger Absicherung des jeweiligen Geschäftsablaufs dafür maßgeblich werden.

### Designprüfung der Rechteverwaltung

Die Seite verwendet die verbindlichen Komponenten aus `_docs/grafik-und-designregeln.md`: `wc-section`, zentrale Dropdowns/Buttons über `App\Admin\Ui`, neutrale Verwaltungsaktionen, dauerhaften Inline-Hinweis und globale Speicher-Toasts. Der gemeinsam nutzbare Tabellenmodifikator `wc-table--responsive` setzt pro Zelle `data-label` voraus und stellt unter 1000 px beschriftete Einspalteneinträge dar. Keine seitenlokalen Inline-Styles oder Sonderfarben. Desktop und Mobil (390 px) im Browser geprüft; bestehende Formular-/Zugriffstests bestehen.

```sh
php tools/design-system-audit.php --strict app/Views/tenancy/permissions.php public/assets/design-system/wc-design-system.css
```

## Angebotsrollen als lokale Funktionsentwürfe (17.09.2026)

`python3 tools/local-test/prepare-web-copy.py --refresh` aktualisiert die isolierte Codekopie. Danach richtet `php tools/local-test/prepare-role-action-ui.php` über die bestehenden Instanz-/Datadir-Prüfungen die vierte lokale Migration `tenant-role-action-drafts.sql` ein und legt fünf Wenzel-Fachrollen ohne Benutzerzuweisung an. Vorhandene Entwürfe werden bei Wiederholung nicht überschrieben. Die vorhandene synthetische Rechte-UI-Fixture wird dabei aktiviert; GlobalMind/WeCombi bleiben gesperrt. Keine produktive Migration ausführen.

Aufruf: `http://127.0.0.1:8088/admin/tenant-role-actions?tenant=1`, auch über „Rollenrechte · Angebote“ in der Mandantenrechte-Seite erreichbar. Pro Rolle 39 Funktionen, jeweils Erlauben/Verweigern/Noch offen. Disponent hat die im Dialog festgelegten sechs erlaubten Aktionen; die übrigen Rollen zeigen unbestätigte Vorschläge. Eigene zugewiesene Rollen sind nicht bearbeitbar. Speichern erzeugt eine neue Entwurfsversion und zeigt die letzten 20 Versionen samt Änderungen, Bearbeiter-ID und UTC-Zeit.

Die Tabellen `tenant_role_action_drafts` und `tenant_role_action_draft_audit` enthalten ausschließlich Entwürfe, keine effektiven Grants. `OfferRoleDraftService` setzt aktive Mitgliedschaft, aktiven Mandanten/Bereich und explizite Angebots-Verwaltungsdelegation mit Höchststufe 3 voraus. Keine globale Admin-Abkürzung. CSRF und sitzungsgebundene Signatur binden Benutzer, Mandant, Rolle und erwartete Version; Ansichtswechsel gesperrt. Veraltete Formulare erhalten 409. Speicherung und Audit laufen atomar; JSON-Schlüssel und Werte werden gegen den festen 39er-Katalog geprüft. Ein Aktionsresolver, persönliche Aktionsausnahmen und operative Durchsetzung folgen separat.

Abschalten: `TENANT_PERMISSION_UI=0` in der **lokalen** `.env` liefert 404 vor Tabellenzugriff. Speicherung bedeutet keine Produktivfreigabe. Keine automatische Migration/Übernahme der Entwürfe vorgesehen.

Prüfungen: `php tests/offer_role_draft_mariadb_test.php` (eigens angelegte synthetische Datenbank, danach entfernt) und `python3 tests/offer_role_draft_http_test.py` (inklusive bestehender Rechte-UI und Web-Smoke). Prüft 39 Aktionen, Disponentenstandard, keine operativen Grants, Fremdmandanten/-rollen, Selbständerung, Entzug der Voraussetzungen, fehlende/unbekannte Aktionen, CSRF, Signaturen, Versionskonflikte und Audit-Rollback. HTTP-Test stellt den ursprünglichen Entwurf wieder her; Auditversionen bleiben als Testnachweis erhalten. Design-Audit sowie Desktop-/390-Pixel-Browserprüfung durchgeführt.

## Bestätigte Angebotsaktionen und lokaler Resolver (17.09.2026)

Nach Bestätigung aller fünf Rollenstandards: `php tools/local-test/prepare-offer-action-standards.php`. Das Skript verwendet ausschließlich die geprüfte synthetische Socket-Instanz, baut Migration 005 (`tenant-action-permissions.sql`) auf und legt 195 Rollen-/Aktionswerte an. Es weist keine Benutzer zu. Lesend erhält Datenstufe Lesen, übrige Rollen Schreiben als technische Voraussetzung; dies definiert keine Objektzuordnung. Bestehende abweichende Daten-/Aktionswerte führen zum Abbruch der Transaktion; bestehender Aktionsschalter wird nicht überschrieben. Ergebnisprotokoll ohne Zugangsdaten unter `/private/tmp/weconnect-web-<UID>/logs/offer-action-standards.jsonl`. Geprüfte Wiederholung: null neue Werte. Unveränderte Entwürfe bleiben erhalten und werden nicht als wirksame Rechte eingelesen.

Tabellen: `tenant_action_policies` (standardmäßig aus), `tenant_role_action_permissions` (boolean), `tenant_user_action_overrides` (boolean; fehlende Zeile = Rollenstandard). Alle Bezüge verwenden Mandant/Scope und zusammengesetzte Fremdschlüssel; persönliche Werte setzen Mitgliedschaft voraus. Der lokale Installer schaltet nur den zusätzlichen Wenzel-Angebotsschalter ein. Neue Mandanten bleiben gesperrt. Die neuen Tabellen sind nicht Teil produktiver Migrationen.

`OfferActionCatalog` ist der gemeinsame 39er-Katalog für Entwurfseditor und Auswertung. `OfferActionPermissionResolver` verwendet einen gemeinsamen SQL-Lesezeitpunkt für aktuelle Zugangsvoraussetzungen, Datenstufen und Aktionswerte; keine sessionbasierte Firma, keine implizite globale Adminrolle, kein Cache über Rechteentzug hinweg. `ActionPermissionDecision` nennt Datenstufe, Rollenherkunft, persönliche Ausnahme und Ablehnungsgrund. `permissionGranted` ersetzt ausdrücklich keine konkrete Objekt-/Mandantenfilterung, Prüfer-, Status- oder Integrationsprüfung. Bestehende Angebotsrouten sind noch nicht angeschlossen. Persönliche Aktionsausnahmen können vom Resolver gelesen werden, haben aber noch keinen administrativen Schreibweg/UI. Keine manuelle Produktivbefüllung.

`php tests/offer_action_permissions_mariadb_test.php` prüft alle 195 bestätigten Kombinationen und zusätzliche Negativfälle in einer eigenen temporären synthetischen Datenbank. Entwurfs-MariaDB- und HTTP-Regression nach gemeinsamer Katalogauslagerung mitprüfen. Auch nach fachlicher Bestätigung speichert der Editor nur Entwürfe; es gibt noch keinen Veröffentlichungs-/Übernahmebutton.

## Außendienst-Umfang und lesende Angebotsprüfung (17.09.2026)

Nutzerregel und Grenzen: [Angebots-Datenumfang](../_docs/mandantenfaehigkeit/angebots-datenumfang.md). Lokal installiert über:

```sh
python3 tools/local-test/prepare-web-copy.py --refresh
php tools/local-test/prepare-tenant-offer-pilot.php
```

Der Installer prüft weiterhin lokale Instanz, Socket und Datadir. Migration 006 (`tenant-offer-ownership.sql`) ergänzt nullable Mandantenfelder und zusammengesetzte Fremdschlüssel für Kunden/Angebote. Migration 007 (`tenant-offer-scopes.sql`) ergänzt Rollenumfang, belegte Ersteller, ausdrückliche Außendienstzuordnungen und Audit. Nur synthetische lokale Daten werden Wenzel zugeordnet. Der synthetische lokale Administrator erhält ausdrücklich die lokale Administratorrolle; Testangebot 1 erhält seinen bekannten Ersteller. Keine generelle Übernahme von `created_by`, globalen Rollen oder produktiven Benutzern. Vorhandene Umfangseinstellungen werden bei Wiederholung erhalten.

Einstellung: `http://127.0.0.1:8088/admin/tenant-offer-settings?tenant=1`; lesende Prüfung: `http://127.0.0.1:8088/admin/tenant-offers?tenant=1`. Beide sind über den lokalen Rollenentwurfseditor verlinkt. Außendienst startet mit „Alle lesen, nur eigene bearbeiten“. Alternativen: „Nur eigene Angebote“ und „Alle lesen und bearbeiten“. Eigen = belegter Ersteller ODER zugeordneter Außendienst. Aktionsrechte bleiben zusätzlich erforderlich; weitere Rollen können den Umfang erweitern.

Änderung nur mit aktiver Mandantenzugehörigkeit und expliziter Angebots-Verwaltungsdelegation auf Stufe 3; eigene Außendienstrolle nicht änderbar. CSRF, signierter Kontext, Versionsprüfung und atomarer Audit; veraltetes Formular liefert 409. Die Einstellung wirkt sofort in der neuen lesenden Prüfansicht und Objektprüfung. `APP_ENV=local` und `TENANT_PERMISSION_UI=1` erforderlich, sonst 404. Abschalten schützt oder verändert keine alten Routen.

Die Prüfansicht zeigt nur Nummer, Titel, Kunde und Status; Suche und Pagination benutzen dieselben SQL-Berechtigungsfilter. Keine alten Detail-, PDF- oder öffentlichen Tokenlinks. Bestehende Angebotsseiten und operative Schreibaktionen sind weiterhin nicht angeschlossen. Bei ihrem Anschluss sind Fachregeln und Berechtigung in der Schreibtransaktion zusätzlich durchzusetzen. Die lokale Kunden-Mandantenbindung ist keine produktive Umsetzung des gemeinsamen Kundenstamms.

Geprüft mit synthetischen Daten:

```sh
php tests/tenant_offer_scope_mariadb_test.php
python3 tests/tenant_offer_scope_http_test.py
php tests/offer_action_permissions_mariadb_test.php
php tools/design-system-audit.php --strict app/Views/tenancy/offers.php app/Views/tenancy/offer-scope-settings.php app/Views/tenancy/role-actions.php
```

Alle Prüfungen bestanden, einschließlich Audit-Rollback, Entzug, fremder Mandanten, beider Eigen-Kriterien und drei Modi. Einstellungsseite auf Desktop und bei 390 px geprüft. Keine Produktivänderung.

## Bestehende Angebotsübersicht lokal anschließen (17.09.2026)

Nach Aktualisierung der lokalen Codekopie:

```sh
php tools/local-test/prepare-tenant-offer-pilot.php --connect-reads
```

Dies aktiviert zusätzlich `TENANT_OFFER_READS=1` ausschließlich in der geprüften lokalen `.env`. Der Schalter wirkt nur mit `APP_ENV=local`; kein produktiver Rollout. Einstieg: `http://127.0.0.1:8088/admin/offers?tenant=1`, auch über „Angebote prüfen“. `TENANT_PERMISSION_UI=1` bleibt für die Grunddatenansicht erforderlich. Für die Rückkehr zum bisherigen lokalen Verhalten `TENANT_OFFER_READS=0` setzen; das ist **keine** Mandantenabsicherung, sondern die Rückkehr zu den alten Regeln. Kein stiller Rückfall bei fehlenden Tabellen oder fehlendem Mandanten.

Angebotsliste, Suche, Trefferzahl, Personen-/Unternehmensauswahl und Pagination berücksichtigen den Rechteumfang. „Meine Angebote“ verwendet den belegten Ersteller oder die ausdrückliche Außendienstzuordnung. Keine Laufzeitmigration, Firmen-Rückfüllung oder Status-Seeding in der lokalen Listenabfrage. Die mandantenlose Filter-Erinnerung bleibt dort deaktiviert. Ansichts-/Detail-/Filterlinks behalten den Mandanten; allgemeine alte Menülinks ohne Mandant ergeben 403. Vollständige Menüintegration folgt mit dem allgemeinen Mandantenkontext.

Die Detailroute zeigt nur lesende Grunddaten und führt keine bisherige Detailwartung/GET-Entsperrung aus. PDF, Versand, Bearbeitung, Freigaben, öffentliche Links, Exporte, Dashboard und Jobs sind noch nicht angeschlossen. Ausgeblendete Aktionslinks ersetzen keine serverseitige Absicherung dieser übrigen Wege. Keine weiteren Mandanten produktiv aktivieren.

Regression:

```sh
php tests/tenant_offer_scope_mariadb_test.php
python3 tests/tenant_offer_existing_http_test.py
php tests/offer_list_person_filter_test.php
php tests/offer_list_contacts_test.php
php tests/offer_companies_test.php
php tests/mobile_offer_customer_lists_test.php
```

Der HTTP-Test prüft zuerst den bisherigen Modus einschließlich synthetischer Formularaktion, dann beide neuen Lesewege, und stellt die vorherige `.env` im `finally` wieder her. Die allgemeinen Smoke-Tests berücksichtigen den aktiven Lesemodus. Alle genannten Prüfungen bestanden. Darstellung auf Desktop und Mobil geprüft. Strukturbelege der bisherigen Tests wurden auf den ausgelagerten Listendienst angepasst.

## Lesende Angebotspositionen (21.09.2026)

Die lokale Detailroute `/admin/offers/show?tenant=1&id=1` verwendet jetzt `TenantOfferDetailReader` und die View `tenancy/offer-detail`. Projekt, Datum, Gültigkeit, Währung und gespeicherte Angebotspositionen ergänzen die Grunddaten. Codekopie mit `python3 tools/local-test/prepare-web-copy.py --refresh` aktualisieren; keine neue Migration und keine Änderung der bisherigen Aktivierungsschalter erforderlich. Auch der Detailaufruf des separaten Lesepiloten verwendet diese Ansicht.

Kopf und Positionen werden getrennt und jeweils mit vollständigem Mandanten-/Objekt-/Aktionsfilter gelesen. Keine Schemaergänzung, Wartung, Entsperrung, Neuberechnung oder Token-Erstellung. Interne Kalkulationsdaten bleiben ausgeschlossen. Preise sind gespeicherte Positionswerte; optionale Positionen, Bausteine und Frachttarife werden nicht stillschweigend zu einer Gesamtangebotssumme addiert. Die übrigen Detailbereiche und Aktionen bleiben offen.

Zusätzliche Regression: `php tests/tenant_offer_detail_view_test.php`. Die erweiterten Tests `php tests/tenant_offer_scope_mariadb_test.php` und `python3 tests/tenant_offer_existing_http_test.py` sowie der Design-Audit bestanden. Keine Produktivänderung.

## Bausteinübersicht und Frachtpositionen (21.09.2026)

Die lokale lesende Detailansicht zeigt aktive Angebotsbausteine mit ihrer gespeicherten Bezeichnung in Dokumentreihenfolge. Keine Rückfüllung aus der Bausteinbibliothek und keine Ausgabe von `data_json`, Konfiguration oder internen Kalkulationsfeldern. Vollständige Bausteininhalte benötigen weiterhin eine typbezogene Feldfreigabe und Darstellung; dieser Schritt ist noch offen.

Gespeicherte Frachtpositionen zeigen Route, Von/Nach, Palettenzahl, Menge, Nettopreis und Nettowert. Jede Abfrage prüft erneut Mandant, aktiven Zugang, Angebotsleserecht und Objektumfang. Ist eine Frachtposition mit einem Baustein verknüpft, muss dieser aktiv sein und zum selben Angebot gehören. Eine fehlende, fremde oder deaktivierte Verknüpfung wird nicht angezeigt; Positionen ohne Bausteinverknüpfung sind erlaubt. Keine Abfrage externer Tarifbibliotheken, interner Notizen oder Neuberechnung. Keine Addition zur Angebotssumme.

Keine neue Migration oder Aktivierung. Die Erweiterung verwendet die vorhandenen Tabellen `offer_block_instances` und `offer_freight_tariff_lines` über das autorisierte Elternangebot. Tests decken fremde/disabled Bausteinverweise, eigenständige Frachtpositionen, Dokumentreihenfolge, interne Felder, HTML-Escaping und rein lesende Datenbanktransaktionen ab. Kommentare, Dokumente, PDF und schreibende Aktionen bleiben offen. Keine Produktivänderung.

Prüfungen: `php tests/tenant_offer_scope_mariadb_test.php`, `php tests/tenant_offer_detail_view_test.php`, `python3 tests/tenant_offer_existing_http_test.py` und Design-Audit für `app/Views/tenancy/offer-detail.php`. Lokale Codekopie über `python3 tools/local-test/prepare-web-copy.py --refresh` aktualisieren.

## Angebotskommentare mit eigenem Leserecht (21.09.2026)

Die lokale Detailansicht zeigt ursprüngliche Angebotskommentare nur mit `action.offers.view` **und** `action.offers.comments.view`, aktiver Mitgliedschaft, ausreichender Datenstufe und passendem Objektumfang. `TenantOfferCommentReader` wiederholt beide Aktionsprüfungen direkt in der Inhaltsabfrage. Persönliche Verweigerungen bleiben wirksam. Ohne Recht zeigt die Oberfläche weder Kommentartexte noch Anzahl oder Verfasser.

Datenquelle sind ausschließlich `leads` mit `source=offer_comment`, `lead_type_code=comment`, unveränderter passender Angebots-/Kundenzuordnung und leerem `deleted_at`. Die Mandantenbindung dieses engen Kommentar-Lesewegs wird über das autorisierte Elternangebot abgeleitet; sie aktiviert keinen allgemeinen Leadzugriff. Keine Ausgabe von Lead-Metadaten, Folgeaktivitäten, Anhängen oder Leadlinks. Interne `offer_notes` bleiben separat und werden nicht unter dem Kommentarrecht übernommen.

Die Ansicht zeigt bis zu 50 neueste Einträge mit gespeichertem Zeitpunkt und Verfasser-ID; bei weiteren Einträgen erscheint ein ausdrücklicher Hinweis. Es gibt noch keine Navigation zu älteren Kommentaren. Rich-Text wird als escaped Klartext ausgegeben, ohne aktive Links, Bilder oder Skripte. Keine Schema-Ensure-Aufrufe, Neuanlage, Benachrichtigung oder externe Verbindung. Die vorhandene lokale Lead-Tabelle einschließlich `deleted_at` ist Voraussetzung; fehlendes Schema wird nicht durch einen ungesicherten Ersatzpfad umgangen.

Tests: fehlendes Kommentarrecht, persönliche Kommentar- und Ansichtssperre, eigene/zugeordnete/fremde Angebote, abweichender Kunde, falsche Quelle/Art, gelöschte Einträge, Entzug, Limit sowie Ausführung in lesender Datenbanktransaktion. View- und HTTP-Regression ergänzt. Kommentieren, interne Notizen, Dokumente und weitere Aktionen bleiben offen. Keine neue Migration oder Produktivänderung.

## Oberflächenadministration: Mandanten & Rechte (21.09.2026)

Zentraler Einstieg: `/admin/settings/tenant-rights`, im Desktop- und Mobilmenü unter Einstellungen → Mandanten & Rechte. Zusätzlich zeigt `/admin/users/edit?id=…` lokal „Mandantenrechte verwalten“ mit vorausgewähltem Benutzer. Der Mandant wird weiterhin ausdrücklich gewählt und gegen die aktuelle Verwaltungsdelegation geprüft. Der Einstieg zeigt maximal 200 aktive Mitgliedschaften je Mandant; Benutzer außerhalb dieses Ausschnitts benötigen künftig eine paginierte Auswahl.

Die Übersicht verlinkt Datenstufen/persönliche Datenausnahmen, Außendienst-Datenumfang, separate Rollenentwürfe sowie die neue wirksame Aktionsverwaltung. `/admin/tenant-actions?tenant=…&type=role|user&subject=…` bietet alle 39 Angebotsfunktionen. Rollen: erlauben, verweigern oder nicht festgelegt. Benutzer: Rollenstandard verwenden, erlauben oder verweigern. „Rollenstandard verwenden“ entfernt die persönliche Ausnahme. Rollen werden weiterhin vereinigt; eine persönliche Verweigerung ersetzt den Rollenstandard. Die Benutzeransicht zeigt zusätzlich das aktuelle Ergebnis aus Datenstufe und Aktion; konkrete Objekt- und Fachregeln sind darin noch nicht geprüft.

Die neuen Formulare ändern tatsächlich `tenant_role_action_permissions` bzw. `tenant_user_action_overrides`; der bisherige Rollenentwurfseditor bleibt getrennt und verändert diese Tabellen nicht. Vollständige 39er-Matrix, CSRF, signierter Formularbezug, aktuelle Delegation auf Stufe 3 und Sperre eigener Rechte/eigener Rollen werden serverseitig geprüft. Speichern sperrt Mandant und betroffene Zuordnungen, prüft einen Stand aus Inhalt und letzter Audit-ID und schreibt Werte und Audit atomar. Veraltete Formulare erhalten 409; Auditfehler rollen die Grants zurück. Unverändertes Speichern erzeugt keinen Auditeintrag.

Migration 008 `tenant-action-administration.sql` enthält nur die lokale Audit-Tabelle. Installation in der bestehenden isolierten Umgebung: `php tools/local-test/prepare-tenant-foundation.php`, dann `python3 tools/local-test/prepare-web-copy.py --refresh`. Keine produktive Migration. `APP_ENV=local` und `TENANT_PERMISSION_UI=1` bleiben erforderlich; abgeschaltet sind die neuen Routen 404 und Einstiege unsichtbar. Eine Abschaltung nimmt bereits gespeicherte Aktionswerte nicht zurück. Ausgangsstandards nach manuellen Änderungen nicht erneut als Import verwenden; abweichende Werte werden vom bisherigen Installer bewusst nicht überschrieben.

Aktuell verwaltet diese Oberfläche den Bereich Angebote. Mandantenanlage/-aktivierung, Mitgliedschaften, Rollenzuweisungen und andere Fachbereiche sind noch keine neuen Verwaltungsfunktionen dieser Seite. Die bisherigen produktiven Rollen und die noch nicht angeschlossenen Angebotsaktionen werden dadurch nicht umgestellt. Produktivbetrieb unverändert.

Prüfungen: `php tests/tenant_offer_scope_mariadb_test.php` (effektive Rollen-/Benutzeränderungen, Vererbung, Selbstschutz, fremder Mandant, Konflikt und Audit-Rollback), `python3 tests/tenant_action_administration_http_test.py` (39 echte Formularfelder, Speichern/Wiederherstellen, CSRF, Signatur, ungültige Matrix, Konflikt, Benutzer-Einstieg, Abschaltung), Design-Audit und PHP-Klassenprüfung bestanden.

Sichtprüfung der neuen zentralen Verwaltung und des Rollenformulars auf Desktop und bei 390 px bestanden. Temporäre Browsergröße zurückgesetzt.


## Mandantenpflege in den Einstellungen (21.09.2026)

Aufruf: **Einstellungen → Mandanten & Rechte → Mandantenpflege**, auch direkt als Menüeintrag **Mandantenpflege** beziehungsweise `/admin/settings/tenants`. Die Seite zeigt sämtliche Registry-Mandanten mit Kürzel und aktuellem Zugriffsstatus. Neue Mandanten benötigen einen Namen (maximal 190 Zeichen) und ein eindeutiges Kürzel (2–32 Zeichen, Beginn Kleinbuchstabe, danach Kleinbuchstaben/Ziffern/Bindestrich/Unterstrich). Der Name kann geändert werden, das Kürzel bleibt unveränderlich.

Neue Mandanten bleiben deaktiviert. Die Pflege ändert weder `access_enabled` noch Datenzuordnungen, Benutzer-Mitgliedschaften oder Rollen. Aktivierung und Löschung sind nicht Bestandteil dieser Oberfläche. Wenzel bleibt im lokalen Angebots-Lesepilot freigeschaltet; GlobalMind und WeCombi bleiben deaktiviert.

Berechtigung: aktive Benutzer benötigen einen eigenen Eintrag in `tenant_registry_administrators`. Angebotsdelegation, Mandantenrolle oder eine globale Altrolle ersetzen diese explizite Berechtigung nicht. Die gesamte Registry ist nur damit sichtbar. Ansichtswechsel/Impersonation sind gesperrt; die Oberfläche benötigt weiterhin `APP_ENV=local` und `TENANT_PERMISSION_UI=1`.

Lokale Installation: `php tools/local-test/prepare-tenant-registry.php` prüft den synthetischen Webbestand und die isolierte Socket-Datenbank über den Foundation-Installer, wendet Migration 009 an und vergibt die Registry-Berechtigung ausschließlich an den geprüften synthetischen Administrator (Benutzer 1, `local-admin`). Bestehende Rechte und Mitgliedschaften anderer Benutzer bleiben unverändert. Dieser Installer ist kein produktiver Migrationsweg; keine produktiven Verbindungsdaten verwenden. Migration 009 enthält Registry-Administratoren, `app_tenants.revision` und `tenant_registry_audit`.

Jede Anlage/Namensänderung protokolliert vorherige und neue Werte sowie Benutzer und Serverzeit atomar. Bei Auditfehler wird die Änderung zurückgerollt. Parallel veraltete Formulare führen zu HTTP 409 und zeigen den aktuellen Stand; ungültige Eingaben zu HTTP 422. CSRF und signierter, benutzergebundener Formularbezug schützen POST. Keine Änderung durch GET. Die Oberfläche zeigt die letzten 20 Änderungen pro Mandant. Bereits vor Einführung bestehende Stammdaten erhalten keinen rückwirkend erfundenen Audit-Eintrag.

Regression: `php tests/tenant_registry_mariadb_test.php` verwendet eine eigene temporäre Datenbank der geprüften lokalen Instanz und entfernt sie anschließend. `python3 tests/tenant_registry_http_test.py` prüft die synthetische Webinstanz und stellt den Testnamen wieder her; Audit-Einträge der Teständerungen bleiben nachvollziehbar bestehen.


## Mandantendesign: Grunddesign, Vorschau und Kopieren (21.09.2026)

**Einstellungen → Mandantendesign** öffnet `/admin/settings/tenant-design`. Die Reiter führen durch Grunddesign, Wenzel, GlobalMind und WeCombi. Designwerte, Musterseite und PDF-Bildschirmvorschau behalten den ausgewählten Designkontext. Der operative Mandant und seine Daten bleiben unverändert. Die bisherigen lokalen Einstiege `/admin/settings/design` und `/admin/settings/design-patterns` führen bei aktivierter Designfunktion zur neuen Verwaltung. Die umfangreiche bisherige globale Konfiguration bleibt unter `/admin/settings/design?legacy=1` erreichbar; Änderungen dort ändern nicht rückwirkend die gesicherten Mandantenprofile.

### Bedienung

- Grunddesign enthält gemeinsame Standardwerte. Bei Mandanten zeigt **Eigener Wert** eine ausdrücklich gespeicherte Abweichung. Häkchen entfernen übernimmt wieder den aktuellen Grundwert; **Alle Werte auf Grunddesign zurücksetzen** entfernt sämtliche Abweichungen nach Vorschau und Speichern. Feldänderungen setzen mit JavaScript das eigene Häkchen automatisch; ohne JavaScript muss es ausdrücklich gesetzt werden.
- Unterstützt werden 22 Designwerte: Marken-/Flächen-/Diagrammfarben, Oberflächenschrift, Markenbezeichnungen, Logo/Höhe sowie PDF-Schriftgrößen, Farben und Kopf-/Fußtexte. Komponenten, Layoutverhalten und semantische Status-/Aktionsfarben bleiben gemeinsam. Bestehende weitere globale Einstellungen und Briefpapiere bleiben im bisherigen System.
- **Änderungen als Vorschau prüfen** speichert noch keine Designänderung. Der Vergleich zeigt geänderte Werte und Wechsel zwischen eigenem Wert und Grunddesign. **Design speichern** übernimmt atomar den geprüften Stand. Vorschauen sind an Sitzung, Benutzer und Mandant gebunden, gelten eine Stunde und sind auf fünf pro Sitzung begrenzt.
- **Design übernehmen**: Gruppen auswählen, Quellmandant anklicken, Vergleich und Muster prüfen, speichern. Logo ist standardmäßig abgewählt. Kopierte Werte und Logo-Inhalte werden eigenständig im Ziel gespeichert; spätere Änderungen der Quelle wirken nicht darauf. Schreibrecht am Ziel und Leserecht an der Quelle werden auch beim Speichern erneut geprüft. Bei veränderter Quelle muss erneut kopiert werden.
- **Designstände** zeigt die letzten 20 Änderungen einschließlich Ausgangsstand, Benutzer und Serverzeit. **Stand prüfen** lädt dessen eigene Werte in eine Vorschau. Geerbte Werte verwenden beim Wiederherstellen weiterhin das aktuelle Grunddesign. Wiederherstellen erzeugt bei einer Änderung einen neuen protokollierten Stand.
- Ungespeicherte Formularänderungen lösen beim Verlassen eine Browserwarnung aus. Gleichzeitige Änderungen am Ziel, Grunddesign oder an einer Kopierquelle führen zu HTTP 409. CSRF und signierter Kontext schützen alle POST-Aktionen; GET ändert keine Profile.

### Installation und Berechtigung

Nur lokale synthetische Instanz: `php tools/local-test/prepare-tenant-design.php`. Der Installer verwendet die Instanzprüfungen des Foundation-Installers, Migration **010** und setzt `TENANT_DESIGN_UI=1` in der isolierten Webkopie. Zusätzlich erforderlich: `APP_ENV=local`, `TENANT_PERMISSION_UI=1`. Abschalten von `TENANT_DESIGN_UI` stellt die alten Designeinstiege wieder her und sperrt die neue Route.

Migration 010: `tenant_design_profiles` (Grunddesign scope 0, sonst Mandanten-ID), `tenant_design_permissions` (explizites Leserecht/Schreibrecht je Profil), `tenant_design_history` (atomare Historie) und `tenant_design_legacy_snapshot` (unveränderte Erstaufnahme aktiver globaler Design- und PDF-Werte). Nur der geprüfte synthetische Administrator erhält beim lokalen Setup Rechte auf die angelegten Profile. Registry-Administration, Angebotsrollen oder alte globale Administratorrollen gewähren nicht automatisch Zugriff. Gesperrte Benutzer und Ansichtswechsel sind ausgeschlossen.

Der Installer erzeugt fehlende Profile für registrierte Mandanten und überschreibt bei erneutem Aufruf weder vorhandene Profile noch die Erstaufnahme. Für einen später lokal angelegten Mandanten den Installer erneut ausführen. Dies ist ausdrücklich kein produktiver Einrichtungs- oder Berechtigungsworkflow.

Der lokale Wenzel-Ausgangsstand übernimmt die unterstützten Werte aus der unveränderlichen Erstaufnahme; das Logo stammt ausschließlich aus der bekannten synthetischen lokalen Logo-Datei. GlobalMind und WeCombi beginnen mit Vererbung. Die produktiven Wenzel-Dateien und Daten wurden nicht gelesen oder verändert; deren Übernahme gehört zur späteren produktiven Migration.

### Logos und Wirkung

PNG/JPEG/SVG bis 512 KB; Raster maximal 4096 × 4096 Pixel. SVG wird bereinigt und muss ohne externe Referenzen auskommen. Logo-Inhalte werden im Profil und seinen historischen Ständen gespeichert, ohne öffentliche Dateipfade oder gemeinsam beschreibbare Mandantendateien. Backups müssen deshalb auch die Designhistorie und Profile enthalten. Gelöschte Logos verbleiben für die Wiederherstellung in historischen Ständen.

Die Designwerte wirken derzeit in den geschützten Muster- und PDF-Bildschirmvorschauen. Die Vorschau überschreibt das Layout nur für diesen Request und wird danach zurückgesetzt; globale Designwerte werden nicht verändert. Die PDF-Vorschau ist eine HTML-Darstellung mit Musterdaten, kein Nachweis des tatsächlichen PDF-Seitenumbruchs. Operative Seiten, öffentliche Kundenlinks, PDF-Generatoren und weitere Branding-Assets benötigen noch eine explizite Mandantenanbindung. Keine produktive Freischaltung erfolgt.

Prüfungen: `php tests/tenant_design_mariadb_test.php` (wegwerfbare lokale Datenbank), `python3 tests/tenant_design_http_test.py` (echte lokale Formulare; stellt eigene Werte des bearbeiteten Testprofils wieder her), `node tests/tenant_design_browser_test.js` (Playwright mit simulierten Seiten: eigene Werte, Wechselwarnung, Rücksetzen). Für den Browserlauf wird die bereits vorhandene lokale Playwright-Installation über `NODE_PATH=/private/tmp/offer-type-browser-check/node_modules` eingebunden. Teständerungen bleiben in der Historie nachvollziehbar.


## Mailversand und Nummernkreise je Mandant (21.09.2026)

Neue lokale Menüpunkte unter Einstellungen: **Mailversand je Mandant** und **Nummernkreise je Mandant**. Beide sind auch aus der Mandantenpflege erreichbar. Gemeinsamer Pfad: `/admin/settings/tenant-operations?tenant=1&area=mail` beziehungsweise `area=numbering`. Die Reiter wechseln den administrierten Mandanten. Wenzel ist im lokalen Setup der primäre Mandant; diese Festlegung ist in `tenant_operation_primary` gespeichert und nicht aus der WeCombi-Firmenauswahl abgeleitet.

### Mailprofile und Übernahme

Pro Mandant werden Versandsystem (deaktiviert, SMTP, Microsoft 365/Graph oder PHP-Systemmail), Absendername/-adresse, Antwortadresse, Archiv-BCC, SMTP-Verbindung und Microsoft-Verzeichnis-/Anwendungs-ID getrennt gespeichert. SMTP benötigt TLS/SSL. Headerfelder werden auf Steuerzeichen geprüft. Ein neues SMTP-Kennwort ersetzt den alten Wert, ein leeres Feld behält ihn. Wechsel von Transport, SMTP-Host, Port, Verschlüsselung oder Benutzername entfernt ein vorhandenes Kennwort, sofern nicht gleichzeitig ein neues angegeben wird.

**Vom primären Mandanten übernehmen** erstellt eine eigenständige Kopie aller sichtbaren Mailkonfigurationswerte mit Vergleich vor dem Speichern. Absender, Antwortadresse und Archiv-BCC sind Teil dieser Kopie und müssen für den Zielmandanten geprüft werden. Kennwörter, OAuth-Tokens, OAuth-Verbindungen sowie Benutzer-/Versandfreigaben werden niemals kopiert. Ein im Ziel bereits vorhandenes SMTP-Kennwort wird bei bestätigter Übernahme entfernt, damit keine neue Verbindung mit unpassenden Zugangsdaten entsteht. Änderungen der Quelle nach dem Kopieren wirken nicht auf das Ziel. Bei Änderung der Quelle zwischen Vorschau und Speichern wird die Übernahme mit HTTP 409 abgelehnt.

Zugangsdaten liegen getrennt vom Werte-JSON, mit AES-256-GCM und Mandanten-ID als authentisiertem Kontext verschlüsselt. UI und Änderungshistorie zeigen nur Status beziehungsweise Kennwortwechsel, niemals das Kennwort oder den Chiffretext. Entwürfe enthalten gegebenenfalls nur den bereits verschlüsselten Ersatzwert. Schlüssel: `TENANT_MAIL_KEY`, ersatzweise `APP_KEY`, mindestens 32 Bytes, optional `base64:`-Kodierung. Der lokale Installer erzeugt einen eigenen zufälligen Schlüssel in der isolierten `.env` (Dateimodus 0600), ohne Ausgabe. Schlüssel getrennt sichern; ein Wechsel ohne vorherige Umverschlüsselung macht vorhandene Kennwörter unlesbar. Die SMTP-Verbindung wird hier nicht getestet und es werden keine Testmails gesendet.

Microsoft-Verzeichnis-/Anwendungs-IDs sind vorbereitende Konfiguration. Eine eigene mandantenbezogene OAuth-Anmeldung, Tokenablage/-erneuerung und Shared-Mailbox-Freigabe müssen noch angeschlossen werden. Bis dahin verweigert der mandantenbezogene Versanddienst Graph-Versand ausdrücklich, statt das globale Microsoft-Konto oder ein persönliches Konto zu verwenden.

### Nummernkreise

Drei Nummernkreise: **Angebote**, **Kunden**, **Kooperationen**. Jeder Mandant besitzt eigene Präfixe, Formate und fortlaufende Zähler. Ein Präfix ist je Nummernkreis über alle Mandanten eindeutig (Großschreibung, 1–24 Zeichen, Buchstaben/Ziffern/Bindestrich/Unterstrich). Formate beginnen zwingend mit `{prefix}` und enthalten genau eine laufende Nummer. Zulässig: `{yyyy}`, `{yy}`, `{yymm}`, `{mm}`, `{number}` und `{number:1}` bis `{number:10}`; Trennzeichen Punkt, Unterstrich, Schrägstrich und Bindestrich. Fertige Nummer maximal 100 Zeichen.

Vorschauen verbrauchen keine Nummer. Präfix-/Formatänderungen setzen den Zähler nicht zurück und ändern keine bestehenden Dokumentnummern. Zähler sind in der Oberfläche nur lesbar; keine Übernahme laufender Zähler anderer Mandanten, kein automatischer Jahresreset. Neue Nicht-Wenzel-Profile beginnen mit eindeutigen Präfixen aus dem Mandantenkürzel und AN/K/KV sowie Zähler 1. Der lokale Wenzel-Ausgangszähler wird einmalig aus dem synthetischen Altbestand übernommen. Erneuter Installerlauf überschreibt keine vorhandenen Profile oder Zähler.

`TenantNumberService::reserve()` sperrt zunächst den Mandanten und dann den Nummernkreis, prüft gegen bestehende Fachdatensätze und das mandantenübergreifende Reservierungsregister und erhöht den eigenen Zähler atomar. Ein eindeutiger Datenbankindex verhindert doppelte Reservierungen je Nummernkreis. Bestehende Kollisionen werden übersprungen; nach 1000 Kollisionen erfolgt ein Fehler statt unkontrollierter Suche. Fehlende Fachtabellen oder deaktivierte Mandanten führen ebenfalls zum Fehler, ohne globalen Fallback. Bestehende Transaktionen werden über einen Savepoint respektiert; der Aufrufer kann Anlage und Reservierung gemeinsam zurückrollen.

### Installation, Rechte und technischer Anschluss

`php tools/local-test/prepare-tenant-operations.php` verwendet die bekannten Prüfungen der synthetischen Socket-Datenbank und installiert lokale Migration **011**. Tabellen: `tenant_operation_primary`, `tenant_operation_permissions`, `tenant_mail_settings`, `tenant_number_ranges`, `tenant_number_reservations`, `tenant_operation_audit`. Das Flag `TENANT_OPERATION_UI=1` schaltet die Oberfläche ausschließlich bei `APP_ENV=local` frei. Standardberechtigung erhält nur der geprüfte synthetische Administrator. Bei neu angelegten lokalen Mandanten Installer erneut ausführen.

Explizite Lese-/Schreibrechte werden getrennt nach Mandant und Bereich `mail`/`numbering` geprüft. Die Übernahme benötigt zusätzlich Leserecht beim primären Mandanten. Aktiver Benutzer erforderlich; Ansichtswechsel/Impersonation gesperrt. CSRF, signierter Formularbezug, bis zu fünf sitzungsgebundene Vorschauen mit einer Stunde Laufzeit, erneute Rechteprüfung beim Speichern, Revisionsschutz und transaktionale Historie. Auditfehler rollen die Konfigurationsänderung zurück. Zählerfortschritte verändern die Konfigurationsrevision nicht, damit eine laufende Reservierung keine administrative Änderung überschreibt.

Neue explizite Integrationswege:

- `MailDeliveryService::forTenant($pdo, $tenantId, $message)` verwendet `TenantMailDelivery` ohne globalen Konfigurations-, Absender-, Template- oder OAuth-Fallback. SMTP erhält die mandanteneigenen Einstellungen; Absender/Antwortadresse stammen aus dem Profil, Archiv-BCC wird ergänzt. Bei `APP_ENV=local` wird jeder tatsächliche Versand vor der Verbindung blockiert. Absenderfreigaben, Empfängerrechte, Geschäftsaktion und fachlich passende Mailvorlage muss der aufrufende Ablauf prüfen.
- `OfferNumberService::reserve($pdo, null, $tenantId)`, `CustomerNumberService::reserve($pdo, $tenantId)`, `CustomerNumberService::reserveUnique($pdo, $tenantId)` und `CooperationNumberService::reserve($pdo, $tenantId)` verwenden den neuen Nummerndienst. Die Mandanten-ID muss aus dem bereits autorisierten Fachkontext kommen; der Nummerndienst ersetzt keine Benutzer-/Objektprüfung.

**Umsetzungsgrenze:** Die bestehenden Fachaufrufer ohne Mandantenargument verwenden weiterhin die bisherige globale Konfiguration und Nummernvergabe. Mailvorlagen, individuelle Absender, Microsoft-Verbindungen, Jobs und alle Anlagewege benötigen noch explizite Mandantenzuordnung. Alte und neue Nummernvergabe dürfen beim produktiven Übergang nicht parallel für denselben Nummernkreis betrieben werden: Zählerabgleich und gemeinsamer Umschaltpunkt sind erforderlich, da noch nicht eingefügte Altreservierungen nicht im neuen Register stehen. Kein produktives Deployment, keine produktiven Zugangsdaten und keine externen Nachrichten in diesem Arbeitspaket.

Prüfungen: `tests/tenant_operations_mariadb_test.php` prüft Berechtigungen, Kopie ohne Credentials, Verschlüsselungsbindung, widerrufene Quellrechte, Audit-Rollback, lokale Versandsperre, unabhängige Zähler, Altbestandskollisionen, Präfixkonflikte und drei parallele Prozesse mit zusammen 30 eindeutigen Reservierungen. `tests/tenant_operations_http_test.py` prüft echte lokale Formulare, Vorschau/Speichern, Wiederherstellung der Testwerte, Primärkopie-Vorschau, CSRF, Kontextbindung, Zählerinjektion und Flag. Bestehende Mailtransport-, Angebotsnummern- und Versandablauftests bestehen weiter.

## 21.09.2026 – Arbeitsmandant in der Kopfzeile

Lokaler Mandantenumschalter links vom Benutzermenü, auch in der mobilen Kopfzeile. Bei genau einem verfügbaren Arbeitsmandanten wird nur dessen Name angezeigt; bei mehreren erscheint eine Auswahl. Verfügbar bedeutet: aktiver Benutzer, aktive Mitgliedschaft, aktivierter Mandant und zusätzliche operative Freigabe in `tenant_workspace_releases`. Aktuell ist ausschließlich Wenzel freigegeben. GlobalMind/WeCombi bleiben administrierbar, aber operativ gesperrt. Die administrativen Mandantenreiter ändern den Arbeitsmandanten nicht.

Nach dem Wechsel führt der feste Zielpfad `/admin/tenant-home` zur Mandantenstartseite. Keine Übernahme alter Objekt-IDs, Filter oder frei übergebener Weiterleitungsziele. POST `/admin/tenant-switch` benötigt CSRF, signierten Benutzer-/Mandantenkontext und passende Sitzungsrevision. Mitgliedschaft und Freigabe werden beim Wechsel erneut unter Datenbanksperre geprüft. Widerrufene Mitgliedschaft entfernt den aktuellen Kontext ohne stillen Wechsel auf einen anderen Mandanten. Ansichtswechsel/Impersonation erlauben keinen Mandantenwechsel.

Ungespeicherte POST-Formularwerte lösen vor dem Wechsel eine Verwerfungsbestätigung aus. Andere offene Tabs erkennen die geänderte Sitzungsrevision über Browser-Storage, zeigen einen Hinweis und blockieren weitere Formular-POSTs bis zum Neuladen. Das ist eine Bedienhilfe, keine serverseitige Absicherung aller Altwege. Angebotslisten und die angeschlossenen Angebotsdetails vergleichen den expliziten Seitenmandanten zusätzlich mit dem Arbeitsmandanten; fachliche Aktions-/Objektrechte bleiben erforderlich.

Installation ausschließlich im synthetischen lokalen Bestand: `php tools/local-test/prepare-tenant-workspace.php`, Migration **012**, anschließend `python3 tools/local-test/prepare-web-copy.py --refresh`. Flag `TENANT_WORKSPACE_UI=1` wirkt nur bei `APP_ENV=local`. Der Installer verweigert weitere bereits aktivierte Mandanten und gibt nur Wenzel frei. Weitere operative Freigaben erst nach vollständiger Absicherung aller Datenwege; keine Freischaltungsfunktion in der Oberfläche. Zum Ausblenden Flag deaktivieren; Daten und Mitgliedschaften bleiben erhalten.

Neue Codebereiche: `TenantWorkspace`, `TenantWorkspaceController`, `TenantWorkspaceRenderer`, Views `tenancy/workspace-*`, Assets `tenant-workspace.js/.css`, deklarative Routen sowie Layout-Einbindung und Kontextprüfung der Angebotslesecontroller. Regressionen: `tests/tenant_workspace_mariadb_test.php`, `tests/tenant_workspace_http_test.py`, `tests/tenant_workspace_browser_test.js`. Erfolgreicher Mehrmandantenwechsel wird ausschließlich in einer separaten, anschließend gelöschten Testdatenbank geprüft. Bestehende globale Schreib-, PDF-, Versand-, Link-, Integrations- und Hintergrundwege sind weiterhin anzubinden. Kein produktives Deployment.

Kompakte Kopfzeile: Benutzer zeigt die Initialen des ersten und letzten Namensteils; Mandanten verwenden WZ (Wenzel), GM (GlobalMind) und WC (WeCombi), weitere Mandanten die ersten drei Zeichen ihres Codes. Vollständige Namen bleiben im Tooltip, in der barrierefreien Beschriftung und in den geöffneten Menüs erhalten.

## Benutzerzuordnung und Mandantenrollen – 21.09.2026

Lokal unter **Einstellungen → Mandantenpflege → Benutzerzuordnung** (`/admin/settings/tenant-memberships`) sowie beim Benutzer über **Mandantenzuordnung** erreichbar. Mandant auswählen, Benutzerzeile bearbeiten, Mitgliedschaft aktiv/sperren und vorhandene Rollen dieses Mandanten auswählen. Mehrere Rollen kombinieren ihre Freigaben. Keine automatische Übernahme globaler Benutzerrollen oder Rollen anderer Mandanten; Mandanten ohne eingerichtete Rollen zeigen eine entsprechende Meldung. Rollenstandards werden hier nicht angelegt oder kopiert.

Verwaltung benötigt die separate explizite Berechtigung in `tenant_registry_administrators` und ein aktives Benutzerkonto. Sie ist nicht aus der Fachrolle Administrator abgeleitet. Eigene Zuordnungen sind serverseitig und im Formular gesperrt; ein anderer ausdrücklich berechtigter Mandantenadministrator muss sie bearbeiten. Ansichtswechsel/Impersonation ist ausgeschlossen. Gesperrte Benutzerkonten können keine aktive Mitgliedschaft erhalten. Ein Benutzer kann unabhängig mehreren Mandanten zugeordnet werden.

Persönliche Daten-/Aktionsrechteausnahmen bleiben bei Rollenänderung oder Mitgliedschaftssperre unverändert; ihre Anzahl wird angezeigt. Bei Reaktivierung gelten sie wieder und können auch ohne zugewiesene Rolle Rechte ermöglichen. Link „Aktionsrechte prüfen“ führt zur bestehenden, separat autorisierten Rechteverwaltung. Eine Mitgliedschaft vergibt keine Registry-, Design-, Mail- oder Nummernkreisadministration und aktiviert weder Mandant noch Arbeitsbereich. Rollen-/Mitgliedschaftsänderungen wirken nur in bereits angeschlossenen Mandantenprüfungen, nicht in den noch globalen Altwegen.

Neue Struktur: `TenantMembershipAdministration`, `TenantMembershipController`, View `tenancy/memberships.php`; deklarative GET-/POST-Routen mit Login und zusätzlicher Serviceautorisierung. Migration **013** ergänzt `user_tenant_memberships.revision` und mandanten-/benutzerbezogenes `tenant_membership_audit`. Installation: `php tools/local-test/prepare-tenant-foundation.php`, danach lokale Codekopie aktualisieren. Kein neuer Flag: `APP_ENV=local` und `TENANT_PERMISSION_UI=1` erforderlich. Keine bestehende Mitgliedschaft oder Rolle wird durch die Migration geändert. Ausblenden über dieses Flag betrifft auch die übrige lokale Rechteverwaltung; Daten bleiben erhalten.

Speichern benötigt CSRF, signierten Benutzer-/Mandanten-/Zielkontext und den unveränderten Versionshash aus Status, Revision und Rollen. Fremde Rollen und zusätzliche Formularfelder werden abgewiesen. Account, Mandant und Mitgliedschaft werden transaktional gesperrt; Status, Rollenliste, Revision und Vorher-/Nachher-Historie werden atomar gespeichert. Ein Auditfehler rollt alle Änderungen zurück. Keine physische Mitgliedschaftslöschung; Korrekturen erfolgen als neue protokollierte Änderung. Die letzten 20 Ereignisse sind sichtbar.

Prüfnachweise: `tests/tenant_membership_mariadb_test.php` verwendet eine getrennte, anschließend entfernte Datenbank (Autorisierung, Selbstschutz, gesperrte Konten, fremde Rollen, Revisionskonflikte, unveränderte Ausnahmen, kein operatives Aktivieren, Audit-Rollback). `tests/tenant_membership_http_test.py` prüft lokale Formulare, CSRF/Signatur/Feldinjektion, Konflikte, Navigation und Flag; testweise geänderte Mitgliedschaft wird wiederhergestellt. Designprüfung bestanden. Weitere Mandanten bleiben operativ deaktiviert; keine produktive Bereitstellung.

## Mandantenbezogene Angebotsstatusänderung – 21.09.2026

Erster lokaler operativer Schreibbaustein in der Angebotsdetailansicht: **Entwurf, Angelegt und In Prüfung** wechseln. Voraussetzung: aktiver Arbeitsmandant, aktive Mitgliedschaft, Angebotsleserecht und `action.offers.status.change` mit passendem Objektumfang. Außendienst mit `all_read` darf fremde Angebote weiterhin nur lesen; `all_write` beziehungsweise eigene Erstellung/Zuständigkeit werden im Schreibweg geprüft. Keine Ableitung allein aus globalem `offers.edit`. Die Formularanzeige ist nur eine Bedienhilfe; der Service prüft die Berechtigung beim Schreiben erneut.

Nur Angebote in einem der drei vorbereitenden Status ohne Versand-/Empfangs-/Freigabezeitpunkte, frühere Entsperrung oder aktiven Freigabestatus sind freigegeben. Ausgeblendete Angebote ausgeschlossen. Statuswerte müssen zusätzlich im vorhandenen Statuskatalog aktiv sein. Dieser Katalog bleibt im lokalen Wenzel-Pilot gemeinsam; mandanteneigene Statuskataloge sind noch nicht implementiert. Versand-, Freigabe-, Ablehnungs- und Abschlussstatus sind ausdrücklich nicht Bestandteil dieses Schreibbausteins. Es werden keine Freigaben gelöscht, PDFs erstellt oder Nachrichten gesendet.

Neue Struktur: `TenantOfferStatus`, `TenantOfferStatusController`, View `tenancy/offer-status.php`; Einbindung in `TenantOfferController` und Detailview. Bestehender POST-Pfad `/admin/offers/status-update` führt deklarativ zum neuen Controller. Außerhalb `TENANT_OFFER_READS=1` bleibt der bisherige Ablauf mit dessen globaler Berechtigungsprüfung erhalten. Innerhalb des lokalen Mandantenpiloten gibt es keinen Rückfall auf diesen Ablauf, auch wenn das Schreibflag deaktiviert ist.

Installation ausschließlich synthetisch lokal: `php tools/local-test/prepare-tenant-offer-status.php`, dann `python3 tools/local-test/prepare-web-copy.py --refresh`. Voraussetzungen: `APP_ENV=local`, `TENANT_OFFER_READS=1`, `TENANT_WORKSPACE_UI=1`; neues Flag `TENANT_OFFER_STATUS_WRITES=1`. Migration **014** ergänzt `offers.tenant_status_revision` und `tenant_offer_status_audit` mit Mandanten-/Angebots-/Akteurbindung. Der Installer aktiviert keine weiteren Mandanten. Zum Aussetzen dieses Schreibwegs nur `TENANT_OFFER_STATUS_WRITES=0` setzen; im Mandantenpilot bleiben direkte POSTs dann gesperrt.

CSRF und signierter Formularbezug binden Benutzer, Mandant, Angebot, Angebotsversionshash und Arbeitsmandantenrevision. Auch Wechsel weg und zurück macht alte Formulare ungültig. Versionshash umfasst den Angebotsstand einschließlich separater Statusrevision. Status und mandantenbezogenes Vorher-/Nachher-Audit werden gemeinsam in einer SERIALIZABLE-Transaktion gespeichert. Vollständige Berechtigungs-/Objektprüfungen erfolgen innerhalb dieser Transaktion; Lese-/Zeilensperren halten die gelesenen Freigaben bis zum Commit stabil. Fehler, konkurrierende Änderungen und Auditfehler werden nicht als Erfolg behandelt; bei einem Datenbank-Deadlock Formular neu laden und erneut versuchen. Unveränderter Status erzeugt keine zusätzliche Änderung. Korrektur erfolgt als neuer zulässiger Statuswechsel, Historie bleibt bestehen.

Prüfungen: `tests/tenant_offer_status_mariadb_test.php` (fremde/unzugeordnete/ausgeblendete Angebote, eigene/fremde Außendienstangebote, widerrufene Mitgliedschaft, persönliche Sperre, Versand-/Freigabeschutz, deaktivierte Status, Revisionskonflikte, Audit/Rollback); `tests/tenant_offer_status_http_test.py` (lokales Formular, Speichern und Wiederherstellen, CSRF/Signatur, Feldinjektion, veraltete Formulare und Schreibflag). Bestehender Statusworkflow und Detaildarstellung sowie Designprüfung geprüft. Weitere Schreib-, Datei-, Integrations- und Jobwege bleiben offen; dieser Schritt erlaubt keine operative Aktivierung weiterer Mandanten und ist nicht produktiv bereitgestellt.

Der lokale Statusinstaller ergänzt die drei vorbereitenden Statuskatalogeinträge nur, falls sie im synthetischen Bestand fehlen. Bereits vorhandene Werte einschließlich deaktivierter Status werden nicht überschrieben.

## Mandantenbezogene Angebotskommentare – 21.09.2026

Im lokalen Angebotsdetail können Benutzer mit `action.offers.comment.create` einen internen Kommentar hinzufügen. Angebotsleserecht, aktive Mitgliedschaft, aktiver Arbeitsmandant und passender Angebotsumfang sind zusätzlich erforderlich. Fremde Angebote des Außendiensts bleiben bei `all_read` auch für Kommentare schreibgeschützt. Ausgeblendete Angebote sind ausgeschlossen. Zum Lesen gilt unabhängig davon `action.offers.comments.view`; dieses Recht wird nicht durch das Schreibrecht ersetzt.

Neue Kommentare liegen ausschließlich in `tenant_offer_comments` mit verbindlicher Mandanten-/Angebots-/Verfasserzuordnung; zusammengesetzter Fremdschlüssel verhindert fremde Angebotszuordnung. Keine öffentliche Freigabe, kein Lead, keine Kalenderaktivität und keine Benachrichtigung in diesem lokalen Baustein. Die bisherigen Angebotskommentare aus Lead-Beschreibungen bleiben über den bestehenden eingeschränkten Reader sichtbar. Beide Quellen werden mit erneuter Angebots-/Aktionsprüfung gelesen und gemeinsam nach Zeitpunkt sortiert; höchstens 50 Einträge, Hinweis bei weiteren. Interne Notizen und weitere Lead-Aktivitäten bleiben ausgeschlossen. Die spätere Lead-/Benachrichtigungsintegration muss ausdrücklich mandantenbezogen angeschlossen werden; es erfolgt keine verdeckte Doppelanlage.

Klartext, 1 bis 10.000 Unicode-Zeichen; ungültige Kodierung und unerlaubte Steuerzeichen abgewiesen, Zeilenenden normalisiert. HTML wird nicht ausgeführt, sondern in der Ansicht maskiert. Kommentare werden in diesem Arbeitsschritt weder editiert noch gelöscht. Eine signierte zufällige Formularreferenz verhindert doppelte Kommentare bei identischer erneuter Übermittlung. Abweichender Text oder anderes Angebot mit derselben Referenz ergibt einen Konflikt. Die erneute Rechteprüfung gilt auch für Wiederholungen.

Speichern prüft CSRF, signierten Benutzer-/Mandanten-/Angebotsbezug und Arbeitsmandantenrevision. Ein Mandantenwechsel macht alte Formulare ungültig. Schreibtransaktion mit SERIALIZABLE-Isolation, Objekt-/Rechteprüfung und Angebotssperre; Kommentar und `tenant_offer_comment_audit` werden gemeinsam gespeichert. Auditfehler rollen beide zurück. Die Kommentar-ID wird über die eindeutige Formularreferenz ermittelt, da die allgemeine Datenbankprotokollierung die letzte Insert-ID verändern kann. Die allgemeine Systemprotokollierung bleibt zusätzlich bestehen.

Neue Struktur: `TenantOfferComment`, `TenantOfferCommentController`, `tenancy/offer-comment-form.php`; bestehender POST `/admin/offers/comment-create` routet deklarativ zum neuen Controller. Außerhalb des lokalen Mandanten-Lesemodus bleibt der bisherige Ablauf mit Lead-Anlage und dessen globaler Berechtigungsprüfung unverändert. Innerhalb des Mandantenpiloten kein Rückfall auf den globalen Ablauf. Migration **015** und Flag `TENANT_OFFER_COMMENTS=1`; Voraussetzungen `APP_ENV=local`, `TENANT_OFFER_READS=1`, `TENANT_WORKSPACE_UI=1`. Installation: `php tools/local-test/prepare-tenant-offer-comments.php`, anschließend lokale Codekopie aktualisieren. Keine neue Mandantenfreigabe und keine Produktivmigration. Flag deaktivieren blendet Formular und neue Kommentarquelle aus und sperrt direkte Pilot-POSTs; gespeicherte Kommentare bleiben erhalten, bestehende Lead-Kommentare bleiben lesbar.

Prüfungen: `tests/tenant_offer_comment_mariadb_test.php` mit separater anschließend gelöschter Datenbank (Objekt-/Mandanten-/Rechte-/Außendienstgrenzen, Widerruf, Textvalidierung, doppelte Übermittlung, Audit-Rollback, gemeinsame Quellen und 50er-Limit). `tests/tenant_offer_comment_http_test.py` prüft die echte lokale Audit-Anbindung, CSRF/Signatur, eingeschleuste Verfasser-/Angebotsfelder, Maskierung, Wiederholung/Konflikt und deaktiviertes Flag. Der HTTP-Test hinterlässt einen ausdrücklich synthetischen Beispielkommentar im lokalen Testangebot. Bestehende Kommentarabläufe und Detaildarstellung sowie Designprüfung bestehen. Weitere Fachwege und volle Mehrmandantenfreigabe bleiben offen.

## Mandantenbezogener Angebotspapierkorb – 21.09.2026

Im lokalen Angebotsdetail erscheint „In den Papierkorb legen“ mit optionalem Grund (höchstens 250 Zeichen) nur bei `action.offers.trash.move` und passendem Angebotsumfang. Angebotsleserecht zusätzlich erforderlich. Der Papierkorb ist über Angebotsübersicht und Angebotsmenü mit explizitem Mandantenparameter erreichbar. Zum Anzeigen braucht es `action.offers.trash.view` und Angebotsleserecht; Wiederherstellen zusätzlich `action.offers.trash.restore` und Schreibumfang. Außendienst mit `all_read` erhält dadurch kein Schreibrecht auf fremde Angebote. Rechte werden beim Speichern erneut geprüft; globale Rollen ersetzen keine Mandantenfreigabe.

Verschieben setzt nur die vorhandenen Ausblendungsfelder; Wiederherstellen leert diese und protokolliert Verfasser/Zeitpunkt der Wiederherstellung. Angebotsstatus, Positionen, Dateien, Kommentare, Leads und sonstige Referenzen bleiben erhalten. Keine physische Löschung und keine Löschfunktion. Ausgeblendete Angebote verschwinden aus den angeschlossenen Angebotslisten/-details und den neuen Kommentar-/Statuswegen. Bestehende öffentliche Links, PDF-/Integrations-/Jobwege sind damit nicht automatisch widerrufen oder vollständig abgesichert; weitere operative Mandanten bleiben deshalb gesperrt.

Papierkorbliste mit mandantenbezogener Suche über Angebotsnummer, Titel und Kundenname; Prozent/Unterstrich werden als wörtliche Zeichen behandelt. Höchstens 50 Ergebnisse je Seite, Cursor nach Angebots-ID. Abfrage verbindet Lesen und Papierkorbrechte einschließlich Objektumfang unmittelbar mit den Daten; fremde oder unzugeordnete Angebote und Kunden werden nicht ausgegeben. Keine Details-/Dateilinks aus dem Papierkorb. Ohne Wiederherstellungsrecht gibt es nur den entsprechenden Hinweis.

Neue Struktur: `TenantOfferTrash`, `TenantOfferTrashController`, Views `tenancy/offer-trash.php` und `offer-trash-form.php`. Bestehende Routen `/admin/offers/trash` (GET), `/admin/offers/hide` und `/admin/offers/restore` (POST) führen deklarativ zum neuen Controller. Außerhalb des aktivierten lokalen Mandanten-Lesemodus delegiert dieser an die bisherigen Abläufe mit deren globaler Berechtigungsprüfung. Im Mandantenpilot kein globaler Rückfall. Navigation und Listenlink führen den Arbeitsmandanten mit.

CSRF, signierter Formularbezug für Akteur/Mandant/Angebot/Aktion und Arbeitsmandantenrevision. Verschieben- und Wiederherstellungsformulare sind nicht austauschbar. Angebotsversionshash inklusive `tenant_trash_revision` verhindert veraltete und erneut benutzte Formulare, auch nach Verschieben und Wiederherstellen innerhalb derselben Sekunde. SERIALIZABLE-Transaktion prüft Rechte und Objekt, sperrt den Angebotsstand und schreibt Änderung und `tenant_offer_trash_audit` atomar. Auditfehler rollen die Änderung zurück. Keine Wiederherstellung ohne erneute Berechtigung.

Migration **016**, Flag `TENANT_OFFER_TRASH=1`; Voraussetzungen `APP_ENV=local`, `TENANT_OFFER_READS=1`, `TENANT_WORKSPACE_UI=1`. Installation ausschließlich synthetisch lokal: `php tools/local-test/prepare-tenant-offer-trash.php`, anschließend lokale Codekopie aktualisieren. Installer prüft vorhandene Ausblendungs-/Wiederherstellungsspalten und verändert keine Angebote. Flag deaktivieren sperrt lokale Papierkorbrouten und blendet Aktionsformulare aus; bereits ausgeblendete Angebote bleiben ausgeblendet und können nach erneuter Aktivierung wiederhergestellt werden. Keine produktive Bereitstellung oder weitere Mandantenaktivierung.

Prüfungen: `tests/tenant_offer_trash_mariadb_test.php` (Objekt-/Mandanten-/Rollen-/Außendienstgrenzen, Leserecht ohne Wiederherstellen, Versionskonflikte, Aus-/Einblenden, Audit-Rollback, Suche/Cursor, Widerruf); `tests/tenant_offer_trash_http_test.py` (echte lokale Formulare, Hide/Restore mit Wiederherstellung des synthetischen Beispielangebots, CSRF/Signatur/Feldinjektion, Aktionsbindung, Navigation, Featuregate). Vorhandene Papierkorb-Aktions-, Speicher-, Listen- und Detailregression sowie Designprüfung bestanden. Der Legacy-Handler prüft `offers.view` weiterhin selbst; die gemeinsame Route verlangt Login, damit neue Mandantenrechte nicht durch alte globale Rechte ersetzt werden.


## Ergänzung 21.09.2026: GlobalMind-Domain und öffentliche Angebote

- Eigene GlobalMind-Adresse: `https://weconnect.global-mind.at`, vom Betreiber auf denselben Server und dasselbe `public`-Verzeichnis gelegt. Feste Hostzuordnung und kanonische URL-Basis in `TenantDomain`; keine automatische Berechtigung oder Änderung des globalen `APP_URL`.
- Einrichtungssperre für GlobalMind im Bootstrap und vor der Apache-Dateiauslieferung. nginx-Direktauslieferung benötigt zusätzlich eine vHost-Sperre. Keine Livebereitstellung; operative GlobalMind-Freigabe weiterhin offen.
- Öffentliche Angebotslinks: Migration 017, explizite aktivierte Token-Hash-/Mandanten-/Angebotsbindung, Hostprüfung, aktueller Token, aktive Mandanten-/Arbeitsbereichsfreigabe, gleicher Kundenmandant und Papierkorbausschluss. Lokal nur Wenzel, keine automatische Freigabe alter Links.
- Lokale reine Zuordnungsvorschau unter `/angebot`; öffentliche PDF-/Foto-/Antwortwege und implizite Token-Erzeugung im Pilot gesperrt. Außerhalb des Piloten bleibt der alte Wenzel-Ablauf unverändert und weiter zu isolieren. Wiederherstellen kann einen weiterhin aktiven Kundenlink erneut lesbar machen.
- Betroffen: `TenantDomain`, gemeinsamer Bootstrap, `.htaccess`, `TenantPublicOfferAccess`, `TenantPublicOfferController`, Portal-/Asset-Controller, Token-/Aktionsservice und lokale Installationswerkzeuge. Regressionen mit synthetischen Daten bestanden; HTTP-Fixture wiederhergestellt.
- Betriebsdetails und noch offene Domain-/Session-/Microsoft-/Datei-/Cacheprüfungen: `_manual/32-mandantendomains.md`.


## Ergänzung 21.09.2026: Einstiegsdomain ist Mandanteneinstellung

Die zuvor feste Hostzuordnung wird durch `app_tenants.entry_domain` (Migration 018) ersetzt. Verwaltung unter Einstellungen → Mandanten & Rechte → Mandantenpflege, Feld **Einstiegsdomain**, Anzeige auch in Übersicht und Historie. Vorbelegt: Wenzel und GlobalMind; andere Mandanten ohne Wenzel-Fallback. Eindeutigkeit, Hostvalidierung, zentrale Verwaltungsberechtigung, signierter Formularbezug, Versionsschutz und atomare Auditierung geprüft. Der neue Domainresolver und die öffentliche Pilot-Linkprüfung lesen den gespeicherten Wert. Keine DNS-/Webserveränderung oder automatische Mandantenaktivierung; Anmeldung, Arbeitsmandantenwechsel und weitere URL-Erzeuger bleiben noch umzustellen. Die bisherige GlobalMind-Einrichtungssperre bleibt als Übergangsschutz bestehen. Installation/Betrieb: `_manual/32-mandantendomains.md`.
