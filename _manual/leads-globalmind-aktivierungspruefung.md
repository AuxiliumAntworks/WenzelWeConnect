# Leads für Global Mind – Aktivierungsprüfung (25.11.2026)

**Status:** lesende Prüfung abgeschlossen; Migration 544 lokal geprüft und im Projektordner bereitgestellt,
nicht hochgeladen, nicht ausgeführt. **Leads für Global Mind sind nicht aktiviert**; `TENANT_LEAD_WORKFLOWS`
unverändert. Keine Schreibzugriffe auf dem Server.

## Auftrag und Entscheidungen

- Nutzerfrage 25.11.2026: „Leads für Global Mind aktivieren?“
- Entscheidung 25.11.2026: zuerst lesende Aktivierungsprüfung, danach Entscheidung global oder je Mandant.
- Entscheidung 25.11.2026: Die drei Leads ohne Mandant (IDs 1086, 1088, 1134) werden Wenzel zugeordnet → Migration 544.

## Ist-Zustand (lesend geprüft am 25.11.2026)

| Punkt | Befund |
| --- | --- |
| Schalter | `TENANT_LEAD_WORKFLOWS` in der Server-`.env` nicht gesetzt. Externe Prozessumgebungen (Cron) ungeprüft. |
| Freigabeart | Nur global. `TenantAreaReleases::AREAS` kennt keinen Bereich „Leads“; Einschalten betrifft Wenzel, Global Mind und WeCombi gleichzeitig. |
| Heutige Global-Mind-Ansicht | Bereiche Kunden/Angebote/Ausschreibungen freigegeben → `TenantLeadController` zeigt den reduzierten, schreibgeschützten Mandanten-Prototyp. |
| Codestand | Alle 158 Dateien aus `leads-mandanten-upload.json` auf dem Server hashgleich mit dem lokalen Stand. |
| Schema | Migrationen 386–392 und 394 laut `schema_migrations` angewendet. |
| Leads | 1.251 Wenzel, 0 Global Mind, 3 ohne Mandant (Quelle `outlook_addin`, 05.11./10.11.2026). |
| Mitglieder Global Mind | 2 aktiv, 5 deaktiviert. |
| Microsoft-Zuordnungen | `tenant_lead_microsoft_defaults`: Wenzel 5/5/1, Global Mind 2/2/2, WeCombi 1/1/1 (Termine/Leads/Postfach); 20 aktive Bindungen. |
| Microsoft-Altquellen „Partition 0“ | **Nicht übernommen, wachsend:** 878 Leads mit Outlook-Termin, Inbox 42 (06.10.: 36), Wiedervorlagen 57 (51), Sync-Zustände 3, Subscriptions 3, Mailimporte 30 (25); keine Zeile gebunden. |

## Aktivierungsblocker (offen)

1. **Übernahme der Wenzel-Altquellen aus Partition 0** mit `tools/lead-microsoft-legacy-inventory.php` /
   `lead-microsoft-legacy-adopt.php` (dokumentierte Aktivierungsvoraussetzung, `leads-mandanten-pruefstand.md`).
   Ohne Übernahme ist die Wirkung des Schalters auf den laufenden Wenzel-Kalenderabgleich nicht belegt.
2. **Erzeuger `outlook_addin` = WeConnect Outlook-Add-in (Nutzerangabe 25.11.2026):** eigenständiger
   Node-Importdienst, Projekt `../WeConnect Outlook Add-in/` (`server/repository.ts`), schreibt mit eigenem
   DB-Benutzer direkt in WeConnect-Tabellen. Lokaler Stand: kein `tenant_id` bei `INSERT INTO leads`,
   `offers` und `customer_documents`; Kunden-, Kontakt- und Angebotssuche ohne Mandantenfilter;
   Angebotsnummer aus globalen `offer_settings`. Produktiv: `outlook_addin_transfers` 22 Leads
   (bis 10.11.2026), 5 Angebote (bis 20.08.2026). `offers.tenant_id` ist NOT NULL ohne Standardwert, kein
   Strict-Modus → ein neues Add-in-Angebot würde voraussichtlich `tenant_id=0` erhalten (bisher 0 Fälle).
   Ob der ausgelieferte Add-in-Dienst dem lokalen Stand entspricht, ist **ungeprüft** (lokales Git ohne
   Commits, Zielhost nicht über prod-read erreichbar). Vor der Lead-Aktivierung muss der Dienst
   mandantenfähig werden; mit eingeschaltetem Schalter würden seine Leads ohne Mandant unsichtbar.
3. **Globaler Schalter:** Aktivierung nur für Global Mind ist technisch nicht möglich. Entscheidung offen:
   globales Einschalten (Wenzel-Ablauf wechselt mit) oder neue Freigabe je Mandant (Entwicklungspaket).
4. Koexistenz alter Prozesse (Cronjobs, Webhooks, öffentliche Anfragen, Newsletter) am Schaltpunkt sowie
   Zielsystemabnahme der Oberflächen auf Desktop/Mobil – offen laut `leads-mandanten-upload.md`.

## Migration 544

`_database/migrations/544_lead_outlook_addin_wenzel_assignment.sql` – setzt `leads.tenant_id` für genau die IDs
1086, 1088, 1134 auf den eindeutigen Mandanten mit Code `wenzel`, nur solange `tenant_id` NULL ist;
`updated_at` bleibt erhalten. Wiederholbar.

Lokal geprüft (eigene isolierte MariaDB-10.11-Instanz `weconnect-mariadb-501-lead544`, Produktivspaltentypen):
`tests/lead_outlook_addin_wenzel_migration_mariadb_test.php` – Zuordnung, updated_at, andere IDs unverändert,
zweiter Lauf ohne Änderung, inzwischen anders zugeordneter Lead nicht überschrieben, fehlender/mehrdeutiger
Mandant ohne Wirkung. `tests/migration_inventory_test.php`, `tests/migration_runner_test.php` bestanden.
`php tools/migrate.php migrate --dry-run` **nicht ausgeführt**, da das Werkzeug die Projekt-`.env`
(Produktionszugang) lädt.

Ausführung: Datei hochladen und **nur den Inhalt von 544 einzeln ausführen** (kein `migrate`, Register
unvollständig). Kontrolle danach: `SELECT id,tenant_id,updated_at FROM leads WHERE id IN (1086,1088,1134)`.
Solange der Erzeuger `outlook_addin` nicht mandantenfähig ist, können neue Leads ohne Mandant entstehen;
diese sind nicht Teil von 544.

Sicherung: `../WeConnect-Sicherungen/20261125-lead-544-outlook-addin-wenzel/` (Vorher-Zustand der drei
Zeilen, LIESMICH mit Rücksicherung, SHA256SUMS).

## Outlook-Add-in – Entscheidungen und Stand (25.11.2026)

- Ausgelieferter Dienst `/httpdocs/addon` bytegleich mit dem lokalen Add-in-Projekt (11/11 Dateien).
- Alle Microsoft-Bindungen (alle Mandanten) liegen in einem einzigen Entra-Tenant; Übereinstimmung mit
  `ENTRA_TENANT_ID` des Add-ins ungeprüft (.env nicht gelesen).
- Entscheidungen: Mandant per Auswahl im Add-in (zulässige Mandanten, vorbelegt Hauptmandant, bei einem
  Mandanten automatisch); mandantenfähig Leads, Angebote, Dokumente; Suchen bleiben ungefiltert; alle
  Mandanten. Anlage über neue interne WeConnect-API mit den bestehenden Mandanten-Services; der Add-in-Dienst
  schreibt diese Datensätze nicht mehr selbst. Neues Angebot: Auswahl Vorlage und anbietendes Unternehmen im
  Add-in. WeConnect-Rechte gelten. Lead-Typ „Mail“, Quelle `outlook_addin`, Metadaten bleiben.
- Sofortmaßnahme bereitgestellt (Add-in-Projekt `_manual/angebot-neu-sperre.md`): „neues Angebot“ serverseitig
  gesperrt; nicht hochgeladen.
- Befund für die API: Es gibt keinen sitzungslosen Benutzerkontext und keine Dienst-zu-Dienst-Absicherung;
  Mandanten-Schalter (`OfferReadMode`, Dokumentmodus) sind ohne Sitzung aus. Die API braucht einen neuen
  abgesicherten Dienstkontext (gemeinsames Geheimnis in beiden `.env`) und getrennte Zweige Bestandsmandant /
  weitere Mandanten. Paket offen.

## Kurswechsel 25.11.2026 abends: Leads schnell aktivieren, Add-in-API zurückgestellt

Ist-Stand (lesend geprüft, 25.11.2026 abends):
- Migration 544 hochgeladen (Hash gleich) und ausgeführt: Leads 1086/1088/1134 → Wenzel (nicht im Register,
  einzeln ausgeführt).
- Bereich „leads“ und Rollenstufen sind in der Produktion vorhanden, Werte identisch mit Migration 545;
  Datei 545 nicht auf dem Server, kein Eintrag in `tenant_permission_audit` – Entstehungsweg ungeklärt.
  Vorher (mittags) fehlten beide vollständig; ohne sie hätten nach dem Einschalten alle Nicht-Sysadmins
  keinen Lead-Zugriff gehabt.
- Partition 0 weiterhin nicht übernommen.

Entscheidungen 25.11.2026: Schalter global für alle drei Mandanten; Lead-Stufe je Rolle = Angebotsstufe
(Grundwert); Übernahme Partition 0 per Migration; Add-in-Leads: Mandant aus der Domain des Outlook-Postfachs
der Mail, nur Domain der zentralen Firmen-Mail je Mandant, mehrdeutig/unbekannt → Ablehnung mit Meldung,
Benutzer braucht Zugang zum Mandanten. (Bewusste Abweichung von 06.10.: „E-Mail-Domains ordnen nicht zu“.)

Bereitgestellt (lokal geprüft, nicht hochgeladen):
- `545_lead_tenant_permission_scope.sql` – Bereich „leads“ je Mandant an, Rollenstufe = Angebotsstufe;
  INSERT IGNORE (vorhandene Werte bleiben). In Produktion inhaltlich bereits erfüllt; Lauf unschädlich.
- `546_lead_microsoft_legacy_adoption.sql` – Übernahme Partition 0 nach den Regeln von
  `LeadLegacyMicrosoftAdoption` (exakte binäre Kalender-ID, aktive Wenzel-Zuordnung passender Art, gleicher
  Benutzer bei Inbox/Sync/Subscription, nur Wenzel-Leads, genau ein Treffer, Schlüsselkonflikte übersprungen,
  updated_at erhalten). Vorhersage Produktion (gleiche Auswahlabfragen, lesend): 882 Leads, 52 Wiedervorlagen,
  31 Inbox, 3 Sync-Zustände, 1 Subscription, 0 Mailimporte. Kein Eintrag in `tenant_lead_microsoft_audit`
  (kein handelnder Benutzer).
- Test `tests/lead_activation_migrations_mariadb_test.php` (Produktions-DDL in
  `tests/support/lead_activation_ddl.sql`): 34 Prüfungen bestanden, je zwei Läufe.
- Sicherung `../WeConnect-Sicherungen/20261125-lead-aktivierung-545-546/`.

Weitere Befunde:
- Alle drei Benutzer mit verbundenem Kalender (1, 3, 6) haben passende Wenzel-Zuordnungen; niemand verliert
  den Abgleich. Alle drei alten Subscriptions sind seit Juni/September abgelaufen (Status error).
- Benutzer 19 hat Microsoft-Zuordnungen, aber Wenzel-Rolle viewer (Lead-Stufe 2) → seine Zuordnungen sind mit
  Schalter ungültig (Job zählt Fehler). Er hat heute keinen verbundenen Kalender und keine Altdaten.
- Nicht zuordenbar und unverändert (historisch): 11 Inbox, 2 Subscriptions (WeLead-Kalender aus Juni), 5
  Wiedervorlagen ohne Kalender-ID (Benutzer 14 ohne Microsoft-Zuordnung), 30 Mailimporte ohne
  Wenzel-Postfachzuordnung.
- **Add-in-Korrektur:** Aktiv ist das Add-in unter `/var/www/vhosts/weconnect.wenzel-logistics.com/add-in/`
  (älterer Build, öffentlich `index-C68qlElB.js`), nicht `/httpdocs/addon`. Der frühere Abgleich „11/11
  gleich“ betraf den nicht aktiven Ordner. Die Sofortmaßnahme „neues Angebot sperren“ ist zurückgezogen.
  `index.js`/`repository.js` des aktiven Dienstes sind unbekannt; prod-read erreicht den Ordner nicht.

Reihenfolge der Aktivierung (vorgeschlagen):
1. 546 hochladen; unmittelbar vor dem Einschalten Inhalt einzeln ausführen (545 optional, unschädlich).
2. `TENANT_LEAD_WORKFLOWS=1` in Server-`.env` und identisch lokal (Online-Eingriff nur nach Freigabe).
3. 546 sofort erneut ausführen (seit Schritt 1 neu entstandene Termine in Partition 0).
4. Kontrolle lesend: Partition 0 mit Termin = 0 bei Wenzel-Leads, Fehlerlog, Kalenderjob, Leadliste je Mandant.
Offen: Add-in-Mandant per Postfach-Domain (braucht aktiven Serverstand); ohne diese Änderung sind neue
Add-in-Leads nach dem Einschalten ohne Mandant und unsichtbar.

## Add-in-Paket „Lead-Mandant aus Postfach-Domain“ (25.11.2026, bereitgestellt)

Entscheidung: erst Add-in, dann Schalter. Aktiver Add-in-Stand jetzt lesend prüfbar (prod-read um
`@add-in/…` erweitert, nur lesend, `.env`/`.vscode`/`node_modules` gesperrt). Aktiv: Build 22.07.2026, Neustart
vermutlich über `tmp/restart.txt`. Eine zusätzliche Prüfung der DB-Rechte des Add-in-Benutzers wurde von der
Freigabeautomatik abgelehnt und nicht ausgeführt → Rechte ungeprüft (fehlendes Recht ergibt Meldung 503).
Paket im Add-in-Projekt: `_release/mandant-20261125/release/`, Doku `_manual/lead-mandant-postfach.md`.

### Aktivierungsreihenfolge (aktualisiert)

1. Add-in-Paket hochladen (Asset, index.html, drei Serverdateien), Dienst neu starten, Kontrolle: Lead aus
   Wenzel-Postfach erhält tenant_id 1 (lesend prüfbar), Angebot → Meldung.
2. 546 hochladen (545 optional).
3. Unmittelbar vor dem Einschalten Inhalt von 546 einzeln ausführen.
4. `TENANT_LEAD_WORKFLOWS=1` in Server-`.env` und lokal identisch – nur nach ausdrücklicher Freigabe.
5. 546 sofort erneut ausführen.
6. Lesende Kontrolle: Wenzel-Leads mit Termin in Partition 0 = 0, Leads ohne Mandant = 0, Fehlerlog,
   Kalenderjob, Leadlisten je Mandant; Abnahme der Oberflächen durch Anmeldung je Mandant.

## Nachtrag: Fachbereich „Leads“ (25.11.2026)

Befund: Global Mind hatte keinen Lead-Menüpunkt, weil Leads für weitere Mandanten durch die Bereichssperre
geschlossen waren (unabhängig vom Schalter). Paket „Fachbereich Leads“ bereitgestellt (`lead-fachbereich.md`).
Aktualisierte Reihenfolge: (1) Add-in-Paket, (2) Paket Fachbereich Leads + Migration 547, (3) 546 hochladen,
(4) 546 ausführen, (5) `TENANT_LEAD_WORKFLOWS=1` nach Freigabe (Server und lokal), (6) 546 erneut, (7) Sysadmin
schaltet unter Mandantenfreigaben „Leads“ für Global Mind frei, (8) lesende Kontrolle und Abnahme je Mandant.
Mit Schritt 5 wechselt Wenzel auf den Mandanten-Leadweg (ohne Bereichsfreigabe, Bestandsmandant).

## Ist-Stand 25.11.2026, ca. 19:05 Uhr (lesend geprüft)

- Paket Fachbereich Leads: alle 13 Laufzeitdateien und 547 hochgeladen (Hash gleich, 18:42 Uhr).
- `TENANT_LEAD_WORKFLOWS=1` auf dem Server und lokal gesetzt (durch den Nutzer).
- 546 ausgeführt: 0 Wenzel-Leads mit Outlook-Termin ohne Kontozuordnung.
- **547 nicht ausgeführt**: CHECK-Bedingung ohne 'leads'. Vier Freischaltversuche 19:02–19:03 Uhr endeten mit HTTP 500
  (Integrity constraint `chk_tenant_area_release_area`), jeweils vollständig zurückgerollt; keine leads-Freigabe gespeichert.
- Add-in-Paket **nicht hochgeladen** (aktiver Dienst Stand 22.07.): neue Add-in-Leads erhalten bis dahin keinen Mandanten
  und sind unsichtbar (Stand der Prüfung: 0 Leads ohne Mandant).
