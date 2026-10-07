# Lead-Mandantenfähigkeit – Übergabe und Einführungsgrenze

Aktuell (07.10.2026, 10:47 Uhr): **Alle 19 Dateien des Postfach-/Kalendernachtrags sind hochgeladen und per SHA-256 bestätigt. Migration 394 wurde nach ausdrücklicher Freigabe um 10:43:49 Uhr ausgeführt; unabhängige lesende Nachprüfung erfolgreich.** Bestehende Daten und Zuordnungen unverändert, drei neue Tabellen weiterhin leer. Kein erneuter Lauf erforderlich. Produktive Browser-/Formularabnahme und Global-Mind-Postfachzuordnung weiterhin offen; CLI-Leadschalter aus.

Historischer Übergabestand: 06.10.2026. Dieses Paket bereitet die beauftragte Umstellung vor. Den Upload führt der Nutzer aus. Bei der lesenden Nachprüfung um 19:17–19:23 Uhr stimmen der produktive Lead-Controller und das bereitgestellte Paket überein; neue Schemaspalten sind vorhanden. **Die spätere vollständige Datei-/Schemaprüfung und die neue Unicode-Ergänzung sind unten dokumentiert. Bestandszuordnung, Aktivierung und produktive Abnahme bleiben offen.** Alle 850 Leads sind noch unzugeordnet, Microsoft-Bindings und Hauptmandanten leer; Migrationsprotokolle 386–391 fehlen. `TENANT_LEAD_WORKFLOWS` ist in der produktiven `.env` nicht gesetzt. Details und Nachweisgrenzen: `leads-mandanten-pruefstand.md`. Keine produktiven Änderungen durch diese Nachprüfung.


Nachprüfung 19:24–19:32 Uhr: **147 bisherige Paketdateien auf dem Server vollständig per SFTP/SHA-256 bestätigt.** Das Schema 386–391 wurde anhand seiner Spalten und Indizes abgeglichen. Dabei gefundene Unicode-Lücke ist als **392_lead_microsoft_unicode.sql** lokal vorbereitet. Das Paket umfasst jetzt **148 Uploaddateien**. Neu hochzuladen: Migration 392 sowie die aktualisierten Hilfetexte in `tools/lead-microsoft-legacy-inventory.php` und `tools/lead-tenant-backfill.php`. Git-gesteuerter Upload überträgt weiterhin seine vollständige Änderungsliste; dieses Manifest filtert sie nicht.

392 ist vor neuen Microsoft-Zuordnungen anzuwenden; die ASCII-Quellenhashes bleiben erhalten. Keine bereits ausgeführte 388 ersetzen. Die Charset-Umstellung ist isoliert einschließlich Wiederholung und Bestandserhalt geprüft, aber noch nicht produktiv ausgeführt. Der allgemeine Runner wird für diese Althistorie nicht pauschal gestartet. Der unten beschriebene feste Lead-Aufruf begrenzt die Ausführung auf 386–392; kein `baseline --yes` verwenden.


## Begrenzter Migrationsweg – Ergänzung 06.10.2026, 20:02 Uhr

Zum Nutzerupload liegen jetzt **151 Laufzeit-/SQL-/CLI-Dateien** und 63 Entwicklungsdateien im Manifest. Seit dem bestätigten 147-Dateien-Serverstand sind diese sechs Laufzeitdateien neu oder geändert:

- `_database/migrations/392_lead_microsoft_unicode.sql`
- `app/Database/MigrationRunner.php`
- `app/Database/LeadMigrationPackage.php`
- `tools/lead-schema.php`
- `tools/lead-microsoft-legacy-inventory.php`
- `tools/lead-tenant-backfill.php`

Der aktuelle SFTP-Abgleich zeigt 392 noch nicht auf dem Server und die beiden Hilfetexte noch im vorherigen Stand. Der gemeinsame MigrationRunner wurde vor Übernahme ebenfalls lesend mit dem Server verglichen und stimmt mit dem unveränderten Ausgangsstand überein. Neue Klassen und Migration zuerst, aufrufendes Werkzeug danach bereitstellen; das Werkzeug wird durch einen Dateiupload nicht gestartet.

Nach vollständigem Nutzerupload zuerst lesend ausführen:

```sh
php tools/lead-schema.php
```

Die Vorschau läuft in einer READ-ONLY-Transaktion, erzeugt auch bei fehlender Migrationstabelle kein Schema und zeigt ausschließlich die noch nicht protokollierten Dateien aus der festen Liste 386–392. Fehlende Paketdateien oder abweichende Prüfsummen bereits protokollierter Paketdateien brechen ab. Fremde Althistorie wird nicht als geprüft oder vollständig bewertet.

Nach Sicherung, Prüfung der Vorschau und erneutem Abgleich des Betriebszeitpunkts lautet der begrenzte Schreibaufruf:

```sh
php tools/lead-schema.php --apply
```

Er verwendet dieselbe Datenbanksperre und Protokollierung wie der bestehende MigrationRunner. Nur 386–392 werden in Dateireihenfolge ausgeführt und nach vollständigem Erfolg einzeln protokolliert. Wiederholung überspringt unverändert protokollierte Dateien. Bei einem Fehler stoppt der Lauf; DDL kann bereits teilweise wirksam sein, deshalb Zustand prüfen und die wiederholbaren SQL-Dateien fortsetzen statt Daten oder Protokolle zurückzusetzen. Keine beliebige Dateiauswahl im CLI; unbekannte Optionen werden vor Datenbankzugriff abgelehnt.

Anschließend liefert die lesende Vorschau eine leere offene Liste. Physisches Schema und Charset separat gegenprüfen. **Dieser Aufruf ordnet keine Leads oder Microsoft-Quellen zu, verändert keine Benutzerrechte und aktiviert keinen Mandantenpfad.** Bestandszuordnung und Aktivierungsbedingungen unten bleiben erforderlich. Die frühere Einschränkung „begrenzter Ausführungsweg noch offen“ ist mit dieser lokal geprüften Ergänzung technisch gelöst; Upload und produktive Ausführung stehen aus.



## Lead-Einführung – produktiver Schemalauf und Inventarkorrektur, 06.10.2026, 20:14 Uhr

Die sechs Ergänzungsdateien sind nach Nutzerupload per SFTP/SHA-256 identisch bestätigt. Die anschließende echte READ-ONLY-Vorschau zeigte ausschließlich 386–392. Nach ausdrücklicher Nutzerfreigabe wurde `tools/lead-schema.php --apply` mit PHP 8.5 auf dem Produktivserver ausgeführt: genau sieben erfolgreiche Migrationen, Batch 4, keine fremden Migrationen. Die anschließende lesende Vorschau ist leer. Alle sieben protokollierten Prüfsummen stimmen; sechs vorherige Historieneinträge unverändert. Vier Microsoft-Tabellen waren beim unmittelbaren Vorabvergleich bereits utf8mb4; der wiederholbare Lauf erhält ASCII-Hashspalten. Physische Tabellenstrukturen nach dem Lauf unverändert.

Vorher-/Nachher-Abgleich: fachliche Zeilenprüfsummen aller 15 betrachteten Tabellen identisch, weiterhin 850 unzugeordnete Leads (höchste beobachtete ID 852), leere Benutzerpräferenzen und Microsoft-Bindings, effektiver CLI-Schalter aus. Keine Lead-Zuordnung, Benutzerfreigabe, Quellenübernahme, Nachricht oder Aktivierung. Lokale Struktur-/Prüfsummensicherung ist **kein vollständiges Datenbackup**. Der erste Vorabversuch stoppte vor jedem Schreiben wegen zwischenzeitlicher Kalenderstatus-/ID-Zähleränderungen; nach Einordnung wurde gegen einen frischen Stand verglichen. Laufende Jobs wurden nicht angehalten. Dies belegt nicht den Abschluss alter PHP-Prozesse.

Die anschließende lesende Microsoft-Inventur deckte einen SQL-Kollationskonflikt zwischen `user_m365_connections` (`utf8mb4_unicode_ci`) und den Bindings (`utf8mb4_general_ci`) auf. Keine Inventurergebnisse als vollständig ausweisen. Isolierte Korrektur: Kontokennungen in `LeadLegacyMicrosoftInventory` über ihre Hexdarstellung bytegenau vergleichen, entsprechend der vorhandenen Kontoprüfung; keine Schemaänderung. Native Regression reproduziert den Fehler vorher, besteht nachher einschließlich unterschiedlicher Kollationen, exakter Identität, Bestands-/Quellenprüfungen und vollständiger Benutzer-/Kalenderregression. Zwei Syntaxprüfungen bestanden. Keine Oberflächenänderung.

Nach erneutem lesenden Serverabgleich und Sicherung im normalen Projektordner bereitgestellt: **nur `app/Services/LeadLegacyMicrosoftInventory.php` erneut hochladen**. Geänderter synthetischer Test unter `tests/support/lead_legacy_microsoft_inventory_cases.php` nicht auf den Webserver laden. Kein Agentenupload. Manifest weiterhin 151 Upload-/63 Entwicklungsdateien; der neue Inventarstand ist noch nicht produktiv geprüft. Nach Nutzerupload Inventur wiederholen. Bestandszuordnung, Herkunftsbelege, Benutzer-/Microsoft-Konfiguration, Altprozessabschluss und vollständige produktive Abnahme bleiben offen.

## Umfang

Die exakten relativen Pfade und SHA-256-Prüfsummen stehen in `leads-mandanten-upload.json`:

- `upload`: Laufzeitdateien, sieben additive SQL-Migrationen und drei ausdrücklich aufzurufende CLI-Werkzeuge.
- `development`: Regressionstests und synthetische Fixtures; im Projekt verfügbar, nicht auf den Webserver hochladen.
- `documentation`: Handbuch, Projektauftrag und Changelog; kein notwendiger öffentlicher Webserverinhalt.

Enthalten sind Leadzugriff und geschützte Verknüpfungen, alle bisherigen Leadansichten, Berichte, Importe/Kalender, Benutzer-Mandanten/Hauptmandant/Microsoft-Zuordnung sowie verbundene Unternehmensvorstellungen und Mailabsender/Signaturen. Bestehende fachliche Ansichten bleiben erhalten. Neue Benutzerfelder verwenden `wc-form-grid`/`wc-field` und `wc-accordion`. Die lokalen Nachweise und offen gebliebenen Bestandsdarstellungsfehler sind in `leads-mandanten-pruefstand.md` beschrieben.

Die parallel eingeführten gemeinsamen Mandanten-, Microsoft-Absender-, Newsletter-, Mail-/Logo- und SMS-Abhängigkeiten im normalen Projekt bleiben bestehen. Deren eigene Uploadpakete sind nicht durch diese Liste ersetzt. Vor einem Teilupload müssen diese Abhängigkeiten auf dem Server vollständig vorhanden sein; insbesondere die gemeinsamen Migrationen 383 (Postfachfreigaben), 384 (Newsletter) und 385 (SMS) nicht durch alte isolierte Zwischenstände ersetzen.

## Vorbereiteter Upload

1. Aktuellen Serverdateistand sichern und gegen die für diesen Auftrag festgehaltenen Ausgangsquellen abgleichen. Bei einer neueren parallelen Änderung zuerst zusammenführen; keine komplette alte Projektkopie darüberladen. Keine `.env`, Zugangsdaten, Testdatenbanken oder lokalen `visual`-/`reconciliation`-Hilfsdateien hochladen.
2. Neue Klassen und Assets vor den aufrufenden bestehenden Controllern/Services/Views bereitstellen; zusammengehörigen Dateisatz vollständig übertragen. Kein automatisches Einschalten des Leadschalters, keine erzwungene Abmeldung und keine allgemeine Schreibsperre. CLI-Werkzeuge werden durch den Upload nicht ausgeführt.
3. Nach normalem Neuladen tatsächlich geladene Asset-URLs und Initialisierung prüfen. JavaScript-Dateien verwenden Inhaltsversionen; ein Nutzer-Hard-Reload ist kein Abnahmenachweis.

## Schema und Aktivierung – gesondert zu erledigen

Diese Schritte sind **keine im Paket bereits ausgeführte Freigabe**. Bis zur erfüllten Aktivierungsprüfung bleibt der bestehende Wenzel-Betrieb aktiv; keine neuen Lead-Mandantenpfade freischalten.

- Endgültige Migrationen: `386_lead_tenant_ownership.sql`, `387_user_primary_tenant.sql`, `388_lead_microsoft_bindings.sql`, `389_lead_microsoft_runtime_context.sql`, `390_lead_mail_source_context.sql`, `391_lead_newsletter_ownership.sql`. Schemaänderungen sind additiv/idempotent; Zuordnung, Benutzerfreigaben und Aktivierung erfolgen separat. Vor Anwendung Schema-/Indexbestand und kurze Sperrzeiten im Zielsystem prüfen, laufende Jobs und zwischenzeitliche Daten berücksichtigen.
- Während der Einführung dürfen ältere ungetrennte Leser/Schreiber nicht gleichzeitig mit neu freigegebenen fremdmandantigen Leadproduzenten arbeiten. Das betrifft auch angebundene Angebote, öffentliche Anfragen, Newsletter, Cronjobs und Webhooks. Bereits aktive nicht-Wenzel-Abläufe und ihre Lead-Nebenwirkungen vor dem Schaltpunkt aufnehmen. Die vollständige produktive Koexistenzprüfung ist noch offen; allein ein Dateiupload oder ein lokaler Test gibt diese Phase nicht frei.
- `php tools/lead-tenant-backfill.php` zeigt lesend Bestand und ID-Grenze. Erst mit überprüfter aktueller Grenze: `php tools/lead-tenant-backfill.php --through-id=<geprüfte-ID> --batch=100 --apply`. Ein Aufruf verarbeitet höchstens eine Charge. Wiederholen und späte unzugeordnete Wenzel-Datensätze nach Abschluss alter Prozesse erneut inventarisieren. Keine feste historische Zahl als Stichtag übernehmen, keine Fremdmandanten umdeuten.
- Vorhandene Microsoft-Quellen aus Partition 0 mit `lead-microsoft-legacy-inventory.php` lesend inventarisieren. Historisches Konto/Quellenbenutzer/Kalender/Postfach separat belegen. `lead-microsoft-legacy-adopt.php --help` beschreibt Vorschau und ausdrücklich bestätigte Einzelübernahme; niemals allein aus heutiger Verantwortlichkeit, Kalendername oder E-Mail-Domain zuordnen. Verbleibende unbewiesene Quellen sind keine Aktivierungsfreigabe.
- Benutzer erhalten zulässige Mandanten und einen Hauptmandanten. Microsoft-Zuordnung erfolgt aus den ausdrücklich verbundenen eigenen Konten mit getrenntem WeConnect-/WeLead-Kalender und Postfach. Der genannte Global-Kalender heißt `Gobal WeLead`; maßgebend ist die ausgewählte ID. Persönliche Sendefreigaben werden getrennt administriert; eigener aktiver globaler Sysadmin behält die bestätigte Ausnahme.
- Allgemeines Newsletter-Modul, eigene Mail-/Berichtsprofile, Domains, Vorlagen und technische Versandfreigaben konsistent vorbereiten. Widersprüchliche Lead-/Kampagnen-/Vorlagenbindungen vor Freigabe klären. Systemabsender bei anderem internem Ansprechpartner; dessen Signatur/Reply-To, niemals dessen persönliche Verbindung ausleihen.
- Erst nach nachgewiesenem Abschluss alter Prozesse, sauberem Restbestand und passenden Zuordnungen neue Lead-Mandanten aktivieren. Offene alte Formulare behalten Wenzel; signierte Formulare behalten ihren ursprünglichen Mandanten über Tabwechsel. Kein pauschales Datenbank-Restore als Rückweg.

## Abnahme und Rückweg

Nach Nutzerupload vollständige tatsächlich ausgelieferte Benutzer-, Lead-, Mail- und verbundene Newsletteransichten mit erlaubten Testdaten prüfen, Desktop und Mobil. Rechteentzug, direkte Aufrufe, Speichern/Neuladen, historische Quellen und Hintergrundjobs einbeziehen. Echte Mail-/Microsoft-Schreibtests benötigen einen konkreten autorisierten Testfall mit festgelegten Empfängern. Die bisherige Prüfung verwendete ausschließlich synthetische Daten und Speichertransporte.

Vor Aktivierung kann ein dateibasierter Rückweg nur den gesicherten, zwischenzeitlich abgeglichenen Bestand wiederherstellen; additive Daten und Audit erhalten. **Nach Erzeugung nicht-Wenzel-Leads keinen alten ungetrennten Code und keinen ausgeschalteten Mandantenschutz als Rückweg einsetzen.** Stattdessen einen kompatiblen korrigierten Stand verwenden. Historische Angebote, Leads, Nachrichten, PDFs, IDs und Zuordnungen nicht aus einem alten Gesamtdatenbankbackup zurückspielen.


Abschließender lokaler Paketabgleich: Vier gemeinsame Dateien wurden zwischenzeitlich parallel verändert (`app/Services/NewsletterService.php`, `public/assets/admin/newsletters.js`, `app/Services/MailEditorService.php`, `app/Views/UserSignatureRenderer.php`). Diese Änderungen wurden erhalten, nicht überschrieben und nicht stillschweigend als geprüfter Lead-Paketstand neu gehasht. Der aktuelle Ein-Datei-Nachtrag betrifft ausschließlich die Inventur. Vor einem kumulativen Projektupload müssen diese parallelen Pakete separat berücksichtigt werden; 151 ist der katalogisierte Umfang, kein Nachweis, dass der gesamte aktuelle Arbeitsordner unverändert geprüft ist.


## Lead-Einführung – Wenzel-Bestand zugeordnet, 06.10.2026, 20:24–20:28 Uhr

Nutzerupload der Inventarkorrektur per SFTP/SHA-256 bestätigt; die tatsächliche Serverabfrage läuft nun ohne Kollationsfehler in READ-ONLY-Transaktion. Keine weitere Laufzeitdatei aus diesem Nachtrag hochzuladen.

Die bereits ausdrücklich vereinbarte Wenzel-Zuordnung wurde nach erneuter Bestandsprüfung produktiv durchgeführt: aktuelle Grenze ID 852, 850 unzugeordnete Leads, keine anders zugeordneten Datensätze oder fremdmandantigen Angebots-/Elternbezüge, keine Trigger auf Lead-/Eigentumsaudittabelle. Der unveränderte, getestete `LeadTenantOwnership`-Dienst wurde in neun kurzen Transaktionen (8 × 100, 1 × 50) ausgeführt, ohne Web-Bootstrap oder Microsoft-Zugriff. Vor jeder Charge Konflikte und fachliche Datenprüfsumme erneut geprüft, danach wiederum einschließlich Änderungszeitstempeln verglichen. Ergebnis: **850 Wenzel-Leads und 850 passende Eigentumsaudits; 0 unzugeordnete Leads innerhalb der Grenze, fachliche Inhalte/Zeitstempel unverändert.** Neue IDs oberhalb der erfassten Grenze werden nicht automatisch mit erfasst. Eine anschließende unabhängige lesende Abfrage bestätigt weiterhin 850 Wenzel-Leads bis ID 852.

Erneute historische Quelleninventur nach Zuordnung:

- 612 Leads mit Outlook-Objekt: bei 7 ist der Quellenbenutzer durch eine umgewandelte Inbox-Zeile belegt; bei 605 aus diesem Bestand nicht belegt. Ein belegter Benutzer allein ist noch kein bestätigtes historisches Microsoft-Konto.
- 51 Wiedervorlagen ohne belegten ursprünglichen Quellenbenutzer.
- 36 Inbox-Zeilen: 33 mit gespeichertem Quellenbenutzer, 3 mit nicht mehr vorhandenem Leadbezug. Keine Reparatur/Löschung dieser historischen Zeilen vorgenommen.
- Je 3 Sync-Zustände und Subscriptions mit gespeichertem Quellenbenutzer; 25 Mailimporte mit gespeichertem Quellenbenutzer. Alle weiterhin in Quellenpartition 0.
- Noch keine ausdrücklichen Microsoft-Bindings, daher keine Übernahmekandidaten. Konto-/Kalender-/Postfachherkunft bleibt separat nachzuweisen; keine Ableitung aus heutiger Verantwortlichkeit, E-Mail-Domain oder bloßem Kalendernamen.

Konfigurationsbestand: 20 Benutzer mit aktiven Mitgliedschaftseinträgen, darunter ein deaktiviertes Benutzerkonto; Mitgliedschaften ersetzen keine Kontoaktivität. Ein Benutzer hat Wenzel und Global Mind, die übrigen Mitgliedschaften betreffen Wenzel. Keine gespeicherten Hauptmandanten. Acht verbundene Microsoft-Konten vorhanden, aber keine expliziten Lead-Mandantenbindungen. Global Mind und WeCombi sind laut Mandantenregister noch nicht freigeschaltet. Zulässige Global-Mind-Benutzer und jeweilige Hauptmandanten beim Nutzer konkret angefragt; bis zur Antwort keine Rechte oder Benutzerkonfiguration geändert.

**Aktivierung bleibt offen:** effektiver CLI-Leadschalter unverändert aus, keine Microsoft-Quellen übernommen, kein Graph-Aufruf/Versand. Herkunftsklärung einschließlich drei verwaister Inbox-Bezüge, ausdrückliche Benutzer-/Konten-/Kalender-/Postfachkonfiguration, Betriebsfreigaben, Abschluss alter Prozesse und vollständige Zielsystemabnahme bleiben Abschlusskriterien. Kein pauschaler Datenbank-Restore; bestehende Zuordnungen/Audits bei weiteren Schritten erhalten. Lokale Nachweise unter `reconciliation/server-readback-20261006/` gehören nicht ins Uploadpaket. Die vier zuvor dokumentierten parallelen gemeinsamen Dateiänderungen bleiben separat zu berücksichtigen.


## Lead-Benutzerzuordnung – Nutzerentscheidung umgesetzt, 06.10.2026

Ausdrücklich benannt: Werner Moritz, Anja Gödl, Michael Pink und Justyna Kaltzin dürfen mit Global Mind arbeiten. Anschließend ausdrücklich bestätigt: bei allen vier Wenzel als Hauptmandant; bestehende Wenzel-Mitgliedschaft erhalten.

Über die vorhandene produktive Benutzerverwaltung in der bestehenden Sitzung „WeConnect Admin“ gespeichert (Benutzer-IDs 1, 5, 3, 6): zulässige Mandanten jeweils Wenzel und Global Mind, Hauptmandant Wenzel. Werner besaß beide Mitgliedschaften bereits; bei den anderen drei wurde Global Mind ergänzt. Bei allen vier das Formular nach erfolgreichem Speichern erneut geladen und ausgewählte Mandanten/Hauptmandant bestätigt. Keine Rollen-, Geräte-, Microsoft- oder globale Betriebsfreigabe angefordert/geändert; kein Identitätswechsel und keine Einladung ausgelöst. Keine Laufzeitdatei oder Darstellung geändert, kein weiterer Upload erforderlich.

Dieser Nachweis betrifft produktives Speichern/Neuladen der ausdrücklich beauftragten Benutzerzuordnung. Keine erzwungene Abmeldung oder Anmeldung als diese Benutzer zur Prüfung. Die vorausgewählte Anmeldung ist lokal durch vorhandene Regressionen abgesichert; eine neue reale Anmeldung dieser vier Benutzer wurde nicht durchgeführt. Hauptmandanten übriger Benutzer sind durch diese Entscheidung nicht festgelegt. Historische Quellenherkunft, ausdrückliche Microsoft-Konten-/Kalender-/Postfachbindung, Betriebsfreigaben und vollständige Lead-Aktivierungsabnahme bleiben separate offene Schritte.


## Lead-Microsoft-Zuordnung – verfügbare Wenzel-Kalender eingerichtet, 06.10.2026, 21:07 Uhr

Über die tatsächliche Benutzerverwaltung und den vorhandenen Microsoft-Metadatenabruf geprüft: Bei Werner Moritz, Michael Pink und Justyna Kaltzin ist jeweils ein eigenes verbundenes Wenzel-Konto mit den editierbaren Kalendern „Wenzel WeConnect“ und „Wenzel WeLead“ verfügbar. Diese drei Konten wurden jeweils ausdrücklich Wenzel zugeordnet, WeConnect für Termine und WeLead für übrige Leads/Wiedervorlagen. Je Benutzer gespeichert und nach erneutem Laden beide Kalender, das eigene Konto und Hauptmandant Wenzel bestätigt. Keine historische Quellenbindung dadurch verändert und kein Import-/Exportlauf gestartet. Nur Microsoft-Kalendermetadaten abgerufen, keine Kalender oder Termine erstellt/geändert und keine Nachricht versendet.

Bei Anja Gödl bietet das verbundene Konto nur den allgemeinen „Kalender“; kein passendes getrenntes Wenzel-Kalenderpaar. Bei allen vier Benutzern wurde kein zusätzliches verbundenes Global-Mind-Konto und im jeweils verfügbaren Konto weder „Global WeConnect“ noch „Gobal WeLead“ angeboten. Nutzerentscheidung angefragt: Global Mind über zusätzliche Konten oder Freigaben bestehender Konten; für Anja zwei eigene Wenzel-Kalender anlegen oder vorhandene freigegebene Kalender verwenden. Keine Konten/Anmeldedaten fingiert und keine Kalender ohne Antwort angelegt.

Postfachauswahl bewusst noch unzugeordnet: Werner und Justyna sehen persönliches Postfach plus `sales@wenzel-logistics.com`, Anja zusätzlich `sales.lidl@wenzel-logistics.com`, Michael sein persönliches Postfach. Dies ist eine Verfügbarkeitsliste, keine Freigabe zur automatischen Wahl einer Importquelle. Der vorhandene Bestandsimport wird durch diesen Konfigurationsschritt nicht aktiviert oder umgestellt.

Nachprüfung auf dem Server ausschließlich in READ-ONLY-Transaktion: alle 612 historischen Outlook-Leads und 51 Wiedervorlagen haben nun jeweils genau einen Kandidaten anhand der unveränderten Kalender-ID; ebenso 33 gültige Inbox-Zeilen, 3 Sync-Zustände und 3 Subscriptions. Das sind zusammen 702 Quellzustandszeilen, keine Anzahl verschiedener Termine. Die 3 verwaisten Inbox-Bezüge bleiben ohne Kandidaten, ebenso 25 Mailimporte ohne konfigurierte Postfachbindung. Weiterhin: bei 605 Leads und 51 Wiedervorlagen kein gesondert belegter ursprünglicher Quellenbenutzer aus Lead-/Inbox-Bezügen. Eindeutiger aktueller Kandidat ersetzt noch keinen bestätigten historischen Kontonachweis; keine automatische Quellenübernahme. Betriebsfreigaben und vollständige Aktivierungsabnahme unverändert offen. Keine neuen Laufzeitdateien, kein weiterer Upload erforderlich.


## Lead-Microsoft – Anjas Kalender angelegt, Zusatzkonto-Modus vorbereitet, 06.10.2026, 21:13 Uhr

Nutzerentscheidungen: Global Mind über separate persönliche Microsoft-Konten verbinden; für Anja zwei eigene Wenzel-Kalender anlegen. Die Kalender „Wenzel WeConnect“ und „Wenzel WeLead“ wurden im ausdrücklich bezeichneten bestehenden Anja-Konto mit dem vorhandenen Provisionierungsdienst angelegt und über Microsoft erneut gelesen. Nur zwei Kalender erstellt, keine Ereignisse oder Einladungen. Danach beide Kalender im bestehenden Benutzerformular Wenzel zugeordnet, gespeichert und nach erneutem Laden bestätigt. Nun besitzen **alle vier benannten Benutzer** je zwei ausdrückliche Wenzel-Kalenderbindungen; lesende Datenbanknachprüfung bestätigt acht Bindings und weiterhin keine übernommenen historischen Lead-Quellen. Effektiver CLI-Leadschalter aus.

Konkrete technische Lücke für zusätzliche Konten behoben: Der bisherige OAuth-Modus `calendar` ersetzt bei Rückkehr die alte Kalender-Standardverbindung und kann Wenzel-Kalender im neu verbundenen Konto provisionieren. Für separate Global-Mind-Konten ist jetzt der zusätzliche Modus `additional_calendar` vorbereitet. Er verwendet die bestehende angemeldete Verbindung, State-Prüfung und registrierte Callback-URL, fordert das vorhandene Kalenderprofil an, speichert das Konto ausschließlich beim aktuell angemeldeten Benutzer und kehrt zur vorhandenen Kontenübersicht zurück. Keine automatische Kalenderanlage, keine Übernahme des bisherigen Kalenderstandards, keine implizite Mandantenbindung. Bei einer Erneuerung bleiben Kalenderrechte zusätzlicher Konten erhalten; nur die bestehende Standardverbindung synchronisiert weiterhin den Legacy-Kalenderpfad.

Isoliert geprüft: tatsächlicher Controller-Connect/Callback mit SQLite-Testbestand und ausschließlich kontrolliertem HTTP-Transport, eigener zusätzlicher Konto-Datensatz, unveränderte Wenzel-Konto-/Legacy-/Mailstandarddaten, Kalenderrechte, Ablehnung ungültigen OAuth-State ohne Netzwerk oder Speicherung. Bestehende Verbindungsdienst- und OAuth-Strukturregressionen sowie vier Syntaxprüfungen bestanden. Zwei produktive Ausgangsdateien direkt vor Übernahme lesend per SFTP/SHA-256 abgeglichen. Keine neue Oberfläche, Beschriftung oder Route; bestehender deklarativer Login-Pfad erhält den zusätzlichen Modus.

Zum Nutzerupload im Projektordner bereitgestellt:

- `app/Services/M365ConnectionService.php`
- `app/Http/Controller/LeadMicrosoftOAuthController.php`

Zwei Testdateien sind lokal verfügbar und gehören nicht auf den Webserver. Keine Migration erforderlich. **Erst nach bestätigtem Upload beider Dateien** darf der zusätzliche Modus benutzt werden: Ein alter Controller würde den noch unbekannten Modus als normalen Kalender-Login behandeln. Vorgesehener Pfad nach Verifikation: `/system/leads/microsoft/connect?mode=additional_calendar`. Jeder Benutzer muss dabei in seinem eigenen WeConnect-Konto angemeldet sein und sein eigenes Global-Mind-Konto wählen; keine Verbindung aus der aktuellen Admin-Sitzung für andere Personen herstellen. Die Konten werden anschließend in der bestehenden Benutzerverwaltung ausdrücklich Global Mind samt Kalendern/Postfach zugeordnet. Im Zusatzkonto-Modus werden fehlende Global-Mind-Kalender nicht automatisch angelegt.

Weiterer konkreter Konfigurationspunkt: Der produktive Microsoft-Anmeldeendpunkt ist organisationsgebunden (`specific_tenant`), nicht `common`/`organizations`. Beim Nutzer ist deshalb angefragt, ob die separaten Global-Mind-Konten zur selben oder einer eigenen Microsoft-365-Organisation gehören. Keine Änderung der Entra-App, Anmeldegrenzen oder Secrets durchgeführt. Falls eine eigene Organisation erforderlich ist, muss deren geeigneter Anmelde-/Appfreigabeweg vor Nutzung geklärt werden. Produktiver Zusatzkonto-Login, Global-Mind-Kalender, Importpostfächer, historische Quellenbelege und vollständige Aktivierung weiterhin offen.


## Global-Mind-Anmeldung – Organisationszugehörigkeit bestätigt, 06.10.2026

Der Nutzer bestätigt: Die separaten Global-Mind-Konten gehören zur selben Microsoft-365-Organisation wie Wenzel. Die bestehende organisationsgebundene Anmeldung bleibt deshalb bestehen; kein Wechsel auf `common`/`organizations` und keine Änderung der Entra-App erforderlich allein aufgrund dieser Kontentrennung.

Erneuter lesender SFTP-Abgleich: Beide Zusatzkonto-Dateien (`LeadMicrosoftOAuthController.php`, `M365ConnectionService.php`) liegen noch exakt im vorherigen Serverstand vor. Die lokal bereitgestellten Dateien stimmen mit dem geprüften Paket überein. **Zusatzkonto-Modus noch nicht aufrufen:** Erst Nutzerupload beider Dateien und anschließenden Abgleich abschließen. Danach verbindet jeder der vier Benutzer sein eigenes Global-Mind-Konto aus seiner eigenen WeConnect-Sitzung. Die aktuelle Admin-Sitzung darf nicht für die persönlichen Verbindungen der anderen Benutzer verwendet werden. Keine Kontoverbindung, Aktivierung oder Konfigurationsänderung in dieser Nachprüfung.


## Zusätzliche Microsoft-Konten – Upload und Anmeldeweiterleitung bestätigt, 06.10.2026, 21:36 Uhr

Beide Zusatzkonto-Dateien nach Nutzerupload per SFTP/SHA-256 identisch zum getesteten Paket bestätigt. Der tatsächlich ausgelieferte Pfad `/system/leads/microsoft/connect?mode=additional_calendar` wurde in einer eigenen Browserregisterkarte bis zur Microsoft-Kontoauswahl geprüft: bestehende organisationsgebundene Authority, registrierter Callback `/admin/leads/microsoft/callback`, `prompt=select_account` und das erwartete Kalenderprofil einschließlich `Calendars.ReadWrite`. Keine Auswahl, kein Consent und kein Callback abgeschlossen; Registerkarte danach geschlossen. Die beim Aufruf vorhandene WeConnect-Sitzung gehörte dem Admin-Konto. Deshalb keine persönlichen Global-Mind-Verbindungen der vier Benutzer in dieser Sitzung herstellen.

Nächster erforderlicher Schritt durch die jeweiligen Kontoinhaber (Werner Moritz, Anja Gödl, Michael Pink, Justyna Kaltzin):

1. In einer eigenen WeConnect-Sitzung mit dem jeweiligen persönlichen Benutzer anmelden.
2. `/system/leads/microsoft/connect?mode=additional_calendar` öffnen.
3. Bei Microsoft „Anderes Konto verwenden“ wählen und das eigene separate Global-Mind-Konto anmelden. Die vom Nutzer bestätigte gemeinsame Microsoft-365-Organisation bleibt bestehen.
4. Nach erfolgreicher Rückkehr erscheint das Konto in der bestehenden Kontenübersicht. Danach das verbundene Konto in der Benutzerverwaltung ausdrücklich Global Mind samt „Global WeConnect“/„Gobal WeLead“ und gegebenenfalls dem freigegebenen Importpostfach zuordnen. Kalenderverfügbarkeit und IDs dann erneut prüfen, keine Namen/IDs erfinden.

Bereitstellung und Start der produktiven Weiterleitung sind damit bestätigt. Erfolgreiche persönliche Global-Mind-Anmeldungen, Callback/Speicherung, deren Kalenderzuordnung, Postfachauswahl, historische Quellenübernahme und Gesamtaktivierung bleiben offen. Kein weiterer Upload aus diesem Nachtrag. Keine neue Rolle, kein Konto im Namen eines anderen Benutzers verbunden, keine Nachricht oder Aktivierung.

## 07.10.2026 – Microsoft-Auswahl: Laden und Speichern unterscheiden

Nutzermeldung: „Kalender und Postfächer laden“ wirkt ohne Reaktion; nach Neuladen fehlen Werte. Lesender Serververgleich: View, JavaScript, Controller und Katalogservice stimmen mit dem geprüften Ausgangsstand überein. Der produktive Katalogservice für Werners ausgewähltes Wenzel-Konto liefert drei Kalender (Calendar, Wenzel WeConnect, Wenzel WeLead) und zwei vorhandene Wenzel-Postfächer. Der Nutzer bestätigt ausdrücklich die Auswahl seines bestehenden Wenzel-Kontos; damit ist kein zusätzliches Global-Mind-Konto verbunden. Der Button lädt ausschließlich Auswahllisten; die Zuordnung benötigt anschließend die bestehende Speicheraktion. Ob der gemeldete Versuch diese Speicheraktion einschloss, ist noch zu klären. Bereits Wenzel zugeordnete physische Kalender können nicht zusätzlich Global Mind zugeordnet werden; diesen vorhandenen Schutz beibehalten.

Abgegrenzte Korrektur: `public/assets/admin/user-microsoft-assignment.js` bestätigt den manuellen Abruf über den vorhandenen globalen `WenzelToast`, mit Kalender-/Postfachanzahl und Hinweis auf „Speichern“. Der Toast-Titel lautet „Microsoft-Auswahl geladen“ und behauptet keine Speicherung. Laufende Abrufe bleiben als beschäftigt markiert; eine zwischenzeitliche Feldauswahl schaltet den Ladebutton nicht vorzeitig frei. Konto-Wechsel/Abbruch darf keine veraltete Erfolgsmeldung ausgeben. Kein neuer Kalender, keine Postfachfreigabe, keine automatische Speicherung, kein Backend-/Schema-/Aktivierungswechsel.

Prüfungen: Node-Regression für unveränderte/leere Listen, Bestandserhalt, Fehler/Wiederholung, Kontowechsel/Abbruch, Ladezustand und globale Toast-Warteschlange bestanden; JavaScript-Syntax bestanden. PHP-Katalogregression und vollständiger isolierter MariaDB-Benutzereditor einschließlich Speichern/Neuladen, Mandantentrennung und Rückrollen bestanden. Verwendetes Darstellungsmuster: bestehender globaler Toast gemäß `_docs/grafik-und-designregeln.md`, Abschnitt „Status, Badges und Hinweise“; bestehendes `wc-form-grid`/`wc-accordion` und Buttonposition bleiben erhalten.

Bereitgestellt im normalen Projektordner: genau eine geänderte Laufzeitdatei, dazu `tests/user_microsoft_assignment_client_test.js` als Entwicklungsdatei. Nutzerupload noch ausstehend. Browserverbindung meldet keine verfügbaren Browser; direkte produktive Klickprüfung sowie Desktop-/Mobil-Sichtprüfung der Meldung sind deshalb noch offen. Keine produktive Oberflächenabnahme behaupten. Nach Upload normalen Reload/Asset-Hash und sichtbare Meldung prüfen; Kalenderzuordnung und Aktivierung bleiben gesonderte offene Schritte.

### Nachprüfung 07.10.2026, 09:55 Uhr

Nutzerupload bestätigt: `public/assets/admin/user-microsoft-assignment.js` entspricht dem lokal geprüften neuen Stand; View, Controller und Katalogservice stimmen ebenfalls überein (vier Dateien per SFTP/SHA-256). Werners gespeicherte Zuordnung enthält weiterhin ausschließlich die beiden Wenzel-Kalender unter Wenzel; kein zusätzliches persönliches Global-Mind-Konto und keine Global-Mind-Kalenderbindung nachgewiesen. Die Ursache des gemeldeten Speicherversuchs bleibt ohne dessen Ablauf/Fehlermeldung offen; aus fehlender Bindung allein keinen Speicherfehler ableiten.

Browserinventur weiterhin leer. Produktive Klickprüfung, normaler Reload mit tatsächlich geladener Asset-URL und Desktop-/Mobilprüfung des Toasts bleiben offen. Kein weiterer Upload aus dieser Nachprüfung, keine produktive Konfigurationsänderung oder Aktivierung.

### 07.10.2026 – Ein Mandantenpostfach für Kalender und Mailimport

Nutzerpräzisierung umgesetzt: ein ausgewähltes eigenes/freigegebenes Postfach für Kalender und Mailimport; dasselbe Postfach einschließlich Alias/delegiertem Zugriff darf nicht einem zweiten Mandanten dienen. Fehlende Mandantenkalender werden über den vorhandenen Ladebutton angelegt, vorhandene wiederverwendet. Termine, Wiedervorlagen und Import führen den gespeicherten Eigentümerpostfach-Kontext mit; kein Ersatz im persönlichen Kalender. Shared-Kalender verwenden den vorhandenen Abrufjob statt nicht unterstützter delegierter Subscriptions. Der bestätigte Werner-Speicherfehler war die doppelte Wenzel-Quellenzuordnung.

Abgegrenztes Paket im normalen Projektordner: `leads-postfach-kalender-upload.json`, Ablauf/Nachweise in `leads-postfach-kalender.md`. Neue additive Migration 394 nur über begrenztes CLI; nicht produktiv ausgeführt. PHP/JS-, OAuth- und synthetische MariaDB-Prüfungen bestanden. Produktiver Ausgang von 15 betroffenen Laufzeitdateien bestätigt; neuer Upload sowie produktive Desktop-/Mobil-/Klick-/Speicherabnahme offen (Browser nicht verbunden). Kein echtes Postfach/kein echter Kalender angelegt, keine Aktivierung.

### Migration 394 – produktiv ausgeführt und nachgelesen, 07.10.2026, 10:43–10:47 Uhr

Nach ausdrücklicher Nutzerfreigabe „Ja, ausschließlich Migration 394 ausführen“ wurde um 10:43:49 Uhr ausschließlich `394_lead_microsoft_mailbox_ownership.sql` über `tools/lead-mailbox-schema.php --apply` ausgeführt (Batch 5). Unmittelbar davor SQL-/Werkzeug-/Runner-Prüfsummen, drei leere Tabellen und deren Strukturen erneut abgeglichen. Der wiederholbare Lauf hat die bereits vorhandenen Tabellen unverändert erhalten und genau den fehlenden Migrationseintrag ergänzt; Migration 393 und andere Migrationen wurden nicht ausgeführt.

Vorher-/Nachher-Prüfsummen der zwölf betrachteten operativen Tabellen identisch: Leads, Outlook-Eingang, Wiedervorlagen, Synchronisationsstände, Subscriptions, Mailimporte, Microsoft-Bindings/-Defaults/-Quellen/-Audit sowie Benutzer-Mandantenmitgliedschaften und Hauptmandanten. Alte Migrationshistorie unverändert. Unabhängige lesende Nachprüfung um 10:47 Uhr bestätigt den Eintrag mit der Paketprüfsumme und eine leere begrenzte Migrationsvorschau; alle drei neuen Tabellen weiterhin leer. CLI-Leadschalter weiterhin aus. Keine Kalender-/Postfachanlage, Quellenübernahme, Nachricht oder Aktivierung durch diesen Schritt.

Die 19 Paketdateien waren zuvor vollständig auf dem Server bestätigt. Offen bleiben ein tatsächlich verfügbares und ausdrücklich gewähltes eigenes/freigegebenes Global-Mind-Postfach, dessen Microsoft-/Exchange-Rechte sowie produktive Kalenderanlage und Formular-/Asset-/Desktop-/Mobilabnahme. Browserzugriff weiterhin nicht verfügbar; keine vollständige Produktivabnahme behauptet. Die übrigen Herkunfts- und Aktivierungsbedingungen der Lead-Umstellung bleiben bestehen.

