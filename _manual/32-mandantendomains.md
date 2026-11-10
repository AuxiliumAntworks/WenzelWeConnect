# Mandantendomains

Stand: 23.09.2026. Lokal vorbereitet, nicht produktiv bereitgestellt.

## Zuordnung und Hosting

| Mandant | Kanonische Adresse | Status |
|---|---|---|
| Wenzel | https://weconnect.wenzel-logistics.com | Bestehender Betrieb |
| GlobalMind | https://weconnect.global-mind.at | Eigene Domain, operative Freigabe ausstehend |

Der Betreiber bestätigt denselben Server und dasselbe `public`-Verzeichnis. Keine zweite Codekopie oder Datenbank allein wegen der Domain anlegen. Die DNS-Abfrage am 21.09.2026 lieferte Cloudflare-Adressen; die Nameserver von `global-mind.at` liegen bei Cloudflare. Das bestätigt keine vollständige TLS-/Origin-Konfiguration.

`Einstellungen → Mandanten & Rechte → Mandantenpflege → Einstiegsdomain` ist die maßgebliche Zuordnung. Migration 018 ergänzt `app_tenants.entry_domain` mit zunächst eindeutigem Datenbankindex und belegt Wenzel sowie GlobalMind vor; WeCombi bleibt leer. `App\Tenancy\TenantDomain` liest diese Einstellung und liefert kanonische HTTPS-Basisadressen ohne Rückgriff auf `APP_URL`, Request-Parameter oder Forwarded-Header. Der lokale Testhost `127.0.0.1:8088` bzw. `localhost:8088` gehört ausschließlich im lokalen Pilot zu Wenzel. Unbekannte Hosts erhalten in der neuen öffentlichen Linkprüfung keine Mandantenzuordnung. Die bisherige globale URL-Erzeugung ist noch nicht vollständig auf diese Klasse umgestellt.

Eine Domain ist keine Berechtigung. Die operative Freigabe muss zusätzlich Benutzerstatus, Mitgliedschaft, Rollen, Objektumfang und aktiven Mandanten prüfen. Ein bloßer Domainalias würde derzeit auch globale Wenzel-Abläufe erreichbar machen.

## Einstiegsdomain bearbeiten

Lokal: `/admin/settings/tenants`, beim Mandanten „Bearbeiten“ wählen. Nur berechtigte zentrale Mandantenadministratoren dürfen speichern. Das Feld akzeptiert einen Hostnamen ohne Schema, Port, Pfad oder Wildcard; Großbuchstaben und ein abschließender Punkt werden vereinheitlicht. Für internationale Namen die ASCII-/Punycode-Schreibweise verwenden. Eine leere Eingabe entfernt die Zuordnung. Mehrere Mandanten dürfen dieselbe Einstiegsdomain verwenden; Migration 342 (lokaler Pilot: 034) ersetzt dafür den eindeutigen durch einen normalen Suchindex. Das Mandantenkürzel bleibt eindeutig.

Änderungen sind an Benutzer, Mandant und Formularversion gebunden und werden atomar mit alter/neuer Domain protokolliert. Nach einer Änderung entfällt die Zuordnung des bearbeiteten Mandanten zum alten Host; andere Mandanten dürfen diesen weiter verwenden; es wird keine automatische Weiterleitung eingerichtet. Ohne Domain gibt es keine kanonische URL und keinen Wenzel-Fallback. Der lokale Testhost bleibt unabhängig von dieser Einstellung für die synthetische Wenzel-Vorschau reserviert.

Das Feld konfiguriert die Anwendungszuordnung, weder DNS noch Plesk/TLS. Es aktiviert keine Benutzer, Rollen oder Arbeitsbereiche. Der Arbeitsmandantenwechsel im lokalen Pilot verwendet jetzt diese Zuordnung. Die Anmeldung und Sitzungsprüfung verwenden im lokalen Pilot ebenfalls die Zuordnung (siehe unten). Produktive Anmeldung und weitere Mail-/Joblinks bleiben offen. Die anfängliche Sperre für die bereits aufgeschaltete GlobalMind-Domain bleibt als Übergangsschutz bestehen und wird durch eine Stammdatenänderung nicht entfernt oder auf weitere Webserver-Hosts ausgerollt. Weitere Domains erst nach separater Absicherung am Webserver aufschalten.

Installation ausschließlich im abgeschotteten lokalen Testbestand: `php tools/local-test/prepare-tenant-foundation.php`, danach `python3 tools/local-test/prepare-web-copy.py --refresh`. Keine manuelle Bearbeitung bereits angewendeter Migrationen. Migration 018 muss vor der aktualisierten Mandantenpflege/Domainauflösung installiert sein. Für produktive Verwaltung nach Migration 340/341 zusätzlich Migration `342_shared_tenant_entry_domains.sql` regulär bereitstellen. Bestehende Migrationen bleiben unverändert. Die operative Betriebsfreigabe ist weiterhin separat.

## Gemeinsam verwendete Einstiegsdomains

Die Domainauflösung liefert alle hinterlegten Mandanten. Anmeldung und Arbeitsbereichsauswahl begrenzen diese Liste weiterhin auf aktive, berechtigte und freigegebene Mitgliedschaften. Bei mehreren verfügbaren Mandanten ist eine ausdrückliche Auswahl erforderlich. Die Einzelauflösung liefert bei Mehrdeutigkeit keinen willkürlich ausgewählten Mandanten. Öffentliche Wenzel-Angebotslinks prüfen, ob Wenzel der Domain zugeordnet ist, und behalten ihre ausdrückliche Token-/Angebotsbindung; weitere Mandanten werden dadurch nicht für öffentliche Links freigegeben.

Deployment: Code und Migration 342 gemeinsam bereitstellen; bis zur Migration verhindert der alte Index doppelte Domains. Lokaler Pilot verwendet Migration 034 über das Vorbereitungswerkzeug. Rückbau auf einen eindeutigen Index erst nach manueller Auflösung aller mehrfach verwendeten Domains; sonst scheitert das ALTER. Keine Domainwerte oder Mitgliedschaften werden durch die Migration geändert.

## Einrichtungssperre bis zur Freigabe

Die neue GlobalMind-Domain erhält im vorbereiteten Code HTTP 503, ohne Datenbankzugriff oder Anmeldung. Der gemeinsame Bootstrap schützt auch direkte PHP-Einstiege; die Apache-Regel in `public/.htaccess` greift vor der Auslieferung realer Dateien. Es gibt bewusst keinen Schalter zum Umgehen dieser Sperre. Bestehende Wenzel-Aufrufe bleiben unverändert.

Die statische Fehlerseite `public/_error/503.html` muss zusammen mit `public/.htaccess` bereitgestellt werden (ergänzt am 23.09.2026). Sie benötigt weder PHP noch Datenbank oder externe Assets. Fehlt sie, kann Apache zusätzlich melden, dass auch die Verarbeitung des ErrorDocument mit 503 gescheitert ist. Die vorhandene Rewrite-Ausnahme lässt ausschließlich diesen Fehlerseitenpfad durch; die Einrichtungssperre bleibt bestehen. Nach Deployment den Domainaufruf auf HTTP 503 mit deutscher Meldung prüfen. Eine direkt angeforderte Fehlerdatei darf HTTP 200 liefern. Bei vorgeschalteter nginx-Sperre muss deren Fehlerausgabe separat konfiguriert werden. Die Ergänzung aktiviert keinen Mandanten.

Bei Bereitstellung in Plesk zusätzlich beachten:

1. GlobalMind als eigenen Host mit dem bestätigten Document Root führen, keine Umleitung zur Wenzel-Domain einrichten.
2. Gültiges Zertifikat für `weconnect.global-mind.at` am Origin und HTTPS prüfen; Cloudflare darf keine dynamischen oder tokenhaltigen Anwendungsantworten cachen.
3. Falls nginx statische Dateien selbst ausliefert, die Einrichtungssperre **auch im dedizierten GlobalMind-vHost** setzen (z. B. `return 503;`). `.htaccess` und PHP können diese Auslieferung nicht schützen. Diese Regel niemals im gemeinsamen Wenzel-vHost setzen. Vorherige öffentliche Cacheinhalte gegebenenfalls entfernen.
4. Vor Freigabe beide Domains über den tatsächlichen Proxy-/Originweg testen: Hauptseite, physische Anmeldung, Angebote, Kundenlinks, Downloads und vorhandene Dateien. Keine Wenzel-Daten auf GlobalMind.
5. Session-Cookies hostgebunden belassen, keine gemeinsame Cookie-Domain ergänzen. Microsoft-Redirect-URIs und mandantenbezogene Mail-/Linkadressen gesondert prüfen. `APP_URL` nicht global auf GlobalMind ändern.

Erst nach durchgängiger Daten-/Datei-/Jobtrennung wird die Sperre durch eine geprüfte Domain-/Arbeitsmandantenbindung ersetzt. Dann müssen auch Anmeldung, Benutzer mit mehreren Mitgliedschaften, URL-Erzeugung, Hintergrundjobs und öffentliche Links ohne Wenzel-Fallback getestet sein. Die Aktivierung im Mandantenregister allein genügt nicht.

Keine DNS-, Plesk-, nginx-, Zertifikats- oder Cloudflare-Konfiguration wurde durch dieses Arbeitspaket verändert.

## Öffentliche Angebote im lokalen Pilot

Migration 017 legt `tenant_offer_public_links` an. Ein Link benötigt eine ausdrücklich aktivierte Bindung aus SHA-256 des Tokens, Mandant und Angebot. Der Token muss zusätzlich dem aktuellen aktivierten Angebotstoken entsprechen. Keine automatische Übernahme, Erzeugung oder Reaktivierung alter Links.

`php tools/local-test/prepare-tenant-offer-public-links.php` prüft die isolierte synthetische Umgebung, installiert die Migration und setzt `TENANT_PUBLIC_OFFER_LINKS=1`. Es werden keine Linkfreigaben angelegt. Die Leseansicht prüft Domain, freigegebenen Wenzel-Mandanten, Arbeitsbereichsfreigabe, Kundenzuordnung und Papierkorbstatus. GlobalMind bleibt gesperrt. Ohne Flag gibt es im Mandantenpilot keinen Rückfall auf das alte Portal.

Die Vorschau zeigt ausschließlich Angebotsnummer, Titel, Kunde und Datumsangaben. PDF-Download, Kontaktfotos und Kundenrückmeldungen bleiben gesperrt; die alte Token-Erzeugung und der alte Aktionsservice sind im Pilot ebenfalls blockiert. Antworten sind nicht cachebar und geben keinen Referrer weiter. Bestehende produktive Wenzel-Abläufe außerhalb des Piloten bleiben unverändert und gelten damit noch nicht als mandantenisoliert.

Wiederherstellen eines Angebots macht einen weiterhin aktivierten, unveränderten Link erneut lesbar. Soll er dauerhaft ungültig bleiben, muss die Linkbindung deaktiviert bleiben oder der Angebotstoken geändert werden. Das Leeren des Papierkorbs ist hier nicht implementiert.

Regression: Domainauflösung einschließlich Host-Spoofing, früher Bootstrap-Abbruch, isolierte MariaDB-Prüfungen sowie lokale HTTP-Zugriffe mit anonymem Kundenlink und gültiger CSRF-Sitzung. HTTP-Fixture einschließlich Token und Papierkorbstatus wird im `finally` wiederhergestellt; es verbleibt kein aktivierter Testlink. Apache/nginx/Plesk und Live-TLS wurden nicht getestet.


## Domainbindung des Arbeitsmandanten (lokaler Pilot)

`TenantWorkspace` berücksichtigt bei jeder Anzeige und jedem Wechsel die gespeicherte Einstiegsdomain. Auf einer zugeordneten Domain ist nur deren Mandant verfügbar, sofern Benutzer, Mitgliedschaft, Mandant und Arbeitsbereich freigegeben sind. Unbekannte Hosts liefern keine verfügbaren Arbeitsmandanten; es gibt keinen Wenzel-Fallback. Forwarded-Header und URL-Parameter wählen keinen Mandanten.

Die Sitzung bindet sich zusätzlich an Host und aufgelöste Zuordnung. Ein Domainwechsel oder eine geänderte Zuordnung leert den bisherigen Arbeitsmandanten und erneuert die Formularrevision. Alte signierte Wechselformulare sind damit ungültig. Nach dem Update müssen bestehende Sitzungen den Mandanten einmal erneut über die Kopfzeile wählen. Eine neue Sitzung kann den einzigen zulässigen Mandanten automatisch übernehmen.

Ausnahme ausschließlich für Tests: `127.0.0.1:8088` und `localhost:8088` bleiben bei `APP_ENV=local` neutrale Hosts zum Testen mehrerer freigegebener Mitgliedschaften. Hostlose CLI-Tests sind ebenfalls neutral. Dies ändert nicht die Wenzel-Bindung der öffentlichen lokalen Angebotsvorschau. Kein automatischer domainübergreifender Login, keine Weiterleitung und keine GlobalMind-Freigabe. Die bestehende Einrichtungssperre bleibt aktiv.

Geprüft mit isolierter MariaDB: Mehrfachmitgliedschaft, fremder Mandantenwechsel, kopierte Sitzung/veraltetes Formular, neue/entfernte Domain, fehlende bzw. entzogene Mitgliedschaft und unbekannte Hosts. Bestehende lokale HTTP-Prüfungen für Arbeitsbereich und Angebote ergänzen diese Serviceprüfungen; produktive Proxy-/Domainpfade wurden nicht getestet.


## Interne Angebotslinks, 21.09.2026

Im lokalen Mandantenpilot delegiert `ApplicationUrlService::offer()` an `TenantOfferUrl`. Die Angebots-ID bestimmt den Mandanten, dessen gespeicherte Einstiegsdomain und die explizite `tenant`-Kennung im Link. Voraussetzung sind gleicher Kundenmandant, aktive Mandanten-/Arbeitsbereichsfreigabe und ein Angebot außerhalb des Papierkorbs. Fehlende Datenbank, ungültige/fehlende Domain oder nicht zulässige Zuordnung liefern einen leeren Link; kein Rückfall auf `APP_URL` oder den Request-Host. Die aufgerufene Detailseite prüft weiterhin Benutzer- und Objektrechte.

Die zentrale Methode wird unter anderem von Angebots-Mailvorlagen und Erinnerungsvorlagen benutzt. Die neue URL-Klasse kann kanonische HTTPS-Links aus der gespeicherten Domain bilden. Bei `APP_ENV=local` erzeugt sie ausschließlich `http://127.0.0.1:8088/admin/offers/show?id=…&tenant=…`, damit synthetische IDs niemals ins Livesystem führen. Die Domain muss auch hierfür hinterlegt sein. Die produktive Altimplementierung außerhalb des Mandantenpiloten bleibt unverändert.

Die automatischen Angebotsfreigabebenachrichtigungen und die Kundenbetreuerinformation nach bestätigtem PDF-Kundenversand verwenden denselben mandantengebundenen Link und ausschließlich den Mailtransport des Angebotsmandanten. Direkt zusammengesetzte Links über `absoluteAdmin`/`publicBase` und andere Module benötigen weiterhin eigene Umstellung bzw. Freigabe. Domainbindung der Anmeldung, produktives Deployment und GlobalMind-Aktivierung bleiben offen.

Geprüft: Domainwechsel, Wenzel/GlobalMind-Zuordnung, fehlende/falsche Kundenzuordnung, Papierkorb/Freigaben, ungültige Domain, manipulierter Request-Host, globale URL-Überschreibungsversuche und lokales Ziel. Die mandantenbezogenen Freigabebenachrichtigungen prüfen zusätzlich den kanonischen Link, Rechte und Transport; andere bestehende Vorlagen- und Erinnerungswege bleiben unverändert.


## Anmeldung und laufende Sitzungen, 21.09.2026

`TenantLoginAccess` ergänzt bei aktivem lokalen `TENANT_WORKSPACE_UI` die vorhandene Authentifizierung. Vor der Sitzungsvergabe sind aktives Konto, aktive Mitgliedschaft und Mandanten-/Arbeitsbereichsfreigabe auf der gespeicherten Einstiegsdomain erforderlich. Unbekannte oder fehlende Hosts und manipulierte Forwarded-Header gewähren keinen Zugang. Auf den neutralen lokalen Testhosts genügt mindestens eine freigegebene Mitgliedschaft.

Die Prüfung ist an der finalen Passwort-/2FA-/Geräte-Sitzungsvergabe, vor der Microsoft-Faktorenverarbeitung und beim Browser-Testzugang angebunden. Sie ersetzt weder Kennwort noch MFA oder Geräteprüfung. Bei Ablehnung werden bestehende Authentifizierungs- und ausstehende Faktoreninformationen sowie der Arbeitsmandant entfernt. Microsoft-Providerdaten und Redirect-URIs sind damit noch nicht mandantenbezogen eingerichtet.

`Auth::check()` prüft die Mitgliedschaft/Domainfreigabe bei jedem geschützten Zugriff erneut. Der Entzug einer Mitgliedschaft oder Freigabe führt über `requireLogin()` zurück zur Anmeldung. Auch mit richtigem Passwort kann anschließend keine neue Sitzung vergeben werden. Die Fehlermeldung auf der Loginseite folgt der vorhandenen neutralen Fehlerbehandlung und legt keine Mandanten- oder Mitgliedschaftslisten offen. Andere bereits angemeldete lokale Browser müssen sich nach einem solchen Entzug neu anmelden; eine wieder aktivierte Mitgliedschaft stellt die alte Sitzung nicht wieder her.

Keine neue Migration oder produktive Aktivierung. Außerhalb des lokalen Workspace-Piloten bleibt die bisherige Anmeldung unverändert. Die GlobalMind-Einrichtungssperre bleibt bestehen; diese Zugangskontrolle ersetzt keine fachliche Datentrennung.

Prüfungen: isolierte Policy-Tests für Domain/Konto/Mitgliedschaft/Freigabe, geänderte Domains, falsche Hosts, Bereinigung alter Anmeldedaten und Microsoft-Abweisung vor MFA; echte lokale Passwortanmeldung und laufende Sitzung bei vorübergehend deaktivierter synthetischer Mitgliedschaft. Die Mitgliedschaft wird im `finally` wiederhergestellt, anschließend ist eine frische Anmeldung erfolgreich. Bestehende Microsoft-, Auth-Fehler-, Debug- und Zugriffsregressionen bestanden. Keine echten Microsoft-Anmeldungen oder externen Aufrufe ausgeführt.


## Ergänzung 06.10.2026 – Domain bestimmt den Arbeitsmandanten

Nutzervorgabe: Ein direkter Aufruf von `wemail.global-mind.at` oder `weconnect.global-mind.at` wählt Global Mind bereits über die Domain. `wemail.wenzel-logistics.com` gehört entsprechend Wenzel. Die drei konkreten Hostnamen sind in `TenantDomain::DEDICATED_TENANTS` über die bestehenden Mandantenkürzel gebunden; keine festen Datensatz-IDs, keine abgeleiteten Wildcard-/Suffixzuordnungen. Diese expliziten Zuordnungen haben Vorrang vor `entry_domain`. Die kanonische URL-Erzeugung und die gespeicherten Einstiegsdomains bleiben unverändert; Global Mind darf weiterhin die gemeinsame WeConnect-Verwaltungsdomain verwenden. Das Bearbeiten von `entry_domain` entfernt diese ausdrücklich reservierten Zusatzdomains nicht.

`TenantWorkspace` übernimmt auf diesen Hosts genau den aktuell zulässigen Mandanten automatisch, auch wenn die Sitzung noch eine andere oder leere Auswahl enthält. Ein Wechsel erneuert die Formularrevision; normale Wiederholungsaufrufe behalten sie. Die gemeinsame Domain `weconnect.wenzel-logistics.com` behält ihre bisherige Auswahlfunktion. URL-Parameter und Forwarded-Host-Header wählen keinen anderen Mandanten. Anmeldung, MFA, Geräteprüfung, Benutzeraktivität, Mitgliedschaft bzw. globaler Sysadmin und fachliche Rechte bleiben maßgeblich. Bei Entzug erfolgt kein Rückfall auf Wenzel. Auf den drei dedizierten Hosts muss der Arbeitsbereich technisch freigegeben und `TENANT_WORKSPACE_UI=1` sein; ein globaler Sysadmin umgeht diese Betriebsfreigabe nicht. Die bisherige Sysadmin-Verwaltungsanmeldung auf der gemeinsamen WeConnect-Domain bleibt erhalten.

**Umfang und Bereitstellung:** Drei Laufzeitdateien laut `wemail-domainzuordnung-upload.json`, keine Migration und keine Datenänderung. In der angegebenen Reihenfolge gemeinsam hochladen: `TenantDomain.php`, `TenantWorkspace.php`, `TenantLoginAccess.php`. Vorher Sicherung dieser Dateien und aktueller Serververgleich; Rückweg nur mit den abgeglichenen Dateisicherungen, ohne Datenbank-Restore. Der Nutzer führt den Upload aus. Views, CSS, JavaScript, Navigation, Postfachauswahl, Absender und Signaturen werden nicht geändert. Bestehende `TenantWorkspace`-Anzeige und `TenantWeMailDesign` bleiben die gemeinsamen Muster. Diese Domainzuordnung ist keine vollständige fachliche WeMail-Datenmigration.

**Prüfung:** Isolierte Arbeitskopie `/private/tmp/weconnect-wemail-domains-20261006`, keine produktive `.env`. Neue MariaDB-Integration prüft direkte Auswahl (auch bei gemeinsamer kanonischer Domain), alte/fremde Sitzungswerte, veraltete Formulare, fremde Schreibversuche, echten WeMail-Designkontext, fehlende Mandanten, hostile Hosts, Benutzer-/Mitgliedschafts-/Rollenentzug, Superadmin-Abgrenzung und technische Sperren. Bestehende Domain-, Login-, WeMail-Design- und Arbeitsmandantenregressionen bestanden; Browserregression für Abbruch/Bestätigung und veraltete Formulare ebenfalls bestanden. Die Arbeitsmandantenregression lief mit ausschließlich angepasstem Test-Socket auf der abgeschotteten Mail-Testinstanz, da die separate Basisinstanz fehlende Systemtabellen hat; deren Daten wurden nicht repariert/verändert. PHP-Syntax, Klassenimporte und PHP-Laufzeitrichtlinie bestanden. Keine vollständige Testsuite und keine neue visuelle Desktop-/Mobilabnahme; keine Darstellung geändert.

**Offen / keine Aktivierung:** Die vorhandene Einrichtungssperre für `weconnect.global-mind.at` in Bootstrap und Webserver bleibt bestehen. Am 06.10.2026 ergab eine anonyme HTTPS-HEAD-Prüfung HTTP 503 für `weconnect.global-mind.at`, HTTP 403 für `wemail.global-mind.at` und fehlende DNS-Auflösung für `wemail.wenzel-logistics.com`. Diese Befunde belegen keine produktive Anmeldung oder Mandantenabnahme. Vor Nutzung müssen DNS/VHost/TLS, nur bei WeMail die Startweiterleitung `/` → `/mail`, hostgebundene Anmeldung und OAuth-Rücksprünge geprüft sein. Die Global-Mind-Einrichtungssperre erfordert weiterhin ihre separate fachliche Freigabe; dieses Paket entfernt sie nicht. Der erste lesende FTPS-Vergleich aller drei Laufzeitdateien stimmte mit der Arbeitsbasis überein; spätere Aktualisierungsversuche vor Übergabe endeten mit Zeitüberschreitung. Daher den Serververgleich vor Upload nochmals abschließen. Nach Upload und zulässiger Freigabe beide Global-Mind-Hosts mit Mehrfachmitglied, normalem Benutzer und Sysadmin prüfen: Global Mind ohne Auswahlschritt, keine Fremdauswahl, korrektes Design auf Desktop/Mobil, keine echten Mailaktionen als Test.


## 15.10.2026 – Wenzel-WeMail als Weiterleitung aktiviert

Ausdrückliche Nutzerentscheidung: `wemail.wenzel-logistics.com` leitet auf `https://weconnect.wenzel-logistics.com/mail` weiter und verwendet die bestehende WeConnect-Anmeldung. Die zuvor dokumentierte eigenständige Wenzel-WeMail-Anmeldung ist damit für diesen Host durch den Weiterleitungseinstieg ersetzt. Die Arbeitsmandanten- und Postfachauswahl folgt dem vorhandenen WeConnect-Kontext; keine neue automatische Auswahl oder Änderung von Berechtigungen.

Ursache der gemeldeten OAuth-State-Meldung: Der ausgelieferte Login legte den State in der hostgebundenen WeMail-Sitzung ab, gab Microsoft aber die globale WeConnect-Callbackadresse mit. Zusätzlich sind WebAuthn-RP-ID und Origin an WeConnect gebunden. Beide Befunde anhand ausschließlich heruntergeladener, zum lokalen Bestand identischer Serverdateien geprüft. Der vorgeschlagene separate WeMail-Callback wurde nur isoliert erprobt und ausdrücklich **nicht** in den Projektordner oder auf den Server übernommen. Für die gewählte Lösung ist kein zusätzlicher Entra-Callback erforderlich.

Produktiv geändert wurde ausschließlich in Plesk der Host `wemail.wenzel-logistics.com` (Domain-ID 11), **Hosting und DNS → Apache und nginx → Zusätzliche nginx-Anweisungen**. Das Feld war zuvor leer; die zusätzlichen Apache-Felder ebenfalls. Eingetragene Regel:

```nginx
# WeMail entry point: use the existing WeConnect session and device authentication.
# Keep certificate renewal requests on this host.
if ($uri !~ "^/[.]well-known/acme-challenge/") {
    return 302 https://weconnect.wenzel-logistics.com/mail;
}
```

Die 302-Weiterleitung bleibt serverseitig aktiv und erlaubt einen Rückweg ohne dauerhaft im Browser gespeicherte 301-Umleitung. Alle Anwendungspfade führen auf das feste HTTPS-Ziel; Queryparameter einschließlich alter OAuth-Codes/States werden verworfen. Bestehende HTTP→HTTPS-Umleitung, Zertifikat, Document Root, Apache-/PHP-Einstellungen und Anwendungscode bleiben erhalten. Keine Migration, kein Datei-Upload und keine Änderung an Entra, Cookies, Gerätepflicht, Postfachfreigaben oder Mandantenrechten.

**Produktiv geprüft:** Plesk bestätigt die Aktualisierung. Zertifikatsprüfung über HTTPS erfolgreich. `/`, `/mail`, `/system/login/microsoft/start` und der alte Callback mit ausschließlich synthetischen Parametern liefern jeweils 302 auf das exakte Ziel ohne Parameter und ohne neues Sitzungscookie. HTTP `/` führt über die bestehende HTTPS-Umleitung zum Ziel. Ein nicht existierender HTTPS-ACME-Prüfpfad liefert 404 ohne Weiterleitung; eine tatsächliche Zertifikatserneuerung wurde nicht ausgelöst. Im vorhandenen angemeldeten Chrome-Profil öffnet der Aufruf der WeMail-Domain die vollständige WeMail-Ansicht unter `weconnect.wenzel-logistics.com/mail/`, ohne neue Anmeldung oder State-Meldung. Keine Nachricht geöffnet, geändert oder versendet. Der anonyme Kommandozeilenabruf des WeConnect-Ziels lieferte wie vor der Änderung 403; der Browseraufruf war erfolgreich. Keine neue vollständige Microsoft-/Geräteanmeldung und kein Mobiltest; Darstellung unverändert.

**Betrieb und Rückweg:** Die bestehende Zertifikatsverlängerung und deren Monitoring weiter betreiben. Bei Rücknahme ausschließlich den obigen Block aus dem WeMail-vHost entfernen, zwischenzeitliche Ergänzungen erhalten und in Plesk übernehmen. Dadurch würde der vorherige eigenständige, noch nicht funktionierende Login wieder erreichbar; vor einer solchen Rücknahme den vollständigen Anmeldeweg separat lösen. Keine Datenbank zurückspielen. Kein Uploadpaket erforderlich; diese Handbuchergänzung und der Changelog sind die Projektdokumentation.

**Sicherheitsnachweis / NIS2:** Feste Zieladresse, TLS, hostgebundene Sitzungen, bestehende MFA-/Geräteprüfung und Zugriffskontrollen bleiben wirksam. Keine neuen Abhängigkeiten, Secrets oder Zugriffsfreigaben. Die eng begrenzte Konfiguration ist rücknehmbar und ihre Wirkung live nachgewiesen. Rechtliche und organisatorische Betroffenheit bleibt betreiberbezogen zu klären; keine Konformitätsbehauptung. Grundlage: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [österreichische Behördeninformation zu Inkrafttreten und Übergang](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html), bereits am 15.10.2026 geprüft. Die Behördeninformation nennt vollständiges Inkrafttreten am 01.10.2026 und Erfüllung der Vorgaben ab diesem Zeitpunkt. Technische Grundlage der Weiterleitung: [nginx-Rewrite-Modul](https://nginx.org/en/docs/http/ngx_http_rewrite_module.html#return).

## 09.11.2026 – Verknüpfte Mandantenkonten über Domains hinweg

Sitzungen sind an die Domain gebunden. Eine Person mit eigenen Konten bei mehreren Mandanten kann deshalb in einem Browser gleichzeitig bei jedem Mandanten auf dessen Einstiegsdomain (`app_tenants.entry_domain`) angemeldet sein. Die Verknüpfung (Profil → „Verknüpfte Mandantenkonten“) zeigt das Wechsel-Icon in der Kopfzeile und verbindet das Abmelden. Zugang gewährt sie nicht; jede Domain verlangt ihre eigene Anmeldung mit MFA/Geräteprüfung.

- Voraussetzung: Der Zielmandant hat eine eindeutige Einstiegsdomain mit gültigem TLS-Zertifikat, und sein Arbeitsbereich ist freigegeben. Auf geteilten Domains ist kein Verknüpfungsstart möglich.
- Microsoft-Anmeldung: Die Wechseladresse übergibt die E-Mail des Zielkontos als `login_hint`. Die Redirect-URI der Zieldomain muss in der Microsoft-App registriert sein (wie für jede Mandantendomain).
- Abmelden auf einer Domain beendet die Sitzungen der verknüpften Konten auf den anderen Domains beim nächsten Aufruf (`users.account_link_logout_at`).
- Migration 492. Details, Prüfungen und offene Abnahme: [verknuepfte-mandantenkonten.md](verknuepfte-mandantenkonten.md).
