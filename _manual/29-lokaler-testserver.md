# Lokaler WeConnect-Testserver (MariaDB und Web)

> Adressumstellung vom 22.09.2026: Anwendungslinks verwenden jetzt `/system`; alte `/admin`-Links bleiben kompatibel. Microsoft-Redirect-URIs bleiben registriert wie bisher. Siehe [Kapitel 34 – Systemadressen](34-system-adressen.md).

Stand: 17.09.2026. Installiert ist MariaDB **10.11.18** über [Homebrew mariadb@10.11](https://formulae.brew.sh/formula/mariadb%4010.11). Produktiv wurde **10.11.14** ausgelesen: gleiche Versionsreihe, unterschiedlicher Patchstand und unterschiedliches Betriebssystem. Vorhandenes CLI-PHP: **8.5.7**. Zusätzlich läuft eine getrennte lokale Webkopie mit synthetischem Schema und eigenen Zugangsdaten. Die Kernseiten sind geprüft; externe Integrationen und vollständige fachliche Abläufe sind damit nicht abgenommen.

## Isolation und Ablage

- Eigene Instanz unter `/private/tmp/weconnect-mariadb-<UID>/`, Verzeichniszugriff nur für den Betriebssystembenutzer. UID wird automatisch aus `id -u` bestimmt.
- Nur Unix-Socket `mysql.sock`, **kein TCP-Port**, kein LAN-Zugriff. Anmeldung mit lokalem Betriebssystemkonto per Socket; keine Produktivzugangsdaten.
- Eigene Systemtabellen und Testdaten. Der von Homebrew zusätzlich initialisierte Standardpfad `/opt/homebrew/var/mysql` wird für diese Tests nicht gestartet/verwendet.
- MariaDB-Events sind `OFF`, Binärlog und `local_infile` deaktiviert. Kein Autostart über `brew services` eingerichtet.
- Die Testskripte laden keine `.env`, keinen Anwendungsbootstrap, keine Mail-/Microsoft-Anbindungen und keine Cronjobs. Die Produktivkonfiguration im Checkout bleibt unverändert.
- `/private/tmp` ist temporär und kann vom Betriebssystem bereinigt werden. Testdaten sind aus dem Fixture reproduzierbar; hier keine wertvollen oder produktiven Daten lagern. SQL-/JSON-Belege und Tests bleiben im Repository.

Die macOS-Dateisystemumgebung verwendet bei dieser Instanz `lower_case_table_names=2`; Linux-Produktivverhalten, Last und Sperrzeiten sind damit nicht vollständig reproduziert. Für die spätere Gesamtfreigabe ist ein Linux-Probelauf mit passender Konfiguration nötig.

## Angebotsfreigabebenachrichtigungen

`prepare-tenant-foundation.php` installiert in der isolierten Datenbank Migration 057 und legt `tenant_offer_approval_notifications` an. Der Angebotsworkflow testet Anforderungen und vollständige Freigaben mit einem kontrollierten In-Memory-Transport, Empfängerdeduplizierung, persönlichen Präferenzen, erneuter Rechteprüfung, Transaktionsrollback und Verarbeitung liegen gebliebener `pending`-Aufträge. Nachrichtentexte werden nicht in der Datenbank gespeichert.

Die lokale Webkopie besitzt keinen freigegebenen externen Transport. Im Browser erzeugen beide Freigabeereignisse daher einen sichtbaren Nachweis mit Status `blocked`; es wird keine reale Nachricht gesendet. Die responsive Abnahme hält die Freigabeansicht unter `offer-operation-approval-1440.png` und `offer-operation-approval-390.png` fest. Den Produktionsworker in dieser Testumgebung nicht gegen die normale Projekt-`.env` starten; die isolierte Workflowprüfung stellt ihre eigene Socket-Verbindung und synthetischen Daten bereit.

## Folgeaktionen nach bestätigtem Angebotsversand

`prepare-tenant-foundation.php` installiert Migration 058 und legt `tenant_offer_sent_notifications` an. Der MariaDB-Angebotsworkflow prüft den atomaren Lead-Eintrag, den dauerhaften Informationsauftrag, Mandantenabsender/-link, persönliche Abwahl, Worker, Wiederholungsschutz und einen ungeklärten Informationstransport. Der Browserlauf bestätigt einen zuvor ungewissen Kundenversand als gesendet und prüft anschließend den sichtbaren Abschnitt „Versand-Folgeaktionen“ mit dem Lead-Ereignis.

Alle echten externen Transporte bleiben lokal gesperrt; kontrollierte Transportfälle verwenden nur In-Memory-Adapter. Die responsive Versandansicht liegt unter `offer-delivery-reconciliation-1440.png` und `offer-delivery-reconciliation-390.png`. Den Worker `tools/process-tenant-offer-sent-notifications.php` nicht gegen die normale Projekt-`.env` starten; die MariaDB-Regression verwendet ausschließlich die isolierte Socket-Datenbank.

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

## Kundenbetreuer-Umfang und lesende Angebotsprüfung (17.09.2026)

Nutzerregel und Grenzen: [Angebots-Datenumfang](../_docs/mandantenfaehigkeit/angebots-datenumfang.md). Lokal installiert über:

```sh
python3 tools/local-test/prepare-web-copy.py --refresh
php tools/local-test/prepare-tenant-offer-pilot.php
```

Der Installer prüft weiterhin lokale Instanz, Socket und Datadir. Migration 006 (`tenant-offer-ownership.sql`) ergänzt nullable Mandantenfelder und zusammengesetzte Fremdschlüssel für Kunden/Angebote. Migration 007 (`tenant-offer-scopes.sql`) ergänzt Rollenumfang, belegte Ersteller, ausdrückliche Kundenbetreuerzuordnungen und Audit. Nur synthetische lokale Daten werden Wenzel zugeordnet. Der synthetische lokale Administrator erhält ausdrücklich die lokale Administratorrolle; Testangebot 1 erhält seinen bekannten Ersteller. Keine generelle Übernahme von `created_by`, globalen Rollen oder produktiven Benutzern. Vorhandene Umfangseinstellungen werden bei Wiederholung erhalten.

Einstellung: `http://127.0.0.1:8088/admin/tenant-offer-settings?tenant=1`; lesende Prüfung: `http://127.0.0.1:8088/admin/tenant-offers?tenant=1`. Beide sind über den lokalen Rollenentwurfseditor verlinkt. Kundenbetreuer startet mit „Alle lesen, nur eigene bearbeiten“. Alternativen: „Nur eigene Angebote“ und „Alle lesen und bearbeiten“. Eigen = belegter Ersteller ODER zugeordneter Kundenbetreuer. Aktionsrechte bleiben zusätzlich erforderlich; weitere Rollen können den Umfang erweitern.

Änderung nur mit aktiver Mandantenzugehörigkeit und expliziter Angebots-Verwaltungsdelegation auf Stufe 3; eigene Kundenbetreuerrolle nicht änderbar. CSRF, signierter Kontext, Versionsprüfung und atomarer Audit; veraltetes Formular liefert 409. Die Einstellung wirkt sofort in der neuen lesenden Prüfansicht und Objektprüfung. `APP_ENV=local` und `TENANT_PERMISSION_UI=1` erforderlich, sonst 404. Abschalten schützt oder verändert keine alten Routen.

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

Angebotsliste, Suche, Trefferzahl, Personen-/Unternehmensauswahl und Pagination berücksichtigen den Rechteumfang. „Meine Angebote“ verwendet den belegten Ersteller oder die ausdrückliche Kundenbetreuerzuordnung. Keine Laufzeitmigration, Firmen-Rückfüllung oder Status-Seeding in der lokalen Listenabfrage. Die mandantenlose Filter-Erinnerung bleibt dort deaktiviert. Ansichts-/Detail-/Filterlinks behalten den Mandanten; allgemeine alte Menülinks ohne Mandant ergeben 403. Vollständige Menüintegration folgt mit dem allgemeinen Mandantenkontext.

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

Die Übersicht verlinkt Datenstufen/persönliche Datenausnahmen, Kundenbetreuer-Datenumfang, separate Rollenentwürfe sowie die neue wirksame Aktionsverwaltung. `/admin/tenant-actions?tenant=…&type=role|user&subject=…` bietet alle 39 Angebotsfunktionen. Rollen: erlauben, verweigern oder nicht festgelegt. Benutzer: Rollenstandard verwenden, erlauben oder verweigern. „Rollenstandard verwenden“ entfernt die persönliche Ausnahme. Rollen werden weiterhin vereinigt; eine persönliche Verweigerung ersetzt den Rollenstandard. Die Benutzeransicht zeigt zusätzlich das aktuelle Ergebnis aus Datenstufe und Aktion; konkrete Objekt- und Fachregeln sind darin noch nicht geprüft.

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

**Einstellungen → Mandantendesign** öffnet `/admin/settings/tenant-design`. Die Reiter führen durch Grunddesign, Wenzel, GlobalMind und WeCombi. Designwerte, Musterseite und PDF-Bildschirmvorschau behalten den ausgewählten Designkontext. Der operative Mandant und seine Daten bleiben unverändert. Der lokale Einstieg `/admin/settings/design` führt bei aktivierter Designfunktion zur neuen Verwaltung. `/system/settings/design-patterns` öffnet direkt die mandantenbezogene Musterseite; `scope` wählt ein freigegebenes Profil, ohne Parameter wird der erste berechtigte Mandant geöffnet. Die umfangreiche bisherige globale Konfiguration bleibt unter `/admin/settings/design?legacy=1` erreichbar; Änderungen dort ändern nicht rückwirkend die gesicherten Mandantenprofile.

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

Microsoft-Verzeichnis-/Anwendungs-ID und Client Secret werden je Mandant gepflegt. Nach dem Speichern stellt **Microsoft-Konto verbinden** eine eigene OAuth-Verbindung her. Die Redirect-URI stammt ausschließlich aus der in der Mandantenpflege hinterlegten Einstiegsdomain; lokal ist sie fest `http://127.0.0.1:8088/system/settings/tenant-operations/oauth/callback`. Das verbundene Konto muss exakt der technischen Absenderadresse entsprechen und `Mail.Send` freigeben. Client Secret, Access Token und Refresh Token liegen in `tenant_mail_m365_connections` mandanten- und zweckgebunden mit AES-256-GCM verschlüsselt. Tokenerneuerung verwendet eine Datenbanksperre und greift nie auf globale oder persönliche Microsoft-Zugänge zurück. Änderungen an Verzeichnis-ID, Anwendungs-ID oder Absenderadresse trennen die vorhandene Verbindung automatisch. **Trennen** entfernt Tokens und Kontobindung, behält aber das Client Secret; das gesonderte Entfernen des Client Secrets entfernt auch die Verbindung. Shared-Mailbox-Auswahl ist in diesem Ablauf nicht freigeschaltet.

### Nummernkreise

Drei Nummernkreise: **Angebote**, **Kunden**, **Kooperationen**. Jeder Mandant besitzt eigene Präfixe, Formate und fortlaufende Zähler. Ein Präfix ist je Nummernkreis über alle Mandanten eindeutig (Großschreibung, 1–24 Zeichen, Buchstaben/Ziffern/Bindestrich/Unterstrich). Formate beginnen zwingend mit `{prefix}` und enthalten genau eine laufende Nummer. Zulässig: `{yyyy}`, `{yy}`, `{yymm}`, `{mm}`, `{number}` und `{number:1}` bis `{number:10}`; Trennzeichen Punkt, Unterstrich, Schrägstrich und Bindestrich. Fertige Nummer maximal 100 Zeichen.

Vorschauen verbrauchen keine Nummer. Präfix-/Formatänderungen setzen den Zähler nicht zurück und ändern keine bestehenden Dokumentnummern. Zähler sind in der Oberfläche nur lesbar; keine Übernahme laufender Zähler anderer Mandanten, kein automatischer Jahresreset. Neue Nicht-Wenzel-Profile beginnen mit eindeutigen Präfixen aus dem Mandantenkürzel und AN/K/KV sowie Zähler 1. Der lokale Wenzel-Ausgangszähler wird einmalig aus dem synthetischen Altbestand übernommen. Erneuter Installerlauf überschreibt keine vorhandenen Profile oder Zähler.

`TenantNumberService::reserve()` sperrt zunächst den Mandanten und dann den Nummernkreis, prüft gegen bestehende Fachdatensätze und das mandantenübergreifende Reservierungsregister und erhöht den eigenen Zähler atomar. Ein eindeutiger Datenbankindex verhindert doppelte Reservierungen je Nummernkreis. Bestehende Kollisionen werden übersprungen; nach 1000 Kollisionen erfolgt ein Fehler statt unkontrollierter Suche. Fehlende Fachtabellen oder deaktivierte Mandanten führen ebenfalls zum Fehler, ohne globalen Fallback. Bestehende Transaktionen werden über einen Savepoint respektiert; der Aufrufer kann Anlage und Reservierung gemeinsam zurückrollen.

### Installation, Rechte und technischer Anschluss

`php tools/local-test/prepare-tenant-operations.php` verwendet die bekannten Prüfungen der synthetischen Socket-Datenbank. Migration **011** enthält die Grundtabellen; die additive lokale Migration **060** ergänzt `tenant_mail_m365_connections`. Bei einer bereits eingerichteten Testinstanz kann `php tools/local-test/prepare-tenant-mail-m365.php` ausschließlich diese neue Tabelle mit Marker-, Datenbank-, Administrator-, Sperr- und Prüfsummenkontrolle installieren, ohne andere ältere lokale Migrationen erneut zu bewerten. Tabellen: `tenant_operation_primary`, `tenant_operation_permissions`, `tenant_mail_settings`, `tenant_mail_m365_connections`, `tenant_number_ranges`, `tenant_number_reservations`, `tenant_operation_audit`. Das Flag `TENANT_OPERATION_UI=1` schaltet die Oberfläche umgebungsunabhängig frei; ohne Flag liefern die Einstellungs- und OAuth-Wege weiterhin 404 beziehungsweise eine gesperrte Antwort. Standardberechtigung erhält nur der geprüfte synthetische Administrator.

Explizite Lese-/Schreibrechte werden getrennt nach Mandant und Bereich `mail`/`numbering` geprüft. Die Übernahme benötigt zusätzlich Leserecht beim primären Mandanten. Aktiver Benutzer erforderlich; Ansichtswechsel/Impersonation gesperrt. CSRF, signierter Formularbezug, bis zu fünf sitzungsgebundene Vorschauen mit einer Stunde Laufzeit, erneute Rechteprüfung beim Speichern, Revisionsschutz und transaktionale Historie. Auditfehler rollen die Konfigurationsänderung zurück. Zählerfortschritte verändern die Konfigurationsrevision nicht, damit eine laufende Reservierung keine administrative Änderung überschreibt.

Neue explizite Integrationswege:

- `MailDeliveryService::forTenant($pdo, $tenantId, $message)` verwendet `TenantMailDelivery` ohne globalen Konfigurations-, Absender-, Template- oder OAuth-Fallback. SMTP erhält die mandanteneigenen Einstellungen; Absender/Antwortadresse stammen aus dem Profil, Archiv-BCC wird ergänzt. Bei `APP_ENV=local` wird jeder tatsächliche Versand vor der Verbindung blockiert. Absenderfreigaben, Empfängerrechte, Geschäftsaktion und fachlich passende Mailvorlage muss der aufrufende Ablauf prüfen.
- `OfferNumberService::reserve($pdo, null, $tenantId)`, `CustomerNumberService::reserve($pdo, $tenantId)`, `CustomerNumberService::reserveUnique($pdo, $tenantId)` und `CooperationNumberService::reserve($pdo, $tenantId)` verwenden den neuen Nummerndienst. Die Mandanten-ID muss aus dem bereits autorisierten Fachkontext kommen; der Nummerndienst ersetzt keine Benutzer-/Objektprüfung.

**Umsetzungsgrenze:** Die bereits umgestellten Angebots- und Ausschreibungsabläufe mit explizitem Mandantenargument verwenden das Mandantenprofil einschließlich eigener Graph-Verbindung. Bestehende Fachaufrufer ohne Mandantenargument verwenden weiterhin die bisherige globale Konfiguration und Nummernvergabe. Mandanteneigene HTML-Mailvorlagen und noch nicht umgestellte Jobs bleiben gesondert offen. Alte und neue Nummernvergabe dürfen beim produktiven Übergang nicht parallel für denselben Nummernkreis betrieben werden: Zählerabgleich und gemeinsamer Umschaltpunkt sind erforderlich, da noch nicht eingefügte Altreservierungen nicht im neuen Register stehen.

Prüfungen: `tests/tenant_operations_mariadb_test.php` prüft Berechtigungen, Kopie ohne Credentials, Verschlüsselungsbindung, widerrufene Quellrechte, Audit-Rollback, lokale Versandsperre, unabhängige Zähler, Altbestandskollisionen, Präfixkonflikte und drei parallele Prozesse mit zusammen 30 eindeutigen Reservierungen. `tests/tenant_m365_connection_mariadb_test.php` prüft Client-Secret-Bindung an Mandant und Zweck, OAuth-Austausch über einen simulierten Adapter, Kontenidentität, verschlüsselte Tokenrotation, Versandauswahl, Kopiergrenze, Audit ohne Geheimnisse und Trennen. `tests/tenant_m365_routes_test.php` sichert deklarative Routen, einmaligen OAuth-State sowie CSRF und signierten Mandantenbezug. `tests/tenant_operations_http_test.py` prüft die echten lokalen Formulare. Es werden keine echten Microsoft-Anfragen oder Nachrichten ausgelöst.

## 21.09.2026 – Arbeitsmandant in der Kopfzeile

Lokaler Mandantenumschalter links vom Benutzermenü, auch in der mobilen Kopfzeile. Bei genau einem verfügbaren Arbeitsmandanten wird nur dessen Name angezeigt; bei mehreren erscheint eine Auswahl. Verfügbar bedeutet: aktiver Benutzer, aktive Mitgliedschaft, aktivierter Mandant und zusätzliche operative Freigabe in `tenant_workspace_releases`. Aktuell ist ausschließlich Wenzel freigegeben. GlobalMind/WeCombi bleiben administrierbar, aber operativ gesperrt. Die administrativen Mandantenreiter ändern den Arbeitsmandanten nicht.

Nach dem Wechsel führt der feste Zielpfad `/admin/tenant-home` zur Mandantenstartseite. Keine Übernahme alter Objekt-IDs, Filter oder frei übergebener Weiterleitungsziele. POST `/admin/tenant-switch` benötigt CSRF, signierten Benutzer-/Mandantenkontext und passende Sitzungsrevision. Mitgliedschaft und Freigabe werden beim Wechsel erneut unter Datenbanksperre geprüft. Widerrufene Mitgliedschaft entfernt den aktuellen Kontext ohne stillen Wechsel auf einen anderen Mandanten. Ansichtswechsel/Impersonation erlauben keinen Mandantenwechsel.

Ungespeicherte POST-Formularwerte lösen vor dem Wechsel eine Verwerfungsbestätigung aus. Andere offene Tabs erkennen die geänderte Sitzungsrevision über Browser-Storage, zeigen einen Hinweis und blockieren weitere Formular-POSTs bis zum Neuladen. Das ist eine Bedienhilfe, keine serverseitige Absicherung aller Altwege. Angebotslisten und die angeschlossenen Angebotsdetails vergleichen den expliziten Seitenmandanten zusätzlich mit dem Arbeitsmandanten; fachliche Aktions-/Objektrechte bleiben erforderlich.

Installation im synthetischen lokalen Bestand: `php tools/local-test/prepare-tenant-workspace.php`, Migration **012**, anschließend `python3 tools/local-test/prepare-web-copy.py --refresh`. Das Flag `TENANT_WORKSPACE_UI=1` schaltet den Umschalter umgebungsunabhängig frei; produktiv darf es erst nach kontrollierter Freigabe von Mandant, Mitgliedschaften und `tenant_workspace_releases` gesetzt werden. Der lokale Installer verweigert weitere bereits aktivierte Mandanten und gibt nur Wenzel frei. Zum Ausblenden Flag deaktivieren; Daten und Mitgliedschaften bleiben erhalten. Die Ausschreibungsabläufe besitzen mit `TENANT_TENDER_WORKFLOWS=1` einen eigenen Schalter und aktivieren den Angebotspiloten nicht.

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

Erster lokaler operativer Schreibbaustein in der Angebotsdetailansicht: **Entwurf, Angelegt und In Prüfung** wechseln. Voraussetzung: aktiver Arbeitsmandant, aktive Mitgliedschaft, Angebotsleserecht und `action.offers.status.change` mit passendem Objektumfang. Kundenbetreuer mit `all_read` darf fremde Angebote weiterhin nur lesen; `all_write` beziehungsweise eigene Erstellung/Zuständigkeit werden im Schreibweg geprüft. Keine Ableitung allein aus globalem `offers.edit`. Die Formularanzeige ist nur eine Bedienhilfe; der Service prüft die Berechtigung beim Schreiben erneut.

Nur Angebote in einem der drei vorbereitenden Status ohne Versand-/Empfangs-/Freigabezeitpunkte, frühere Entsperrung oder aktiven Freigabestatus sind freigegeben. Ausgeblendete Angebote ausgeschlossen. Statuswerte müssen zusätzlich im vorhandenen Statuskatalog aktiv sein. Dieser Katalog bleibt im lokalen Wenzel-Pilot gemeinsam; mandanteneigene Statuskataloge sind noch nicht implementiert. Versand-, Freigabe-, Ablehnungs- und Abschlussstatus sind ausdrücklich nicht Bestandteil dieses Schreibbausteins. Es werden keine Freigaben gelöscht, PDFs erstellt oder Nachrichten gesendet.

Neue Struktur: `TenantOfferStatus`, `TenantOfferStatusController`, View `tenancy/offer-status.php`; Einbindung in `TenantOfferController` und Detailview. Bestehender POST-Pfad `/admin/offers/status-update` führt deklarativ zum neuen Controller. Außerhalb `TENANT_OFFER_READS=1` bleibt der bisherige Ablauf mit dessen globaler Berechtigungsprüfung erhalten. Innerhalb des lokalen Mandantenpiloten gibt es keinen Rückfall auf diesen Ablauf, auch wenn das Schreibflag deaktiviert ist.

Installation ausschließlich synthetisch lokal: `php tools/local-test/prepare-tenant-offer-status.php`, dann `python3 tools/local-test/prepare-web-copy.py --refresh`. Voraussetzungen: `APP_ENV=local`, `TENANT_OFFER_READS=1`, `TENANT_WORKSPACE_UI=1`; neues Flag `TENANT_OFFER_STATUS_WRITES=1`. Migration **014** ergänzt `offers.tenant_status_revision` und `tenant_offer_status_audit` mit Mandanten-/Angebots-/Akteurbindung. Der Installer aktiviert keine weiteren Mandanten. Zum Aussetzen dieses Schreibwegs nur `TENANT_OFFER_STATUS_WRITES=0` setzen; im Mandantenpilot bleiben direkte POSTs dann gesperrt.

CSRF und signierter Formularbezug binden Benutzer, Mandant, Angebot, Angebotsversionshash und Arbeitsmandantenrevision. Auch Wechsel weg und zurück macht alte Formulare ungültig. Versionshash umfasst den Angebotsstand einschließlich separater Statusrevision. Status und mandantenbezogenes Vorher-/Nachher-Audit werden gemeinsam in einer SERIALIZABLE-Transaktion gespeichert. Vollständige Berechtigungs-/Objektprüfungen erfolgen innerhalb dieser Transaktion; Lese-/Zeilensperren halten die gelesenen Freigaben bis zum Commit stabil. Fehler, konkurrierende Änderungen und Auditfehler werden nicht als Erfolg behandelt; bei einem Datenbank-Deadlock Formular neu laden und erneut versuchen. Unveränderter Status erzeugt keine zusätzliche Änderung. Korrektur erfolgt als neuer zulässiger Statuswechsel, Historie bleibt bestehen.

Prüfungen: `tests/tenant_offer_status_mariadb_test.php` (fremde/unzugeordnete/ausgeblendete Angebote, eigene/fremde Kundenbetreuerangebote, widerrufene Mitgliedschaft, persönliche Sperre, Versand-/Freigabeschutz, deaktivierte Status, Revisionskonflikte, Audit/Rollback); `tests/tenant_offer_status_http_test.py` (lokales Formular, Speichern und Wiederherstellen, CSRF/Signatur, Feldinjektion, veraltete Formulare und Schreibflag). Bestehender Statusworkflow und Detaildarstellung sowie Designprüfung geprüft. Weitere Schreib-, Datei-, Integrations- und Jobwege bleiben offen; dieser Schritt erlaubt keine operative Aktivierung weiterer Mandanten und ist nicht produktiv bereitgestellt.

Der lokale Statusinstaller ergänzt die drei vorbereitenden Statuskatalogeinträge nur, falls sie im synthetischen Bestand fehlen. Bereits vorhandene Werte einschließlich deaktivierter Status werden nicht überschrieben.

## Mandantenbezogene Angebotskommentare – 21.09.2026

Im lokalen Angebotsdetail können Benutzer mit `action.offers.comment.create` einen internen Kommentar hinzufügen. Angebotsleserecht, aktive Mitgliedschaft, aktiver Arbeitsmandant und passender Angebotsumfang sind zusätzlich erforderlich. Fremde Angebote des Kundenbetreuers bleiben bei `all_read` auch für Kommentare schreibgeschützt. Ausgeblendete Angebote sind ausgeschlossen. Zum Lesen gilt unabhängig davon `action.offers.comments.view`; dieses Recht wird nicht durch das Schreibrecht ersetzt.

Neue Kommentare liegen ausschließlich in `tenant_offer_comments` mit verbindlicher Mandanten-/Angebots-/Verfasserzuordnung; zusammengesetzter Fremdschlüssel verhindert fremde Angebotszuordnung. Keine öffentliche Freigabe, kein Lead, keine Kalenderaktivität und keine Benachrichtigung in diesem lokalen Baustein. Die bisherigen Angebotskommentare aus Lead-Beschreibungen bleiben über den bestehenden eingeschränkten Reader sichtbar. Beide Quellen werden mit erneuter Angebots-/Aktionsprüfung gelesen und gemeinsam nach Zeitpunkt sortiert; höchstens 50 Einträge, Hinweis bei weiteren. Interne Notizen und weitere Lead-Aktivitäten bleiben ausgeschlossen. Die spätere Lead-/Benachrichtigungsintegration muss ausdrücklich mandantenbezogen angeschlossen werden; es erfolgt keine verdeckte Doppelanlage.

Klartext, 1 bis 10.000 Unicode-Zeichen; ungültige Kodierung und unerlaubte Steuerzeichen abgewiesen, Zeilenenden normalisiert. HTML wird nicht ausgeführt, sondern in der Ansicht maskiert. Kommentare werden in diesem Arbeitsschritt weder editiert noch gelöscht. Eine signierte zufällige Formularreferenz verhindert doppelte Kommentare bei identischer erneuter Übermittlung. Abweichender Text oder anderes Angebot mit derselben Referenz ergibt einen Konflikt. Die erneute Rechteprüfung gilt auch für Wiederholungen.

Speichern prüft CSRF, signierten Benutzer-/Mandanten-/Angebotsbezug und Arbeitsmandantenrevision. Ein Mandantenwechsel macht alte Formulare ungültig. Schreibtransaktion mit SERIALIZABLE-Isolation, Objekt-/Rechteprüfung und Angebotssperre; Kommentar und `tenant_offer_comment_audit` werden gemeinsam gespeichert. Auditfehler rollen beide zurück. Die Kommentar-ID wird über die eindeutige Formularreferenz ermittelt, da die allgemeine Datenbankprotokollierung die letzte Insert-ID verändern kann. Die allgemeine Systemprotokollierung bleibt zusätzlich bestehen.

Neue Struktur: `TenantOfferComment`, `TenantOfferCommentController`, `tenancy/offer-comment-form.php`; bestehender POST `/admin/offers/comment-create` routet deklarativ zum neuen Controller. Außerhalb des lokalen Mandanten-Lesemodus bleibt der bisherige Ablauf mit Lead-Anlage und dessen globaler Berechtigungsprüfung unverändert. Innerhalb des Mandantenpiloten kein Rückfall auf den globalen Ablauf. Migration **015** und Flag `TENANT_OFFER_COMMENTS=1`; Voraussetzungen `APP_ENV=local`, `TENANT_OFFER_READS=1`, `TENANT_WORKSPACE_UI=1`. Installation: `php tools/local-test/prepare-tenant-offer-comments.php`, anschließend lokale Codekopie aktualisieren. Keine neue Mandantenfreigabe und keine Produktivmigration. Flag deaktivieren blendet Formular und neue Kommentarquelle aus und sperrt direkte Pilot-POSTs; gespeicherte Kommentare bleiben erhalten, bestehende Lead-Kommentare bleiben lesbar.

Prüfungen: `tests/tenant_offer_comment_mariadb_test.php` mit separater anschließend gelöschter Datenbank (Objekt-/Mandanten-/Rechte-/Kundenbetreuergrenzen, Widerruf, Textvalidierung, doppelte Übermittlung, Audit-Rollback, gemeinsame Quellen und 50er-Limit). `tests/tenant_offer_comment_http_test.py` prüft die echte lokale Audit-Anbindung, CSRF/Signatur, eingeschleuste Verfasser-/Angebotsfelder, Maskierung, Wiederholung/Konflikt und deaktiviertes Flag. Der HTTP-Test hinterlässt einen ausdrücklich synthetischen Beispielkommentar im lokalen Testangebot. Bestehende Kommentarabläufe und Detaildarstellung sowie Designprüfung bestehen. Weitere Fachwege und volle Mehrmandantenfreigabe bleiben offen.

## Mandantenbezogener Angebotspapierkorb – 21.09.2026

Im lokalen Angebotsdetail erscheint „In den Papierkorb legen“ mit optionalem Grund (höchstens 250 Zeichen) nur bei `action.offers.trash.move` und passendem Angebotsumfang. Angebotsleserecht zusätzlich erforderlich. Der Papierkorb ist über Angebotsübersicht und Angebotsmenü mit explizitem Mandantenparameter erreichbar. Zum Anzeigen braucht es `action.offers.trash.view` und Angebotsleserecht; Wiederherstellen zusätzlich `action.offers.trash.restore` und Schreibumfang. Kundenbetreuer mit `all_read` erhält dadurch kein Schreibrecht auf fremde Angebote. Rechte werden beim Speichern erneut geprüft; globale Rollen ersetzen keine Mandantenfreigabe.

Verschieben setzt nur die vorhandenen Ausblendungsfelder; Wiederherstellen leert diese und protokolliert Verfasser/Zeitpunkt der Wiederherstellung. Angebotsstatus, Positionen, Dateien, Kommentare, Leads und sonstige Referenzen bleiben erhalten. Keine physische Löschung und keine Löschfunktion. Ausgeblendete Angebote verschwinden aus den angeschlossenen Angebotslisten/-details und den neuen Kommentar-/Statuswegen. Bestehende öffentliche Links, PDF-/Integrations-/Jobwege sind damit nicht automatisch widerrufen oder vollständig abgesichert; weitere operative Mandanten bleiben deshalb gesperrt.

Papierkorbliste mit mandantenbezogener Suche über Angebotsnummer, Titel und Kundenname; Prozent/Unterstrich werden als wörtliche Zeichen behandelt. Höchstens 50 Ergebnisse je Seite, Cursor nach Angebots-ID. Abfrage verbindet Lesen und Papierkorbrechte einschließlich Objektumfang unmittelbar mit den Daten; fremde oder unzugeordnete Angebote und Kunden werden nicht ausgegeben. Keine Details-/Dateilinks aus dem Papierkorb. Ohne Wiederherstellungsrecht gibt es nur den entsprechenden Hinweis.

Neue Struktur: `TenantOfferTrash`, `TenantOfferTrashController`, Views `tenancy/offer-trash.php` und `offer-trash-form.php`. Bestehende Routen `/admin/offers/trash` (GET), `/admin/offers/hide` und `/admin/offers/restore` (POST) führen deklarativ zum neuen Controller. Außerhalb des aktivierten lokalen Mandanten-Lesemodus delegiert dieser an die bisherigen Abläufe mit deren globaler Berechtigungsprüfung. Im Mandantenpilot kein globaler Rückfall. Navigation und Listenlink führen den Arbeitsmandanten mit.

CSRF, signierter Formularbezug für Akteur/Mandant/Angebot/Aktion und Arbeitsmandantenrevision. Verschieben- und Wiederherstellungsformulare sind nicht austauschbar. Angebotsversionshash inklusive `tenant_trash_revision` verhindert veraltete und erneut benutzte Formulare, auch nach Verschieben und Wiederherstellen innerhalb derselben Sekunde. SERIALIZABLE-Transaktion prüft Rechte und Objekt, sperrt den Angebotsstand und schreibt Änderung und `tenant_offer_trash_audit` atomar. Auditfehler rollen die Änderung zurück. Keine Wiederherstellung ohne erneute Berechtigung.

Migration **016**, Flag `TENANT_OFFER_TRASH=1`; Voraussetzungen `APP_ENV=local`, `TENANT_OFFER_READS=1`, `TENANT_WORKSPACE_UI=1`. Installation ausschließlich synthetisch lokal: `php tools/local-test/prepare-tenant-offer-trash.php`, anschließend lokale Codekopie aktualisieren. Installer prüft vorhandene Ausblendungs-/Wiederherstellungsspalten und verändert keine Angebote. Flag deaktivieren sperrt lokale Papierkorbrouten und blendet Aktionsformulare aus; bereits ausgeblendete Angebote bleiben ausgeblendet und können nach erneuter Aktivierung wiederhergestellt werden. Keine produktive Bereitstellung oder weitere Mandantenaktivierung.

Prüfungen: `tests/tenant_offer_trash_mariadb_test.php` (Objekt-/Mandanten-/Rollen-/Kundenbetreuergrenzen, Leserecht ohne Wiederherstellen, Versionskonflikte, Aus-/Einblenden, Audit-Rollback, Suche/Cursor, Widerruf); `tests/tenant_offer_trash_http_test.py` (echte lokale Formulare, Hide/Restore mit Wiederherstellung des synthetischen Beispielangebots, CSRF/Signatur/Feldinjektion, Aktionsbindung, Navigation, Featuregate). Vorhandene Papierkorb-Aktions-, Speicher-, Listen- und Detailregression sowie Designprüfung bestanden. Der Legacy-Handler prüft `offers.view` weiterhin selbst; die gemeinsame Route verlangt Login, damit neue Mandantenrechte nicht durch alte globale Rechte ersetzt werden.


## Ergänzung 21.09.2026: GlobalMind-Domain und öffentliche Angebote

- Eigene GlobalMind-Adresse: `https://weconnect.global-mind.at`, vom Betreiber auf denselben Server und dasselbe `public`-Verzeichnis gelegt. Feste Hostzuordnung und kanonische URL-Basis in `TenantDomain`; keine automatische Berechtigung oder Änderung des globalen `APP_URL`.
- Einrichtungssperre für GlobalMind im Bootstrap und vor der Apache-Dateiauslieferung. nginx-Direktauslieferung benötigt zusätzlich eine vHost-Sperre. Keine Livebereitstellung; operative GlobalMind-Freigabe weiterhin offen.
- Öffentliche Angebotslinks: Migration 017, explizite aktivierte Token-Hash-/Mandanten-/Angebotsbindung, Hostprüfung, aktueller Token, aktive Mandanten-/Arbeitsbereichsfreigabe, gleicher Kundenmandant und Papierkorbausschluss. Lokal nur Wenzel, keine automatische Freigabe alter Links.
- Lokale reine Zuordnungsvorschau unter `/angebot`; öffentliche PDF-/Foto-/Antwortwege und implizite Token-Erzeugung im Pilot gesperrt. Außerhalb des Piloten bleibt der alte Wenzel-Ablauf unverändert und weiter zu isolieren. Wiederherstellen kann einen weiterhin aktiven Kundenlink erneut lesbar machen.
- Betroffen: `TenantDomain`, gemeinsamer Bootstrap, `.htaccess`, `TenantPublicOfferAccess`, `TenantPublicOfferController`, Portal-/Asset-Controller, Token-/Aktionsservice und lokale Installationswerkzeuge. Regressionen mit synthetischen Daten bestanden; HTTP-Fixture wiederhergestellt.
- Betriebsdetails und noch offene Domain-/Session-/Microsoft-/Datei-/Cacheprüfungen: `_manual/32-mandantendomains.md`.


## Ergänzung 21.09.2026: Einstiegsdomain ist Mandanteneinstellung

Die zuvor feste Hostzuordnung wird durch `app_tenants.entry_domain` (Migration 018) ersetzt. Verwaltung unter Einstellungen → Mandanten & Rechte → Mandantenpflege, Feld **Einstiegsdomain**, Anzeige auch in Übersicht und Historie. Vorbelegt: Wenzel und GlobalMind; andere Mandanten ohne Wenzel-Fallback. Eindeutigkeit, Hostvalidierung, zentrale Verwaltungsberechtigung, signierter Formularbezug, Versionsschutz und atomare Auditierung geprüft. Der neue Domainresolver und die öffentliche Pilot-Linkprüfung lesen den gespeicherten Wert. Keine DNS-/Webserveränderung oder automatische Mandantenaktivierung; Anmeldung, Arbeitsmandantenwechsel und weitere URL-Erzeuger bleiben noch umzustellen. Die bisherige GlobalMind-Einrichtungssperre bleibt als Übergangsschutz bestehen. Installation/Betrieb: `_manual/32-mandantendomains.md`.


## Unternehmensakt: mandantenbezogene Angebote, 21.09.2026

Bei aktivem `TENANT_OFFER_READS` ermittelt die Unternehmensdetailseite den aktuellen Arbeitsmandanten. Ein widersprüchlicher optionaler `tenant`-Parameter wird abgewiesen; ohne freigegebenen Arbeitsmandanten ist die Seite gesperrt. Die Angebotsliste und ihr eigener Zähler berücksichtigen Angebotsrecht, Objektumfang (eigene/alle), Mandant, Kundenzuordnung und Papierkorb. Maximal 100 neueste IDs werden geladen, der Zähler enthält alle berechtigten Treffer. Die Livesuche bezieht sich auf die geladenen Zeilen. Ein leerer Bereich bedeutet „keine sichtbaren Angebote“, nicht zwingend „keine Angebote vorhanden“.

Die Pilotliste verlinkt nur auf die abgesicherte Detailansicht mit expliziter Mandantenkennung. Alte PDF-/Bearbeiten-/Papierkorb-Aktionen dieser Liste werden nicht dargestellt. Zentrale andere Unternehmensaktionen sind hiermit nicht umgestellt. Der gemeinsame Reiter zählt weiterhin Angebote plus die noch nicht isolierten Ausschreibungen; nur der Angebotszähler innerhalb der Liste ist bereits vollständig gefiltert. Außerhalb des Piloten bleibt die vorherige Angebotsdarstellung bestehen.

Verbindliche Vorgabe: Leads, Angebote, Ausschreibungen, Dokumente und Umsätze beim Unternehmen sind mandantenbezogen, einschließlich Suche, Zählern, Downloads und Exporten. Der Zugang zum Unternehmensstammsatz gewährt keine Rechte an den Vorgängen anderer Mandanten. **Leads, Ausschreibungen, Dokumente, Umsätze sowie deren übrige Zugriffswege sind weiterhin offen.** Dieses Arbeitspaket ist keine Freigabe der gesamten Unternehmensansicht für mehrere operative Mandanten.

Neue Klassen/View: `TenantCustomerOffers`, `customers/tenant-offers.php`; Anbindung in `CustomerController` und `CustomerShowService`. Keine Migration. Regressionen gegen eine disposable synthetische MariaDB (einschließlich fehlerhafter Importzuordnung, eigene/alle, persönliches Verbot, Limits/Zähler und Widerruf) sowie Browserprüfung der echten Unternehmensansicht, Suche, Mandantenlinks und unveränderter Adressen-/Routennavigation bestanden.


## Unternehmensakt: mandantenbezogene Ausschreibungsübersicht, 21.09.2026

Migration 019 (`tenant-tender-ownership.sql`) ergänzt `tenders.tenant_id` und Fremdschlüssel auf Mandant und passende Kundenzuordnung. Die einmalige Übernahme ordnet nur bestehende Ausschreibungen mit bereits verifiziertem Wenzel-Kunden Wenzel zu. Andere Zuordnungen bleiben leer und damit in der Pilotübersicht unsichtbar. Es werden keine Mandanten aktiviert und keine Rollen-/Benutzerrechte vergeben. Installation lokal über `prepare-tenant-foundation.php`, anschließend Webkopie aktualisieren; Migration vor dem neuen Lesepfad anwenden.

`TenantCustomerTenders` begrenzt Liste und Zähler mit derselben SQL-Bedingung auf aktiven Mandanten und Kunden, aktive Mitgliedschaft/Konto, freigegebenen Arbeitsbereich sowie aktivierten Rechtebereich `tenders` mit mindestens **Lesen**. Persönliche Ausnahmen haben Vorrang; **Keine** und **Info** reichen für die Übersicht nicht. Zusätzlich bleibt das bisherige globale `tenders.view` als Voraussetzung der Unternehmensansicht bestehen. Ein globaler Administrator erhält durch diese Migration kein implizites Mandanten-Leserecht.

Die Übersicht zeigt maximal 100 Einträge (Titel, Status, Frist), der Zähler alle zulässigen Treffer. Keine Portalbenutzernamen/-kennwörter, Dateien, internen Beschreibungen oder globalen Kontaktdaten werden geladen. In diesem Bereich gibt es noch keine Verweise auf globale Ausschreibungslisten, Details oder Bearbeitung. Der gemeinsame Reiter-/Übersichtszähler addiert jetzt ausschließlich gefilterte Angebote und Ausschreibungen; dies ersetzt die vorher dokumentierte Einschränkung dieses Zählers.

**Weiterhin offen:** Ausschreibungsdetails, Bearbeitung/Anlage, Versand, öffentliche Portale, Dokumente und Exporte außerhalb dieser Übersicht. Neue Datensätze aus alten Abläufen erhalten keine automatische Mandantenzuordnung und bleiben hier unsichtbar. Leads, Unternehmensdokumente und Umsätze sind ebenfalls noch nicht isoliert. Andere Unternehmensaktionen außerhalb der Übersicht bleiben Altpfade. Keine operative GlobalMind-Freigabe.

Regressionen in wegwerfbarer lokaler MariaDB: verifizierte Erstzuordnung, fremde/leere Zuordnungen, fehlerhafter Importbezug, explizites Leserecht, persönliche Sperre/Info, Konto-/Mitgliedschafts-/Mandanten-/Bereichswiderruf, Ausschluss von Zugangsdaten und mehr als 100 Ergebnisse bei exaktem Gesamtzähler. Die lokale Browserprüfung kontrolliert das Fehlen alter Ausschreibungslinks innerhalb der Übersicht sowie Angebote, Suche und Adressen/Routen.


## Unternehmensakt: mandantenbezogene Lead-Vorschau, 21.09.2026

Migration 020 (`tenant-lead-ownership.sql`) ergänzt `leads.tenant_id` und Fremdschlüssel auf Mandant und Kundenmandant. Einmalig werden bestehende Leads mit bereits zugeordnetem Wenzel-Kunden Wenzel zugeordnet; andere bleiben unzugeordnet und unsichtbar. Fehlerhafte weitere Verknüpfungen werden nicht korrigiert, sondern vom Leser ausgeschlossen. Installation nur über den bewachten lokalen Foundation-Installer, anschließend Webkopie aktualisieren. Keine Vergabe von Bereichs-, Rollen- oder Benutzerrechten.

Bei aktivem lokalen Angebots-/Unternehmenspilot prüft `TenantCustomerLeads` den Bereich **leads** mit mindestens **Lesen** und aktiven Konto-/Mitgliedschafts-/Mandanten-/Arbeitsbereichsfreigaben. Persönliche Verbote und Info-Stufe erlauben keine Vorschau oder Zähler. Die Aktivierung dieses Rechtebereichs samt Administrationszuständigkeit und Rollenstandards ist gesondert zu konfigurieren; ohne explizite Freigabe bleibt die Liste leer. Globale Rollen werden nicht übernommen.

Verknüpfte Angebote müssen zum selben Kunden/Mandanten gehören, außerhalb des Papierkorbs liegen und nach Angebotsaktionsrecht und Objektumfang lesbar sein. Ausschreibungsbezüge benötigen denselben Kunden/Mandanten sowie Leserecht **tenders**. Kontakte und Adressen müssen zum Lead-Kunden gehören. Gelöschte Leads bleiben unsichtbar. Liste und Zähler verwenden dieselbe SQL-Bedingung, höchstens 100 Einträge werden geladen. Gemeinsame Rechteprüfung: `TenantScopeReadFilter`, ebenfalls vom Ausschreibungsleser genutzt.

Die Vorschau enthält Datum, Betreff und Status. Suche wirkt nur auf geladene Einträge. Beschreibungen, Mailtexte, Teams-/Outlook-Daten, Ansprechpartnernamen und Dateien werden nicht geladen; globale Detail-, Bearbeitungs- und Versandlinks werden innerhalb des Lead-Reiters nicht angeboten. Bestehende Aktionen außerhalb dieses Reiters sowie vollständige Lead-Ansichten, Schreiben, Mail-/Kalenderanbindungen, Dokumente und Exporte bleiben separate offene Datenwege. Die neue Vorschau gibt diese nicht frei.

Geprüft: Mandanten-/Kundenbindung, unzugeordnete und gelöschte Leads, persönliche Sperren, Info-Stufe, fremde Kontakte/Adressen, Angebotsobjektumfang und Ausschreibungsrechte, sensible Felder, Zähler/Limit und Mitgliedschaftswiderruf in wegwerfbarer MariaDB. Browserprüfung mit echter lokaler Unternehmensseite und Suchfixture; HTML-Escaping, Statusanzeige, bestehende Struktur-/Leadfilter- und Designregressionen bestanden. Produktionsdaten und externe Dienste wurden nicht verändert.


## Unternehmensakt: Dokumente und Adresskarten, 21.09.2026

Migration 021 (`tenant-document-ownership.sql`) ergänzt `tenant_id` für `customer_documents` und `customer_address_maps`. Die Erstzuordnung berücksichtigt ausschließlich bestehende Wenzel-Kundenzuordnungen. Dokumente erhalten einen zusammengesetzten Kunden-/Mandanten-Fremdschlüssel. Bei Karten bleibt die bisherige BIGINT-Kunden-ID erhalten; der Leser prüft die Kunden-/Mandantenbeziehung explizit. Andere Zuordnungen bleiben leer. Keine Dateien werden verschoben, kopiert oder gelöscht, keine Tokens oder Rechte aktiviert. Foundation-Installer lokal ausführen, dann Webkopie aktualisieren.

Der neue Leser `TenantCustomerDocuments` benötigt mindestens **Lesen** im expliziten Bereich **documents** sowie aktive Konto-/Mitgliedschafts-/Mandanten-/Arbeitsbereichsfreigaben. Bereichsaktivierung, Administrationszuständigkeit und Rollenstandards sind separat freizugeben; globale Rollen ersetzen sie nicht. Persönliche Verbote und Info-Stufe zeigen weder Metadaten noch Zähler. Angebotsbezüge benötigen zusätzlich passenden Kunden/Mandanten und Angebotsaktions-/Objektrecht außerhalb des Papierkorbs. Fremde Kontaktbezüge und widerrufene Dokumente werden ausgeschlossen.

Die lokale Übersicht zeigt Titel, Art und Datum, maximal 100 Dokumente plus 100 Adresskarten. Der gemeinsame Zähler umfasst alle zulässigen Einträge beider Typen. Datei-/Karteninhalte, Speicherpfade, Tokens, Ansprechpartnerdaten und Downloadprotokolle werden nicht geladen. Keine Download-, Bild-, Bearbeitungs-, Freigabe- oder Uploadaktionen innerhalb dieser Vorschau. Neue Datensätze aus alten Schreibabläufen erhalten noch keine automatische Mandantenzuordnung und bleiben in der Vorschau unsichtbar.

**Offen:** tatsächliche Dateiablage und direkter Download, öffentliche Dokumentlinks, Dokumentdetails, Erstellung/Upload, Bearbeitung/Freigabe, Kopieren und Angebotskarten-Verknüpfungen sowie Exporte. Die bisherigen eigenständigen Endpunkte werden durch die Vorschau nicht mandantenisoliert; sie benötigen separate Absicherung. Unternehmensumsätze sind ebenfalls noch offen. Keine GlobalMind- oder Produktivfreigabe.

Regression in wegwerfbarer MariaDB: verifizierte Erstzuordnung, fremde Kunden/Karten/Kontakte, eigenes/fremdes Angebot, persönliche Verbote und Info-Stufe, widerrufene Dokumente, Mitgliedschaftsentzug sowie Ausschluss von Pfaden/Tokens/Koordinaten. Bestehende Struktur- und Designprüfung bestanden; Browserprüfung kontrolliert die Register und das Fehlen alter Datei-/Bild-/Formularzugriffe innerhalb der Vorschau.


## Unternehmensakt: Umsatzvorschau, 21.09.2026

Migration 022 (`tenant-revenue-ownership.sql`) ergänzt `revenue_facts.tenant_id`, einen Mandanten-/Kunden-/Periodenindex sowie Mandanten- und zusammengesetzten Kunden-/Mandanten-Fremdschlüssel. Bestehende Buchungen werden ausschließlich anhand bereits verifizierter Wenzel-Kundenzuordnungen übernommen; andere bleiben unzugeordnet. Lokal über `prepare-tenant-foundation.php` installieren, anschließend Webkopie aktualisieren. Keine Änderungen an Produktivdaten, keine automatische Bereichs-, Rollen- oder Benutzerfreigabe.

`TenantCustomerRevenue` benötigt mindestens **Lesen** im expliziten Bereich **revenue**, aktive Konto-/Mitgliedschafts-/Mandanten-/Arbeitsbereichsfreigaben und in der Unternehmensansicht weiterhin das globale Recht `revenue.view`. Persönliche Verbote oder Info-Stufe reichen nicht aus. Bereichsaktivierung, Administrationszuständigkeit und Rollenstandards sind gesondert zu konfigurieren. Ohne diese Freigaben bleibt die Umsatzvorschau verborgen.

Jede Abfrage bindet an aktiven Mandanten und ausgewählten Kunden. Zugeordnete Adressen müssen diesem Kunden gehören; externe Importzuordnungen müssen Kunde und Quelle entsprechen. Fremde oder widersprüchliche Bezüge werden ausgeschlossen. Jahresauswahl, Buchungszähler und Summen verwenden denselben Rechtefilter. Standard ist das aktuelle Wiener Kalenderjahr, sofern sichtbar vorhanden, sonst das jüngste sichtbare Jahr; „Gesamt“ umfasst alle berechtigten Perioden. Umsatz, Kosten und Deckungsbeitrag werden getrennt je Währung und zusätzlich je Quelle ausgewiesen. Es gibt keine Addition unterschiedlicher Währungen.

Der lokale Pilot lädt weder Konzernfirmen noch globale Jahrespräferenzen, Buchungsrohtexte oder Importdetails. Die Übersichtskachel zeigt bei mehreren Währungen „Mehrere Währungen“. Zeitraumlinks enthalten die explizite Mandantenkennung. Globale Buchungs-, Konzern- und Exportlinks werden in der Vorschau nicht angeboten. Außerhalb des lokalen Piloten bleibt die bisherige Darstellung erhalten.

**Offen:** Import-/Schreibabläufe mit expliziter Mandantenzuordnung, eigenständige Umsatzberichte, Konzernaggregation, Buchungsdetails und Exporte. Neue Buchungen aus alten Importwegen erhalten keine automatische Mandantenzuordnung und bleiben unsichtbar. Die Vorschau isoliert diese eigenständigen Endpunkte nicht. Damit sind die lokalen Unternehmensvorschauen für Leads, Angebote, Ausschreibungen, Dokumente und Umsätze gefiltert; die vollständigen Module samt nachgelagerten Datenwegen sind weiterhin nicht für mehrere operative Mandanten freigegeben. Keine GlobalMind- oder Produktivfreigabe.

Geprüft in wegwerfbarer MariaDB: fremde/unzugeordnete Buchungen und Jahre, Kunden-/Adress-/Importquellenbindung, Währungstrennung, Periodenwechsel, persönliche Verbote und Info-Stufe sowie Mitgliedschaftswiderruf. View-Test prüft Werte, Escaping und Mandantenlinks; bestehende Struktur-/Umsatzregressionen und Designprüfung bestanden. Browserprüfung bestätigt Unternehmensregister, Zeitraumlinks beziehungsweise ausgeblendete Vorschau ohne Recht und unveränderte Adressen-/Routennavigation bei drei Bildschirmbreiten.


## Kunden, Angebote und Leads: direkter Leadaufruf, 21.09.2026

Die weitere Umsetzung priorisiert Kunden, Angebote und Leads. Umsatzimporte sind zurückgestellt. Kunden enthalten gemeinsame Stammdaten und mandantenbezogene Geschäftsbeziehungen; die bestehende Kundenzeile wird deshalb nicht pauschal in ausschließlich private Stammdaten umgedeutet. Die Trennung ihrer internen Felder und Schreibwege bleibt erforderlich.

Im lokalen `TENANT_OFFER_READS`-Pilot führt `/admin/leads/show` über `TenantLeadController` zum `TenantLeadReader`. Außerhalb des Piloten delegiert der Controller an die bisherige Leadansicht. Kein neuer HTTP-Pfad, keine Migration. Webkopie nach Änderung aktualisieren. Die Unternehmensvorschau verlinkt sichtbare Leads mit explizitem Mandanten; ältere Links ohne Mandantenparameter verwenden den aktuellen Arbeitsmandanten. Ein widersprüchlicher Parameter wird mit 403, eine nicht verfügbare Lead-ID einheitlich mit 404 beantwortet. Antworten sind nicht zu cachen. POST auf diesem Detailpfad liefert lokal 405 ohne Schreiben.

`LeadReadFilter` wird von Vorschau und Detail gemeinsam genutzt: aktiver Mandant und Kundenmandant, explizites Leserecht **leads**, aktive Mitgliedschaft/Konto/Bereich/Arbeitsbereich, persönliche Ausnahmen, kein gelöschter Lead. Kontakt und Adresse müssen zum Kunden gehören; Angebotsbezug benötigt Angebotsleserecht und Objektumfang, Ausschreibungsbezug das Bereichsleserecht **tenders**. Keine automatische Rechtevergabe; das bestehende globale Recht `customers.view` bleibt zusätzliche Voraussetzung. Ansichtswechsel/Impersonation ist in der neuen Detailansicht gesperrt.

Dargestellt werden Betreff, Art, Status, Datum und Beschreibung als escaped Text. HTML, eingebettete Bilder und Skripte aus importierten Beschreibungen werden nicht ausgeführt oder nachgeladen. Zurück zum Unternehmen und zum gegebenenfalls verknüpften Angebot führen mandantengebundene Links. Keine Einträge-/Mailhistorie, Anhänge, Kalenderdaten oder Bearbeitungs-/Versandaktionen in dieser Ansicht.

**Weiterhin offen:** Leadliste, Kalender, Anlage/Bearbeitung/Löschen, Einträge, Dateien, Mail-/Microsoft-Integrationen und deren eigenständige Endpunkte. Der abgesicherte Detailpfad sperrt oder isoliert diese anderen Wege nicht. Kundenstammdaten/Geschäftsbeziehungen und vollständige Angebotsschreibwege bleiben ebenfalls weitere Arbeitspakete. Keine operative GlobalMind-Freigabe oder Produktivbereitstellung.

Regressionen: Datenbanktests prüfen direkte IDs zusätzlich zu Listen für eigene/fremde Angebote, fremde Kunden/Kontakte/Adressen, fehlende Ausschreibungsrechte, Papierkorb, persönliche Verbote/Info und Mitgliedschaftsentzug. View-Tests prüfen Escaping, Status und Mandantenlinks. Der allgemeine bestehende Routentest hat noch veraltete Erwartungen an den bereits zuvor umgestellten Angebotsstatuspfad (`OfferController::statusUpdate`); diese Vorabweichung betrifft nicht den neuen Leadpfad.

Lokale HTTP-/Browserprüfung bestanden: fremder Mandantenparameter → 403, nicht verfügbare ID → 404, POST mit gültigem CSRF-Token → 405. Ohne gültigen CSRF-Token greift vorher weiterhin die allgemeine 419-Sperre. Kundenregister, Lead-Suche und Adressen/Routen bei 1440/900/390 px bleiben funktionsfähig. Designaudit und bestehende Unternehmensstrukturprüfung bestanden.


## Einfache Lead-Anfragen: Anlage und Textbearbeitung, 21.09.2026

Im lokalen Unternehmenspilot (`OfferReadMode`, `APP_ENV=local`, `TENANT_OFFER_READS=1`) führen die bestehenden GET-/POST-Pfade `/admin/leads/create` und `/admin/leads/edit` über `TenantLeadFormController`. Außerhalb des Piloten bleibt die Delegation an den bisherigen Leadcontroller erhalten. Neuer deklarativer Suchpfad `/admin/tenant-leads/customer-search` mit Routerrecht `customers.edit`; zusätzlich Arbeitsmandant, aktive Freigaben und mindestens **Schreiben** im Bereich **leads**. Die gemeinsame `company-picker.js`-/CSS-Komponente zeigt nur zulässige Kunden dieses Mandanten, sucht nach Name, Nummer, Ort, PLZ, UID und E-Mail und schließt archivierte Kunden aus. Derselbe Kundencheck gilt beim Speichern.

Installation: Migration 023 (`tenant-lead-writes.sql`) über den bewachten lokalen Foundation-Installer ausführen, anschließend Webkopie aktualisieren. Die neue Tabelle `tenant_lead_write_audit` speichert Mandant, Lead, handelnden Benutzer, eindeutigen Formularschlüssel, Operation sowie vorherige/neue Textwerte im selben Commit wie die Fachänderung. Keine Produktivmigration oder Datenübernahme in diesem Schritt; Migrationen 001–022 bleiben unverändert.

Mit explizitem Lead-Schreibrecht und globalem `customers.edit` erscheint im Unternehmensreiter **Lead anlegen**. Auch der bisherige Lead-Anlagepfad verwendet lokal das neue Formular. Neue Datensätze erhalten `tenant_id` ausschließlich aus dem aktiven Arbeitsbereich, Quelle `tenant_manual`, Typ `request`, Status `open` und den Ersteller als zuständige Person. Ein mitgegebener Angebotsbezug muss zum gewählten Kunden und Mandanten gehören und nach aktuellem Angebots-/Objektrecht sichtbar sein. Es gibt keine Kalender-, Mail-, Benachrichtigungs- oder Microsoft-Folgeaktionen in diesem Ablauf.

**Bearbeiten** erscheint nur bei lesbaren, hier angelegten offenen Anfragen mit Lead-Schreibrecht. Ändern lassen sich Betreff (1–255 Zeichen) und Beschreibung (höchstens 10.000 Zeichen). Kunden-/Angebotszuordnung, Verantwortlicher, Typ, Status und andere Felder sind in diesem Formular nicht änderbar. Bestehende manuelle Altbestände, importierte Leads, andere Typen/Status sowie Leads mit Kalender-/Teams-/Folgelead-Verknüpfung werden nicht über diesen Ablauf bearbeitet. Inhalte bleiben Text und werden in der Detailansicht escaped ausgegeben.

HMAC-signierter Kontext bindet Akteur, Mandant, Lead, Angebotsbezug, Versionsstand, eindeutigen Formularschlüssel und Revision des Arbeitsbereichs. CSRF-Prüfung bleibt vorgeschaltet. Manipulierte/fremde Zuordnungen werden abgewiesen; Mandantenwechsel und zwischenzeitliche Änderungen liefern Konflikte statt stiller Überschreibung. `TenantLeadWriter` prüft Rechte und Beziehungen in einer SERIALIZABLE-Transaktion erneut. Identische Wiederholung liefert dieselbe Lead-ID ohne zweite Anlage/Auditzeile; geänderte Wiederholungen werden abgewiesen. Auditfehler rollen die Fachänderung zurück.

**Rollenstandards sind noch offen:** Bestehende Angebotsfreigaben werden nicht übertragen. Die Aktivierung des Bereichs, Administrationszuständigkeit und Rollen-/Benutzerrechte für Leads bleiben eine ausdrückliche Freigabe. Die Browserprüfung verwendet ausschließlich eine temporäre Freigabe des synthetischen lokalen Testadministrators und entfernt diese danach. Reguläre Rollen erhalten durch Migration 023 keine zusätzlichen Rechte.

Geprüft: Mandanten-/Kunden-/Angebotsbindung, fehlendes Schreibrecht und persönliche Lese-Ausnahme, Mitgliedschaftsentzug, Legacy-Bearbeitungssperre, optimistische Konflikte, identische/geänderte Wiederholung und vollständiger Rollback bei Auditfehler in wegwerfbarer MariaDB. Echter Browserablauf: Livesuche → Anlage → Detail → Bearbeitung, escaped HTML, veraltetes Formular, fremder Mandant/Kunde, ungültige Signatur und mobile Formularbreite. Bestehende Kundenregister/Suche/Adressen/Routen, Detail-/Vorschaudarstellung, Unternehmensstruktur und Designaudit bestanden. Synthetische Browserdaten und temporäre Rechte wurden bereinigt.

**Weiter offen:** vollständige Lead-Bearbeitung, bestehende Altleads, Status/Zuständigkeiten, Termine/Folgeaktionen, Einträge, Löschen, Dateien und Integrationen; weitere eigenständige Endpunkte sind nicht durch diese beiden Formulare isoliert. Ebenso bleiben Kundenbeziehungen und vollständige Angebotsschreibwege weitere Arbeitspakete. Keine operative GlobalMind-Freigabe und keine Produktivbereitstellung.


## Zentrale Leadliste und änderbare Rollenstandards, 21.09.2026

`GET /admin/leads` verwendet lokal `TenantLeadController::index` und `TenantLeadReader::page`. Außerhalb des Piloten delegiert der Controller an die vorherige Übersicht. Die Ansicht `tenancy/leads.php` zeigt nur berechtigte Betreffe, Kundennamen/-nummern, Typen, Status und Datum. Suche (Betreff, Unternehmen, Kundennummer), Statusfilter, Zähler und Cursorseiten verwenden den gemeinsamen `LeadReadFilter`. Beschreibung, Mailtexte, Dateien und Kalenderinformationen werden nicht in die Liste geladen. Bis zu 50 Zeilen, sortiert nach absteigender ID; Folge-/Rücksetz-/Detaillinks bewahren Mandant und relevante Filter. `%`, `_` und `!` im Suchtext werden wörtlich gesucht. Nicht zugeordnete, gelöschte oder über Verknüpfungen unzulässige Leads bleiben ausgeschlossen.

**Freigegebener Rollenstandard:** Administrator, Innendienst, Disponent und Kundenbetreuer erhalten im lokalen Wenzel-Mandanten für den Bereich **leads** die Zugriffsstufe **Schreiben**. Das ist eine änderbare Konfiguration in `tenant_role_permissions`, keine Sonderbehandlung des Rollennamens im operativen Code. Die Verwaltung liegt unter `/admin/tenant-permissions?tenant=1&scope=leads`, erreichbar über die bestehenden Mandantenrechte. Rollenwerte und persönliche Ausnahmen bleiben über die vorhandene Administration änderbar; persönliche Ausnahmen haben Vorrang. Die bestehenden Schutzregeln gegen Selbständerung eigener Rechte/Rollen gelten weiterhin. Andere Rollen erhalten keine zusätzlichen Rechte; Benutzer werden keiner neuen Rolle zugewiesen.

Die Zugriffsstufe Schreiben ermöglicht aktuell einfache Anfragen anlegen und deren Texte bearbeiten, zusätzlich die angeschlossenen Leseansichten. Sie erteilt keine neue Freigabe für Löschen, Versand, Kalender, Dateien oder noch nicht angeschlossene Funktionen. Anlage und Textbearbeitung verwenden in diesem Schritt dieselbe Bereichsstufe; getrennte Aktionsschalter für diese beiden Funktionen sind noch nicht angeschlossen. Verknüpfte Angebote benötigen weiterhin ihr eigenes Angebots-/Objektleserecht.

Lokale Initialisierung: `php tools/local-test/prepare-lead-role-standards.php`. Das Werkzeug verwendet die vorhandenen Prüfungen auf synthetische Datenbank, Marker, Socket und Serververzeichnis. Es ergänzt ausschließlich fehlende Werte der vier genehmigten Wenzel-Rollen, aktiviert den Lead-Verwaltungsbereich für den vorhandenen synthetischen Administrator und protokolliert Rollenstandardänderungen. Wiederholung ist ohne zusätzliche Änderungen möglich. Abweichende vorhandene Standards oder ein deaktivierter Bereich führen zum Abbruch statt Rücksetzen einer bewussten Anpassung. Dies ist kein Laufzeitprozess und keine Migration bei jedem Anmelden/Deployment. Keine Änderung an GlobalMind, WeCombi, bestehenden persönlichen Ausnahmen oder Benutzer-Rollenzuordnungen.

Dieser Abschnitt ersetzt die zuvor offene Festlegung der Lead-Schreibrollen. Die Browserfixture wurde angepasst, damit vorhandene Rollenstandards erhalten bleiben und nur von ihr angelegte temporäre Ausnahmen entfernt werden. Datenbanktests prüfen zusätzlich Suchisolation, Literalzeichen, Statusfilter und lückenloses/duplikatfreies Blättern über mehr als 100 berechtigte Leads. Darstellungsprüfungen decken Escaping, Filter-/Mandantenlinks und fehlende Anlageaktion ohne Schreibrecht ab. Keine Produktivbereitstellung. Leadkalender und weitere Fach-/Integrationswege bleiben separate offene Arbeitspakete.

Abschlussprüfung bestanden: echter Browserablauf einschließlich Listenfilter und Detailnavigation sowie editierbarer Rollenfelder in der bestehenden Lead-Rechteverwaltung. Die freigegebenen Rollenwerte sind dort als Schreibrecht sichtbar; niedrigere Zugriffsstufen bleiben auswählbar. Wiederholung des lokalen Initialisierers meldet null neu gesetzte Rollenwerte. Temporäre Testausnahmen und Testleads entfernt, genehmigte Rollenstandards erhalten.


## Gemeinsame Kundenstammdaten und Mandantenbeziehungen, 21.09.2026

Migration **024**, `tools/local-test/tenant-customer-relations.sql`, wird ausschließlich mit dem bewachten `php tools/local-test/prepare-tenant-foundation.php` auf die synthetische lokale Datenbank angewendet. Danach `python3 tools/local-test/prepare-web-copy.py --refresh`. Die bisherigen Migrationen bleiben unverändert. MariaDB-DDL ist nicht vollständig transaktional; bei Installationsfehlern Ursache und Migrationsstand prüfen, keine ungeprüfte Wiederholung gegen einen Teilstand. Für Produktion ist ein eigenes geprüftes Migrations-/Wiederherstellungspaket notwendig.

- `customers` bleibt die gemeinsame Unternehmensidentität: Name, Firmen-/UID-Angaben, postalische und allgemeine Kontaktangaben sowie bestehende Stammdatenbezüge. Eine Firma muss nicht pro Mandant dupliziert werden.
- `customer_tenant_relations`, Schlüssel `(tenant_id,customer_id)`: Status, Kundentyp, Zahlungsziel, Rechnungszyklus, zuständiger Benutzer, Sachbearbeitung/Kundenbetreuer, interne Notiz, CAS-Notizen, allgemeine interne Angaben und Finanzangaben einschließlich Quelle/Zeitpunkt. Kundentyp und Benutzerzuständigkeit werden zunächst übernommen, ohne neue Eingabefelder.
- `customer_tenant_discount_tiers`: Skontostaffeln je Beziehung. `tenant_internal_contacts`: ausdrücklich zulässige interne Ansprechpartner je Mandant; bisherige Wenzel-Ansprechpartner zunächst nur Wenzel. Keine Freigabe fremder Personen durch eine Firmenauswahl.
- Kundenpotential: `potential_amount DECIMAL(18,2)`, `potential_currency CHAR(3)`, `potential_period VARCHAR(40)`, jeweils NULL zulässig. Auf Benutzerentscheidung nur vorbereitet: keine Eingabe, Übernahme aus Leads/Angeboten, Berechnung oder Bearbeitung über manipulierte Formulardaten.
- `customer_tenant_audit`: Vorher-/Nachherwerte einschließlich Skontostaffeln und handelndem Benutzer im selben Commit. Das Protokoll enthält private Geschäftsdaten und ist entsprechend zu behandeln.

Übernahme ausschließlich für bereits eindeutig mit `customers.tenant_id=Wenzel` zugeordnete Kunden. Nicht zugeordnete Datensätze und andere Mandanten erhalten keine kopierten Konditionen oder Notizen. Die alten privaten Spalten in `customers` bleiben als **Legacy-Snapshot** erhalten; die angeschlossenen Pilotpfade verwenden sie nicht als Rückfall. Auch `customers.tenant_id` bleibt historische Herkunft, nicht mehr die exklusive Geschäftsbeziehung. Fremdschlüssel der fünf operativen Kindtabellen verweisen nun auf `customer_tenant_relations`; derselbe gemeinsame Kunde kann dadurch getrennte Vorgänge bei mehreren Mandanten haben.

Angeschlossen unter `APP_ENV=local` und `TENANT_OFFER_READS=1`: Kundenanlage/-bearbeitung, Detailansicht, Liste und Status-/Betreuungsfilter, Kunden-XLSX-Export, Hierarchiestatus sowie gemeinsame Firmen-Livesuche und Lead-Kundensuche. Ohne eigene Beziehung sieht ein Mandant gemeinsame Stammdaten mit leeren privaten Angaben. Speichern erzeugt ausdrücklich seine eigene Beziehung. Archivierung filtert die Suche nur im jeweiligen Mandanten. Betreuung wird im Kundenformular gepflegt; der alte gesonderte Kontakt-Speicherpfad ist im Pilot gesperrt.

Das Formular nennt den aktuellen Mandanten und nutzt das bestehende Design. CSRF, HMAC-Kontext (Benutzer, Kunde, Mandant, Arbeitsbereichsrevision), Versionsprüfung vor dem Schreiben und erneute Mitgliedschafts-/Freigabeprüfung in SERIALIZABLE-Transaktion schützen den Schreibvorgang. Veraltete Formulare liefern 409, manipulierte oder fremde Mandantenbezüge 403. Gemeinsame und private Änderungen werden atomar gespeichert. Bestehendes `customers.view`/`customers.edit` und die Betreuungs-Zuordnungspolitik bleiben erforderlich. Keine neue fest codierte Rollenfreigabe.

Prüfungen: `tests/tenant_customer_relations_mariadb_test.php` (isolierte Wegwerfdatenbank, zwei Mandanten, keine Übernahme fremder/ungeklärter Werte, private Konditionen/Notizen/Betreuung, Skonto, NULL-Potential, Kindtabellen-FKs, Liste/Suche/Export, Konflikt, Rechteentzug, Audit-Rollback); `tests/tenant_customer_write_browser_test.js` (echte lokale Kundenanlage und Bearbeitung, getrennte Speicherung, veraltete/manipulierte Formulare, fremde Mandanten, 1440/390 px). Browserdaten werden im finally-Block entfernt. Bestehende fünf Kunden-Vorschau- und Angebotsstatus-/Kommentar-/Papierkorb-/Objektumfang-/öffentliche-Link-Tests mit Beziehungsmodell geprüft.

**Weitere Arbeitspakete vor Produktivfreigabe:** Alle sonstigen Altleser/-schreiber, Importe, vollständige Angebots-/Leadbearbeitung und Integrationen müssen auf das Beziehungsmodell umgestellt werden. Alte Zugangs-/Bestellzugänge und Preislisten werden im Kundenformular/-detail nicht als fremde Geschäftsdaten geladen; ihre eigenständigen Endpunkte sind damit noch nicht mandantenfähig. Granulare Kundenaktionsrechte und die Verwaltung zusätzlicher interner Kontaktfreigaben bleiben auszubauen. Legacy-Spalten erst nach vollständiger Verbraucherumstellung und geprüftem Datenabgleich entfernen. Ein Zurückschalten auf Altcode würde den alten Snapshot zeigen und ist kein verlustfreier Rollback neuer Beziehungsänderungen. Keine produktive Bereitstellung oder Aktivierung weiterer Mandanten in diesem Paket.


## Angebotsabläufe: erster angeschlossener Schreibbereich, 21.09.2026

**Gesamtauftrag weiterhin in Arbeit:** Anlage/Bearbeitung, Kalkulation, Kopieren/Versionieren, Freigaben, PDFs, Versand und Exporte mandantenbezogen absichern.

Benutzerentscheidung: Bestehende Kalkulationsgrundlagen, Tarife, Bausteine und Angebotsvorlagen gehören ausschließlich Wenzel. Andere Mandanten benötigen eine ausdrückliche Freigabe oder Kopie. Die WeCombi-Firmenauswahl definiert weiterhin keinen Mandanten.

Lokale Migration 025 (`tenant-offer-resources.sql`) ergänzt `tenant_offer_resources` (Eigentümer), `tenant_offer_resource_grants` (ausdrückliche Empfängerfreigabe) und `tenant_offer_workflow_audit`. Erfasste Ressourcenarten: anbietende Firmenkonfiguration, Angebotsvorlage, Baustein, Bausteinvorlagensatz, Textvorlage, Frachttarif und Zonenmodell. Bestehende Datensätze werden Wenzel zugeordnet; kein anderer Mandant wird aktiviert. Weitere Kataloge/abhängige Kalkulationsgrundlagen und eine Freigabe-/Kopieroberfläche sind noch anzuschließen. Neuanlage in alten Katalogverwaltungen wird nicht automatisch freigegeben.

Angeschlossen: `/admin/offers/create` und `/admin/offers/edit` über einen eigenen Controller/Writer, Firmen-/Kontakt-/Adresssuche und Kundennotiz über `TenantOfferLookupController`, Angebote-nach-Typ-Auswertung und deren Kunden-/Angebots-XLSX-Exporte. Bestehende globale Rechte gelten zusätzlich zu konfigurierbaren Mandanten-/Aktionsrechten und Kundenbetreuer-Sichtumfang. Buttons Anlage/Bearbeiten werden nur bei passender Berechtigung angeboten; Schreiben prüft erneut. Eigentlicher Ersteller wird unveränderlich in `tenant_offer_creators` erfasst; Objektzuordnungen folgen nur expliziten Benutzer-Kontaktverbindungen, nicht E-Mail-/Namensähnlichkeit.

Anlage/Bearbeitung übernehmen Nummern ausschließlich aus `TenantNumberService` und Kundenkonditionen/Betreuung aus der eigenen Beziehung. Gesperrte/archivierte Kundenbeziehungen, fremde interne Kontakte, fremde Kundenkontakte und nicht freigegebene Vorlagen werden abgewiesen. Bestehende Firmen-Leistungsbereichsregeln bleiben erhalten. Status, Versand/Freigabe und Ersteller sind eigenständige Vorgänge; Bearbeiten kann diese nicht durch zusätzliche POST-Felder umgehen. Die Firmenwahl ändert keine Mandantenzuordnung oder bestehende Angebotsnummer. Neue Angebote starten als Entwurf.

Speicherung: SERIALIZABLE-Transaktion, erneute Rechteprüfung, Zeilensperre, Versionsvergleich, eindeutiger Formularschlüssel, Hauptdaten, Kontakte, Ersteller-/Kundenbetreuerobjektbezug und Audit in einem Commit. Signierter Kontext bindet Akteur, Mandant, Angebot und Arbeitsbereichsrevision. Wiederholte/veraltete Formulare liefern 409, falsche Signatur/fremder Mandant 403. Ein Auditfehler rollt die gesamte Anlage zurück. Runtime-Schemaänderungen und globale Nachbefüllungen der Firmen-/Kontaktverwaltung werden im Mandantenpilot nicht beim Aufruf ausgeführt. Das Schema muss vorab installiert sein.

`TenantOfferRouteBoundary` sperrt alle noch nicht angeschlossenen `/admin/offers/...`-Pfade im lokalen Pilot auch bei direktem Aufruf. Außerhalb `APP_ENV=local` + `TENANT_OFFER_READS=1` bleibt die bisherige Delegation erhalten. Bestehende scoped Status-/Kommentar-/Papierkorbpfade bleiben zugänglich. Dies ist keine Freigabe der alten Kalkulations-, Freigabe-, PDF-, Versand-, Kooperations-, Datei- oder Preisabfrageabläufe. Diese müssen jeweils vollständig umgestellt werden, bevor sie in die Positivliste aufgenommen werden. Weitere Modul-/Job-/Integrationspfade werden durch diese HTTP-Grenze nicht automatisch abgesichert.

Prüfungen: `tests/tenant_offer_workflow_mariadb_test.php`, `tests/tenant_offer_write_browser_test.js` (Playwright über lokale Laufzeit; eigene Fixture wird bereinigt), bestehende Formular-/Kontakt-/Typauswertungs-/XLSX-Regressionen und `router_declarative_permissions_test.php`. Browsertest erzwingt einen Auditfehler ausschließlich für seinen eigenen synthetischen Angebotstitel und prüft den Rollback. Lokale Webkopie aktualisiert; Migration 025 nur synthetisch installiert.

Offene Arbeit in diesem Auftrag: vollständige Baustein-/Kalkulationsquellen und deren Kindbezüge, vollständiges Kopieren/Versionieren inklusive Matrizen und Gruppenverweisen, Freigabezuordnung/Entscheidungen, unveränderliche mandantenbezogene PDF-Artefakte und Archive, mandanteneigene Versandkonfiguration samt Wiederholungs-/Fehlerbehandlung, öffentliche Links und Hintergrundjobs. PDF-Lesen darf keine automatische Bausteinergänzung auslösen. Keine Produktivbereitstellung oder operative GlobalMind-Freigabe.


### Ergänzung: Kopieren/Versionieren angeschlossen

Die bestehenden URLs `/admin/offers/duplicate` und `/admin/offers/create-version` verwenden lokal `TenantOfferCloneController`. GET zeigt ein signiertes Bestätigungsformular und legt nichts an; POST benötigt CSRF, richtigen Arbeitsmandanten, Quellobjekt-/Aktionsrecht und zusätzlich Anlagerecht. Die Kopie verbleibt im Quellmandanten. Kopieren erhält eine neue Nummer aus dessen Nummernkreis; Versionieren sperrt die eigene Versionsfamilie und setzt die nächste Versionsnummer. Fremde Familienbezüge, nicht freigegebene Vorlagen und fremde Kunden-/interne Kontakte werden abgewiesen.

`TenantOfferClone` und `TenantOfferCloneChildren` kopieren in einer Transaktion mit Workflowaudit: sichere Angebotskopfdaten, Kundenkontakte, interne Kontaktzuordnungen, Bausteine einschließlich Struktur-/Gruppenbezügen, Abschnitte/Positionen, gespeicherte Frachtzeilen, Matrizen/Zeilen/Zellen, Preisänderungen und Angebotsorte. Angebotslokale IDs werden auf neue IDs umgeschrieben; keine Matrixzelle verweist auf die ursprüngliche Angebotszeile. Freigaben, Versandstände, öffentliche Tokens und Dokumentarchive werden nicht als gültiger Zustand übernommen. Neuanlage beginnt als Entwurf. Wiederholte Bestätigungen werden abgewiesen. Für einen vollständig vorhandenen Datenbestand sind alle Kalkulationsvarianten weiterhin separat abzunehmen; die operative Kalkulationsbearbeitung bleibt noch gesperrt.

Der echte lokale Browsertest umfasst jetzt zusätzlich Duplizieren und Versionieren mit Abschnitt/Position und einer vollständigen Frachtmatrix. Er prüft die neuen Beziehungen über Joins, gleiche gespeicherte Preise, identischen Mandanten, Entwurfsstatus und Wiederholungsschutz. Legacy-Kopierregression bestanden. Direkte Serviceaufrufe für Anlage/Kopie benötigen im Pilot expliziten Mandantenkontext; der alte PDF-Anhang-/Mailversandservice wird dort auch außerhalb der Angebots-HTTP-Pfade abgewiesen.

**Noch offen im Gesamtauftrag:** vollständige Kalkulationsbearbeitung und sämtliche Abhängigkeiten, Freigaben, PDF-Erzeugung/-Archive, Versand einschließlich Jobs/öffentlicher Links sowie weitere nicht angeschlossene Exporte. Typauswertungen und deren zwei XLSX-Exporte sind angeschlossen. Alte Listenfilter können weiterhin eigenständige zusätzliche Module betreffen; keine pauschale Produktivfreigabe.


## 22.09.2026 – Mandantenbezogene Freigabeentscheidungen als Dienst vorbereitet

`TenantOfferApproval` speichert Anforderungen und Entscheidungen mit explizitem Benutzer-/Mandanten-/Angebotsbezug. Konfigurierbare Einzelaktionen und Objektumfang gelten auch für zugeordnete Entscheider; keine Rollenfestverdrahtung und kein Administrator-Override. Auswählbar sind nur aktive interne Mandantenkontakte mit expliziter Verknüpfung zu einem aktiven Mitglied, das mindestens eine Entscheidungsaktion am Angebot ausführen darf. Bei jeder Entscheidung werden das tatsächlich ausgeführte Aktionsrecht, Mitgliedschaft, Kontaktfreigabe und offene Zuordnung erneut geprüft. Namen-/E-Mail-Übereinstimmungen begründen keine Zuständigkeit.

Modi `all` und `any`, Teilentscheidungen, Ablehnung und Abschluss verbleibender Zuständigkeiten sind umgesetzt. Versandte/abgeschlossene Angebote lassen keine neue Anforderung zu. Fingerprint über Angebotszeile und Freigabezeilen, einmaliger Auftragsschlüssel, SERIALIZABLE-Transaktion und vollständige Vorher-/Nachher-Protokollierung sichern Konflikte und Rollback ab. Frühere Runden bleiben im Workflowprotokoll erhalten. Keine Schemaänderung; verwendet Migration 025 und das vorhandene Freigabeschema, ohne Laufzeit-DDL.

**Noch keine Freigabeoberfläche angeschlossen:** Der Dienst erzeugt weder PDF-Archiv noch Benachrichtigungen und wird noch nicht über HTTP angeboten. Die bestehenden Freigaberouten bleiben im Pilot gesperrt. Zusätzlich weist `OfferApprovalActionService` indirekte Altaufrufe im Pilot vor Schema-/Versandänderungen ab. Vor Öffnung der Oberfläche müssen mandantenbezogene, unveränderliche PDF-Artefakte, dauerhafte Benachrichtigungsaufträge sowie signierte HTTP-Formulare und die zulässige Kontakt-Livesuche angeschlossen werden. Auch Kalkulationsbearbeitung, weitere PDF-/Versand-/Integrationswege bleiben im Gesamtauftrag offen. Kein Deployment und keine Aktivierung weiterer Mandanten.

Prüfungen bestanden: `tenant_offer_workflow_mariadb_test.php` einschließlich `support/tenant_offer_approval_cases.php` (isolierte synthetische Wegwerfdatenbank; all/any, Fremdmandanten, fehlende Benutzerzuordnung, Rechte-/Mitgliedschafts-/Kontaktentzug, fehlende Zuständigkeit, Konflikte/Wiederholung und erzwungener Auditfehler mit vollständigem Rollback); `offer_approval_workflow_service_test.php` einschließlich indirekter Altaufrufsperre; deklarative Routenprüfung (685 Routen) und PHP-Syntax. Die fehlende Kennzeichnungsdatei des laufenden lokalen Testservers wurde erst nach Prüfung von Benutzerbesitz, exaktem temporärem Datenpfad, Socket-only-Betrieb und deaktivierten Events wiederhergestellt. Die Webkopie wurde in diesem Schritt nicht aktualisiert.


## 22.09.2026 – Angebots-PDF-Archiv mandantenbezogen lesend angeschlossen

`TenantOfferArchive` prüft aktiven Benutzer, Mandantenmitgliedschaft, Arbeitsfreigabe, Angebotsumfang und die getrennten konfigurierbaren Aktionen `archives.view` beziehungsweise `archives.download`. Archivzeilen werden ausschließlich über das geprüfte Angebot gelesen; ausgeblendete Angebote sowie fremde Dokument-/Angebotskombinationen werden abgewiesen. Keine pauschale Zuordnung anhand der Firmenauswahl. Die Liste zeigt nur als unveränderlich gekennzeichnete PDF-Archive und gibt keine Dateipfade aus.

Download verlangt eine vorhandene SHA-256-Prüfsumme, übereinstimmende Dateigröße (maximal 64 MiB) und PDF-Kennung. Der zugelassene bestehende Pfad lautet `storage/offer_pdf_archive/YYYY/MM/<offer_id>/<datei>.pdf`; fremde Angebotsverzeichnisse, Traversal und symbolische Links werden abgewiesen. Fehlende/abweichende Metadaten erfordern eine gesonderte Bestandsprüfung, sie werden nicht automatisch repariert. Nach erfolgreicher Prüfung wird der Download gemeinsam mit der aktuellen Zugriffsprüfung transaktional protokolliert. Bei Auditfehlern werden keine Bytes ausgegeben. Sichere Downloadnamen, `no-store` und `nosniff` im Controller.

`TenantOfferArchiveController` bedient die bestehenden deklarativen Pfade `/admin/offers/pdf-archives` und `/admin/offers/pdf-archive-download`; der Download enthält explizit `offer_id`, Dokument-`id` und `tenant`. Der Pilot erlaubt diese beiden Pfade jetzt. Einstieg „PDF-Archiv“ in der Angebotsansicht nur mit Archivleserecht; Download-Schaltfläche nur mit Downloadrecht. Eigene View mit vorhandenen UI-Komponenten und responsiver Tabelle. Außerhalb des Piloten bleiben die bisherigen Controllerabläufe erhalten. Indirekte alte Archiv-Lese-/Schreib-/Downloadaufrufe werden im Pilot vor Dateizugriffen gesperrt, auch bei übergebenen PDF-Bytes.

**Abgrenzung:** Dies schließt vorhandene Archive lesend an. Neue PDF-Erzeugung, neue Archivstände, Freigabeoberfläche und Versand sind weiterhin offen. Vorhandene PDFs behalten ihr historisches Erscheinungsbild; sie werden nicht mit aktuellem Mandantendesign neu erzeugt. Globale Renderer-/Design-/Katalogzugriffe und schreibende PDF-Vorbereitung müssen für neue PDFs noch ersetzt werden. Keine Migration, keine Produktivbereitstellung. Die temporäre Webkopie hat derzeit keine `ready.json`; sie wurde in diesem Schritt nicht neu aufgebaut oder aktualisiert. Der neue Einstieg ist deshalb noch nicht in einer laufenden lokalen Weboberfläche verifiziert.

Geprüft: synthetischer MariaDB-Workflowtest mit `support/tenant_offer_archive_cases.php` (Fremdmandant/-angebot, verstecktes Angebot, fehlende Unveränderlichkeit, getrennte Rechte, Pfad-/Symlink-/Prüfsummenfehler, Audit-Rollback), neue Archiv-View-Regression (Maskierung, Links, Downloadrecht, Leerzustand), bestehende Detailansicht, Legacy-Archivregression einschließlich Pilotsperren, deklarative Routen (685), strenger Design-System-Audit und PHP-Syntax. Synthetische Dateien und Wegwerfdatenbank werden bereinigt.


## 22.09.2026 – Lokalen Testbestand wiederaufgebaut und PDF-Designbezug vorbereitet

Die vorhandene temporäre Webdatenbank war unvollständig (nur noch 46 sichtbare Tabellen; `ready.json` und `ACCESS.txt` fehlten). Ihre Konfiguration wurde unter `/private/tmp/weconnect-web-<UID>/recovery-20260922-080342/` gesichert. Eine neue synthetische Webdatenbank wurde mit `prepare-web-database.php` angelegt, anschließend wurden die 25 Mandantenmigrationen und die vorhandenen Wenzel-Testkonfigurationen für Rollen, Arbeitsbereich, Design, Mail/Nummernkreise, Status, Kommentare, Papierkorb und Leads eingerichtet. Keine alten Produktivdaten importiert; die alte Testdatenbank wurde nicht gelöscht. Wenzel bleibt der einzige operative Testmandant. Zugangsdaten der neuen Testinstanz stehen ausschließlich in der privaten `ACCESS.txt`; bestehende lokale Anmeldungen können eine Neuanmeldung benötigen.

Reproduzierbarkeitskorrektur in `prepare-tenant-offer-pilot.php`: Bei Neuinstallation läuft Migration 024 vor der Zuordnung der synthetischen Kunden. Deshalb werden fehlende Kunden-Mandantenbeziehungen nun innerhalb derselben Seed-Transaktion vor der Angebotszuordnung angelegt. Bestehende Beziehungen werden nicht überschrieben; Fremdschlüssel bleiben aktiviert. Die Einrichtung wurde auf der frischen Testdatenbank erfolgreich ausgeführt. Produktivmigrationen und deren Prüfsummen wurden nicht verändert.

Die zuletzt entwickelte Archivoberfläche ist jetzt in der lokalen Webkopie vorhanden und über „PDF-Archiv“ beim synthetischen Beispielangebot erreichbar. Neuer `tenant_offer_archive_browser_test.js`: echte lokale Anmeldung, Detail-Einstieg, Leerzustand bei 1440/390 px, kein horizontaler Überlauf, fremder/fehlender Kontext, nicht vorhandenes Dokument und weiterhin gesperrte neue PDF-Erzeugung. Erfolgreich mit installiertem Chrome (`PLAYWRIGHT_CHANNEL=chrome NODE_PATH=/private/tmp/weconnect-ui-tests/node_modules node tests/tenant_offer_archive_browser_test.js`). Mobile Darstellung zusätzlich visuell geprüft. Kein Archivbeispiel mit Kundendaten angelegt.

`TenantOfferPdfDesign` stellt einen ausdrücklich mandantenbezogenen Designstand für eine berechtigte PDF-Aktion am Angebot bereit. Gemeinsames Grunddesign und eigenes Profil werden in einer Abfrage mit Revisionen gelesen, gemäß bestehendem Designkatalog validiert und zusammen mit Mandantenkennung und SHA-256-Fingerabdruck zurückgegeben. Absichtlich leere Werte bleiben leer. Kein Zugriff auf globale `offer_settings`/`design_settings`, keine implizite Übernahme vom Wenzel-Profil und keine Design-Administrationsrechte für reine PDF-Nutzung erforderlich. Fehlendes Grund-/Mandantenprofil und nicht zulässige externe Logos werden abgewiesen.

**Noch nicht abgeschlossen:** Der Designstand ist als Dienst vorbereitet, noch nicht an den vollständigen Angebotsrenderer angeschlossen. Neue Angebots-PDFs, deren Archivierung, Freigabeoberfläche und Versand bleiben gesperrt. Die Prüfung der reinen PDF-Datenaufbereitung und aller Baustein-/Tarif-/Dateireferenzen steht weiter aus. MariaDB-Regressionssuite einschließlich neuer `support/tenant_offer_pdf_design_cases.php` besteht (zwei Mandanten, getrennte Rechte, explizite Vererbung, Leerwerte, Revisionen, fehlende Profile, externe Logos). Routenprüfung und PHP-Syntax bestehen. Keine Produktivbereitstellung.


## 22.09.2026 – Kalkulationsänderungen in Angebots-Standprüfung einbezogen

`TenantOfferContentSnapshot` liest Angebotszeile, Kontaktzuordnungen, Freigabezeilen, Abschnitte/Positionen, Bausteine, Frachtzeilen, Matrizen samt Zeilen/Zellen, Preisanpassungen und Angebotsorte in stabiler Reihenfolge. Eigenständige Aufrufe verwenden eine wiederholbar lesbare Read-only-Transaktion; innerhalb eines Schreibworkflows bleibt dessen Transaktion unangetastet. Der Dienst ist ein interner Leser für bereits autorisierte Abläufe, kein neuer öffentlicher Datenendpunkt. Fehlende optionale Tabellen werden im Stand explizit als fehlend erfasst. Er ruft weder PDF-Renderer noch automatische Bausteinergänzungen auf und verändert keine Angebotsdaten.

`TenantOfferWriter::version` und `TenantOfferApproval` verwenden diesen Inhaltsstand. Damit führen auch reine Baustein-/Matrixzellenänderungen zu einem Konflikt bei veralteten Bearbeitungs-, Kopier-/Versionierungsbestätigungen oder Freigabeentscheidungen. Bisher konnten solche Änderungen ohne Änderung der Angebotsgrundzeile unbemerkt bleiben. Der Fingerabdruck umfasst gespeicherte Angebotsinhalte, noch keine vollständige Ausgabeauflösung aller externen Katalog-, Datei- und Designabhängigkeiten.

Beim Kopieren prüft `TenantOfferCloneChildren` nun auch die alten JSON-Felder `freight_matrix_id` und `matrix_id`, die im bestehenden PDF-Ablauf Tarifkatalog-IDs bezeichnen, gegen Mandanteneigentum/ausdrückliche Freigabe. Beschädigtes oder nicht objekt-/arrayförmiges Baustein-JSON wird abgewiesen und nicht unverändert weitergetragen. Die gesamte Kopie bleibt transaktional.

Prüfungen bestanden: MariaDB-Workflowregression mit neuer `support/tenant_offer_snapshot_cases.php` (Baustein-/Zelländerungen ohne Grunddatenänderung, Ausschluss fremder Matrizen, keine Schreibwirkung, Transaktionsbesitz, veraltete Freigabe, nicht freigegebene Tarif-Aliasreferenzen, beschädigtes JSON); echter lokaler Browser für Anlage/Bearbeitung/Kopie/Version/Export einschließlich Änderung einer Matrixzelle zwischen Bestätigung und POST (409); Legacy-Kopie und Freigabe, deklarative Routen und Syntax. Die Browserfixture legt jetzt eine eigene ausdrücklich Wenzel zugeordnete Firmenkonfiguration an und entfernt sie wieder, statt einen früheren Testbestand vorauszusetzen. Optional `PLAYWRIGHT_CHANNEL=chrome` für vorhandenes Chrome. Lokale Webkopie aktualisiert.

**Offen:** Dies ist ein Schritt zur reinen PDF-Datenaufbereitung und zugleich eine Korrektur bestehender Schreib-/Freigabeprüfungen. Vollständige mandantenbezogene Renderer-Datenauflösung, neue PDF-Erzeugung/Archivierung, Freigabeoberfläche und Versand bleiben gesperrt. Kein Produktivdeployment und keine neue Migration.


## 22.09.2026 – Zusammengesetzte Kalkulationsbezüge und PDF-Eingangsdaten geprüft

`TenantOfferCalculationAccess` prüft gespeicherte Kalkulationsbezüge vor dem Kopieren und bei der neuen PDF-Datenvorbereitung. Baustein-/Abschnitts-/Matrix-/Zeilenreferenzen müssen im selben Angebot liegen; explizite abweichende Mandantenzuordnungen werden abgewiesen. Eine Matrixzelle darf keine Zeile einer anderen Matrix verwenden, auch wenn beide Matrizen zum selben Angebot gehören. Bei verknüpfter Frachtzeile müssen die Bausteine zusammenpassen. Zonen und Preiszeilen müssen zum ausgewählten Ursprungstarif gehören; bloße Freigabe beider Tarife reicht nicht. Verschachtelte JSON-Bezüge, ältere Tarif-Aliase und bekannte Kindbausteinlisten werden geprüft. Mandanteneigentum beziehungsweise ausdrückliche Ressourcenfreigaben werden aktuell ausgewertet.

`TenantOfferClone` ruft diese Prüfung innerhalb seiner Schreibtransaktion vor dem Anlegen der Kopie auf. Damit werden inkonsistente Quellbezüge nicht in neue Angebote übernommen. Neue `TenantOfferPdfPreparation::capture` verbindet Angebots-Aktions-/Objektrecht, gespeicherten Inhaltsstand, bekannte Kalkulationsbezüge und validiertes Mandantendesign in einer gemeinsamen schreibgeschützten, wiederholbar lesbaren Transaktion. Zusätzlich prüft sie freigegebene Firmenkonfiguration/Vorlage, interne Kontaktzuordnungen sowie Haupt-/weitere Kundenkontakte und Empfängeradresse gegen den Angebotskunden. Fehlende Inhalts-Tabellen werden für diese Vorbereitung abgewiesen. Kein Aufruf des alten PDF-Renderers, keine automatischen Kontaktbausteine, kein Datei-/Netzzugriff und kein Versand. Der zurückgegebene Stand ist intern und enthält einen Fingerabdruck; er ist kein öffentlicher PDF-/JSON-Endpunkt.

Prüfungen bestanden: `tenant_offer_workflow_mariadb_test.php` mit `support/tenant_offer_calculation_cases.php` (fremde Angebotsbestandteile, Zeile einer anderen Matrix im gleichen Angebot, zum Tarif unpassende Zone/Preiszeile, abweichende Mandantenzuordnung, ausdrückliche Ressourcenfreigabe und Entzug); lokale Browserregression für Anlage/Bearbeitung/Kopie/Version und Export. Die zugehörige synthetische Fixture ruft die PDF-Vorbereitung auf und prüft unveränderten Inhaltsfingerabdruck sowie geschlossene Transaktion; zusätzliche Fälle für Fremdmandant, entzogene interne Kontaktfreigabe und fremden Kundenhauptkontakt werden abgewiesen und zurückgesetzt. Bestehende Legacy-Kopie, Routen und PHP-Syntax geprüft. Webkopie aktualisiert, keine Migration oder Produktivbereitstellung.

**Weiterhin offen:** Diese Eingangsdaten sind noch nicht an einen vollständigen mandantenbezogenen PDF-Renderer angeschlossen. Die Auflösung aller Bibliotheksinhalte, abgeleiteten Kontakte, JSON-Spezialfelder und Dateianhänge/Logos/Briefpapiere sowie deren Standbindung muss ergänzt werden. Die Prüfung bekannter gespeicherter Bezüge ist keine Freigabe des alten Renderers. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt. Bestehende Archivlesewege bleiben unverändert verfügbar.


## 22.09.2026 – Empfänger- und Kontaktwerte im vorbereiteten PDF-Stand

`TenantOfferPdfParties` ergänzt die interne PDF-Vorbereitung um konkrete Ausgabedaten: gemeinsame Kundenadresse, gegebenenfalls ausdrücklich ausgewählte Niederlassungsadresse, ausgewählte Kundenkontakte, ausdrücklich zugeordnete aktive interne Mandantenkontakte und freigegebene Firmen-/Absenderangaben. Der Aufruf benötigt die bestehende Snapshot-Transaktion; `TenantOfferPdfPreparation` übernimmt die Autorisierung und bindet die aufgelösten Werte in den Fingerabdruck ein. Eine spätere Kontaktänderung verändert damit den neuen PDF-Stand; ein bereits zurückgegebener Stand bleibt unverändert.

Die Auswahl ist feldweise begrenzt. Interne Kundennotizen, Dateipfade und globale Kontakt-/Mailbox-Standards werden nicht in diese Ausgabeprojektion übernommen. Nicht zugeordnete Personen bleiben ausgeschlossen, auch wenn sie für den Mandanten grundsätzlich zulässig sind. Sichtbarkeits- und Rolleneinstellungen verbleiben in den gespeicherten Zuordnungen; deren endgültige Umsetzung im Renderer ist damit noch nicht vorweggenommen. Eine gewählte Empfängeradresse muss wie im bisherigen Angebotsablauf eine Niederlassung des Angebotskunden sein; unpassende Adressen führen zu einem Fehler statt zum stillen Rückfall auf die Hauptadresse. Erforderliche Stammdatenspalten werden geprüft; optionale Anzeigeangaben bleiben optional.

Geprüft im lokalen Browser-/Fixtureablauf: unveränderter Angebotsinhalt bei Vorbereitung, geänderte Kontakt-E-Mail verändert den PDF-Fingerabdruck, alter Stand bleibt erhalten, unzugeordneter interner Kontakt wird ausgeschlossen, Niederlassung wird korrekt aufgelöst und Rechnungsadresse an ihrer Stelle abgewiesen. Bestehende Fälle für Kontaktfreigabeentzug/fremden Kundenkontakt sowie Anlage/Bearbeitung/Kopie/Version/Export bestehen weiterhin. Teständerungen werden zurückgesetzt. PHP-Syntax und deklarative Routenprüfung bestehen. Webkopie aktualisiert; keine Migration und kein Produktivdeployment.

**Offen:** Diese Daten sind für den neuen Renderer vorbereitet, werden noch nicht als neue Angebots-PDF ausgegeben. Bibliotheks-/Tarifinhalte, abgeleitete Kontaktrollen, Dateianhänge/Briefpapier und deren vollständige Standbindung sowie Renderer, Archivschreiben, Freigabeoberfläche und Versand bleiben umzusetzen.


## 22.09.2026 – Referenzierte PDF-Katalogstände erfasst

`TenantOfferPdfCatalogs` ergänzt die interne PDF-Vorbereitung um referenzierte Angebotsvorlagen, Bausteinbibliothekszeilen, automatisch zugeordnete Textvorlagen, Tarife und Zonenmodelle. Bekannte Bezüge werden auch aus verschachtelten JSON-Daten und Bibliotheksvorgaben verfolgt. Für jeden Katalogeintrag wird Eigentum oder ausdrückliche Mandantenfreigabe separat geprüft; eine freigegebene Vorlage erteilt keine automatische Freigabe für ihre abhängigen Tarife. Herkunfts-Zonen/-Preiszeilen ohne direkt gespeicherte Tarif-ID werden über ihren tatsächlichen Katalogparent aufgelöst.

Tarifzonen, Tarifpreiszeilen und Preise werden ausschließlich für verwendete Tarife gespeichert. Jede Preiszeile muss auf eine Zone und Preiszeile desselben Tarifs verweisen. Alle erfassten Werte fließen in den Fingerabdruck von `TenantOfferPdfPreparation` ein. Nicht referenzierte Tarife bleiben ausgeschlossen. Wiederholte beziehungsweise zyklische bekannte Referenzen werden nur einmal geladen. Schutzgrenzen: höchstens 2.048 referenzierte Katalogobjekte und 50.000 Zeilen je Tarif-Kindtabelle; Überschreitung führt zu einem Fehler, nicht zu einer gekürzten Ausgabe. Beschädigte JSON-Daten werden abgewiesen. Ausschließlich lesend innerhalb der bestehenden Snapshot-Transaktion; keine Katalogänderung und kein Datei-/Netzzugriff.

Tests: `tenant_offer_workflow_mariadb_test.php` mit neuer `support/tenant_offer_pdf_catalog_cases.php` prüft abhängige Ressourcen, Ausschluss unbenutzter Tarife, konkrete Preisänderungen bei unverändertem früherem Stand, indirekte Preiszeilenherkunft, Freigabeentzug, fremde Preis-/Zonenbezüge, beschädigtes JSON und Referenzzyklen. Lokaler Angebots-Browserablauf einschließlich PDF-Vorbereitung, Routenprüfung und PHP-Syntax geprüft. Webkopie aktualisiert. Keine Migration oder Produktivbereitstellung.

**Offen:** Dies erfasst bekannte Katalogbezüge, ersetzt noch nicht die vollständige Renderer-Datenauflösung. Weitere fachliche Kataloge/Gruppierungen, Anhänge/Briefpapier, abgeleitete Kontakte und die Ausgabe ohne globale Laufzeitabfragen müssen weiter angeschlossen werden. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt.


## 22.09.2026 – Briefpapier und Designlogo als PDF-Dateistand erfasst

`TenantOfferPdfAssets` ergänzt die interne PDF-Vorbereitung um den konkreten Inhalt des Firmenbriefpapiers und des selbstenthaltenen Mandantendesign-Logos. Die Dateiwerte (MIME-Angabe, Größe, SHA-256 und Base64-Inhalt) fließen in den gemeinsamen Fingerabdruck ein; der spätere Renderer soll diese Bytes verwenden und nicht erneut einen veränderlichen Pfad laden. Absolute Dateipfade werden nicht im Ergebnis ausgegeben. Das Designlogo wird erneut gemäß bestehendem Designkatalog validiert, einschließlich der Regeln für selbstenthaltene SVGs.

Briefpapier benötigt eine für den Mandanten eigene oder ausdrücklich freigegebene Firmenkonfiguration und den vorhandenen Uploadpfad `storage/offer-company-letterheads/company-<company_id>-offer-<YYYYMMDDHHMMSS>.pdf`. Kein Rückfall auf globale Branding-Dateien. Ein leerer konfigurierter Pfad ergibt kein Briefpapier; ein nicht leerer, aber unzulässiger/fehlender Pfad führt zu einem Fehler. URLs, absolute/fremde Pfade, Traversal und Symlinks in Pfadkomponenten werden abgewiesen. Es werden nur reguläre Dateien bis 20 MiB gelesen; Dateiidentität und Größe werden vor/nach dem Öffnen beziehungsweise Lesen geprüft. Die PDF-Kennung ist erforderlich. **Die Importierbarkeit und vollständige PDF-Struktur müssen weiterhin vom späteren Renderer geprüft werden**; die synthetischen Byte-Fixtures sind ausdrücklich keine visuellen PDF-Abnahmedokumente.

Prüfungen bestanden: MariaDB-Workflowtest mit neuer `support/tenant_offer_pdf_asset_cases.php` (eigene/fremde Firmenbezüge, ausdrückliche Freigabe/Entzug, Dateiaustausch und unveränderter alter Stand, Inline-Logo, fehlendes Briefpapier ohne Fallback, URL-/Pfad-/Symlink-/fehlende-/ungültige-/übergroße Dateien); lokaler Browserablauf einschließlich PDF-Vorbereitung, Routenprüfung und Syntax. Temporäre Testdateien und Wegwerfdatenbank werden entfernt. Webkopie aktualisiert, keine Migration und keine Produktivbereitstellung.

**Offen:** Dateiressourcen aus Kundenlogos, Kontaktfotos/-signaturen, weiteren Branding-Schlüsseln, Anhängen und Lageplänen sind damit noch nicht vollständig zugeordnet. Auch weitere Renderer-Kataloge und Ausgabeoptionen sind weiter anzuschließen. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt. Der bestehende Archivdownload wird nicht verändert.


## 22.09.2026 – Kundenlogos und Kontaktbilder im PDF-Dateistand

`TenantOfferPdfImages` bindet das gespeicherte Logo des Angebotskunden sowie Fotos und SVG-Signaturen ausdrücklich zugeordneter interner Kontakte in die bestehende PDF-Vorbereitung ein. Kundenbeziehung, Mandantenbezug und aktive Kontaktfreigabe werden geprüft. Es werden keine weiteren Personen aus globalen Kontaktlisten ergänzt. Die späteren Anzeige-/Signaturrollen bleiben gesonderte Rendererregeln; das Erfassen eines Bildes ist keine Freigabe, es im Kunden-PDF anzuzeigen.

Akzeptiert werden die bestehenden Uploadkonventionen unter `storage/customers/logos`, `storage/contacts/photo` und `storage/contacts/signature`. Anders abgelegte Altdateien benötigen eine gesonderte Zuordnung/Übernahme; keine Suche in globalen Ersatzverzeichnissen. `TenantOfferAssetFile` übernimmt die bereits getesteten Prüfungen auf relativen Pfad, reguläre Datei, Symlinks, Dateiidentität und Größe nun gemeinsam für Briefpapier und Bilder. Bilder maximal 5 MiB; Rasterformate PNG/JPEG/WebP müssen zu Endung, MIME-Erkennung und Bildkennung passen und dürfen höchstens 4096 × 4096 Pixel aufweisen. SVG-Inhalte werden bereinigt; verbleibende externe Ressourcenverweise führen zum Abbruch. Die Ausgabe enthält geprüfte Bytes als Base64, MIME-Angabe, Größe, Inhalts- und Quellprüfsumme, keine Dateipfade. Die Werte sind Bestandteil des PDF-Fingerabdrucks.

Regressionsfälle in `support/tenant_offer_pdf_image_cases.php`: Kundenlogo/Foto/Signatur, Ausschluss nicht zugeordneter Kontakte, fehlende Kundenbeziehung, Kontaktfreigabeentzug, falsche Dateiendung, Symlink, externe SVG-Referenz und geänderte Signaturbytes. Die gesamte synthetische MariaDB-Workflowprüfung sowie der lokale Browserablauf einschließlich PDF-Vorbereitung bestehen. PHP-Syntax und deklarative Routen geprüft; Webkopie aktualisiert. Keine Migration und keine Produktivbereitstellung.

**Offen:** Anhänge/Lagepläne, weitere fachliche Renderer-Abhängigkeiten sowie die vollständige Ausgabe anhand des vorbereiteten Standes. Neue PDF-Erzeugung, Archivschreiben, Freigabeoberfläche und Versand bleiben gesperrt. Keine visuelle PDF-Abnahme in diesem Schritt; geprüft wurden Dateidaten und Zugriffsgrenzen.

## 22.09.2026 – Gemeldete Mandantenlücken in Lookups und Potenzialfeldern

`LeadLookupController::contactSearch()` und `customerContext()` verlangen im lokalen Mandantenmodus den gültigen Arbeitsmandanten. Kontaktsuchen (auch ohne Kunden-ID) und Adressen setzen eine nutzbare Kundenbeziehung voraus; gesperrte/archivierte Beziehungen sind ausgeschlossen. `TenantLeadLookupScope` begrenzt die Angebotsauswahl zusätzlich auf `OfferReadFilter` einschließlich Aktionsrecht, eigener/zugeordneter Angebote und Papierkorb-Ausschluss. Die bisherigen ergänzenden Wenzel-Adressen werden nur mit nutzbarer Beziehung des Arbeitsmandanten angeboten. Fehlender/falscher Arbeitsmandant: 403; nicht verfügbarer Kundenkontext: 404 ohne Daten.

`TenantCustomerSearch` verlangt die Beziehung jetzt standardmäßig, auch beim Laden einer Auswahl anhand ihrer ID. Damit sind alle vier operativen Aufrufer eingeschränkt. Gemeinsame Kundenidentitäten bleiben im Datenmodell erhalten; der explizite interne Modus `requireRelation=false` bleibt möglich, wird von diesen Aufrufern jedoch nicht verwendet. Der frühere Suchstandard einschließlich blockierter bzw. nicht zugeordneter Kunden ist hiermit abgelöst.

`OfferSalesPotentialAccess` sperrt Vertriebspotenzial im Mandantenmodus zentral für Formularanzeige und Verarbeitung manipulierter POSTs, entsprechend der vorhandenen Listen- und separaten Bearbeitungssperre. Bestehende Werte werden bei normalen Bearbeitungen ohne Potenzialfelder nicht gelöscht. Eine spätere Freigabe braucht eine eigene Mandanten-Aktionsberechtigung; globale Rollenrechte reichen derzeit nicht. Der bisherige Nicht-Mandantenmodus bleibt erhalten.

**Statistikmeldung nicht bestätigt:** Der Aufruf in `OfferTypeStatisticsController::tenantAccess()` ist eine Zugangsprüfung. `OfferTypeStatisticsService::options()` und `classifiedOffers()` wenden den Scope selbst an; Bericht, Detail, Jahrestrend und beide XLSX-Ausgaben verwenden diese Abfragen. Keine spekulative Änderung am Statistikcontroller.

Regression: `php tests/tenant_lookup_reporting_mariadb_test.php` prüft echte Controller/SQL und Inhalte beider XLSX-Dateien mit zwei Mandanten, gemeinsamem Kunden, eigenen/zugeordneten/fremden/versteckten Angeboten, Kontaktsuche, falschem/fehlendem Workspace, gesperrter Beziehung und Rechteentzug. Der Test ersetzt nur den Login-Einstieg durch eine authentifizierte Fixture; globale Berechtigungen und Mandantengrenzen bleiben real. `php tests/tenant_customer_relations_mariadb_test.php` prüft Suchtext und direkte ID; `php tests/offer_sales_potential_test.php` prüft Anzeige, gefälschten POST, Werterhalt und Legacy-Berechtigung. Nur synthetische lokale Datenbanken; keine Migration und keine Produktivbereitstellung. Alle neuen Mandantengates hängen wie der bestehende Pilot an `APP_ENV=local` und `TENANT_OFFER_READS=1`; dies ist keine produktive Aktivierung der Mandantenfähigkeit.

## 22.09.2026 – Schalter, Login-Ablehnungen und Lookup-Antworten korrigiert

- Angebots-Lesecontroller verwendet `OfferReadMode` (`APP_ENV=local`, `TENANT_OFFER_READS=1`) statt des unabhängigen Administrationsschalters `TENANT_PERMISSION_UI`. Ein abgeschalteter Rechte-Editor blockiert somit nicht mehr die Angebotsanzeige; deaktivierter Lesepilot bleibt 404.
- Kundeninterne Notiz verlangt weiter `customers.view`, gültigen Arbeitsmandanten, nutzbare Kundenbeziehung und `action.offers.customer_note.view`; zusätzliche Anlage-/Bearbeitungsrechte sind für dieses Lesen nicht erforderlich. Andere Angebots-Lookups behalten ihre bisherigen Schreibrechte.
- Erwartete Login-Ablehnungen besitzen den Typ `TenantLoginDenied`. Passwort und 2FA zeigen HTTP 403 mit verständlicher Meldung; Gerätebestätigung liefert dieselbe Ablehnung als JSON statt technischer Fehlermeldung. Die bestehende Bereinigung authentifizierter und ausstehender Sessiondaten bleibt erhalten. `_direct_bootstrap.php` und der Frontcontroller erhalten keine neue Fachlogik.
- `BrowserTestAccessService::consume()` prüft die Mandantenfreigabe innerhalb der Transaktion vor `used_at`. Ablehnung rollt zurück und lässt den Token unbenutzt; IP-Bindung, Ablauf, Widerruf, aktives Konto und Einmaligkeit bleiben Voraussetzung. Der HTTP-Endpunkt zeigt die Freigabemeldung und protokolliert den Ablehnungsgrund.
- Adresskarte, Tender-Portal und interne Transportanfrage bilden fehlenden/falschen Arbeitsmandanten über `CustomerLookupResponse` auf 403 ab. JSON behält `items` beziehungsweise `data` als leere Liste; Seitenantworten enthalten eine HTML-escapte Meldung. Kein Rückfall auf globale Kundendaten, technische Fehler werden weitergereicht.
- Kundenansicht: Lead-Zähler liest `data-total`, Angebotszähler `data-offer-total` (ohne Ausschreibungen). Damit stimmen Gesamtzahlen auch bei nur teilweise geladenen Zeilen. Angebots- und Gültigkeitsdatum nutzen auf Desktop und Mobil einheitlich `TT.MM.JJJJ`.

Validierung: `php tests/tenant_lookup_reporting_mariadb_test.php` mit neuen Fällen in `support/tenant_access_regression_cases.php` prüft unabhängige Flags, Notizlesen ohne Schreibrechte, fremde Kunden/fehlendes Notizrecht, alle drei JSON-Lookups, HTML-Escaping und nicht verschluckte technische Fehler sowie Token-Ablehnung ohne Verbrauch, anschließende zulässige Nutzung und Replay/IP-Abweisung. `python3 tests/tenant_login_http_test.py` fordert jetzt ausdrücklich 403 mit Freigabemeldung und bestätigt den erfolgreichen Login nach Wiederherstellung der Testmitgliedschaft. `node tests/customer_counter_offer_dates_test.js` führt die tatsächlichen Filter-Skripte mit unterschiedlichen geladenen/Gesamtzahlen aus und prüft das gerenderte Datumsformat. Bestehende Customer-Livesearch-, Microsoft-2FA-, 2FA-Rate-Limit- und deklarative Routentests (687) bestehen. PHP-Syntax geprüft. Kein Live-Microsoft- oder Hardware-WebAuthn-Anmeldevorgang; diese Integrationen wurden nicht extern ausgelöst.

Nur lokale synthetische Testinstallation aktualisiert. Keine Migration, Produktivbereitstellung oder Mandantenaktivierung.

Review-Nachtrag: Der direkte `id`-Zweig der internen Transport-Kundenauswahl las zunächst weiterhin globale Kundenkontakte. `InternalTransportRequestService::customer()` prüft nun ebenfalls Workspace und nutzbare Beziehung, einschließlich des Aufrufs bei Formularvalidierung. Nicht verfügbare Kunden ergeben 404; fehlender/falscher Workspace 403. Die Erfassungsseite behandelt diesen erwarteten Fehler ebenfalls. Regressionen umfassen direkte eigene/fremde Kunden-IDs und fehlenden/falschen Workspace; der bestehende `internal_transport_request_test.php` bestätigt den unveränderten Legacy-Ablauf. Keine weiteren konkreten Befunde im unabhängigen Review.

## 22.09.2026 – Mandantenkontext vereinheitlicht, Papierkorb-RBAC beibehalten

`TenantOfferController`, `TenantOfferTrashController`, `TenantOfferStatusController` und `TenantOfferCommentController` verwenden für den Mandanten-/Workspacebezug nun `TenantCustomerRelation::context()`. Die gemeinsame Methode unterstützt explizite URL-Mandanten sowie bereits signaturgeprüfte Formularmandanten und Workspace-Revisionen. Signierte Schreibbefehle übernehmen ihren Mandanten niemals aus der URL. Fehlender/unzulässiger Zugriff bleibt 403, ein abweichender zugänglicher Arbeitsmandant oder eine veraltete Formularrevision 409. Der unabhängige reine Lesepilot ohne Workspace-Oberfläche behält seine bisherige explizite Mitgliedschaftsprüfung; alle bisherigen Aufrufer nutzen weiterhin standardmäßig den aktuellen Workspace.

Die GET-Route `/admin/offers/trash` verlangt wieder ausdrücklich das globale `offers.view`. Zusätzlich bleiben die Mandantenrechte `view`/`trash.view`, Objektumfang und Wiederherstellungsrechte im Papierkorbservice bestehen. Globale und Mandantenrechte sind kumulativ; die Umstellung ersetzt den bisherigen RBAC-Schutz nicht.

Im Angebotsformular und im Writer wird `requireAction(create)` nur für Neuanlage separat aufgerufen. Bei Bearbeitung übernimmt `editable()` bereits Aktions-, Objekt- und Sperrprüfung. Der Writer prüft weiterhin innerhalb seiner serialisierbaren Transaktion und vor der Replay-Abfrage; die sicherheitsrelevante Wiederprüfung beim Speichern wurde nicht entfernt. Der Detailcontroller nutzt eine eigene Variable für den Statuskontext, damit die gemeinsame Workspace-Revision beim Signieren von Status-/Kommentar-/Papierkorbformularen erhalten bleibt.

Regressionen: `tenant_lookup_reporting_mariadb_test.php` prüft fehlende/ungültige/fremde URL-Mandanten, signierten Mandanten trotz abweichender URL, veraltete Workspace-Revision, fehlenden Workspace, separaten Lesepilot und widerrufene Mitgliedschaft. `router_declarative_permissions_test.php` verlangt `offers.view` am Papierkorb. Lokale HTTP-Tests für Status, Kommentar und Papierkorb prüfen die tatsächlichen signierten Formularabläufe; der Angebots-Browsertest prüft reguläre Anlage/Bearbeitung, Konflikte und Kopieren/Versionieren. Keine Migration und keine Produktivbereitstellung.

### 22.09.2026 – Regressionen der gemeinsamen Mandantenabfragen

Nach Änderungen an Routenfreigaben `php tests/tenant_route_policy_test.php` ausführen: Neue Angebotsrouten sind ohne explizites `tenantReady: true` im Mandantenpilot geschlossen. Eine Freigabe setzt einen bereits mandantengesicherten Controller/Service voraus. `php tests/tenant_batch_queries_test.php` prüft gebündelte Ressourcen-/Kundenabfragen und Tarifreferenzen einschließlich Rechteentzug. `php tests/tenant_customer_relations_mariadb_test.php` prüft außerdem die private Statusquelle der Kundenhierarchie. Für den Kunden-Browsertest kann wie beim Angebotstest `PLAYWRIGHT_CHANNEL=chrome` gesetzt werden. Tests verwenden ausschließlich synthetische lokale Daten; eine lokale Aktualisierung stellt nichts produktiv bereit.

## 22.09.2026 – Zugeordnete Lagepläne im Angebots-PDF-Datenstand

`TenantOfferPdfMaps` erfasst ausdrücklich über `offer_address_maps` zugeordnete Lagepläne innerhalb der bestehenden lesenden Snapshot-Transaktion. Angebotsaktionsrecht und Objektumfang werden geprüft; bei zugeordneten Plänen ist zusätzlich die konfigurierbare Dokumenten-Lesestufe erforderlich. Jeder Plan muss zum aktiven Mandanten und Angebotskunden gehören. Fehlende/fremde Beziehungen werden nicht stillschweigend ausgelassen. Keine neuen festen Rollenrechte.

Die gespeicherten Adresszeilen werden über die vorhandene Normalisierung validiert. Zulässig sind ausschließlich bestehende 48-stellige Hex-Dateinamen mit PNG-Endung unter `storage/customer_address_maps`; der gemeinsame Dateileser weist Traversal, Symlinks, fehlende und nicht reguläre Dateien ab. PNG-Kennung/Bildformat und maximal 4096 × 4096 Pixel werden geprüft. Grenzen: 100 zugeordnete Pläne, 10 MiB pro Bild, 40 MiB Bilddaten insgesamt; Überschreitung bricht ab statt zu kürzen. Der Datenstand enthält Titel, normalisierte Adresszeilen, geprüfte Bildbytes und SHA-256, keine Speicherpfade oder Bearbeitungsrohtexte. `TenantOfferPdfPreparation` bindet diese Daten in den gemeinsamen Fingerabdruck ein. Keine Kachel-/Netzzugriffe und keine globale Dateisuche.

Regression: `tests/support/tenant_offer_pdf_map_cases.php` im synthetischen MariaDB-Angebotsworkflow prüft Mandant/Kunde, Angebots- und Dokumentenrechteentzug, fehlende Zuordnung, manipulierte Dateinamen, ungültige JSON-/PNG-Daten, Symlinks und unveränderte frühere Datenstände. Die bestehende lokale Browserprüfung ruft die gesamte PDF-Vorbereitung mit auf.

Betriebsgrenze: Dies ergänzt die Eingabedaten, noch keine neue PDF-Ausgabe oder Archivierung. Renderer, weitere Anhänge/Abhängigkeiten, Freigabeoberfläche und Versand bleiben offen. Vorhandene historische Lagepläne benötigen eine eindeutige Mandantenzuordnung; keine automatische Freigabe über den gemeinsamen Kunden. Tabellen aus Migration 319 sowie die bestehende Mandantenzuordnung der Lagepläne werden vorausgesetzt. Keine neue Migration oder Produktivbereitstellung.

## 22.09.2026 – PDF-Seitenlayout aus dem Mandanten-Datenstand

`TenantOfferPdfLayout` erzeugt Schrift-/Überschriften-CSS, Kopftext und Fußzeile ausschließlich aus dem erfassten Design und Empfänger-/Angebotsstand. Keine Datenbank-, Uhrzeit-, Datei- oder globalen Einstellungsladevorgänge im Adapter. Mandant, Angebots-ID, Empfängerbezug, vollständiges Design und Angebotsdatum werden validiert. Ein leeres Datum bleibt leer; ein leerer Fußtext wird nicht durch globale Texte ersetzt. Platzhalter für Nummer, Kunde und Datum unterstützen deutsche/englische Namen und einfache/doppelte Klammern. Texte werden HTML-escaped; mPDF-Seitenzahlen bleiben erhalten. Die private Vorbereitung nimmt das Layout in ihren Fingerabdruck auf.

Die bestehende Styles-View gab bislang das aufgebaute CSS nicht aus. Sie gibt es jetzt aus; vorhandene Renderer erhalten dadurch ihr vorgesehenes Stylesheet. Die gemeinsame Fußzeilen-View akzeptiert die explizite Mandanten-Textfarbe, mit unverändertem Legacy-Standard bei alten Aufrufern. Die bestehenden Templates werden weiterverwendet.

Noch nicht mandantenkonfigurierbare Geometrie ist ausdrücklich als Rendererregel festgelegt: Seitenränder 15 mm links/rechts, 20 mm oben/unten; Matrix-Zellenabstand 2 mm, Signaturschrift entspricht der Grundschrift. Es gibt keinen Rückfall auf globale Layoutwerte. Weitere Blockdarstellung, abgeleitete Kontakte, Kalkulationstabellen und Signaturen müssen noch vom alten Renderer entkoppelt werden; dies aktiviert noch keine vollständige Angebots-PDF-Erzeugung, Archivierung oder Versandroute.

Prüfung: `tests/tenant_offer_pdf_layout_test.php` prüft zwei getrennte Designs, wiederholbar gleiche Ergebnisse, leere Werte, Escaping, Datum-/Mandanten-/Empfängerfehler und tatsächlich ausgegebenes CSS ohne Datenbank. Mit `TENANT_LAYOUT_TEST_PDF=/private/tmp/weconnect-tenant-layout-test.pdf` erzeugt der Test optional eine ausdrücklich synthetische zweiseitige mPDF-Datei; beide Seiten wurden mit Poppler gerendert und visuell geprüft (Schrift, Tabelle, Sonderzeichen, Kopf-/Fußzeile und Seitenzählung). Bestehende PDF-Dokument-/Renderer-/Generierungs-/Strukturtests bestehen. Keine neue Migration, kein Produktivdeployment; lokale Webkopie aktualisiert.

## 22.09.2026 – PDF-Deckblatt aus erfassten Empfängern und Kontakten

`TenantOfferPdfCover` verwendet die vorhandene Deckblatt-View mit ausdrücklich aufbereiteten Werten aus `TenantOfferPdfPreparation`. Empfänger/Niederlassung, Adresse, Hauptkontakt und weitere zugeordnete Kundenkontakte stammen aus dem geprüften Stand. Kontakte werden anhand ihrer ID dedupliziert; der Hauptkontakt steht zuerst. Interne Innendienst-/Kundenbetreuerkontakte erscheinen ausschließlich bei entsprechender expliziter Rollen- und PDF-Sichtbarkeitszuordnung (`show_on_pdf`, nur bei NULL/fehlendem Wert `show_on_offer`). Kein Rückfall auf Autoren, globale Kontaktlisten oder aktuelle Benutzer. Mehrere sichtbare Kontakte derselben Deckblattrolle werden deterministisch nach Sortierung, Name und ID auf einen Kontakt reduziert, entsprechend dem bisherigen einzelnen Rollenplatz.

Der Ländername wird innerhalb der Snapshot-Transaktion aus dem gemeinsamen Länderkatalog erfasst; ohne verfügbaren Namen bleibt der gespeicherte Ländercode erhalten. Der Renderer lädt diesen Katalog nicht erneut. Das Kundenlogo verwendet die bereits geprüften Bildbytes als Data-URI; Größe, MIME-Allowlist und Inhaltsprüfsumme werden abgeglichen. Keine Pfad-/Netzzugriffe im Deckblattadapter. Datum/Gültigkeit werden als TT.MM.JJJJ ausgegeben; fehlendes Datum bleibt leer, ungültiges Datum führt zum Abbruch. Explizite Datumswerte in der gemeinsamen View vermeiden den bisherigen Uhrzeit-Fallback für den neuen Pfad; alte Aufrufer bleiben kompatibel.

Die gemeinsame Standvalidierung liegt in `TenantOfferPdfLayout::assertStand()` und wird von beiden Adaptern genutzt. Das erzeugte `cover_html` gehört zum PDF-Fingerabdruck. Es enthält in diesem Schritt noch keine Einleitung oder Signatur und erzeugt allein keinen automatischen Seitenumbruch; die spätere Inhaltskomposition übernimmt diese Entscheidung.

Tests: `tenant_offer_pdf_cover_test.php` prüft Kontaktzuordnung und PDF-Sichtbarkeit einschließlich Legacy-Sichtbarkeitsfeld, Deduplizierung, Niederlassung, Logo-Bytes, Datum, Ländername, Escaping, fehlende/fremde Kontakte und ungültige Bildstände. Layout-, bestehende Dokument-/Generierungsrenderer- und PDF-Datenservice-Tests sowie die vollständige synthetische MariaDB-Angebotsworkflowprüfung bestehen. Eine synthetische Deckblatt-PDF wurde mit mPDF erzeugt, über Poppler gerendert und visuell geprüft.

Betrieb: lokale Webkopie aktualisiert, keine Migration oder Produktivbereitstellung. Die vollständige Angebotsausgabe mit Inhaltsbausteinen, Kalkulationstabellen, Einleitung/Signaturen und Archivierung bleibt offen. Der neue Adapter ist keine Freigabe alter PDF-/Versandrouten.

## 22.09.2026 – Gespeicherte Angebotsmatrizen ohne Live-Tarifzugriff rendern

`TenantOfferPdfMatrices::render()` verarbeitet den intern erfassten PDF-Datenstand und liefert pro gespeicherter Angebotsmatrix ihre ID, Bausteinzuordnung und HTML über die bestehende `OfferFreightPdfRenderer`-Darstellung. Preise, Zeilen und Zonen stammen ausschließlich aus `offer_freight_matrices`, `offer_freight_matrix_rows` und `offer_freight_matrix_cells` im Stand. Aktuelle Tarifpreise, globale Katalogbeschriftungen oder Legacy-Frachtzeilen werden nicht nachgeladen. Die Matrixdarstellung ist ein interner Adapter, noch keine vollständige PDF-Ausgaberoute und noch nicht in die Dokumentreihenfolge eingebaut.

Prüfungen: Angebots-/gegebenenfalls expliziter Mandantenbezug, Bausteinzuordnung, Zeilen-/Zellenbezüge, doppelte Zellen, Zonenbeschriftungen und Währung. Nullpreise sind sichtbar, negative Preise bleiben erhalten, fehlende Zellen ergeben einen Gedankenstrich; NULL/ungültige gespeicherte Preise werden abgewiesen. Leere Matrizen und widersprüchliche Währungen werden nicht stillschweigend ausgegeben. Deaktivierte Bausteine werden nicht gerendert. Kundenbezogene Grunddaten aus dem gespeicherten Baustein haben Vorrang vor den ergänzenden Matrixwerten; Dimensionen aus den gespeicherten Assistentenfeldern bleiben berücksichtigt. Die Währung steht ausdrücklich über der Tabelle.

`tests/tenant_offer_pdf_matrices_test.php` prüft die Ausgabe, Grunddatenvorrang, Escaping, Referenzfehler, Mandantenabweichung, beschädigtes JSON und vollständiges Schema. Ein PDO-Wächter bestätigt null Datenbankzugriffe; abweichende Katalogpreise ändern die Ausgabe nicht. Synthetische Matrix mit Nullpreis, negativem Preis und fehlender Zelle mit mPDF erzeugt, mit Poppler gerendert und visuell geprüft. Der vorhandene Fracht-PDF-Renderer bleibt unverändert.

Offen: fachliche Auswahl und Reihenfolge bei mehreren Matrixständen je Baustein, Legacy-Frachtzeilen, ergänzende erfasste PLZ-Beschriftungen sowie Inhaltsbausteine und vollständige Dokumentkomposition. Der Adapter gibt einzelne Matrizen zurück und trifft noch keine implizite Auswahl eines neuesten Standes. Keine neue Migration, keine operative PDF-/Versandfreigabe und keine Produktivbereitstellung.

## 22.09.2026 – Gespeicherte PDF-Matrizen eindeutig den Bausteinen zuordnen

`TenantOfferPdfMatrixSelection` und `TenantOfferPdfMatrices::renderForBlocks()` ergänzen den Matrixadapter um die Auswahl aus bereits erfassten Ständen. Der Aufrufer übergibt die Frachtbaustein-IDs ausdrücklich in der zuvor ermittelten Dokumentreihenfolge; der Adapter erhält diese Reihenfolge. Er berechnet noch keine neue globale Bausteinstruktur oder Nummerierung.

Auswahl entsprechend dem bisherigen gespeicherten Matrixpfad: direkte Bausteinzuordnung hat Vorrang, innerhalb der Kandidaten neuester `updated_at`-Stand, bei Gleichstand höchste ID. Nur ohne direkte Matrix wird eine unzugeordnete gespeicherte Angebotsmatrix anhand der im Baustein gespeicherten Tarifreferenz gewählt. Es gibt keinen Rückfall auf aktuelle Tarifpreise. Dieselbe unzugeordnete Matrix darf nicht implizit für mehrere Bausteine verwendet werden; eine solche Mehrdeutigkeit verlangt eine ausdrückliche Zuordnung. Fehlende Matrix, fremde/defekte Bezüge, doppelte Baustein-IDs oder ungültige Zeitstände führen zum Abbruch. Deaktivierte Bausteine bleiben ausgeschlossen. Eine fehlerhafte neueste Matrix wird nicht durch ältere Preise ersetzt.

Nur die Zeilen/Zellen der gewählten Matrizen werden an den bestehenden reinen Renderer übergeben. Eine effektive Legacy-Bausteinzuordnung gilt ausschließlich für den abgeleiteten Renderinput; weder Datenbank noch originaler Snapshot werden verändert. Der ursprüngliche Fingerabdruck wird nicht als Fingerabdruck der abgeleiteten Daten weitergereicht. Keine Live-Datenbankabfragen.

Regression in `tests/tenant_offer_pdf_matrices_test.php`: direkte/neueste Auswahl, ID-Gleichstandsregel, Aufruferreihenfolge mit zwei Bausteinen, ältere Zuordnung ohne Baustein-ID, Mehrdeutigkeit, doppelte/unbekannte IDs, deaktivierte Bausteine, unveränderter Quellstand und kein Rückfall bei ungültigen neueren Preisen. PDO-Wächter bestätigt null Abfragen.

Offen bleiben Ermittlung der vollständigen Bausteinstruktur aus dem Datenstand, Text-/Spezialbausteine, Legacy-Frachtzeilen und vollständige PDF-Komposition. Die Änderung öffnet keine HTTP-Route und erzeugt keine operativen PDF-Archive. Keine Migration oder Produktivbereitstellung.

## 22.09.2026 – Reine Bausteinstruktur und Nummerierung für den PDF-Stand

Die bestehende Hierarchie-/Sortierlogik aus `OfferStructureService` ist in `OfferStructureLayout` ausgelagert. Sie verwendet einen ausdrücklich übergebenen Regelsatz. Der bisherige Service delegiert an dieselbe Implementierung mit seinen bisherigen Regeln; keine zweite abweichende Hierarchielogik. `OfferBlockNumberingService::visibleNumbers()` akzeptiert diesen expliziten Strukturkontext. `OfferBlockDataService::structureChildData()` liest nur die benötigten Kindzuordnungen; die bislang indirekt ausgelöste Expansion von Lagerlogistikdaten und globalen Einstellungen entfällt bei der Strukturberechnung.

`TenantOfferPdfStructure` prüft den internen Angebotsstand, bereitet Bibliotheksmetadaten ausschließlich aus erfassten/freigegebenen Katalogzeilen auf und berechnet Einheiten, sichtbare Nummern, geordnete Bausteine und Frachtbaustein-IDs. Deaktivierte Bausteine werden ausgeschlossen. Fehlende/fremde Eltern-/Kindbezüge, doppelte IDs, beschädigtes JSON, fehlende Katalogdaten und aktive Bausteine ohne strukturelle Ausgabe führen zum Abbruch. Der bisherige technische Zahlungsbedingungenbaustein bleibt entsprechend der bestehenden Fachregel unsichtbar.

`TenantOfferPdfMatrices::renderForStructure()` verbindet diese Reihenfolge mit der bereits geprüften Matrixauswahl und -darstellung. PDO-Wächter bestätigen für die Struktur und die kombinierte Matrixpipeline null Lese-/Schreibzugriffe; insbesondere keine Schema-/Hierarchiereparatur während der Ausgabe. Unterschiedliche explizite Regelsätze bleiben zwischen Aufrufen getrennt.

Wichtige Anschlussgrenze: `structure_rules` ist ein erforderlicher expliziter Teil des übergebenen internen Renderstands. Die bisherige `TenantOfferPdfPreparation` erfasst diesen Regelsatz noch nicht automatisch. Seine mandantenbezogene Freigabe/Standbindung ist vor dem operativen Anschluss umzusetzen; der neue Adapter fällt bei fehlenden Regeln nicht auf globale Einstellungen zurück. Deshalb bleibt die vollständige PDF-Ausgaberoute weiterhin gesperrt. Auch Text-/Spezialbausteine und vollständige Dokumentkomposition sind offen.

Tests: `tenant_offer_pdf_structure_test.php` (Hierarchie, Nummerierung, Regelisolation, Katalogauflösung, ungültige Bezüge, null Datenbankzugriffe); erweiterte `tenant_offer_pdf_matrices_test.php` (Struktur bis Matrixdarstellung). Bestehende Hierarchie-, Angebotsnummerierungs-, Bausteinnummerierungs-, Sortier-/Persistenz-, Katalogreihenfolge-, Kontaktstruktur- und Fracht-PDF-Renderer-Tests bestehen. Keine Migration oder Produktivbereitstellung; lokale Webkopie aktualisiert.

## 22.09.2026 – Strukturregeln mandantenbezogen im PDF-Stand erfasst

`TenantOfferPdfRules` liest innerhalb der bestehenden lesenden Snapshot-Transaktion ausschließlich aktive Strukturregeln mit Eigentum oder ausdrücklicher Freigabe für den Mandanten. Der Ressourcenbestand unterstützt dafür `structure_rule`. Die lokale Migration `026_local_tenant_offer_structure.sql` ordnet vorhandene Regeln einmalig Wenzel zu; andere Mandanten erhalten keine automatische Freigabe. Neue Regeln nach dieser Migration benötigen ebenfalls eine ausdrückliche Ressourcenzuordnung. Bestehende Rechte-/Freigabedaten werden nicht pauschal erweitert.

Die fachliche Normalisierung der Hierarchie liegt gemeinsam in `OfferStructureService::canonicalRules()`. Sie arbeitet mit übergebenen Daten, ergänzt keine globalen Default-Regeln und löst keine Schema- oder Datenkorrektur aus. Legacy-Verbraucher verwenden weiterhin ihre bisherige Regelbeschaffung und dieselbe Normalisierung. Die PDF-Vorbereitung erfasst jetzt `structure_rules` sowie die daraus berechnete Struktur und Nummerierung; beides fließt in ihren Fingerabdruck ein. Die bisher dokumentierte Anschlusslücke bei der Regelerfassung ist damit geschlossen.

Fehlt eine benötigte Bereichs-/Überbereichsregel im freigegebenen Regelsatz, bricht `TenantOfferPdfStructure` ab. Ein bloßer technischer Standardwert ersetzt keine Mandantenfreigabe. Leere Regelsätze, doppelte Bereiche und übergroße Regelbestände werden ebenfalls abgewiesen. Keine implizite Freigabe über einen gemeinsamen Kunden oder eine freigegebene Bausteinvorlage.

Tests: neue MariaDB-Fälle in `tests/support/tenant_offer_pdf_rule_cases.php` prüfen Wenzel-Eigentum, explizite Freigabe an einen zweiten Mandanten, Entzug, Ausschluss fremder Regeln, unveränderte frühere Stände und lesende Transaktion. Strukturtest um entzogene Bereichsregel erweitert. Gesamte MariaDB-Angebotsworkflowprüfung, lokale Angebots-Browserprüfung einschließlich PDF-Vorbereitung, Struktur-/Nummerierungs-/Matrixregressionen bestehen.

Lokaler Betrieb: `php tools/local-test/prepare-tenant-foundation.php` führt Migration 026 ausschließlich nach Prüfung der synthetischen Laufzeitmarkierungen aus. Zweiter Lauf bestätigt null weitere Migrationen. Temporäre Migrationsdatei wird entfernt. Anschließend lokale Webkopie mit `python3 tools/local-test/prepare-web-copy.py --refresh` aktualisiert. Keine Produktivmigration und keine neue operative Mandantenaktivierung. Für Produktion ist weiterhin eine gesonderte Migration/Abnahme erforderlich.

Offen bleiben Text-/Spezialbausteine, vollständige Dokumentkomposition und operative PDF-/Archiv-/Versandrouten. Regel-Freigaben verwenden derzeit die interne Ressourcenregistrierung; eine eigene Verwaltungsoberfläche für Strukturregel-Freigaben ist noch nicht angeschlossen.

## 22.09.2026 – Textbausteine aus dem geprüften PDF-Stand

`TenantOfferPdfText` rendert normalen Text und einen ausdrücklich unterstützten Editor.js-Umfang: Absätze, Überschriften, Listen/Unterlisten, Checklisten und Trennlinien. `renderBlock()` verbindet die Ausgabe mit der erfassten Bausteinstruktur; deaktivierte, fehlende und noch nicht unterstützte Spezialbausteine werden abgewiesen. Bestehende Editor.js-Formatierung und Seitenumbruchmarker werden wiederverwendet. Keine globalen Variablen-, Kontakt-, Signatur- oder Dateiabfragen während der Textausgabe.

Platzhalter für Angebotsnummer, Titel, Projekt, Datum, Gültigkeit, Version und Empfängername werden aus dem Stand ersetzt, mit den vorhandenen einfachen/doppelten Klammern und gebräuchlichen deutschen/englischen Aliasnamen. Unbekannte Platzhalter, darunter noch nicht angeschlossene Benutzer-/Signaturvariablen, führen zum Abbruch. Ersetzte Werte werden im Editorinhalt escaped; Klartext bleibt Klartext und kann auch durch einen JSON-förmigen Kundenwert nicht nachträglich zum Editor-Dokument werden. Medien-/aktive HTML-Inhalte und unbekannte Editorbausteine werden nicht stillschweigend ausgelassen. Größen-/Verschachtelungsgrenzen begrenzen die Verarbeitung.

Listen laden ausdrücklich kein globales Markenbild. Der gemeinsame Editor.js-Helfer akzeptiert optional eine validierte Aufzählungsfarbe; der neue Adapter verwendet die Primärfarbe des erfassten Mandantendesigns. Bestehende Aufrufer behalten ihre bisherige Standardfarbe. Bild-/Link-Attribute gelangen nicht in den Textoutput; Inlineformatierung verwendet weiterhin den vorhandenen Sanitizer.

Tests: `tenant_offer_pdf_text_test.php` prüft Platzhalter, Plaintext-/Editor-Escaping, verschachtelte Listen, Mandantenfarbe, manuelle Umbrüche, deaktivierte Bausteine, nicht unterstützte Inhalte und null Datenbankzugriffe. Bestehende Editor.js-Sicherheits-, Angebotsinhalts- und Lead-Mail-Regressionen bestehen. Synthetische zweiseitige PDF mit mPDF erzeugt, mit Poppler gerendert und beide Seiten visuell geprüft.

Anschlussgrenze: Dies ist ein Textadapter für einzelne Bausteine. Vollständige Dokumentkomposition, weitere fachliche Platzhalter, Signaturen, Medien und Spezialbausteine sind noch offen. Keine operative PDF-/Archiv-/Versandroute geöffnet. Keine Migration oder Produktivbereitstellung; lokale Webkopie aktualisiert.

### 22.09.2026 – Interne PDF-Dokumentkomposition

`TenantOfferPdfDocument` und `TenantOfferPdfRenderer` erzeugen PDF-Bytes aus dem intern autorisierten, erfassten Mandantenstand: Deckblatt, unterstützte Texte, Nummerierung, gespeicherte Matrizen, Design und Briefpapier. Keine Live-Geschäftsdatenabfragen; Fingerabdruckprüfung ersetzt keine Autorisierung. Statische Schriftdateien und beschreibbares mPDF-Temporärverzeichnis bleiben erforderlich. Lagepläne, separate Altpositionen/Preisaufschläge/Standorte und nicht unterstützte Spezialinhalte führen weiterhin zum vollständigen Abbruch. Weitere Platzhalter, Signaturen und Spezialbausteine sowie operative Ausgabe/Archiv/Versand bleiben offen. Echte zweiseitige PDF, Reihenfolge, Seitenzahl, Briefpapierimport und Fehlerfälle getestet; beide Seiten visuell geprüft. Keine Migration oder Produktivfreigabe. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – Lagepläne an interne PDF angeschlossen

Erfasste Karten werden jetzt in gespeicherter Reihenfolge mit eigener Startseite und Adresslegende angehängt. `TenantOfferPdfMapPages` prüft Mandant, Angebotskunde, IDs, Adressdaten und Bildintegrität vor der Ausgabe. Keine Live-Dateien, Kartenkacheln oder Geschäftsdatenabfragen. Bestehende Kartenansicht wiederverwendet; Farben stammen aus dem erfassten Mandantendesign, Bildgröße begrenzt, lange Legenden laufen weiter. Mehrere Karten, Hochformat, lange Listen und Fehlerfälle getestet; synthetische PDFs visuell geprüft. Die bisherige Anschlussgrenze für Lagepläne ist geschlossen. Spezialbausteine, Signaturen und operative PDF-/Archiv-/Versandrouten bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert. Details im gleichnamigen Changelog-Eintrag.

Lageplan-PDFs benötigen zusätzlich zur vorhandenen mPDF-Laufzeit die PHP-Erweiterung GD für die vollständige Dekodierprüfung der PNG-Bytes. Ein gültiger Bildkopf allein genügt nicht; abgeschnittene Bilddaten werden abgewiesen.

### 22.09.2026 – Erfasste Rollen-Signaturen

Innendienst-/Kundenbetreuer-Signaturen sind als eigene Textzeile bzw. Editor-Absatz an die interne PDF-Komposition angeschlossen. Kontakttext, Grafikmaße und bereinigte SVG-Bytes stammen aus dem erfassten Stand; Schrift und Farbe aus dem Mandantendesign. Keine Live-Abfragen oder automatische Verfasserzuordnung. Rollenplatzhalter sind unabhängig von der Sichtbarkeit des Kontaktblocks; fehlender Kundenbetreuer verwendet den expliziten Innendienst. Fehlende Zuordnungen oder beschädigte Bilder führen zum Abbruch. Kombinierte/Benutzer-Signaturen, Vorrang verknüpfter Benutzertexte und Inline-Signaturen bleiben offen. Tests und visuelle Prüfung siehe Changelog. Keine Migration oder operative Freigabe; lokale Testkopie aktualisiert.

### 22.09.2026 – Benutzertexte und kombinierte Signaturen

Verknüpfte Benutzertexte werden jetzt innerhalb der PDF-Snapshot-Transaktion mit aktiver Mandantenmitgliedschaft und Kontaktzuordnung erfasst; zulässiger Benutzertext hat Vorrang vor Kontakttext. Herkunft und Fingerabdruck bleiben prüfbar, keine Live-Abfragen beim Rendern. Kombinierte Signaturen verwenden sichtbare Innendienst-/Kundenbetreuerkontakte ohne doppelte Personen und richten die Textspalten unter unterschiedlich hohen Grafiken gemeinsam aus. Ohne sichtbaren Kontakt nur Grußformel, kein globaler Kontakt-Fallback. Alte Signaturstände ohne Benutzerprojektion neu erfassen. Tests und visuelle Kontrolle siehe Changelog. Direkte Benutzerplatzhalter, Inline-Signaturen und weitere Spezialbausteine bleiben offen; operative PDF-/Archiv-/Versandwege weiterhin gesperrt. Keine Migration oder Produktivbereitstellung; lokale Testkopie aktualisiert.

### 22.09.2026 – Kundenkontakt und Briefanrede im PDF-Stand

Deckblatt und Text teilen jetzt die geprüfte Reihenfolge der erfassten Kundenkontakte. Kontaktname, E-Mail, Nachname und Anrede-Platzhalter verwenden ausschließlich diesen Stand, einschließlich Mehrfachanrede und bestehender Aliasnamen. Fachliche Anredelogik wiederverwendet, keine Live-Kontaktauflösung. Fremde oder fehlende Referenzen werden abgewiesen. Tests und visuelle PDF-Prüfung bestehen. Präzisierung: Direkte `user.*`-Platzhalter gehören bisher zum Mailkontext und bleiben in PDFs ohne neue implizite Benutzerbedeutung gesperrt; ihre Mandantenabsicherung folgt im Versandpaket. Keine Migration oder operative Freigabe. Details im gleichnamigen Changelog-Eintrag.

### 22.09.2026 – Allgemeine PDF-Tabellen angeschlossen

Allgemeine Tabellen verwenden jetzt gespeicherte Angebotswerte bzw. bereits erfasste freigegebene Vorlagenwerte und die bestehende Tabellenansicht. Einleitungs-/Nachtext und Nummerierung bleiben erhalten. Ungültige Zeilen oder überzählige Zellen brechen ab; keine Live-Abfragen und keine stille Kürzung. Nullwerte, negative Werte, lange Tabellen und Fehlerfälle getestet, Test-PDF visuell geprüft. Weitere Spezialbausteine und operative PDF-/Archiv-/Versandwege bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert. Details im Changelog.

### 22.09.2026 – Strukturierte PDF-Staffeln angeschlossen

Staffelbausteine einschließlich Treibstoff-Zusatzinfos verwenden jetzt den erfassten Angebots-/Vorlagenstand. Keine Live-Tarife oder aktuellen Treibstoffwerte. Explizit geleerte Zeilen bleiben leer; Pipe-Importtext wird nicht ersatzweise gedruckt. Tabellenprüfung wird gemeinsam verwendet. Legacy-Text-/Editorzeilen und ungültige Daten bleiben gesperrt. Tests sowie visuelle Prüfung bestanden; Details im Changelog. Weitere Spezialbausteine und operative PDF-/Archiv-/Versandwege bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert.

### 22.09.2026 – PDF-Abholung und Lieferung angeschlossen

Gespeicherte Abhol-/Lieferadressen verwenden jetzt die bestehende zweispaltige Darstellung. Benötigte Ländernamen werden in der PDF-Snapshot-Transaktion erfasst und an den Fingerabdruck gebunden. Keine Live-Kundenadressen oder globalen Symboldateien beim Rendern. Fehlende Adresshälften/Ländernamen und ungültige Daten führen zum Abbruch. Destinations-, Tabellen- und Staffelregressionen sowie visuelle PDF-Prüfung bestanden. Keine Migration; lokale Testkopie aktualisiert. Weitere Spezialbausteine und operative PDF-/Archiv-/Versandwege bleiben offen. Details im Changelog.

### 22.09.2026 – Gespeicherte PDF-Leistungen angeschlossen

Laufzeiten und als Angebotsstand gespeicherte Zusatzleistungen werden mit der bestehenden Ansicht ausgegeben. Preise, Mindestbeträge, Status, Beschreibungen und Länder stammen aus dem erfassten Bestand. Schriftgrößen und Textadapter werden explizit übergeben; keine Live-Katalog-/Markenabfragen beim Rendern. Benötigte Ländernamen sind im Snapshot gebunden. Verknüpfte Leistungen, Leistungsstaffeln und reine Katalogverweise bleiben gesperrt. Regressionen und visuelle PDF-Prüfung bestanden. Keine Migration oder operative Freigabe; lokale Testkopie aktualisiert. Details im Changelog.

### 22.09.2026 – Leistungsstaffeln angeschlossen

Gespeicherte Leistungsstaffeln werden jetzt bei Laufzeiten und Zusatzleistungen mit der bestehenden dreispaltigen Darstellung ausgegeben. Kleine Zeilengruppen erlauben Seitenwechsel. Alias-/JSON-Formate werden strikt geprüft; explizit leere Listen bleiben leer. Keine Live-Abfragen oder Neukalkulation. Tests bestätigen beide Ansichten und alle 120 Zeilen einer mehrseitigen Test-PDF genau einmal; Darstellung visuell geprüft. Pipe-/Editor-Importtexte und verknüpfte Katalogleistungen bleiben gesperrt. Keine Migration oder operative Freigabe; lokale Testkopie aktualisiert. Details im Changelog.

### 22.09.2026 – Verknüpfte Leistungsbezeichnungen erfasst

Verknüpfte Leistungstitel werden nach Eigentums-/Freigabeprüfung als `service` im PDF-Stand erfasst und ohne Live-Katalogabfrage gerendert. Lokale Migration 027 ordnet bestehende Leistungen Wenzel zu, ohne Freigaben an andere Mandanten. Spätere Leistungen benötigen explizite Ressourcenzuordnung. Tests decken Freigabe/Entzug, unveränderte Titelstände, Herkunft und PDF-Ausgabe ab; Darstellung visuell geprüft. Keine automatische Katalogpreis-/Kettenauflösung. Freigabeoberfläche und operative Ausgabe bleiben offen. Keine Produktivmigration; andere Mandanten bleiben deaktiviert. Details im Changelog.

### 22.09.2026 – PDF-Ansprechpartner angeschlossen

Kontakt-Überbaustein und Ansprechpartner verwenden jetzt explizite erfasste Angebotszuordnungen, PDF-Rollen/Sichtbarkeiten und direkt referenzierte Bereichs-/Abteilungsnamen. Vorhandene Gruppierung und Deduplizierung wiederverwendet; Mandantenschrift explizit übergeben. Keine globalen oder automatischen Kontakt-Ergänzungen. Unnötige Live-Lagerabfragen aus der Kontakt-Typprüfung entfernt. Regressionen und visuelle PDF-Prüfung bestanden. Firmen-/Buchungskontakte und operative PDF-/Archiv-/Versandwege bleiben offen. Keine Migration oder Produktivfreigabe; lokale Testkopie aktualisiert. Details im Changelog.

## 22.09.2026 – Mandantenverwaltung in der Einstellungsübersicht

Die Übersicht `/system/settings/offers` zeigt als ersten Abschnitt „Mandanten & Rechte“ mit direkten Karten für Rechteverwaltung, Mandantenpflege und Benutzerzuordnung. Sichtbar bei `APP_ENV=local` und `TENANT_PERMISSION_UI=1`, außerhalb von Ansichtswechsel/Impersonation. Die Zielseiten prüfen weiterhin die bestehenden Verwaltungsberechtigungen; keine neuen Rechte, Aktivierungen oder Migrationen.

Regression: `php tests/settings_tenant_navigation_test.php` prüft die drei Ziele, Reihenfolge, Erhalt vorhandener Gruppen und Ausblendung bei Produktion, deaktiviertem Feature sowie Ansichtswechsel/Impersonation. Bestehende Einstellungsnavigation und PHP-Syntax geprüft.

### 22.09.2026 – Eingebettete Detailansichten

Der lokale Router erlaubt mit `frame-src 'self'` und `frame-ancestors 'self'` Detailansichten derselben Herkunft. Die bisherige Einstellung `'none'` blockierte den rechten Detailbereich mit der Meldung „Die Ansicht kann hier nicht angezeigt werden“. Fremde Frame-Ziele und fremde einbettende Seiten bleiben gesperrt. Bei bestehenden Testkopien `web-router.php` aktualisieren (regulär per `prepare-web-copy.py --refresh`); anschließend die Hauptseite neu laden, damit deren CSP erneuert wird. Keine Migration oder Produktivänderung. Die Angebotsbereich-Browserregression verwendet nun die tatsächliche lokale Router-Policy.

### 22.09.2026 – Mandantenprofil für PDF-Firmenkontakte

Zentrale und Niederlassungen liegen getrennt in `tenant_company_contacts`. Lokale Migration 028 übernimmt gespeicherte aktive Altwerte nur für Wenzel. Der PDF-Stand erfasst das Profil bei vorhandenem Firmenkontakt-Baustein; fremde/fehlende Profile oder ungültige Daten werden abgewiesen. Ausgabe mit bestehender Kontaktgestaltung und erfasster Mandantenschrift, ohne Live-Einstellungen. Migration, Regressionen, lokale Browserprüfung und visuelle PDF-Prüfung bestanden; Testkopie aktualisiert. Keine Produktivmigration oder weitere Mandantenaktivierung.

Offen: Pflege-/Kopieroberfläche für Firmenkontaktprofile, Buchungskontakte und operative PDF-Ausgabe. Globale Kontaktpflege schreibt noch nicht in das neue Profil. Keine automatische Vererbung oder Ergänzung aus Absender-/Signaturdaten. Details: `_manual/CHANGELOG.md`.

### Verbindliche Klarstellung – gemeinsame Unternehmensstammdaten (22.09.2026)

Unternehmen einschließlich ihrer Ansprechpartner, Adressen und zugehörigen Stammdaten sowie die Beziehungen und Zuordnungen zwischen diesen Datensätzen sind für alle Mandanten gemeinsam. Auch die Unternehmens-/Kundenbeziehung selbst ist keine mandantenexklusive Zuordnung. Keine Kopien oder gesonderten Beziehungsfreigaben je Mandant für diese gemeinsamen Daten anlegen. Davon getrennt gelten die zuvor ausdrücklich als mandantenbezogen festgelegten Zusatzangaben (Status, Konditionen, Betreuung, Potential und interne Notizen) sowie Leads, Angebote/Ausschreibungen, Dokumente und Umsätze. Die gemeinsame Stammdaten- und Beziehungshaltung gewährt keine Einsicht in Geschäftsdaten anderer Mandanten; fachliche Aktionsrechte gelten weiterhin.

Das neue `tenant_company_contacts`-Profil betrifft ausschließlich die eigenen, im Angebots-PDF veröffentlichten Kontaktdaten des anbietenden Mandanten. Es ist kein Ersatz für die gemeinsame Unternehmens-, Ansprechpartner- oder Adressverwaltung. Eine spätere Pflegeoberfläche muss diese Abgrenzung deutlich machen und darf keine parallelen Kundenstammdaten erzeugen.

### 22.09.2026 – Gemeinsame Suche und Kontakt-/Adresszugriff umgesetzt

Unternehmens-Livesuche sowie die Lead-Lookups für Ansprechpartner und Adressen verlangen keinen mandantenspezifischen Zusatzdatensatz mehr. Gemeinsame Unternehmen und zugehörige aktive Kontakte/Adressen bleiben zugänglich; nur eigene optionale Betreuungswerte werden ergänzt. Ausdrückliche operative Sperr-/Archivstatus, Arbeitsbereichsrechte und Angebotsfilter bleiben wirksam. MariaDB-Regressionen für gemeinsame Suche/Zuordnungen und weiterhin getrennte private Angaben, Angebote und Auswertungen bestanden. Keine Migration oder Produktivbereitstellung; lokale Testkopie aktualisiert.

Weiter offen: Vorgangs-Fremdschlüssel und weitere Leser-/Schreibprüfungen benötigen noch teilweise einen Datensatz in `customer_tenant_relations`. Gemeinsame Suchbarkeit ist bereits umgesetzt, die Vorgangsanlage ohne Zusatzdatensatz noch nicht durchgängig. Details und Prüfnachweise im Changelog.

### 22.09.2026 – Pflicht-Kundenprofilbindung der Vorgänge aufgehoben

Migration 029 bindet Angebote, Leads, Ausschreibungen, Dokumente und Umsatzfakten an den gemeinsamen Kunden; unabhängige Mandantenbindungen bleiben erhalten. Leser, Objektfilter und Angebots-/Lead-Schreibprüfungen benötigen keinen Zusatzprofildatensatz mehr. Optionale eigene Konditionen/Notizen bleiben mandantenspezifisch, ohne Legacy-/Fremdmandantenfallback. Gemeinsame Kundenlogos sind ebenfalls ohne Zusatzprofil nutzbar. Explizite Statussperren und sämtliche Vorgangs-/Aktionsrechte bleiben bestehen.

Die zuvor offene Pflichtbindung ist für diese Wege behoben. Gezielte MariaDB-Regressionen für alle fünf Bereiche, Angebotsworkflow, private Zusatzangaben, Reporting/XLSX und der Angebots-Browsertest mit absichtlich fehlendem Zusatzprofil bestanden. Migration 029 lokal angewendet, Wiederholung ohne weitere Migration. Testkopie aktualisiert; keine Produktivbereitstellung. Migration und Code gemeinsam bereitstellen; Rückkehr zur alten zusammengesetzten Kundenbindung benötigt nach neuen Vorgängen eine Datenprüfung. Details: `_manual/CHANGELOG.md`.

### 23.09.2026 – Gemeinsame Unternehmensbeziehungen auch in der Auswahl

Die Muttergesellschaftssuche (`/system/customers/search`, `CustomerLookupService`) verwendet gemeinsame Stammdaten unabhängig vom operativen Status eines Mandanten. Nur gemeinsame Identitäts-/Anzeigefelder werden ausgegeben; Arbeitsbereichs- und Benutzerrechte sowie Selbstausschluss bleiben erhalten. Operative Angebots-/Lead-Suchen behalten ihre Statusfilter unverändert. Regressionen prüfen gesperrte/archivierte Kandidaten, Ergebnisfelder, gemeinsame Hierarchien über Mandantenwechsel und Zyklusverhinderung. Beide betroffenen MariaDB-Suiten bestanden. Keine Migration oder Produktivbereitstellung; lokale Testkopie aktualisiert. Details im Changelog.

### 23.09.2026 – Gemeinsame Kontakt-/Adresszuordnung geprüft

Kontakt- und Adresspflege verwendet gemeinsame Datensätze mit Unternehmensbindung. Die Niederlassungsauswahl wurde vereinheitlicht: deaktivierte Adressen sind bei Angeboten und neuen Ansprechpartnern nicht mehr auswählbar; fremde Unternehmen und andere Adresstypen bleiben ausgeschlossen. Historische Angebotsempfänger bleiben lesbar. Bei erneuter Speicherung einer inaktiven Zuordnung ist eine aktive Auswahl oder Entfernung nötig. Regression für Auswahl, Statuswechsel, Unternehmensbindung und historische Darstellung bestanden. Keine Migration oder Produktivbereitstellung; Microsoft-Synchronisation wurde nicht ausgeführt. Details im Changelog.

### 23.09.2026 – Mandantenübergreifender Adress-Löschschutz bestätigt

Gemeinsame Adressen dürfen nicht gelöscht werden, solange Vorgänge irgendeines Mandanten darauf verweisen. Neue Regressionen bestätigen dies für ausgeblendete Angebote, Leads und historische Umsatzdaten unterschiedlicher Mandanten; der jeweils letzte Bezug verhindert weiterhin die Löschung. Stammdaten und Referenzen bleiben bei abgewiesenen Löschungen erhalten. Löschservice-/Controller- und Niederlassungsauswahltests bestanden. Kein Laufzeitcode oder Schema geändert, keine Produktivdaten gelöscht. Gleichzeitige Legacy-Schreibzugriffe ohne Fremdschlüssel wurden in diesem Paket nicht geprüft. Details im Changelog.

### 23.09.2026 – Parallelzugriffe bei gemeinsamen Adressen geprüft

Der neue lokale MariaDB-Test `customer_address_concurrency_mariadb_test.php` prüft zwei konkurrierende Prozesse mit tatsächlichen InnoDB-Sperrwartezeiten. Bei Fremdschlüsselbindung schützt der echte Löschservice eine zuerst gespeicherte Zuordnung, lässt die Löschung nach Schreiber-Rollback zu und verhindert verwaiste Vorgänge bei zuerst erfolgter Löschung. Auch ein fremdmandantenbezogenes Angebot mit `ON DELETE SET NULL` wird nicht still abgekoppelt. Tests bestanden; ausschließlich temporäre synthetische Datenbank, keine Laufzeit-/Schemaänderung.

Offen bleiben parallele Legacy-Schreibwege ohne Fremdschlüssel, insbesondere nur indizierte Adressbezüge von Kundenzugängen. Die Verwendungsprüfung allein liefert für diese keinen vollständigen Parallelitätsschutz. Details und Ausführungshinweise im Changelog.

### 23.09.2026 – Parallelitätsschutz für Kundenzugangsadressen umgesetzt

Lokale Migration 030 bindet konkrete Abhol-/Zustelladress-IDs von Kundenzugängen über persistierte generierte Referenzen an gemeinsame Adressen. 0 bedeutet weiterhin Hauptadresse; NULL bleibt erhalten. Verwendete Adressen sind gegen Löschung geschützt, neue verwaiste Referenzen werden abgewiesen. Ungültiger Altbestand stoppt die Migration ohne automatische Datenkorrektur. Unternehmenszugehörigkeit bleibt zusätzlich im bestehenden Konfigurationsservice geprüft.

Migration sowie Parallelzugriffe für beide Felder, Schreiber-Rollback, 0/NULL, ungültige Änderungen und direkte Löschversuche sind auf der synthetischen MariaDB geprüft. Lokal angewendet, Wiederholung ohne weitere Migration; keine Produktivbereitstellung. Weitere Legacy-Bezüge ohne Fremdschlüssel bleiben gesondert zu prüfen. Ausführung und Rückbauhinweise im Changelog.

### 23.09.2026 – Routenadressbindungen und lesende Inventur

Das neue lokale Audit-Werkzeug erfasst bekannte Adressreferenzspalten, Fremdschlüssel und aggregierte Fehlreferenzzahlen ohne Nutzdateninhalte. Migration 031 schützt gemeinsame Absender-/Empfänger-Zusatzadressen von Routen mit RESTRICT-Fremdschlüsseln; fehlende Adressen bleiben NULL. Ungültige Altverweise stoppen die Migration ohne automatische Korrektur. Lokal angewendet und per erneuter Inventur bestätigt; keine Produktivbereitstellung.

Routen-Parallelitätstests bestanden nach Trennung der Statistikermittlung von der Zeilensperrprüfung: nur die temporären Testtabellen nutzen feste Optimiererstatistiken. Diagnose und erfolgreiche Wiederholungsläufe sind im Changelog dokumentiert. Weiter ungebunden im synthetischen Bestand: `mssql_address_number_errors.customer_address_id` und `shippingnet_company_import_rows.customer_address_id`. Diese historischen/diagnostischen Bezüge benötigen fachliche Prüfung vor Migration. Produktionsbestand wurde nicht geprüft.

### 23.09.2026 – Importhistorien-Adressen abgesichert

Migration 032 schützt `shippingnet_company_import_rows.customer_address_id` mit RESTRICT-Fremdschlüssel. Historische Quellinformationen bleiben unverändert, NULL ist erlaubt, ungültige Altverweise stoppen die Migration. Tests für Datenerhalt, ungültige Änderungen, beide Parallelzugriffsreihenfolgen und Rollback bestanden. Lokal angewendet; Inventur und wiederholbarer Installer bestätigt. Keine Produktivbereitstellung oder externe Synchronisation.

Als letzter ungebundener Bezug der bekannten lokalen Spalteninventur bleibt `mssql_address_number_errors.customer_address_id`: lokale Zusatzadresse/NULL, aber BIGINT statt INT. Typangleichung mit Überlauf-/Altbestandsprüfung und Referenzschutz bleiben offen. Details im Changelog.

## Aktualisierung 23.09.2026: Verwaltungsoberfläche produktiv nutzbar

Die älteren Abschnitte zur ausschließlichen lokalen Verfügbarkeit der Rechte-, Mandanten- und Mitgliedschaftsverwaltung beschreiben den damaligen Pilotstand. Diese sieben Verwaltungsseiten verwenden jetzt umgebungsunabhängig `TENANT_PERMISSION_UI=1`; die getrennten operativen Pilotschalter bleiben erhalten. Für Produktion gibt es Migration 340 und einen eigenen [Bereitstellungsablauf](35-mandantenverwaltung-produktiv.md). Den lokalen Fixture-Installer weiterhin ausschließlich lokal verwenden.

### 23.09.2026 – Bekannte lokale Adressbindungen vollständig

Migration 033 gleicht den Adressbezug im MSSQL-Fehlerprotokoll strikt an INT UNSIGNED an und ergänzt den RESTRICT-Fremdschlüssel. Überlauf/ungültige Altverweise stoppen die Migration ohne Abschneiden oder Diagnoseänderung; NULL bleibt erhalten. Grenzwert-/SQL-Modus-/Fehlerfälle und echte Parallelzugriffe sind geprüft. Lokal ausgeführt, Wiederholung ohne weitere Migration.

Die lesende Inventur weist jetzt für alle 13 erfassten lokalen Adressspalten eine Bindung aus. Das schließt die bisherige bekannte Spaltenliste ab, nicht beliebige JSON-Verweise oder den ungeprüften Produktionsbestand. Keine externe Synchronisation oder Produktivbereitstellung. Hinweise zu Abbruch, SQL-Modus und Rückbau im Changelog.

### 23.09.2026 – Adressreferenzen in Karten- und Import-JSON geprüft

Adresskarten speichern Texte und Koordinaten ohne lebenden Adress-ID-Bezug. Neuer Regressionstest bestätigt Normalisierung ohne eingeschleuste lokale IDs und unveränderte Wiederherstellung aus JSON. Gespeicherte Shippingnet-Entscheidungen werden vor Anwendung gegen Quelle und aktuellen Stammdatenstand geprüft: geänderte/verschobene Zieladressen führen zum Abbruch ohne Mapping-/Berichtsänderung; fehlende Ziele werden bei Planung abgewiesen. Karten-, Entscheidungs- und Queue-Regressionen bestanden, ausschließlich synthetisch und ohne externe Aufrufe.

Kein Laufzeitcode/Schema geändert. Prüfung auf diese konkreten JSON-Pfade begrenzt; weitere Metadaten und Integrations-/Job-Mandantentrennung sind damit nicht vollständig abgenommen. Details im Changelog.

### Lead-Fachabläufe – lokale Teilabnahme vom 23.09.2026

Unter `/system/leads/create` und `/system/leads/edit` bietet der Mandantenmodus manuelle Arten, Status/Ergebnis, Terminplanung/Wiedervorlage, Zuständigkeit, Kundenkontakt und zusätzliche Verlaufsnotizen. Zuständige benötigen aktive Mandantenzugehörigkeit und mindestens Lead-Leserecht; das Speichern erfordert weiterhin `customers.edit` und Lead-Schreibrecht. Ein nicht mehr zulässiger Kontakt/Zuständiger muss ausdrücklich ersetzt bzw. entfernt werden. Keine automatischen Einladungen oder Mails.

Statuskatalog und bestehende Lead-Felder werden wiederverwendet; keine neue Migration. Vollständiges Lead-Schema einschließlich `lead_entries` vorausgesetzt. Lokale Kopie mit `python3 tools/local-test/prepare-web-copy.py --refresh` aktualisieren. Prüfungen/Restumfang: `_docs/lead-endabnahme-mandantenfaehigkeit.md`. Die erfolgreiche manuelle Teilabnahme ist keine Freigabe für sämtliche Leadfunktionen oder produktive Nutzung.


### SYSADMIN: Design und Menüstruktur

Die Designverwaltung ist jetzt auch produktiv hinter den bestehenden Flags verfügbar. SYSADMIN benötigt keine Einzelrechte je Designprofil. Die neue Menüverwaltung unter `/system/settings/tenant-menu?tenant=1` bietet Bearbeitung und Vorschau bestehender Menüpunkte; der Initialisierer ergänzt die Menütabellen als lokale Migration 037. Details und Betriebsgrenzen siehe Kapitel 35. Prüfungen: `tests/tenant_design_mariadb_test.php` (einschließlich Menütransaktionen), `tests/tenant_menu_structure_test.php`, `tests/tenant_menu_browser_test.js` und `tests/tenant_design_patterns_view_test.php`.

### 23.09.2026 – Operativer Angebots-Standardablauf

PDF-Ausgabe, dokumentgebundene Freigabe, Archivierung und PDF-Kundenversand sind im lokalen Mandantenmodus verbunden. Die Detailansicht bietet die jeweils erlaubten Einstiege. `approval/pdf` öffnet den festgehaltenen Freigabestand. Der lokale Initialisierer installiert `036_local_tenant_offer_delivery.sql` (vollständiger Name maßgeblich) für Freigabedokumentbindung und dauerhafte Versandversuche. Bestehende Rechte bleiben unverändert.

Externes Mail bleibt bei `APP_ENV=local` gesperrt. Tests verwenden ausschließlich einen injizierten simulierten Transport. Status `sent` bedeutet Transportannahme, keine Zustellbestätigung. Status `sending`/`uncertain` zuerst anhand von Transportprotokoll, Empfänger, Zeitpunkt und Archiv prüfen; **nicht einfach löschen, zurücksetzen oder erneut senden**. Es gibt noch keine administrative Klärungsoberfläche. Bei unbestätigtem DB-Commit können verwaiste Archivdateien zurückbleiben; Dateien nur nach gesicherter Prüfung fehlender DB-Verweise bereinigen. Keine pauschale Verzeichnisbereinigung.

Standardprüfungen und verbleibende Sperren: `_docs/angebot-operative-abnahme.md`. Vollständige PDF-Variantenabdeckung, Link-/interner Versand, automatische Benachrichtigungen und Produktivabnahme bleiben offen. Keine operative Freigabe weiterer Mandanten.

### Ausschreibungen: lokaler Mandantenpilot (23.09.2026)

`APP_ENV=local` und `TENANT_OFFER_READS=1` aktivieren nun auch das geprüfte Ausschreibungsregister unter `/system/tenders?tenant=<ID>` mit Anlage, Detail und manueller Bearbeitung. Die bestehenden Mandanten-/Arbeitsbereichsfreigaben und Datenrechte `tenders` bleiben Voraussetzung; der Installer vergibt keine neuen Fachrechte. Firmen und Ansprechpartner bleiben gemeinsame Stammdaten.

Vor Browserprüfung `python3 tools/local-test/prepare-web-copy.py --refresh` und `php tools/local-test/prepare-tenant-foundation.php` ausführen. Neue lokale Migration `038_local_tenant_tender_writes.sql` legt nur das transaktionale Schreibprotokoll an. Kein Schemaumbau innerhalb eines HTTP-Requests. Die Test-Fixture vergibt vorübergehend synthetische Testrechte und entfernt anschließend ihre Datensätze und zusätzlichen Rechte.

Bisherige Dokument-, Portal-, Preisabfrage-, Freigabe-, Versand-, Potential-/Statistik- und öffentliche Ausschreibungswege sind im Pilot gesperrt; Reminder zusätzlich auf Serviceebene. Im lokalen Webrouter bleiben externe Jobs bereits mit 503 gesperrt. In Produktion beziehungsweise bei deaktiviertem Pilot bleibt das bisherige Routing wirksam. Kein Produktiv-Rollout dieser lokalen Migration. Rückbau: Codepaket zurücknehmen; Audittabelle zur Nachvollziehbarkeit behalten. Nicht einfach den Pilot deaktivieren, um ungeprüfte Mandantendaten über Legacy-Wege zu bearbeiten.

Fachlicher Nachweis und offene Abnahmepunkte: `_docs/ausschreibungen-endabnahme-mandantenfaehigkeit.md`.


### Ausschreibungsdokumente im Pilot

Lokale Migration `039_local_tenant_tender_documents.sql` ergänzt unveränderliche Uploadbelege samt SHA-256, Mandanten-/Ausschreibungsbezug und eindeutigem Requestschlüssel. Vor Nutzung lokale Webkopie aktualisieren und den geschützten Foundation-Installer ausführen. Keine produktive Migration vorgesehen.

Dokumentrechte werden unter den vorhandenen Datenrechten über `tenders.documents` vergeben: Lesen Stufe 2, Upload Stufe 3; zusätzlich gelten die Ausschreibungsrechte. Dateien liegen unter `storage/tender_documents/<Ausschreibungs-ID>/`, neue Dateien erhalten zufällige Namen und Rechte 0440, neue Verzeichnisse 0700. Der PHP-Prozess muss diese Verzeichnisse anlegen/lesen können. Kein direkter öffentlicher Dateizugriff.

Einzelupload maximal 20 MiB; zusätzlich greifen PHPs `upload_max_filesize` und `post_max_size`. PDF/Bild/Text/Office/ZIP werden anhand ihres MIME-Typs geprüft und stets als Download ausgeliefert. Altdateien ohne neuen Uploadbeleg besitzen keine historische Inhaltsprüfsumme; sie erhalten dadurch keine nachträgliche Freigabe. Dateien über 20 MiB sowie Pfad-/Größenabweichungen werden abgewiesen. Neue Uploads überschreiben keine vorhandenen Dateien. Gruppen-ZIP, Löschen und Antwortanhänge bleiben im Pilot gesperrt.

Bei Rückbau Belege und zugehörige Dateien gemeinsam behalten/sichern. Keine Löschung der Audittabelle zum Umgehen einer Sperre. Browser-Fixture legt nur synthetische Dokumente an und entfernt ihre Belege, Dateien und temporären Dokumentrechte wieder.


### ZIP-Gruppendownload für Ausschreibungen

Im lokalen Pilot ist `/system/tenders/document-group-download` jetzt über den mandantenbezogenen Dokumentcontroller freigegeben. Die Dokumentseite bietet Schaltflächen pro nichtleerer Gruppe. Voraussetzung: PHP-Erweiterung `zip` (`ZipArchive`) und beschreibbares PHP-Temporärverzeichnis. Fehlt ZIP, wird ein verständlicher Fehler angezeigt. Keine neue Migration oder geänderte Rechtevergabe.

Es gelten die vorhandenen Ausschreibungs- und Dokumentleserechte. Grenzen: höchstens 100 Dateien und 32 MiB unkomprimierter Gesamtinhalt, maximal 20 MiB je Datei. Größere Gruppen müssen einzeln heruntergeladen werden. ZIP-Dateien werden temporär mit 0600 erstellt und nach Erfolg oder Fehler entfernt. Bei beschädigten/fehlenden Dateien bricht der gesamte Gruppen-Download ab. Bereits freigegebene/abgegebene Stände bleiben lesbar; der Download ändert keine Geschäftsdaten.


### Nachvollziehbares Entfernen von Ausschreibungsdokumenten

Lokale Migration `040_local_tenant_tender_document_removals.sql` legt die Entfernungsbelege an. Vor Nutzung lokale Webkopie aktualisieren und Foundation-Installer ausführen. Keine produktive Migration. Ein berechtigter Benutzer kann über „Entfernen“ ungenutzte neue Uploads ausblenden; Dateien, Originalzeilen und Uploadbelege bleiben erhalten. Entfernte Einträge sind auch über bekannte Download-URLs und ZIP-Gruppen nicht mehr abrufbar.

Entfernungsbelege müssen mit Datenbank und Dateien gemeinsam gesichert werden. Kein Speicherplatz wird freigegeben. Keine automatische Aufbewahrungsfrist oder physische Bereinigung; Wiederherstellungsoberfläche noch offen. Nicht auf Legacy-Code zurückrollen oder den Pilot deaktivieren, um die Sperre zu umgehen: Legacy-Leser berücksichtigen diese Belege nicht. Bei Rückbau ist der operative Zugriff auf diesen lokalen Testbestand zu sperren.

Ergebnis-/Archivdateien, bereits verwendete Dokumente, Antwortquellen und Freigabe-/Abgabestände sind geschützt. Altdateien ohne neuen Uploadbeleg besitzen keinen Entfernen-Knopf. Rechte weiterhin `tenders` und `tenders.documents` auf Schreibstufe, keine automatische Rechtevergabe.


### Versionierung der Ausschreibungsdokumente

Lokale Migration `041_local_tenant_tender_document_versions.sql` ergänzt Vorgänger-/Wurzelbezüge und eindeutige Versionsnummern. Wie bisher Webkopie aktualisieren und Foundation-Installer ausführen. Rechte bleiben Ausschreibungs-Schreibrecht und `tenders.documents` Stufe 3, zusätzlich `tenders.edit`; keine neue Rollenvergabe.

„Neue Version“ öffnet das bestehende Uploadformular mit festem Vorgänger und fester Dokumentgruppe. Ältere Dateien bleiben erhalten; nur der jüngste Stand kann fortgeschrieben werden. Versionsfolgen lassen sich nicht über „Entfernen“ verändern. Die Ablage wächst daher pro Version; Backups müssen Dateien, Uploadbelege und Versionstabelle gemeinsam erfassen. ZIP-Gruppen enthalten alle erhaltenen Versionen, nicht nur den neuesten Stand.

Ergebnis-/Archivgruppen, Freigabe-/Abgabestände, Antwortanhänge, fachlich verwendete Dokumente und Altbestände ohne Uploadbeleg bleiben für Versionsanlage gesperrt. Keine automatische Umhängung von Preisabfragen oder anderen Verwendungen auf die neue Version. Kein produktiver Rollout, keine physische Bereinigung. Für Rückbau gelten die Zugriffssperren des lokalen Dokumentpiloten weiterhin; Legacy-Wege kennen die neue Versionsfolge nicht.


### Preisabfrage-Entwürfe im lokalen Pilot

Migration `042_local_tenant_tender_requests.sql` ergänzt mandantenbezogene Schreibbelege zu Preisabfragen. Vor Nutzung Webkopie aktualisieren und Foundation-Installer ausführen. Einstieg „Preisabfragen“ an der Ausschreibung, URL `/system/tenders/requests?id=<Ausschreibung>&tenant=<Mandant>`.

Entwürfe verwenden `tenders` auf Schreibstufe sowie das bestehende `tenders.edit`. Interne Empfänger benötigen aktiven Mandanten-/Arbeitsbereichszugang und Ausschreibungsleserecht; Dokumentauswahl zusätzlich Dokumentleserecht. Dokumentstände werden exakt vorgemerkt und dadurch vor Entfernen geschützt. Es werden keine E-Mails, öffentlichen Links oder Benachrichtigungen ausgelöst. Keine Jobs zum Verarbeiten dieser Entwürfe aktivieren. Status `draft` bedeutet ausdrücklich nicht versendet; die Zugangstoken werden nicht angezeigt oder verteilt.

Entwürfe haben vorerst keine Bearbeitungs-/Stornooberfläche. Backups umfassen Anfrage, Dokumentverknüpfungen und Schreibbeleg. Ein Rollback auf Legacy-Wege ist für den Pilotbestand ungeeignet; Betrieb ausschließlich mit aktiven Mandantengrenzen. Keine Produktionsmigration oder neue Standardrechte.


### Preisabfrage-Entwürfe bearbeiten/stornieren

Migration `043_local_tenant_tender_request_changes.sql` ergänzt die Änderungsbelege. Webkopie aktualisieren und den Foundation-Installer ausführen. Keine neuen Rollenstandards oder Rechte: Ausschreibungs-Schreibrecht und `tenders.edit`, bei vorhandener/neuer Dokumentauswahl zusätzlich Dokumentleserecht.

Die Preisabfrageliste bietet „Bearbeiten“ und „Entwurf stornieren“ nur für lokale unversendete Entwürfe ohne Antwortaktivität. Storno erhält alle Daten und Dokumentverknüpfungen; verwendete Dokumente bleiben deshalb geschützt. Kein Wiederöffnen, kein physisches Löschen, kein Versandwiderruf. Bei gesperrtem/entferntem Empfänger muss zur Bearbeitung ein aktuell zulässiger Empfänger gewählt werden. Ein Storno benötigt keine erneute Empfängerfreigabe.

Änderungsbelege enthalten keine Zugangstoken; sie gehören mit Anfrage, Dokumentverknüpfungen und Dateien ins Backup. Eine Historienoberfläche folgt separat. Kein Produktionsrollout und kein Zurückschalten auf ungeprüfte Legacy-Wege.


### Interne Preisabfragen und Textantworten

Lokale Entwürfe können „Intern bereitgestellt“ (`internal_open`) werden. Keine zusätzliche Migration nach 043. Die Webkopie muss aktualisiert sein. Es wird keine E-Mail, Benachrichtigung oder öffentliche URL erzeugt. Empfänger öffnen den Vorgang über Ausschreibung → Preisabfragen → Antworten ansehen; ein eigener Posteingang folgt separat.

Bereitstellung benötigt aktuelle Ausschreibungs-Schreibrechte, einen weiterhin zulässigen Empfänger und für ausgewählte Dokumente bestehende Dokumentleserechte von Bearbeiter und Empfänger. Sie erteilt keine Rechte. Nach Bereitstellung sind Entwurfsbearbeitung und -storno gesperrt. Abschluss/Widerruf folgen separat.

Textantworten sind nur dem zugeordneten Benutzer mit Ausschreibungs-Schreibrecht und dem bisherigen HTTP-Recht `tenders.edit` möglich. Reines Leserecht genügt zum Lesen, nicht zum Antworten. Antworten und Workflowbelege werden atomar gespeichert, ohne Zugangstoken in Belegen. Datenbank und Dokumentstände weiterhin gemeinsam sichern. Keine externen Jobs oder Legacy-Reminder für diese Pilotdaten freischalten.


### Ergebnisübernahme bei internen Preisabfragen

Nach Aktualisierung der lokalen Webkopie bietet jede zulässige Antwort „Als Ergebnis übernehmen“. Keine neue Migration nach 043. Voraussetzung: aktuelles Ausschreibungs-Schreibrecht und bisheriges HTTP-Recht `tenders.edit`. Keine feste Administratorrolle und keine automatische Erweiterung von Rechten.

Übernahme speichert Antwort-ID, Bearbeiter, Zeitpunkt und Änderungsbeleg atomar und setzt die Anfrage auf `accepted`. Das Ergebnis bleibt zusammen mit der Unterhaltung lesbar. Weitere Antworten und Ergebniswechsel sind gesperrt. Kein Versand und keine automatische Übertragung in eine Kalkulation. Ausschreibungsstatus bleibt unverändert. Wiedereröffnung und Korrektur eines übernommenen Ergebnisses sind noch nicht vorgesehen; keine manuellen Datenbankkorrekturen ohne separates geprüftes Verfahren.


### Anhänge an internen Preisabfrage-Antworten

Webkopie aktualisieren und Foundation-Installer ausführen. Lokale Migration `044_local_tenant_tender_reply_documents.sql` ergänzt feste Zuordnungen von Antwort, Dokumentstand, Mandant, Ausschreibung und Prüfsumme. Der vollständige Migrationsdateiname ist maßgeblich; die ebenfalls vorhandene `044_local_tenant_company_contacts.sql` ist eine separate Migration.

Zum Antworten zunächst neue Dateien unter Ausschreibung → Dokumente hochladen. Danach in „Antworten ansehen“ eine Textantwort mit bis zu zehn vorhandenen Dokumentständen speichern. Dokumentleserecht ist zusätzlich zum Antwort-Schreibrecht nötig. Die Zuordnung lässt sich später nicht ändern; verwendete Stände können weder entfernt noch weiter versioniert werden. Bei Ergebnisübernahme sind aktuelle Dokumentleserechte und intakte Dateien erforderlich. Fehlende Rechte werden nicht automatisch erweitert.

Backups müssen Antworten, Antwort-Dokumentverknüpfungen, Uploadbelege, Änderungsbelege und Dateien zusammen erfassen. Kein direkter Upload im Antwortformular, kein E-Mail-Versand und keine Produktionsfreigabe. Keine Rückkehr auf ungeprüfte Legacy-Schreibwege für diese Pilotdaten.


### Direkter Datei-Upload bei Preisabfrage-Antworten

Nach Aktualisierung der Webkopie können Empfänger Dateien direkt unter „Neue Dateien anhängen“ auswählen. Keine neue Migration nach `044_local_tenant_tender_reply_documents.sql`. Das Feld erscheint nur bei Dokument-Schreibrecht; bestehende Dokumentstände können mit Leserecht ausgewählt werden. Neue Dateien werden in der Dokumentgruppe „Anfrage“ (`request`) gespeichert und fest an die Antwort gebunden. Insgesamt zehn Anhänge, maximal 20 MiB je neuer Datei und 32 MiB neue Dateien pro Antwort.

PHP kann niedrigere Grenzen setzen: `upload_max_filesize` und `post_max_size` werden im Formular angezeigt. Für die volle Anwendungsgrenze werden mindestens `upload_max_filesize=20M`, `post_max_size=40M` (einschließlich Formular-/Multipartdaten) und `max_file_uploads>=10` benötigt. Auch Webserver-/Proxygrenzen müssen dazu passen. Diese Änderung verändert keine Serverkonfiguration. Eine wegen POST-Größe vollständig verworfene Übertragung wird verständlich abgewiesen; unvollständige Einzeldateien führen zum Abbruch der ganzen Antwort.

Dateien, Antwort, Zuordnungen und Belege werden gemeinsam gespeichert; bei abgefangenen Fehlern werden nicht referenzierte neue Dateien bereinigt. Unklare Datenbank-Commit-Ausgänge und Prozessabbrüche erfordern gegebenenfalls eine gesonderte Prüfung der Ablage; keine pauschale Dateilöschung. Bestehende Backupregeln gelten weiterhin. Kein externer Versand und keine Produktivbereitstellung.


### Persönlicher Posteingang für interne Preisabfragen

Nach Aktualisierung der Webkopie führt „Meine Preisabfragen“ auf der Ausschreibungsübersicht und Preisabfrageseite zum persönlichen Posteingang (`/system/tenders/inbox?tenant=<Mandant>`). Keine weitere Migration. Bestehendes `tenders.view` und mandantenbezogenes Ausschreibungsleserecht sind erforderlich; zum Antworten gelten unverändert die Schreibrechte. Es werden keine Rollen oder Zugänge automatisch erweitert.

Angezeigt werden ausschließlich dem aktuellen Benutzer zugeordnete, intern bereitgestellte Anfragen im aktiven Mandanten. Suche nach Betreff, Ausschreibung und Unternehmen; 25 Einträge je Seite. „Ergebnis übernommen“ zeigt abgeschlossene Vorgänge, die aus „Offen“ verschwinden. Bereits beantwortete Anfragen bleiben bis zur Ergebnisübernahme offen. Kein Zustellungsversprechen, keine Ungelesen-Markierung und keine automatische Benachrichtigung. Entwürfe und Stornos bleiben auf der Ausschreibungs-Preisabfrageseite.

Rechte-/Mandantenfreigabe werden bei jedem Abruf neu geprüft. Ein alter Link verleiht weder Lese- noch Schreibrechte. Neue Route nur im lokalen Mandantenpilot aktiv, keine Produktionsbereitstellung.


### Ereignishistorie interner Preisabfragen

Nach Aktualisierung der Webkopie ist „Historie“ in der Aktionsspalte jeder lokal belegten Preisabfrage verfügbar. GET `/system/tenders/request-history?id=<Ausschreibung>&request=<Preisabfrage>&tenant=<Mandant>`, ausschließlich im lokalen Mandantenpilot. Keine neue Migration; bestehende Schreib- und Änderungsbelege werden gelesen.

Die Ansicht zeigt Aktion, Zeitpunkt und aktuellen Benutzernamen, neueste zuerst, 25 je Seite. Benötigt werden aktuelles Ausschreibungsleserecht und `tenders.view`. Rohprotokolle, Antworttexte und Dokumentdaten erscheinen dort nicht. Änderungen an Benutzernamen wirken sich auch auf diese Anzeige aus. Stornierte Entwürfe und abgeschlossene Anfragen bleiben nachvollziehbar. Kein Bearbeiten/Löschen von Historieneinträgen und keine neue Rechtevergabe. Backupumfang bleibt unverändert; keine Produktivbereitstellung.


### Schreibtisch-Hinweise auf unbeantwortete Preisabfragen

Nach Aktualisierung der Webkopie zeigt „Heute dran“ im lokalen Mandantenpilot persönlich zugeordnete, intern bereitgestellte Anfragen ohne eigene Antwort. Beim Laden/Aktualisieren werden aktuelle Mandanten- und Leserechte geprüft. Nach Antwort verschwindet der Hinweis; der offene Posteingangseintrag bleibt bis zum Ergebnisabschluss erhalten. Keine neue Migration, Jobaktivierung, E-Mail-Zustellung oder Gelesen-Markierung. Betriebseinzelheiten in Kapitel 33.


### Ergebnishinweise für Anfrageersteller

Nach Aktualisierung der lokalen Webkopie erscheinen Antworten auf selbst erstellte interne Preisabfragen im Schreibtisch als ausstehende Ergebnisübernahme. Vollständige Auswahl im Posteingang „Meine Anfragen mit Antwort“. Erstellerzuordnung über Anlagebeleg; aktuelle Leserechte erforderlich. Hinweise entfallen nach Abschluss. Je Hinweisgruppe höchstens 20 Vorgänge, Posteingang mit Seitennavigation. Keine neue Migration, Rollenänderung oder Produktivbereitstellung.


### Intern bereitgestellte Preisabfrage zurückziehen

Nach Aktualisierung der lokalen Webkopie: Ausschreibung → Preisabfragen → Antworten ansehen → „Interne Preisabfrage zurückziehen“. Pflichtbegründung mit maximal 1.000 Zeichen; das Formular erklärt den dauerhaften Abschluss. Benötigt bestehendes Ausschreibungs-Schreibrecht und `tenders.edit`. Keine neue Rolle/Migration. Nur offene interne Anfragen, keine bereits übernommenen Ergebnisse oder geschützten Ausschreibungsstände.

Rückzug setzt `withdrawn` und protokolliert Begründung/Bearbeiter/Zeitpunkt zusammen mit dem Status. Antworten, genaue Dokumentstände und Historie bleiben bestehen; Downloads behalten ihre Rechteprüfung. Empfänger können den Vorgang unter Meine Preisabfragen → „Zurückgezogen“ öffnen. Aktive Schreibtischhinweise verschwinden. Alte Antwort-/Ergebnisformulare werden abgewiesen; neue Antworten seit Öffnen des Rückzugsformulars verlangen Neuladen.

Keine Wiedereröffnung oder nachträgliche Änderung des Rückzugsgrunds vorgesehen. Nicht durch manuelles Umsetzen des Datenbankstatus umgehen. Kein externer Versandwiderruf, keine E-Mail oder neue Hintergrundaufgabe. Backupumfang unverändert. Keine Produktivbereitstellung.


### Mehrbenutzer-Abnahme interner Preisabfragen

`tests/tenant_tender_multiuser_browser_test.js` nutzt `tenant_tender_write_fixture.php` und die zusätzliche geschützte `tenant_tender_actor_fixture.php`. Voraussetzungen bleiben die markierten lokalen synthetischen MariaDB-/Webinstanzen, aktualisierte Webkopie und Playwright/Chrome. Der Test verwendet drei normale temporäre Konten mit getrennten Browsersitzungen; zufällige Zugangsdaten werden nur intern übergeben und nicht als Ergebnis ausgegeben. Die temporäre Fixture-Datei erhält Modus 0600.

Ablauf einschließlich Rollen-/Mandantenrechten, CSRF- und Benutzerbindung, Rechteentzug bei offenem Formular, Antwort-Upload, Download und Ergebnisübernahme wird über echte lokale HTTP-Anfragen geprüft. Die Fixture ergänzt fehlende Ausschreibungs-Rechtedefinitionen ausschließlich für den Test. Bereinigungsreihenfolge: temporäre Benutzer-Overrides lösen, markierte Vorgänge/Dateien bereinigen, dann Konten/Rollen und eigens erzeugte ungenutzte Rechte entfernen. Fremde Datensätze oder bestehende Rollenstandards werden nicht geändert. Bei unterbrochenem Lauf nur anhand der eigenen Fixture-Marker bereinigen.

Keine Migration oder Produktivbereitstellung; keine externe Zustellung. Erfolgreiche lokale Abnahme ersetzt nicht die noch offene Produktiv- und externe Fachabnahme.


### Freigabevorprüfung für Ausschreibungen

Nach Aktualisierung der lokalen Webkopie steht an der Ausschreibung „Freigabevorprüfung“ zur Verfügung. Route `/system/tenders/approval-check?id=<Ausschreibung>&tenant=<Mandant>`. Voraussetzung sind aktuelles Ausschreibungs-/Dokumentleserecht und `tenders.view`. Keine neue Migration oder zusätzliche Rollenvergabe.

Die Vorprüfung prüft finale Dateien samt Uploadbeleg/Integrität sowie abgeschlossene Preisabfragen. Ein Abschlussstatus ohne passende Ergebnisantwort und Übernahmeangaben reicht nicht. Unbelegte Altanfragen bleiben blockierend, auch wenn ihr Status bereits abgeschlossen erscheint. Höchstens 100 finale Dokumente werden geprüft. Fehlerhafte Dokumente sind über „Dokumente prüfen“, offene Vorgänge über „Preisabfragen prüfen“ erreichbar.

Die Seite verändert weder Status noch Dateien und versendet nichts. Ein positives Ergebnis ist keine Freigabe und keine Berechtigung zum Kundenversand. Die Prüferentscheidung ist inzwischen separat unter „Freigabe“ umgesetzt, siehe folgenden Abschnitt. Keine Produktivbereitstellung.


### Freigabe je Angebot oder Ausschreibung: 1 von X / X von X

Die Regel wird am einzelnen Vorgang beim Anfordern der Freigabe gewählt. Für Angebote besteht die Speicherung bereits; die Oberfläche zeigt jetzt einheitlich „1 von X – eine Zustimmung genügt“ beziehungsweise „X von X – alle ausgewählten Prüfer“ und die gespeicherte Regel.

Ausschreibungen: Webkopie aktualisieren und den geschützten Foundation-Installer ausführen. Dieser installiert `046_local_tenant_tender_approvals.sql` (vollständiger Dateiname maßgeblich). Unter „Einstellungen → Mandanten & Rechte“ den Scope **Ausschreibungsfreigaben** (`tenders.approval`) für die gewünschten Rollen oder Benutzer auf Stufe 3 setzen. Es gibt keine automatische Vergabe. Prüfer benötigen zusätzlich aktuelle Mandantenmitgliedschaft, Ausschreibungs-/Dokumentleserecht und global `tenders.view`. Der Anfordernde benötigt Ausschreibungs-Schreibrecht und global `tenders.edit`.

Einstieg: Ausschreibung → Freigabe (`/system/tenders/approval-workflow`). Finale Dokumente und abgeschlossene, belegte Preisabfragen sind Voraussetzung. Prüfer und Regel werden mit dem Dokumentmanifest pro Runde gespeichert. Bei „1 von X“ genügt eine Zustimmung; erst alle Ablehnungen beenden die Runde negativ. Bei „X von X“ genügt eine Ablehnung; zur Zustimmung müssen alle freigeben. Ablehnung erfordert eine Begründung und öffnet den vorherigen Bearbeitungsstand für Korrektur und erneute Vorlage. Offene/erteilte Freigaben sperren den Stand. Die interne Zustimmung ist noch keine Einreichung, erzeugt keine Nachricht und lässt den technischen Ausschreibungsstatus `approval` bestehen.

Prüfnachweise: `tests/tenant_customer_tenders_mariadb_test.php`, `tests/tenant_offer_workflow_mariadb_test.php`, `tests/tenant_route_policy_test.php` und `tests/tenant_tender_write_browser_test.js`. Browser-Fixture erteilt nur vorübergehende synthetische Testrechte und entfernt eigene Runden/Entscheidungen vor den zugehörigen Vorgängen. Bei Rechteentzug oder verändertem Dokument keine Entscheidung möglich; Rechte fachlich prüfen, keine direkten Datenbankänderungen als Freigabeersatz. Kein Produktivrollout.


### Mehrbenutzertest der Ausschreibungsfreigaben

`tests/tenant_tender_multiuser_browser_test.js` umfasst auch „X von X“ mit Zustimmung/Ablehnung und anschließender neuer „1 von X“-Runde. Die geschützte Actor-Fixture vergibt das Freigaberecht ausschließlich temporären Testbenutzern. Für den zweiten Prüfer werden die Mandantenscopes `tenders` und `tenders.documents` während der Freigabe auf Lesestufe 2 reduziert; `tenders.approval` wird separat entzogen und wiederhergestellt. Bestehende Sitzungen müssen den Entzug sofort beachten. Globale Ausschreibungsrechte bleiben in der Testrolle vorhanden.

Zusätzlich geprüft werden fehlende Ablehnungsbegründung, veraltete Entscheidung, Mandanten-/Benutzerbindung und identische Wiederholung einer alten Entscheidung nach Start einer neuen Runde. Keine realen Rollenstandards werden angepasst. Vollständiger lokaler Test bestanden; keine neue Migration oder Produktivbereitstellung.


### 24.09.2026 – Sichtbarer Freigabeverlauf für Ausschreibungen

Unter „Ausschreibung → Freigabe“ zeigt der Abschnitt „Freigabeverlauf“ die aktuelle und frühere Runden, neueste zuerst. Jede Runde lässt sich aufklappen: gespeicherte Regel (1 von X / X von X), Ergebnis, Anfordernder, Beginn/Abschluss, ausgewählte Prüfer, einzelne Entscheidungen, Begründungen und Entscheidungszeitpunkte. Benutzernamen entsprechen dem heutigen Benutzerbestand. Nach Ablehnung und erneuter Vorlage bleiben die getrennten Runden sichtbar.

`TenantTenderApprovalHistory` liefert eine rein lesende Projektion mit zehn Runden je Seite. Aktuelle Ausschreibungs- und Dokumentleserechte sowie der Mandanten-/Ausschreibungsbezug werden auch für ältere Runden geprüft; ein Entscheidungsrecht ist zum Lesen nicht notwendig. Anfragekennungen, interne Prüfsummen und Dokumentmanifeste werden nicht ausgegeben. Der Verlauf verändert keine Freigabe und ersetzt keinen externen Abgabenachweis.

MariaDB-Regression deckt Reihenfolge, frühere Regeln/Entscheidungen/Zeitpunkte, Mandanten-/Objektgrenzen, Rechteentzug, Ausschluss technischer Daten, Seitengrenzen und unveränderten Workflow ab. Der Mehrbenutzer-Browsertest öffnet die frühere abgelehnte Runde nach erfolgreicher neuer Freigabe und prüft Benutzer, Begründung, Zeitangaben sowie Desktop/Mobil. Keine neue Migration oder Berechtigungsvergabe; lokale Webkopie aktualisiert. Keine Produktivbereitstellung.


### 24.09.2026 – Meine Freigaben für Ausschreibungen

Die Ausschreibungsübersicht und die Freigabeseite bieten „Meine Freigaben“ (`/system/tenders/approvals`). Angezeigt werden persönlich zugewiesene, noch offene Entscheidungen der neuesten offenen Runde im aktiven Mandanten. Voraussetzung sind aktuelle Mandantenmitgliedschaft, Ausschreibungs-/Dokumentleserecht, Freigaberecht Stufe 3 sowie global `tenders.view`. Entzogene Dokument- oder Freigaberechte entfernen die Einträge auch aus Trefferzahl und Suche. Bereits abgegebene Entscheidungen und abgeschlossene Runden erscheinen nicht mehr.

Suche nach Ausschreibung/Unternehmen, 25 Treffer je Seite, Sortierung nach Einreichfrist (ohne Frist zuletzt). Der Link öffnet den bestehenden Freigabevorgang mit Dokumentzugriff und Verlauf; dort werden Rechte und Stand erneut geprüft. Keine Nachrichten, Lesebestätigungen oder Statusänderungen beim Öffnen der Übersicht. Keine neue Migration oder Rollenvergabe.

Nachweise: MariaDB prüft persönliche Zuordnung, Mandantengrenzen, aktuelle Rechte, offene Zustände, wörtliche Suchzeichen, Seitengrenzen und rein lesendes Verhalten. Mehrbenutzer-Browserprüfung deckt Einstieg, Öffnen der eigenen Entscheidung, Rechteentzug, Verschwinden abgeschlossener Entscheidungen sowie Desktop/Mobil ab. Lokale Webkopie aktualisiert; kein Produktivrollout.


### Ausschreibungsfreigaben im persönlichen Schreibtisch

„Heute dran“ zeigt im lokalen Mandantenpilot die neue Gruppe „Ausschreibungen · Freigabe ausstehend“. Sie enthält persönlich zugewiesene offene Entscheidungen mit aktuellen Ausschreibungs-/Dokumentleserechten und Freigaberecht Stufe 3. Zusätzlich gelten `tenders.view`, aktive Mitgliedschaft und gültiger Arbeitsbereich. Die Anzeige basiert auf derselben Abfrage wie „Meine Freigaben“ und erweitert keine Berechtigung.

„Prüfen“ öffnet den bestehenden Freigabevorgang. Angezeigt werden Ausschreibung, Unternehmen, Regel und Einreichfrist; ohne Frist erscheint „Offen“. Auch zukünftige und überfällige Einreichfristen bleiben in dieser Freigabegruppe mit ihrem tatsächlichen Datum. Die Hinweise lassen sich nicht als dauerhafte Favoriten anheften. Bestehende Aufgaben-, Angebots- und Preisabfragegruppen bleiben erhalten.

Höchstens 20 Freigabehinweise je Abruf; weitere Vorgänge stehen unter Ausschreibungen → Meine Freigaben bereit. Beim Laden oder Aktualisieren verschwinden entschiedene Runden und entzogene Rechte. Es gibt kein automatisches Live-Polling und keinen Versand. Fehler beim Teilabruf kennzeichnen die Übersicht als unvollständig. Keine neue Migration, Rechtevergabe oder Produktivbereitstellung.


### 25.09.2026 – Paket der freigegebenen Ausschreibungsunterlagen

Nach erteilter interner Freigabe steht unter „Ausschreibung → Freigabe“ der Link „Freigegebene Unterlagen herunterladen“ zur Verfügung. Die GET-Route `/system/tenders/approval-package?id=<Ausschreibung>&tenant=<Mandant>&round=<Runde>` liefert ein ZIP mit den finalen Dokumenten der aktuellen genehmigten Runde. Der Dateiname enthält Ausschreibungs- und Runden-ID; die enthaltenen Dateien tragen Dokument-ID und ursprünglichen Dateinamen, sodass gleiche Dateinamen nichts überschreiben.

Vor Erstellung werden aktuelle Ausschreibungs-/Dokumentleserechte, Mandanten- und Rundenbezug, Genehmigungsstatus, gesperrter Ausschreibungsstatus sowie der gespeicherte fachliche Fingerabdruck und das Dokumentmanifest erneut geprüft. Offene, abgelehnte oder alte Runden sind kein gültiger Freigabedownload. Veränderte Dateien, Metadaten oder fachliche Inhalte verhindern das gesamte Paket. Die bestehenden ZIP-Grenzen gelten: maximal 100 Dateien und insgesamt 32 MiB unkomprimierte Dokumente. ZIP-Erstellung und Validierung erfolgen innerhalb einer gemeinsamen Transaktion; temporäre Dateien werden auch bei Fehlern entfernt.

Es gelten dieselben Leserechte wie beim vorhandenen Dokumentdownload; Freigabe- oder Schreibrechte werden zum Herunterladen nicht zusätzlich verlangt. Das Paket enthält nur finale Dokumente, keine internen Freigabebegründungen, Benutzerlisten oder technischen Manifeste. Der Download erteilt keine neue Freigabe, verändert keinen Status und bestätigt weder Versand noch Einreichung.

MariaDB-Prüfung: bytegleiche freigegebene Datei im ZIP, Runden-/Mandanten-/Objektgrenzen, entzogene Dokumentrechte, reine Leser, offene/abgelehnte Runden, manipuliertes Manifest, veränderter fachlicher Stand und Dateiintegrität, unveränderter Workflow sowie Transaktionsbesitz. Mehrbenutzer-Browserprüfung: Download durch berechtigten Leser, ZIP-/Attachment-Header, gesperrter Benutzer, Fremdmandant und ungültige Runde. Keine neue Migration oder Produktivbereitstellung; externer Versand/Abgabenachweis bleibt separat offen.

### Extern erfolgte Ausschreibungsabgabe dokumentieren

Webkopie aktualisieren und den geschützten Foundation-Installer ausführen. Dieser installiert `047_local_tenant_tender_submissions.sql` mit `tenant_tender_submissions` und dem Scope `tenders.submission`. Es werden keine Rollen- oder Benutzerrechte automatisch gesetzt. Unter „Einstellungen → Mandanten & Rechte“ heißt der Scope „Ausschreibungsabgabe“ und ist für die zuständigen Rollen beziehungsweise Benutzer auf Stufe 3 zu vergeben. Zusätzlich gelten global `tenders.edit`, Ausschreibungs-Schreibrecht und Dokumentleserecht.

Nach einer genehmigten Runde erscheint unter Ausschreibung → Freigabe „Abgabe dokumentieren“. Das Formular ist ausschließlich für eine bereits tatsächlich extern vorgenommene Einreichung bestimmt. Portal-/Empfängerziel, Fremdsystem-Referenz oder anderer Nachweis und tatsächlicher Zeitpunkt sind Pflicht; interne Notiz ist optional. Der Zeitpunkt darf nicht in der Zukunft liegen, abgesehen von fünf Minuten Toleranz. Das System sendet dabei keine E-Mail und bedient kein Portal.

Die Speicherung prüft den kompletten freigegebenen Stand erneut, hält die Prüfsumme des erzeugten Freigabepakets fest und setzt die Ausschreibung atomar auf `submitted`. Der Nachweis wird danach auf der Freigabeseite angezeigt. Zum Lesen reichen Ausschreibungs- und Dokumentleserecht; das Abgaberecht ist nur für die schreibende Bestätigung nötig. Korrekturen erfolgen nicht durch direkte Datenbankänderungen. Ein fachlicher Storno-/Korrekturablauf für falsch dokumentierte Abgaben ist vor Produktivaktivierung separat festzulegen.

Lokale Prüfung: `php tests/tenant_customer_tenders_mariadb_test.php` und `node tests/tenant_tender_multiuser_browser_test.js` mit den im Kapitel beschriebenen isolierten Laufzeiten. Keine reale Einreichung oder Produktivbereitstellung.

### Ausschreibungsergebnis dokumentieren

Der geschützte Foundation-Installer installiert zusätzlich `048_local_tenant_tender_results.sql` mit `tenant_tender_results` und dem Scope `tenders.result`. Es gibt keine automatische Rollen- oder Benutzerfreigabe. Unter „Einstellungen → Mandanten & Rechte“ heißt der Scope „Ausschreibungsergebnis“ und benötigt für die zuständigen Benutzer Stufe 3. Zusätzlich gelten global `tenders.edit`, Ausschreibungs-Schreibrecht und Dokumentleserecht.

Nach dokumentierter Abgabe erscheint unter Ausschreibung → Freigabe „Ausschreibungsergebnis dokumentieren“. Der externe Nachweis und Entscheidungszeitpunkt sind Pflicht. Bei „Verloren“ ist zusätzlich eine Begründung erforderlich. Die Speicherung prüft Abgabe, genehmigte Runde, fachlichen Stand und finale Dateien erneut und setzt atomar `won` oder `lost`. Das freigegebene Paket bleibt abrufbar.

`tenant_tender_results` vollständig sichern und bei Restore gemeinsam mit `tenant_tender_submissions`, Freigaberunden und Ausschreibungen wiederherstellen. Direkte Datenbankkorrekturen vermeiden; ein fachlicher Korrektur-/Widerrufsablauf ist noch nicht produktiv freigegeben. Lokale Prüfung erfolgt mit denselben MariaDB- und Mehrbenutzer-Browsertests wie der Abgabeablauf; Ergebnisdarstellung wurde bei 1440 und 390 Pixel geprüft.

### Falsche Abgabe oder falsches Ergebnis zurücknehmen

Migration `049_local_tenant_tender_corrections.sql` muss vor dem zugehörigen Code installiert werden. Sie ergänzt die Tabellen `tenant_tender_result_withdrawals` und `tenant_tender_submission_withdrawals` sowie die Scopes „Ausschreibungsergebnis korrigieren“ (`tenders.result.correction`) und „Ausschreibungsabgabe korrigieren“ (`tenders.submission.correction`). Es gibt keine automatische Rechtevergabe. Beide Korrekturrechte benötigen Stufe 3; zusätzlich gelten global `tenders.edit`, Ausschreibungs-Schreibrecht und Dokumentleserecht.

Ein aktives Ergebnis wird zuerst mit Pflichtgrund zurückgenommen; der Status wird wieder `submitted`. Danach kann ein korrigiertes Ergebnis erfasst oder auch die zugrunde liegende Abgabe mit eigenem Pflichtgrund zurückgenommen werden. Die Abgaberücknahme setzt den Status auf `approval`; danach ist eine neue Abgabe zur weiter gültigen genehmigten Runde möglich. Frühere Belege und Gründe erscheinen im Korrekturverlauf und dürfen nicht manuell gelöscht oder geändert werden.

Backup und Restore müssen Freigaberunden, Abgaben, Ergebnisse und beide Rücknahmetabellen gemeinsam erhalten. Reihenfolge bei einer kontrollierten Datenbereinigung: zuerst Ergebnisrücknahmen, dann Abgaberücknahmen, danach Ergebnisse, Abgaben und zuletzt Freigaberunden. Die lokale Endabnahme umfasst den kompletten Zyklus Gewinn → Ergebnisrücknahme → Abgaberücknahme → Ersatzabgabe → Verlust sowie Rechteentzug, Rollback, Wiederholung und Desktop/Mobil.

### Abschlussarchiv einer Ausschreibung

Vor Codeaktivierung Migration `050_local_tenant_tender_archives.sql` über den geschützten Foundation-Installer installieren. Sie legt `tenant_tender_archives` und den administrierbaren Scope „Ausschreibungs-Abschlussarchiv“ (`tenders.archive`) an. Es gibt keine automatische Rollen- oder Benutzerfreigabe. Zuständige Benutzer benötigen Stufe 3 sowie global `tenders.edit`, Ausschreibungs-Schreibrecht und Dokumentleserecht. Berechtigte Leser benötigen das Archivrecht zum späteren Download nicht.

Nach einem aktiven Ergebnis erscheint unter Ausschreibung → Freigabe „Abschlussarchiv erstellen“. Die ZIP-Datei wird unter `storage/tender_archives/JJJJ/MM/<Ausschreibung>/` mit zufälligem Namen und Rechten 0440 gespeichert. Der Webprozess benötigt Schreibrecht auf `storage`, direkte öffentliche Auslieferung dieses Verzeichnisses darf nicht eingerichtet werden. Maximale Archivgröße ist 35 MiB. Ein Archiv kann weder ersetzt noch gelöscht werden; bei einer späteren Ergebniskorrektur wird es als ersetzt angezeigt und bleibt abrufbar.

Backup und Restore müssen `tenant_tender_archives` und `storage/tender_archives` gemeinsam behandeln. Nach der Wiederherstellung stichprobenartig über die Anwendung herunterladen; Größe, SHA-256 und ZIP-Lesbarkeit werden dabei geprüft. Verwaiste Dateien nicht ohne Abgleich mit der Tabelle löschen. Lokale Prüfung: `php tests/tenant_customer_tenders_mariadb_test.php`, `php tests/tenant_route_policy_test.php` und `node tests/tenant_tender_multiuser_browser_test.js`. Keine Produktivmigration oder externe Übertragung ist Bestandteil des lokalen Pakets.

### Freigegebenes Ausschreibungspaket per E-Mail einreichen

Migration `051_local_tenant_tender_deliveries.sql` muss vor dem zugehörigen Code installiert werden. Sie ergänzt `tenant_tender_deliveries` sowie die Scopes „Ausschreibung per E-Mail einreichen“ (`tenders.delivery`) und „Ausschreibungsversand klären“ (`tenders.delivery.reconcile`). Rechte werden nicht automatisch vergeben. Versand benötigt Stufe 3, global `tenders.edit`, Ausschreibungs-Schreibrecht und Dokumentleserecht. Das Klärungsrecht separat und nur an zuständige Benutzer vergeben.

Vor Aktivierung müssen die mandanteneigenen Maileinstellungen vollständig eingerichtet und getestet sein. Der Ablauf verwendet keinen globalen Absender und kein globales Microsoft-Konto. Unter Ausschreibung → Freigabe → Einreichung per E-Mail wird ein aktiver Ansprechpartner des zugeordneten Unternehmens per Livesuche gewählt. Das erneut geprüfte Freigabe-ZIP wird als Anhang gesendet. Nach Transportbestätigung entsteht automatisch der Abgabenachweis; danach folgt der bestehende Ergebnisablauf.

Status `sending` älter als 15 Minuten oder `uncertain` bedeutet: Mailserverprotokoll und gegebenenfalls Empfänger prüfen, keinesfalls blind erneut senden. Mit Pflichtbegründung „Als versendet bestätigen“ erzeugt den Abgabenachweis ohne neue Mail; „Als nicht versendet bestätigen“ erlaubt anschließend einen neuen manuellen Versuch. `failed` bezeichnet nur diese bestätigte Nichtzustellung. Die lokale Testinstallation sperrt echte Transporte; der Integrationstest verwendet einen In-Memory-Transport.

In Backup, Restore und Monitoring `tenant_tender_deliveries` aufnehmen. Nach Restore müssen Versand- und Abgabenbelege auf dieselbe Ausschreibung, Freigaberunde und Paketprüfsumme zeigen. Lokale Prüfung mit MariaDB-Gesamttest, Routenrichtlinie und Mehrbenutzer-Browserablauf. Keine Produktivmigration oder reale Nachricht im lokalen Paket.

### Widerrufbare Kundenlinks für Ausschreibungspakete

Migration `052_local_tenant_tender_public_links.sql` muss vor dem Code installiert werden. Sie legt `tenant_tender_public_links`, `tenant_tender_public_link_accesses` und den Scope „Ausschreibungs-Kundenlinks“ (`tenders.public_link`) an. Rechte werden nicht automatisch vergeben. Anlage und Widerruf benötigen Stufe 3, global `tenders.edit`, Ausschreibungs-Schreibrecht und Dokumentleserecht. Leser mit Ausschreibungs- und Dokumentrecht sehen die Linkhistorie, können jedoch ohne dieses Recht weder Token erzeugen noch Links widerrufen.

Unter Ausschreibung → Freigabe → Kundenlinks werden ein aktiver Ansprechpartner des zugeordneten Unternehmens und 7 bis 90 Tage Laufzeit gewählt. Das vollständige Bearer-Token wird nur unmittelbar nach erfolgreicher Anlage angezeigt und darf nicht in Tickets, Logs oder Projektunterlagen übernommen werden. Danach lässt sich der Link nicht wiederherstellen; bei Verlust einen neuen Link anlegen und den alten mit Pflichtgrund widerrufen. Das System speichert nur SHA-256 des Tokens, Empfänger-Snapshot, Paketbezug und Nachweise.

Die Paketkopie liegt mit Rechten 0440 unter `storage/tender_public_packages/JJJJ/MM/<Ausschreibung>/`. Dieses Verzeichnis niemals direkt im Webserver freigeben. Der erzeugte URL hält das Token ausschließlich im Fragment `#token=…`, damit es nicht in Request- und Proxylogs gelangt. `/tender/package` entfernt das Fragment clientseitig, `POST /tender/package-access` prüft die Freigabe und hinterlegt für 30 Minuten nur den Token-Hash in der anonymen Sitzung; `/tender/package-download` enthält danach lediglich die Link-ID. Request-Bodies dieser Route dürfen ebenfalls nicht protokolliert werden. Die Prüfungen umfassen Mandantendomain, aktivierten Arbeitsbereich, Freigaberunde, Ablauf, Widerruf, Pfad, Größe und beim Download SHA-256. Apache muss für alle drei Pfade die anwendungsseitige `Referrer-Policy: no-referrer` erhalten; die mitgelieferte `public/.htaccess` setzt diese Ausnahme. Bei anderer Webserverkonfiguration gleichwertig abbilden.

Backup und Restore müssen beide Tabellen und `storage/tender_public_packages` aus demselben Stand enthalten. Zugriffsnachweise enthalten keine rohe IP-Adresse oder Browserkennung, sondern ein pseudonymisiertes Merkmal; sie bleiben dennoch betriebliche Nachweisdaten und sind entsprechend dem festgelegten Aufbewahrungskonzept zu behandeln. Nach Restore einen synthetischen gültigen Link über die Anwendung prüfen, anschließend widerrufen und den 404-Zugriff bestätigen. Lokale Prüfung: `php tests/tenant_customer_tenders_mariadb_test.php`, `php tests/tenant_route_policy_test.php` und der Mehrbenutzer-Browsertest. Keine Produktivmigration und keine Aktivierung der alten Ergebnisdokumentlinks.

### Ungewissen Angebotsversand klären

Migration `053_local_tenant_offer_delivery_reconciliation.sql` muss nach der bestehenden Angebotsversandmigration installiert werden. Sie erweitert `tenant_offer_deliveries` um den Status `failed`, Klärungsergebnis, Pflichtgrund, Bearbeiter, Zeitpunkt und einen eigenen Wiederholungsschlüssel. Zusätzlich entsteht der Scope „Angebotsversand klären“ (`offers.delivery.reconcile`). Rechte werden nicht automatisch vergeben. Zuständige Benutzer benötigen Stufe 3; außerdem bleiben global `offers.mail`, `action.offers.pdf.send`, der Angebotsumfang und der aktive Arbeitsmandant Voraussetzung.

Ein Status `uncertain` oder ein seit mindestens 15 Minuten offener Status `sending` darf nie automatisch erneut versendet werden. Zuerst Mailserverprotokoll, Transportantwort und gegebenenfalls Empfänger prüfen. Unter Angebot → PDF versenden zeigt der Versandverlauf danach zwei begründungspflichtige Entscheidungen:

- **Als nicht versendet bestätigen:** setzt den Versuch auf `failed`; erst danach ist ein neuer, ausdrücklich ausgelöster Versand möglich.
- **Als versendet bestätigen:** löst keinen Transport aus, archiviert erneut exakt den freigegebenen PDF-Stand, setzt das Angebot atomar auf `sent` und hält die Entscheidung im Workflow-Audit fest.

Ein fehlgeschlagenes Audit oder Archivieren rollt Status, Klärungsbeleg und neue Datei gemeinsam zurück. Die ursprüngliche ungewisse Zeile bleibt dann gesperrt. Backup und Restore müssen `tenant_offer_deliveries`, `tenant_offer_approval_documents`, `tenant_offer_workflow_audit`, `offer_documents` und `storage/offer_pdf_archive` aus demselben Stand enthalten. Offene `sending`-/`uncertain`-Zeilen betrieblich überwachen, aber nie per SQL pauschal auf `failed` setzen. Lokale Prüfung: `php tests/tenant_offer_workflow_mariadb_test.php`, `php tests/tenant_route_policy_test.php` und `node tests/tenant_offer_operation_browser_test.js`. Der Browserlauf erzeugt keine reale Nachricht.
### Angebots-Kundenlinks, 28.09.2026

Migrationen 054 und 055 werden vom lokalen Foundation-Installer eingespielt. Den ausdrücklich lokalen Schalter mit `php tools/local-test/prepare-tenant-offer-public-links.php` aktivieren; der Befehl erzeugt oder aktiviert keine Links. Danach steht beim freigegebenen synthetischen Angebot `/system/offers/send-link-mail` zur Verfügung. Jeder Link enthält eine unveränderliche Kopie des genehmigten PDFs unter `storage/offer_public_documents`, zeigt das geheime Token einmal und kann begründet widerrufen werden. Nur in diesem einmaligen Bildschirm erscheint die Versandmaske. Im lokalen Betrieb bleibt ihr externer Versandknopf gesperrt; die Integration verwendet einen isolierten In-Memory-Transport.

Prüfungen: `php tests/tenant_offer_workflow_mariadb_test.php`, `php tests/tenant_route_policy_test.php`, `php tests/router_declarative_permissions_test.php` sowie `PLAYWRIGHT_CHANNEL=chrome NODE_PATH=/private/tmp/weconnect-ui-tests/node_modules node tests/tenant_offer_operation_browser_test.js`. Der Browserlauf prüft Linkanlage, lokale Versandsperre, ungewissen Linkversand und begründete Klärung, Fragmententfernung, öffentlichen PDF-Download, Widerruf und 1440/390 Pixel. Er verwendet ausschließlich synthetische Daten und sendet keine Nachricht. Screenshots: `offer-customer-link-created-*.png`, `offer-customer-links-*.png` und `offer-customer-document-*.png` im lokalen Runtime-Verzeichnis.

Vor einer produktiven Aktivierung Migrationen 054/055, schreibbares `storage/offer_public_documents` mit nicht öffentlicher Verzeichnisauflistung, konsistente Sicherung, Mandanten-Mailkonfiguration und Einstiegsdomain prüfen. Die mitgelieferte `.htaccess` erzwingt für `/angebot`, `/angebot/access` und `/angebot/download` `Referrer-Policy: no-referrer`; bei anderer Webserverkonfiguration gleichwertig setzen. `TENANT_PUBLIC_OFFER_LINKS=1` erst danach aktivieren. Alte Werte aus `offers.public_access_token` nicht in die neue Tabelle kopieren. Ungeklärte Versuche nie per SQL freigeben oder automatisch wiederholen.

### Interner Angebotsversand, 28.09.2026

Der Foundation-Installer spielt Migration `056_local_tenant_offer_internal_deliveries.sql` aus `tools/local-test/tenant-offer-internal-deliveries.sql` ein. Danach verwendet `/system/offers/send-internal-mail` im Mandantenmodus den neuen Controller und Service. Die Livesuche zeigt nur aktive Mitglieder des Testmandanten mit gültiger E-Mail-Adresse und PDF-Leserecht am synthetischen Angebot. Der lokale Echttransport bleibt gesperrt; Integrationsfälle verwenden einen injizierten In-Memory-Transport.

Prüfungen: `php tests/tenant_offer_workflow_mariadb_test.php`, `php tests/tenant_route_policy_test.php`, `php tests/router_declarative_permissions_test.php` sowie `PLAYWRIGHT_CHANNEL=chrome NODE_PATH=/private/tmp/weconnect-ui-tests/node_modules node tests/tenant_offer_operation_browser_test.js`. Der Browserlauf prüft Empfängersuche/-auswahl, lokale Versandsperre, ungewissen internen Versuch, begründete Klärung und responsive Ansichten. Screenshots: `offer-internal-delivery-1440.png` und `offer-internal-delivery-390.png` im lokalen Runtime-Verzeichnis. Es wird keine echte Nachricht versendet.


### Kontaktbezogene Angebotsfreigabe – 02.10.2026

`tools/local-test/prepare-tenant-foundation.php` übernimmt zusätzlich die separate Datei `_database/staged/tenant-offer-contact-notifications/offer_contact_notifications_01.sql` als neue lokale Migration `061_local_tenant_offer_contact_notifications.sql`. Vorhandene Migrationsdateien und Prüfsummen bleiben unverändert. Der Guard und die Beschränkung auf den lokalen synthetischen Bestand bleiben bestehen. Die gemeinsame lokale Webdatenbank wurde bei dieser Umsetzung nicht neu aufgebaut; die Schema-/Workflow-Prüfungen liefen in eigenen anschließend gelöschten Datenbanken. Keine lokalen SQL-Hilfstabellen auf Produktion anwenden.
