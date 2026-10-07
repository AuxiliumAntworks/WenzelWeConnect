# Lead-Postfach und automatische Kalenderanlage – 07.10.2026

## Verbindliche Zuordnung

Der Nutzer hat bestätigt: Das je Mandant gewählte Postfach ist gemeinsam für Kalender und Mailimport zuständig; es darf keinem zweiten Mandanten zugeordnet werden. Termine und Wiedervorlagen gehören ebenfalls dorthin. Kein zusätzliches Feld „Postfach für Kalender“. Das vorhandene Feld heißt nun „Postfach für Kalender und Mailimport“. Microsoft-Konto bleibt die authentifizierende Verbindung. Persönliche und freigegebene Postfächer werden ausdrücklich gewählt; aus Domain, Alias oder Hauptmandant entsteht keine automatische Freigabe.

Der bekannte Speicherfehler bei Werner ist die bestätigte Ablehnung der Wiederverwendung der Wenzel-Kalender für Global Mind. Das bestehende Wenzel-Postfach darf nach der Präzisierung auch mit anderen Kalendern nicht zusätzlich Global Mind dienen. Ein eigenes Global-Mind-Postfach oder freigegebenes Global-Mind-Postfach muss zuerst tatsächlich verfügbar sein. Es wurde keines produktiv angelegt oder verbunden.

## Verhalten

- GET lädt Metadaten. Der vorhandene Ladebutton führt für das gewählte Postfach einen CSRF-geschützten POST aus und verwendet Mandant, Benutzer, Konto, Postfach sowie Formularversion.
- Fehlende Kalender werden im gewählten Postfach angelegt: Wenzel WeConnect/Wenzel WeLead beziehungsweise Global WeConnect/Gobal WeLead (bestätigte Schreibweise). Ein vorhandener Global WeLead wird ebenfalls wiederverwendet. Mehrdeutige Namen oder fehlende Schreibrechte führen zu einer Meldung; keine willkürliche Wahl und kein Umbenennen vorhandener Kalender.
- Für die Postfachidentität wird der primäre Kalender direkt aus dem Eigentümerpostfach gelesen; dadurch führen Alias und anderer delegierter Benutzer auf dieselbe Postfachidentität. Eine mandantenübergreifende Zweitzuordnung wird auch serverseitig verhindert. Unverändert gespeicherte Altzuordnungen bleiben erhalten. Noch nicht eindeutig übernommene ältere Shared-Mailbox-Zuordnungen müssen vor einer weiteren mandantenübergreifenden Einrichtung geprüft werden.
- Je Postfach verhindert eine Datenbanksperre parallele Anlage. Anlageversuche werden vor dem Graph-POST gespeichert. Nach verlorener Antwort werden sichtbare Kalender wiederverwendet; bleibt der Ausgang unklar, wird keine zweite Anlage versucht. Es gibt keine automatische Kalenderlöschung, Rückbenennung oder Verschiebung von Terminen.
- Das Laden speichert noch nicht das vollständige Benutzerformular. Die Postfachreservierung und eventuell angelegte Kalender bleiben bestehen; die Benutzerzuordnung wird mit der vorhandenen Speicheraktion übernommen. Ein später abgebrochenes Formular löscht diese Kalender nicht.
- Neue Kalenderbindungen speichern ihren Postfachkontext. Anlegen, Ändern, Lesen und Absagen von Lead-Terminen, Wiedervorlagen und Kalenderimport richten ihre Graph-Aufrufe an dieses Postfach. Fehlender oder entzogener Kontext führt zum Abbruch; kein Rückfall auf den persönlichen Wenzel-Kalender.
- Freigegebene Kalender werden durch den bestehenden regelmäßigen Abruf synchronisiert. Delegierte Shared-Kalenderrechte unterstützen keine Graph-Subscriptions. Die übrigen fachlichen Betriebsfreigaben bleiben wirksam.

## Einführung

Exakter Uploadumfang und Prüfsummen: `leads-postfach-kalender-upload.json`. Sämtliche Dateien liegen im normalen Projektordner. Nutzerupload, Migration und Aktivierung sind getrennte Schritte. Vor Übernahme wurden alle 15 betroffenen bestehenden Laufzeitdateien lesend mit dem Server verglichen; keine Abweichung. Parallele Änderungen an anderen Dateien bleiben erhalten.

Zusätzlich erforderlich: additive Migration **394_lead_microsoft_mailbox_ownership.sql**, drei neue Tabellen für Postfacheigentümer, Bindungskontext und Anlageversuch. Keine Änderung vorhandener Tabellen/Leads und keine automatische Bestandsübernahme. Isoliert wiederholbar geprüft. Keine pauschale Ausführung sämtlicher Altmigrationen.

```sh
php tools/lead-mailbox-schema.php
php tools/lead-mailbox-schema.php --apply
```

Der erste Aufruf ist eine lesende Vorschau; `--apply` führt ausschließlich 394 aus. Die bereits genehmigte frühere Ausführung 386–392 wird nicht erweitert. Migration 394 wurde nach gesonderter Nutzerfreigabe am 07.10.2026 um 10:43:49 Uhr produktiv ausgeführt und anschließend unabhängig nachgelesen (Details unten). Der Schemaschritt ist abgeschlossen; die produktive Funktionsabnahme bleibt offen.

Für ein freigegebenes Postfach benötigt die Verbindung zusätzlich `Calendars.ReadWrite.Shared` und entsprechende Exchange-Zugriffsrechte; die Kalenderanlage muss Exchange tatsächlich erlauben. Erneuerung ausschließlich in der eigenen WeConnect-Sitzung über den bestehenden Connect-Pfad mit `mode=shared_calendar&connection_id=<eigene Verbindung>`. Der Callback prüft dieselbe Kontoidentität, erhält die bisherigen Standards und ruft keine alte Wenzel-Provisionierung auf. Diese Zustimmung wurde nicht stellvertretend erteilt. Keine organisationsweiten Anwendungsrechte automatisch ergänzen.

Bei einem unklaren Anlageversuch: erneut laden und vorhandene Kalender prüfen lassen. Solange keine eindeutige Microsoft-Bestätigung vorliegt, keinen Versuchseintrag blind löschen und keine zweite Kalenderanlage auslösen. Eine neue Postfachzuordnung ersetzt keine historische Eventzuordnung. Nach neuen Shared-Bindings ist ein pauschales Zurückspielen alter Laufzeitdateien kein Rückweg; die gespeicherten Postfachkontexte müssen weiterhin verstanden werden.

## Nachweise und offene Abnahme

Bestanden: PHP-Syntax aller betroffenen PHP-Dateien, JavaScript-Syntax und Clientregression (POST/CSRF/Postfach, Auswahl erhalten, Fehler/Wiederholung, veraltete Antworten, Busy-State und Toast), PHP-Katalogregression, bestehender und neuer OAuth-Controller-Test mit Identitätsprüfung, Verbindungsdienste, vollständiger synthetischer MariaDB-Benutzer-/Kalenderlauf. Dieser umfasst wiederholte Migration, Speichern/Neuladen, eigene/freigegebene Postfächer, verlorene Graph-Antwort, Alias-/Mandantentrennung, Absage und Import im Eigentümerpostfach, Shared-Polling, gesperrten Akteur und Rollenentzug einschließlich globalem Sysadmin.

Verwendete Oberflächenmuster: bestehendes `wc-form-grid`/`wc-field`, `wc-accordion` und globaler Toast; kein neues Auswahlfeld, keine neue Buttonposition und keine CSS-Änderung. PHP-Formularvorschauen mit normalen/längeren Werten erzeugt. **Desktop-/Mobil-Sichtprüfung und produktive Klick-/Asset-/Speicherabnahme fehlen**, weil die Browserinventur keine verfügbaren Browser meldet. Erfolgreiche echte Kalenderanlage in einem konkreten Global-Mind-/Shared-Postfach ebenfalls nicht nachgewiesen. Kein Fertig- oder Aktivierungsstatus; Datei- und Schemaabgleich sind inzwischen abgeschlossen, die genannten Funktionsprüfungen bleiben offen.

Microsoft-Referenzen: [Kalender anlegen](https://learn.microsoft.com/en-us/graph/api/user-post-calendars?view=graph-rest-1.0), [freigegebene Kalender, Eigentümer-IDs und Subscription-Grenze](https://learn.microsoft.com/en-us/graph/outlook-get-shared-events-calendars).

### Nachprüfung 07.10.2026, 10:34 Uhr

Der neue Upload ist noch nicht erfolgt: alle 15 bestehenden Laufzeitdateien entsprechen weiterhin dem vorherigen Stand; vier neue Paketdateien fehlen auf dem Server. Alle 19 lokalen Dateien stimmen weiterhin mit dem Übergabemanifest überein. Lesende Datenbankprüfung: Die drei Tabellen von Migration 394 sind bereits vorhanden und leer; der Eintrag `394_lead_microsoft_mailbox_ownership.sql` fehlt im Migrationsprotokoll. Herkunft/Zeitpunkt dieser externen Schemaanlage nicht belegt. Der CLI-Leadschalter ist weiterhin aus. Keine Datenbankänderung, kein Kalender-/Postfachzugriff und kein Agentenupload durch diese Nachprüfung. Vor Einführung zunächst vollständigen Nutzerupload der 19 Dateien prüfen; anschließend Schemavergleich und begrenzte Journal-/Migrationsvorschau.

### Nachprüfung 07.10.2026, 10:39 Uhr – Upload vollständig

Alle 19 Laufzeit-/SQL-/CLI-Dateien stimmen nun auf dem Produktivserver mit dem geprüften Paket überein. Das hochgeladene begrenzte Werkzeug wurde ausschließlich ohne `--apply` aufgerufen; seine lesende Vorschau enthält genau `394_lead_microsoft_mailbox_ownership.sql`. Drei Tabellen weiterhin vorhanden und leer, Journalzeile fehlt, CLI-Leadschalter aus. Schema-/SQL-Prüfsummen für eine unmittelbar erneut abzugleichende Ausführung gesichert. Konkrete Zustimmung für den auf 394 begrenzten produktiven Lauf angefragt; bisherige ausdrückliche Freigabe galt 386–392. Kein Lauf von 394 durch den Agenten erfolgt. Browserinventur weiterhin leer, produktive Formular-/Asset-/Desktop-/Mobilabnahme offen.

### Migration 394 – produktiv ausgeführt und nachgelesen, 07.10.2026, 10:43–10:47 Uhr

Nach ausdrücklicher Nutzerfreigabe „Ja, ausschließlich Migration 394 ausführen“ wurde um 10:43:49 Uhr ausschließlich `394_lead_microsoft_mailbox_ownership.sql` über `tools/lead-mailbox-schema.php --apply` ausgeführt (Batch 5). Unmittelbar davor SQL-/Werkzeug-/Runner-Prüfsummen, drei leere Tabellen und deren Strukturen erneut abgeglichen. Der wiederholbare Lauf hat die bereits vorhandenen Tabellen unverändert erhalten und genau den fehlenden Migrationseintrag ergänzt; Migration 393 und andere Migrationen wurden nicht ausgeführt.

Vorher-/Nachher-Prüfsummen der zwölf betrachteten operativen Tabellen identisch: Leads, Outlook-Eingang, Wiedervorlagen, Synchronisationsstände, Subscriptions, Mailimporte, Microsoft-Bindings/-Defaults/-Quellen/-Audit sowie Benutzer-Mandantenmitgliedschaften und Hauptmandanten. Alte Migrationshistorie unverändert. Unabhängige lesende Nachprüfung um 10:47 Uhr bestätigt den Eintrag mit der Paketprüfsumme und eine leere begrenzte Migrationsvorschau; alle drei neuen Tabellen weiterhin leer. CLI-Leadschalter weiterhin aus. Keine Kalender-/Postfachanlage, Quellenübernahme, Nachricht oder Aktivierung durch diesen Schritt.

Die 19 Paketdateien waren zuvor vollständig auf dem Server bestätigt. Offen bleiben ein tatsächlich verfügbares und ausdrücklich gewähltes eigenes/freigegebenes Global-Mind-Postfach, dessen Microsoft-/Exchange-Rechte sowie produktive Kalenderanlage und Formular-/Asset-/Desktop-/Mobilabnahme. Browserzugriff weiterhin nicht verfügbar; keine vollständige Produktivabnahme behauptet. Die übrigen Herkunfts- und Aktivierungsbedingungen der Lead-Umstellung bleiben bestehen.

### Verfügbarkeit erneut geprüft – 07.10.2026, 10:54 Uhr

Lesender Produktionsabgleich: Bei den vier benannten Benutzern sind weiterhin ausschließlich ihre bisherigen Wenzel-Konten verbunden. Werners Katalog liefert Calendar, Wenzel WeLead und Wenzel WeConnect sowie die beiden bereits bekannten Postfächer; kein zusätzliches Global-Mind-Postfach. Seine beiden Wenzel-Bindings unverändert. Konkrete Adresse des einzurichtenden Global-Mind-Postfachs beim Nutzer erfragt; kein Ziel aus Domain oder bestehender Wenzel-Verbindung abgeleitet. Browserinventur weiterhin ohne verfügbare Browser (Verbindungsfehler der Computersteuerung). Kein produktiver Kalender-/Zuordnungsschreibtest, keine Aktivierung; Schemaabschluss 394 bleibt bestätigt. Nächster Schritt nach Benennung/Bereitstellung: tatsächlichen Postfachzugriff prüfen, ausdrückliche Mandantenzuordnung und fehlende Kalender im gewählten Postfach nachweisen; produktive Formularabnahme nach Wiederherstellung des Browserzugriffs.

