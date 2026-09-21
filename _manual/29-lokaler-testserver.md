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
