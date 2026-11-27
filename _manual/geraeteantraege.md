# Gerätefreigabe über die Loginmaske

Stand: 10.10.2026. Lokal umgesetzt und geprüft; die Paketdateien stehen im normalen Projektordner zum Nutzerupload bereit. Kein Agenten-Upload, keine produktive Migration oder Gerätefreigabe.

## Ablauf

- „Gerätefreigabe beantragen“ erscheint in beiden bestehenden Loginmasken ausschließlich in den aktiven `trusted_networks`. Es gelten die vorhandene IPv4-/IPv6- und vertrauenswürdige Proxy-Erkennung. Ein VPN zählt mit, sofern seine Ausgangsadresse bereits freigegeben ist. Keine neuen Netzwerke, Ausnahmen oder automatische Freigaben.
- Der Button startet über `/system/login/device-request` unmittelbar den konfigurierten Login: bei aktiviertem Microsoft-Login direkt den bestehenden Microsoft-Anmeldeprozess, sonst das Passwortformular. Als festes Ziel nach erfolgreicher Anmeldung wird `/system/device-requests/new` vorgemerkt; ein weiterer Klick auf „Mit Microsoft 365 anmelden“ entfällt. Die normale Anmeldung einschließlich eingerichteter Faktoren und Mandanten-Zugangsprüfung bleibt erforderlich. Bei noch fehlender Anmeldung steht „Antrag gestartet. Melden Sie sich jetzt an, um die Gerätefreigabe zu beantragen.“ in der Loginmaske.
- Das bereits bestehende Verhalten, dass nach erfolgreicher Anmeldung im vertrauenswürdigen Netz keine bestehende Gerätebindung vorausgesetzt wird, bleibt unverändert. Die Netzadresse allein authentifiziert niemanden.
- Der Benutzer bezeichnet sein Gerät und bestätigt einen WebAuthn-Schlüssel mit PIN/Biometrie. Der Schlüssel wird ausschließlich als offener Antrag gespeichert und ist noch kein gültiges Anmeldegerät. Pro Konto höchstens fünf neue Anträge in 24 Stunden; Anträge gelten sieben Tage, Registrierungs-Challenges zehn Minuten und nur einmal.
- Aktive globale Sysadmins erreichen „Geräteanträge“ im gemeinsamen Kopf der Benutzerübersicht (`/system/users`). Dort sind Freigeben und Ablehnen möglich. Superadmin, normale Benutzer, gesperrte Konten sowie Rollenansicht/Impersonation erhalten keine Freigabeberechtigung. Antragstellung über Impersonation oder Browser-Testzugang ist ausgeschlossen.
- Bei Freigabe wird genau der beantragte öffentliche Schlüssel in die bestehende Geräteverwaltung übernommen. Antrag, Entscheider und Geräteanlage werden atomar protokolliert. Die gemeinsame `SysadminAccess`-Prüfung wird innerhalb der Transaktion mit Sperre wiederholt. Rollenentzug, Kontosperre, Ablauf und doppelte Entscheidungen werden abgefangen.
- Antragsteller sehen ihre letzten 20 Anträge und deren Entscheidung nach erneutem Laden. Die Sysadmin-Liste zeigt gültige offene Anträge, 50 pro Seite. Es gibt keine automatische E-Mail, SMS oder Push-Benachrichtigung.
- Widerruf freigegebener Geräte erfolgt weiterhin in der bestehenden Benutzerverwaltung. Der Antrag dokumentiert die damalige Entscheidung; spätere Gerätewiderrufe ändern diese historische Entscheidung nicht. Bestehende Einladungslinks und Geräte werden nicht verändert.
- Die Registrierung bleibt bei jedem Schritt auf vertrauenswürdige Netzwerke beschränkt. Die Sysadmin-Entscheidung darf aus einer regulär authentifizierten, berechtigten Sitzung auch außerhalb erfolgen. Die spätere externe Anmeldung bleibt dem bestehenden Geräteprüfungsablauf unterworfen.
- Die bestehende WebAuthn-Unterstützung bleibt erhalten: Auch synchronisierte Passkeys sind möglich. Dies ist kein Nachweis eines ausschließlich physischen Firmencomputers.

## Upload und Migration

Exakter Paketumfang und SHA-256-Werte: `geraeteantraege-upload.json`. Alle Paketdateien stehen an ihren angegebenen relativen Projektpfaden. Der Paketnachweis filtert „SFTP: Upload Changed Files“ nicht: Dieser Befehl überträgt weiterhin sämtliche geänderten/neuen Git-Dateien, auch aus anderen Arbeitspaketen. Neue Controller/Services/Views/JavaScript zuerst, danach Aufrufer und die zusammengehörige Routendatei bereitstellen. Vorher betroffene Serverdateien sichern; zwischenzeitliche Änderungen erhalten. Keine laufenden Dateien mit unvollständigen Übertragungsständen ausliefern.

Die neue Migration `_database/migrations/403_device_registration_requests.sql` legt lediglich zwei zusätzliche Tabellen an, ohne Bestandskonten, Geräte oder Einladungen zu ändern. Wiederholbar mit `CREATE TABLE IF NOT EXISTS`; keine Bestandsdatenmigration und keine Runtime-DDL. Ohne beide Tabellen bleibt der neue Button verborgen, der bisherige Login bleibt unverändert. Die Schemaeinrichtung aktiviert das neue Antragsangebot in den bereits freigegebenen Netzwerken; sie genehmigt kein Gerät.

Nach vollständigem Dateiupload die begrenzte Schemaeinrichtung verwenden:

```sh
php tools/device-registration-requests.php
# Vorschau prüfen; danach ausschließlich dieses Paket anwenden:
php tools/device-registration-requests.php --apply
php tools/device-registration-requests.php
```

Das Werkzeug nutzt den vorhandenen `MigrationRunner::migrateSelected()`, protokolliert ausschließlich `403_device_registration_requests.sql` und lässt andere offene Migrationen unberührt. Es prüft zuvor die erforderlichen Spalten der vorhandenen Geräteverwaltung. Ohne `--apply` ist der Aufruf eine Vorschau; erneut ausgeführte Einrichtung erhält Anträge und Entscheidungen. Der allgemeine Status kann zusätzlich mit `php tools/migrate.php status` geprüft werden. Keine pauschale Baseline setzen und keine unbekannten älteren oder parallelen Migrationen mit ausführen.

Rückweg: die abgegrenzten Laufzeitdateien aus der Sicherung wiederherstellen und die neu hinzugefügten Routen entfernen; zusätzliche Tabellen und historische Entscheidungen erhalten. Kein Datenbank-Restore und keine pauschale Geräte-Löschung. Bereits freigegebene Geräte bleiben reguläre Geräte der bestehenden Verwaltung und können dort gezielt widerrufen werden.

Das neue JavaScript und das verwendete WebAuthn-Skript werden in der Antragsseite mit Inhalts-Hash referenziert. Nach Upload und Migration bei normalem Neuladen die neue Asset-URL, Antragsbutton und Sysadmin-Zugang prüfen.

## Prüfstand und offene Abnahme

### Direkter Loginstart vom 10.10.2026

Die neue öffentliche GET-Route `/system/login/device-request` dient ausschließlich dem Start der Anmeldung. Der Service prüft beide Antragstabellen und das aktuelle vertrauenswürdige Netzwerk vor dem Vormerken des festen internen Antragsziels. Keine frei wählbare Rücksprungadresse, keine Konto-/Gerätefreigabe und keine Datensatzanlage am öffentlichen Einstieg. POST-Anträge bleiben ausschließlich am unveränderten geschützten Antragspfad. Microsoft-OAuth-State, Callback, weitere Anmeldeprüfungen und Sysadmin-Entscheidung bleiben im vorhandenen Ablauf. Bei Loginabbruch bleibt das Antragsziel für einen erneuten Anmeldeversuch erhalten; keine automatische Wiederholung/Weiterleitungsschleife auf der allgemeinen Loginmaske.

Zusammengehörige Laufzeit-Nachlieferung (in dieser Reihenfolge, Aufrufer zuletzt):

1. `app/Services/DeviceRegistrationRequestService.php`
2. `app/Http/Controller/DeviceRegistrationRequestController.php`
3. `app/Http/routes.php`
4. `public/admin/login/index.php`
5. `public/admin/login/password/index.php`

Keine zusätzliche Migration oder Assetänderung. Vorher diese Dateien sichern. Rückweg für diese Nachlieferung: beide Login-Aufrufer und dann die zugehörige Route/Controller-/Service-Version gemeinsam auf den gesicherten Stand zurückstellen; Geräte und Anträge erhalten. Der ursprüngliche Geräterequest-Migrationsbedarf ist davon unabhängig.

Prüfungen: neue Service-/Callback-Regression mit synthetischem Microsoft-Transport (Start, OAuth-State, Fehler und erfolgreiche Rückkehr zum Antrag, Passwortalternative, deaktiviertes Netzwerk und fehlendes Schema); neue HTTP-Regression über tatsächliche Controller/Router bis zum Microsoft-Autorisierungsredirect, ohne Microsoft aufzurufen, inklusive manipuliertem Rücksprungparameter, unberechtigtem externen Aufruf und Passwortformular. Deklarative Routen, bestehende Login-/Passwortdrossel-/Gerätesitzungsregressionen und native MariaDB-Gerätefreigabetests bestanden. Syntax der neun betroffenen PHP-Dateien geprüft.

Beide Loginvarianten lokal bei 1440 × 900 und 390 × 844 visuell geprüft. Bestehende Login-Karte, UIkit-Button und Hinweisgestaltung unverändert, ausschließlich das Linkziel geändert; keine Rücksprungaktion vorhanden oder ergänzt. Die dokumentierte mobile Marken-Engstelle bleibt unverändert. Laufzeitbasis vor Bereitstellung nochmals mit dem Server lesend abgeglichen. Paket steht im Projektordner zum Nutzerupload; kein Agenten-Upload und keine produktive Microsoft-Anmeldung. Nach Upload ist die echte Microsoft-Anmeldung mit Rückkehr zum eigenen Geräteantrag noch im Zielsystem abzunehmen.

Sicherheitsumfang: keine neue Abhängigkeit, externe Zieladresse oder Authentifizierungsfreigabe. Bestehende Anmelde- und Geräteprüfungen bleiben wirksam; der öffentliche Einstieg prüft die Netzwerkbeschränkung serverseitig. Keine Änderung rechtlicher/betrieblicher NIS2-Zuständigkeiten oder Konformitätsaussage.


### Textkorrektur vom 10.10.2026

Der Hinweis bestätigt den Start und nennt die Anmeldung als nächsten Schritt. Für diese Nachlieferung sind ausschließlich `public/admin/login/index.php` und `public/admin/login/password/index.php` als Laufzeitdateien hochzuladen; keine zusätzliche Migration und keine geänderten Assets. Die bisherigen Serverversionen wurden unmittelbar vor Bereitstellung lesend abgeglichen und entsprachen der lokalen Ausgangsbasis. Kein Agenten-Upload dieser Korrektur.

PHP-Syntax und isolierter HTTP-Ablauf geprüft: Weiterleitung nach Start, Hinweis in beiden Loginvarianten, kein Hinweis beim normalen Einstieg und kein Antragsbutton außerhalb des vertrauenswürdigen Netzes. Beide Masken bei 1440 × 900 und 390 × 844 visuell geprüft; Hinweis vollständig lesbar. Das gemeinsame `uk-alert-primary`-Muster mit `role="status"` bleibt erhalten; keine Rücksprungaktion vorhanden oder ergänzt. Die bereits dokumentierte schmale Markenanzeige bleibt unverändert. Produktive Sichtprüfung des neuen Textes nach Nutzerupload offen.

Sicherheitsrelevanter Umfang: reine Textänderung; Anmeldung/MFA, Netzprüfung, Sysadmin-Freigabe, Protokollierung und Datenhaltung unverändert. Keine neue Abhängigkeit, Verarbeitung, Betriebsfreigabe oder rechtliche Einordnung; keine NIS2-Konformitätsaussage.


- Ausgangsstand der beiden Loginmasken, Benutzerübersicht, Routen, `TrustedNetworkService`, `LoginSessionService`, `Auth`, `SysadminAccess` und `WebAuthn` ausschließlich per SFTP gelesen und mit der lokalen Basis verglichen: identisch. Produktive Loginmaske und Benutzerübersicht lesend im Browser aufgenommen.
- Isolierte MariaDB 10.11, nur lokaler Socket, keine Netzwerkverbindung/Jobs: echte WebAuthn-Registrierungsdaten mit synthetischem P-256-Schlüssel, Kontozuordnung, IPv4/IPv6, gefälschte Proxyheader, Netzwechsel, fehlende Anmeldung, fehlende Benutzerverifikation, falsche Herkunft, Ablauf, Wiederholung, Sysadmin ohne Einzelgrants, normaler Benutzer, Superadmin, gesperrter Sysadmin, Rollenentzug, gesperrtes Zielkonto, Ablehnung, Tageslimit, erneute Migration. Pflichtprotokollfehler rollen Entscheidung und Geräteanlage zurück.
- HTTP-Prüfung mit synthetischen Sitzungen über echten Router, `Auth`, CSRF und Controller: Weiterleitung zur Anmeldung, innen/außen sichtbarer Button, fehlendes CSRF, Antrag mit kryptografischer Testantwort, erneutes Laden, geschützte Sysadmin-Ansicht und tatsächliche Freigabe. Kein produktives Microsoft-Login und keine Registrierung eines echten Geräts durch Tests.
- JavaScript-Prüfung: tatsächlicher `_csrf`-Feldname, Requestheader, Gerätebezeichnung, Weitergabe an vorhandene WebAuthn-Funktion, Fehler- und Sitzungsablaufbehandlung, Doppelklickschutz.
- Bestehende Regressionen für Geräte-Pairing, Login-Services, Passwortdrosselung, Geräte-Sitzungspolitik und OAuth-Loginmaske bestanden. Gezielte deklarative Geräte-Routentests, PHP-Syntax, JavaScript-Syntax und Grafikrichtlinien-Check ausgeführt. Der allgemeine `router_declarative_permissions_test.php` scheitert bereits im unveränderten Projektstand an der Zuordnung von `/system/settings/offer-numbering`; dieser fachfremde Test wurde nicht angepasst. Der globale Grafikcheck meldet vorhandene Warnungen; keine neuen Warnungsmuster durch dieses Paket.
- Gemeinsame Muster: bestehende Loginbuttons, `Ui::button`, `page_back_action()` im Kopf, `wc-section`, `wc-form-grid`/`wc-field`, globale Status-/Paginierungsstile. Kein gemeinsames CSS verändert. Neue Seiten lokal bei Desktopbreite sowie 390/320 px visuell geprüft, einschließlich langer Inhalte, leerem/befülltem Gerätefeld und der gesamten Formularfläche. Feldoberkanten am Desktop im Browser abgeglichen; Rücksprung jeweils einmal im Kopf.
- Die lokale Layoutvorschau rendert die tatsächlichen Views und den tatsächlichen gemeinsamen Header mit synthetischen Konten; produktive Navigation und Microsoft-Anmeldung sind kein Bestandteil dieser Vorschau.

Offen / Abschlusskriterien:

1. Nutzerupload und Migration 403 noch auszuführen; anschließend ausgelieferte Seiten und normal neu geladene Assets auf Desktop/Mobil prüfen. Eine produktive echte Gerätefreigabe benötigt einen konkret vorgesehenen Benutzer und ein tatsächliches Gerät; keine operativen Wegwerftests.
2. Vorhandene mobile Engstellen in der unveränderten Login-Markenleiste und im bisherigen Inhalt der Benutzerübersicht wurden im lokalen Vorher-/Nachher-Vergleich bei 320 px festgestellt. Das neue Geräteantragsangebot bleibt erreichbar (Verwaltungszugang deshalb im gemeinsamen Seitenkopf). Die bestehenden Bereiche wurden nicht umgestaltet. Eine gesonderte Korrektur erfordert einen entsprechenden Auftrag; keine uneingeschränkte mobile Abnahme der Bestandsseiten behauptet.

## Lokale Reproduktion

```sh
bash tools/local-test/device-requests-mariadb.sh start
php tests/device_registration_requests_mariadb_test.php
node tests/device_registration_request_js_test.js
# In einer frischen synthetischen Browser-Datenbank:
php tests/support/device_request_preview_setup.php
php -S 127.0.0.1:8097 -t public tests/support/device_request_preview.php
# Zweites Terminal:
php tests/device_registration_requests_http_test.php
```

Die Vorschau akzeptiert ausschließlich Loopback und verwendet ausschließlich die gesonderte lokale Testinstanz. Einstieg `/fixture/session?actor=2` (Antragsteller) oder `actor=1` (Sysadmin), optional `network=outside`. Die HTTP-Tests erzeugen synthetische Anträge und unterliegen demselben Tageslimit; nach mehreren Testläufen die eigens erstellte Browser-Testdatenbank gezielt neu anlegen. Testhilfen sind keine produktiven Einstiegspunkte.

## Gerät je Domain (23.11.2026)

Geräte und Anträge sind an die Domain gebunden, auf der sie registriert wurden (WeCombi, GlobalMind, Wenzel getrennt). Antrag bzw. Registrierungslink daher auf der Domain stellen/erzeugen, auf der das Gerät genutzt wird. Details: `webauthn-geraet-je-domain.md`.
