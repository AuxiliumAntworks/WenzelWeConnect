# SMS-Servicetool

Stand: 06.10.2026. Lokal umgesetzt und geprüft; Übergabe zum Nutzerupload. Noch nicht produktiv installiert, aktiviert oder abgenommen. Kein echter SMS-Versand und kein API-Test gegen LINK Mobility durchgeführt.

## Umfang und Bedienung

Unter **Tools → SMS** stehen das Versandformular und der Verlauf des aktuellen Arbeitsmandanten. Empfänger sind ausschließlich aktive **Kunden-Ansprechpartner** aus WeConnect: zuerst Unternehmen, dann Kontakt über die gemeinsame Livesuche. Interne Kontakte, freie Nummerneingabe, Sammelversand und SMS-Empfang sind nicht Bestandteil dieses Auftrags.

Das Nachrichtenfeld ist gemäß Nutzerentscheidung ein **reines Textfeld ohne Formatierung und ohne Editor-/Variablenauswahl**. Der Zähler schätzt die Anzahl der GSM-/Unicode-Segmente. Das beim Anbieter übergebene Segmentlimit ist maßgeblich. Ein Kontakt ohne eindeutige internationale Mobilnummer kann nicht angeschrieben werden; keine automatische Landesvorwahl, keine Änderung der Kontaktstammdaten. Der Versand speichert einen unveränderlichen Schnappschuss von Empfänger, Nummer, Text, Absender, Mandant und Akteur.

## Benutzerrechte

Auf **Benutzer bearbeiten → SMS-Berechtigungen** je Mandant getrennt:

- **Darf SMS senden**.
- **Darf SMS anderer Benutzer sehen**; sonst bleiben nur eigene SMS sichtbar. Entzug des Senderechts löscht die eigene Historie nicht.

Die Vergabe erfordert das ausdrücklich zugewiesene bestehende Recht `users.manage` und aktive Zugehörigkeit zum verwalteten Mandanten, oder einen aktiven globalen Sysadmin. Technische SMS-Einstellungen verwenden entsprechend `settings.manage`. Es werden keine Rechte oder Mitgliedschaften automatisch angelegt. Superadmin erhält kein automatisches SMS-Sende-/Leserecht. Sein bestehender Kundenlesezugriff bleibt erhalten. Andere Benutzer benötigen zur Kontaktauswahl weiterhin `customers.view`.

Der aktive globale Sysadmin hat den vorgesehenen Vollzugriff ohne Mitgliedschaft oder Einzelgrant. Gesperrte Konten und Rollenentzug werden live geprüft, bei Änderungen nochmals mit Sperrlesezugriff in der Transaktion. Ansichtswechsel/Impersonation sind für SMS gesperrt. Arbeitsmandant und Formularrevision sind signiert; ein Wechsel in einem anderen Tab macht alte Versandformulare ungültig.

## Voraussetzungen

- Bestehende Mandantenbasis einschließlich `app_tenants`, Mitgliedschaften, Arbeitsmandantenfreigaben sowie gemeinsame `customers`/`customer_contacts`. `customer_tenant_relations` ist nur bei aktivierter Kunden-/Angebotsumstellung erforderlich. Keine Aktivierung der Angebotsumstellung für SMS nötig.
- Ein freigegebener aktueller Arbeitsmandant für den operativen SMS-Aufruf.
- PHP 8.5 mit `curl`, `openssl`, `mbstring`, `pdo_mysql`.
- `TENANT_SMS_KEY` oder bestehender `APP_KEY` mit mindestens 32 Bytes. Schlüssel sicher sichern und bei Serverwechsel mitnehmen. Keine Schlüsseländerung ohne geplante Neuverschlüsselung/Neueingabe der SMS-Zugänge.
- Ein passendes LINK-Mobility-/websms-Konto mit API-Zugangstoken und freigegebenem Absender.

## Upload und Einrichtung

Der Upload erfolgt mit Control–Option–U für die gesamte Git-Änderungsliste; bei jedem Lauf erneut bis zum Commit. `sms-servicetool-upload.json` dokumentiert ergänzend den Paketumfang. Dateien an ihren vorgesehenen relativen Pfaden übertragen. Die Liste trennt Laufzeit-/Installationsdateien, Dokumentation und lokale Tests. Keine `.env`, Zugangsdaten, Testdatenbanken oder temporären Browserdateien hochladen. Die gemeinsamen geänderten Integrationsdateien enthalten den vorhandenen Projektstand; vor einem zeitlich späteren Upload erneut auf parallele Änderungen abgleichen.

**Abhängigkeit zum bereits bereitgestellten Newsletter-Paket:** Während der SMS-Arbeit wurden parallele Änderungen aus `_manual/newsletter-versandarten-upload.json` in den Projektordner übernommen. Die drei gemeinsamen Dateien `app/Admin/NavigationCatalog.php`, `app/Admin/SettingsNavigationCatalog.php` und `app/Http/routes.php` enthalten beide Pakete. Beim letzten Serververgleich waren die Newsletter-Änderungen noch nicht hochgeladen. Deshalb das vorbereitete Newsletter-Paket gemäß seiner eigenen Anleitung zuvor oder gemeinsam bereitstellen; dessen Schema-/Aktivierungsbedingungen bleiben eigenständig. Anschließend diese drei gemeinsamen Dateien aus dem **aktuellen Projektordner** verwenden, damit kein Paket das andere überschreibt. Die älteren Hashes dieser drei Dateien im Newsletter-Manifest werden durch die Hashes im SMS-Manifest ersetzt. Kein isolierter Upload nur dieser gemeinsamen Dateien auf den alten Serverstand.

1. Aktuelle betroffene Serverdateien und Datenbankschema sichern. Zusammengehörige Dateien vollständig bereitstellen; bestehende PHP-Dateien nach Möglichkeit atomar ersetzen. Die neue Funktion bleibt ohne neue Tabellen verborgen.
2. Im Projektverzeichnis zunächst ausschließlich prüfen:

   ```sh
   php tools/install-tenant-sms.php
   ```

3. Vier neue leere Tabellen additiv anlegen:

   ```sh
   php tools/install-tenant-sms.php --apply --confirm=EMPTY_SMS_TABLES
   ```

   Das SQL liegt regulär unter `_database/migrations/385_tenant_sms.sql` und wird über `tools/migrate.php` ausgeführt und protokolliert. Der obige Einzelinstaller bleibt kompatibel und verwendet dieselbe nummerierte Datei. Keine automatische Migration beim Seitenaufruf. Wiederholbar, keine bestehenden Datenänderungen, kein automatischer Zugang/Grant und keine Versandaktivierung. Der Installer verwendet eine exklusive Installationssperre; bei Teilabbruch nach Prüfung erneut ausführbar.

4. **Einstellungen → SMS**: Mandant wählen, Plattform (`api.linkmobility.eu` oder `api.websms.com` passend zum Konto), API-Token und freigegebenen Absender eintragen. Token wird mit AES-256-GCM mandantengebunden verschlüsselt und nie zurück ins Formular ausgegeben. Leeres Tokenfeld behält den vorhandenen Zugang. Token löschen ist bei aktiviertem Versand nicht zulässig.
5. Zunächst **Testmodus** verwenden, Benutzerrechte ausdrücklich vergeben. „SMS simulieren“ übergibt `test=true`. Auch ein Anbieter-Test benötigt die Kontoeinrichtung; lokal wurde ausschließlich ein abgefangener synthetischer Transport verwendet.
6. Nach dem Nutzerupload die tatsächlich ausgelieferten Oberflächen mit normalem Neuladen auf Desktop/Mobil prüfen. `sms.js` hat einen Inhalts-Hash in der URL; Livesuche, Entfernen, Unternehmenswechsel, Textfeld und Rechteanzeige kontrollieren.
7. Echten Versand erst bewusst über **Echtversand · kostenpflichtig** aktivieren. Ein produktiver Test durch den Agenten benötigt einen ausdrücklich bestimmten Testkontakt/Empfänger. Hier wurde keine solche Aktion durchgeführt.

## Versandstatus und Wiederholung

„Vom Anbieter angenommen“ und „Beim Anbieter vorgemerkt“ sind **keine Zustellbestätigung**. Zustellberichte/Webhooks sind nicht implementiert. Fehlercodes werden ohne rohe Providertexte oder Token gespeichert. Bei Timeout, unklarer Antwort, Prozessabbruch oder fehlgeschlagener Ergebnisspeicherung bleibt der Status unklar. Nicht automatisch erneut senden; zunächst anhand der Transfer-ID bzw. des Versandzeitpunkts im Anbieterportal abgleichen.

Doppelklicks und Wiederholungen desselben signierten Formulars verwenden eine eindeutige Anfrage-ID und lösen keinen zweiten Versand aus. Vor dem Netzwerkaufruf wird eine dauerhafte Versandabsicht gespeichert. Kontakt, Nummer, Rechte, Konto und Einstellungen werden vor dem eigentlichen Aufruf erneut geprüft. Während des begrenzten synchronen Aufrufs (höchstens 20 Sekunden, Verbindungsaufbau höchstens 5 Sekunden) bleiben die geprüften Datensätze gesperrt. Kein Cronjob, keine Hintergrundwarteschlange und kein automatischer Retry.

## Rückweg

Versandfreigabe pro Mandant deaktivieren; Historie und Rechte bleiben erhalten. Bei Dateirücknahme das unmittelbar gesicherte kompatible Paket verwenden und die vier SMS-Tabellen stehen lassen. Kein pauschales Datenbank-Restore und keine Löschung neuer Versanddaten. Vor einem erneuten Aktivieren unklare Versandfälle prüfen.

## Nachweise und offene Abnahme

- Synthetische isolierte MariaDB: Mandantengrenzen, eigene/fremde Historie, Sysadmin ohne Grant/Mitgliedschaft, Superadmin, Kontosperre, Mitgliedschafts-/Rollenentzug einschließlich alter Transaktionssicht, getrennte Rechte, ungültige Nummern, Kontakt-/Unternehmenswechsel, veraltete Einstellungen/Formulare, verschlüsselte mandantengebundene Tokens, atomarer Audit, Schemawiederholung, Doppelklick und unklarer Transportstatus bestanden. Echte Controllergrenzen für CSRF, Signaturen, Arbeitsmandantenwechsel sowie Speichern/erneutes Laden der Einstellungen und Benutzerrechte geprüft.
- Browser mit synthetischen Daten bei 1440 und 390 px: leere/befüllte Felder, lange Namen, Fehler, Nur-Lesen, Einstellungen, Benutzerrechte, Livesuche, Kontaktwahl, Entfernen/Unternehmenswechsel. Gemeinsame `wc-section`, `wc-form-grid`/`wc-field`, `wc-input`, `company-picker` und Seitenheader mit `page_back_action()`. Desktop-Suchfelder gleiche obere Kante, jeweils 44 px Höhe; der bestehende Benutzer-Stammdatenformularbereich ist in beiden Ansichtsbreiten vor/nach der Ergänzung bildgleich; kein horizontaler Seitenüberlauf, keine JS-Fehler. Kein neues CSS.
- PHP-Syntax, auflösbare Klassenimporte, vorhandene Benutzerverwaltungs-/Controller-/Vertriebszuordnungs- und Einstellungsnavigationstests bestanden. Grafikcheck: keine neuen SMS-Treffer; bestehende projektweite Risikosignale bleiben außerhalb dieses Auftrags.
- Der zusätzlich gestartete `contact_user_email_duplicate_test.php` scheitert unverändert auch im Ausgangsprojekt mit „contact email format validation missing“. Keine Änderung daran im SMS-Paket.
- Neun Integrations-/Referenzdateien per SFTP ausschließlich gelesen: beim ersten Abgleich identisch. Beim abschließenden Abgleich unterscheiden sich ausschließlich die drei oben genannten gemeinsamen Dateien durch das zwischenzeitlich bereitgestellte Newsletter-Paket. Diese Änderungen wurden erhalten; die übrigen sechs Referenzen stimmen weiterhin überein. Keine Serverdatei verändert.
- **Offen:** Nutzerupload, Schemaeinrichtung, Kontokonfiguration, Anbieter-Test und Prüfung des tatsächlich ausgelieferten Zielsystems. Abschlusskriterium: normale Asset-Neuladung, Rechte/Kontaktwahl und ausdrücklich autorisierter Versandfall im Zielsystem erfolgreich. Keine produktive Abnahme behauptet.

## Fehlerkorrektur Firmensuche vom 06.10.2026

Fehlerreferenz `ERR-20261006-142958-265e6a94`: Das bereits aufgerufene SMS-Tool setzte bei Firmen- und Kontaktwahl irrtümlich `customer_tenant_relations` voraus. Der Bericht belegt den produktiven Aufruf, ersetzt aber keine vollständige SMS-Abnahme. Die bisherige obige Übergabenotiz beschreibt den ursprünglichen Paketstand.

Ohne diese Tabelle und ohne aktivierte Kunden-/Angebotsumstellung verwendet SMS jetzt die bestehende gemeinsame Firmen-Livesuche und die aktiven Ansprechpartner des gewählten Unternehmens. Archivierte Firmen bleiben aus der Suche ausgeschlossen; bei der Kontaktwahl/Versandprüfung bleiben gesperrte und archivierte Firmen ausgeschlossen. Globale alte Betreuer-Vorgaben werden nicht als Mandantenvorgaben ausgeliefert. Bei vorhandener Beziehungstabelle bleiben die bisherigen mandantenbezogenen Sperren maßgeblich. Ist der Kunden-Mandantenmodus aktiv und fehlt dessen Schema, wird der Zugriff mit einer verständlichen Fehlermeldung abgelehnt. Datenbankfehler werden nicht als Anlass zum Umgehen vorhandener Mandantensperren verwendet.

**Upload dieser Korrektur:** `app/Services/SmsContacts.php` und `tools/install-tenant-sms.php` aus dem Projektordner. Abgegrenzte Liste: `../sms-suche-hotfix-upload.json`. Keine Migration, kein erneuter Installer-Aufruf für bereits angelegte SMS-Tabellen und keine Änderung von Schaltern erforderlich. Bei einer späteren Neuinstallation verlangt der korrigierte Installer die Beziehungstabelle nur bei aktivierter Kunden-/Angebotsumstellung. Für eine Dateirücknahme die unmittelbar zuvor gesicherten beiden Dateien verwenden; die bekannte Suchstörung kann damit wieder auftreten. Keine Datenbankrücknahme erforderlich.

**Prüfung:** Ursprünglicher Fehler in einer eigenen synthetischen MariaDB exakt reproduziert. Erweitertes `tests/sms_mariadb_test.php` mit und ohne Beziehungstabelle bestanden: Firmen-/Kontaktwahl über echten Controller, Kontakt-Signatur, abgefangener Versand, Mandantensperren, Kontosperren, Rollen-/Kundenrechtentzug, falscher Unternehmensbezug, alte private Betreuervorgaben, fehlendes aktiviertes Kundenschema und bestehende SMS-Regressionen. Gemeinsame Firmen-Livesuche und PHP-Syntax bestanden. Sieben relevante Serverdateien ausschließlich lesend verglichen und mit dem Ausgangsstand identisch. Direkter lesender Schemaabgleich bestätigt: vier SMS-Tabellen vorhanden, `customer_tenant_relations` fehlt, Kunden-/Angebotsmodus ausgeschaltet; benötigte Kunden-/Kontaktspalten vorhanden. Keine Geschäftsdatensätze im Schemaabgleich ausgelesen. Views, CSS und JavaScript unverändert; keine neue visuelle Abnahme durchgeführt.

**Status:** Lokal geprüft und für Nutzerupload bereitgestellt; kein Agenten-Upload und keine echte SMS. Offen bleibt nach dem Upload die lesende Prüfung der tatsächlich ausgelieferten Firmen- und Kontaktwahl unter `/system/tools/sms` bei normalem Neuladen. Ein echter Versandtest bleibt an einen ausdrücklich festgelegten Empfänger gebunden.
