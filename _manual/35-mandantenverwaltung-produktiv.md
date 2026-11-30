# Mandantenverwaltung im Produktivbetrieb

## 02.10.2026 – Alle internen Freigabekontakte erhalten; Paket zum Nutzerupload bereitgestellt

Nutzerentscheidung „alle, Einschränkung folgt später“ umgesetzt: alle aktiven internen Kontakte innerhalb der vorhandenen Mandantenzuordnung auswählbar, auch Sammelkontakte und Kontakte ohne Benutzerkonto oder Entscheidungsrechte. Auswahl und Speicherung verwenden diese Regel; tatsächliche Entscheidungsrechte bleiben unverändert geprüft. Geprüfte Freigabeleseabsicherung und bestätigte globale Sysadmin-Entscheidung im selben Paket übernommen. Keine neue Oberfläche oder Aktivierung.

Fünf Laufzeitdateien und acht Tests nach frischem Projektvergleich aus isolierter Arbeitskopie an die normalen Projektpfade übernommen; parallele Änderungen erhalten. Vollständige synthetische Angebotsworkflow-, Kandidaten-/Leserechte-, Routen-/Controller-/Bestandsstrukturtests und PHP-Syntax bestanden, Paketgleichheit und Composer-Autoload nach Übernahme bestätigt. Kein Serverupload durch den Agenten. FTPS-Serverabgleich wegen Timeout offen; keine produktive Abnahme behauptet. Keine neue Migration oder Einstellung. Der Nutzer lädt die fünf zusammengehörigen Dateien selbst hoch; technische Angebotsaktivierung bleibt aus.

Die vollständige Bestandsview ist noch nicht angeschlossen. Vor Aktivierung insbesondere kontaktbezogenen Mailweg (der vorbereitete Weg kennt bisher nur Benutzer), erneute Anforderungen, historische Dokumentbindung und vollständige Protokolle bestandskompatibel abschließen. Auswahlfrage erledigt, spätere Einschränkung nur auf eigenen Auftrag.

[Uploadumfang, Prüfungen und Rückweg](../_docs/mandantenfaehigkeit/angebotsfreigabe-prueferauswahl-2026-10-02.md).


## Angebotsfreigabe: Bestandsansicht vorbereitet – 02.10.2026

GET-Lesezugriff isoliert von `offers.edit` getrennt; Anmeldung und `view`/`approval.view` bleiben erforderlich, alter Modus unverändert. Vorhandene Freigabeview und vollständigen Datenvertrag mit getrennten Aktionen, signierten Formularen und bestätigter Sysadmin-Ausnahme vorbereitet. MariaDB-/Routen-/Renderprüfungen bestanden, 24 alte Ansichtsvarianten bytegleich. Bestehendes UIkit-/Picker-Muster und Assets erhalten; Desktop und schmale iframe-Vorschau geprüft. Enge Umbrüche bei 320 px als Bestandsgrenze offen.

**Noch nicht im Mandantencontroller verdrahtet, nicht bereitgestellt oder aktiviert.** Nutzerentscheidung zur Prüferauswahl offen (alle bisherigen aktiven internen Kontakte oder nur zugeordnete entscheidungsberechtigte Benutzer). Erneute Anforderungen, historische Dokumentbindung und neue Protokollereignisse müssen vor Aktivierung bestandskompatibel angeschlossen werden. Arbeitskopie `/private/tmp/weconnect-offer-approval-read-f8nqz1qr/page-integration`; keine Laufzeitdateien im uploadfähigen Projektordner geändert.

Nachweise, offene Abschlusskriterien und Rückweg: [Prüfprotokoll](../_docs/mandantenfaehigkeit/angebotsfreigabe-bestandsansicht-2026-10-02.md).


## Sysadmin-Sofortentscheidung bestätigt und lokal geprüft – 01.10.2026

Nutzerentscheidung „Sysadmin darf alles“ festgehalten: Der aktive globale Sysadmin darf offene Angebotsfreigaben ohne Prüferzuordnung und unabhängig von 1 von X/X von X sofort freigeben oder ablehnen. Transaktionale Live-Prüfung, tatsächlicher Akteur und eigene Auditkennzeichnung; keine fremden Zustimmungen fingiert. Andere Rollen erhalten keine zusätzlichen Rechte. Vollständige lokale Workflowregression einschließlich PDF-Integrität, Archiv-/Benachrichtigungsrollback und Wiederholschutz bestanden. **Nicht bereitgestellt oder aktiviert; bestehende Oberflächen noch anzubinden.** Die konkrete Rückfrage ist erledigt.

Regel in `AGENTS.md`; Nachweise und Paket: [Sysadmin-Freigabe](../_docs/mandantenfaehigkeit/angebotsfreigabe-sysadmin-2026-10-01.md).


## Freigabeseite: Lesezugriff isoliert abgesichert – 01.10.2026

Neuer lesender Freigabedienst mit Angebots- und `approval.view`-Recht, Live-Mandanten-/Objektprüfung auch für historische Einzelentscheidungen und Protokolle. Mandanten-Controller daran angebunden; keine historische Ergänzung oder Fachaktion beim Lesen. Synthetische MariaDB-, direkte Dispatch- und Bestandsstrukturtests bestanden, keine Oberflächenänderung. **Nur isoliert, nicht bereitgestellt/aktiviert.** Der äußere GET-Schutz `offers.edit` und die vollständige Bestandsansicht sind noch anzubinden. Nutzerentscheidung inzwischen geklärt: globale Sysadmin-Sofortentscheidung, siehe neuen Prüfstand oben.

Paket: `/private/tmp/weconnect-offer-approval-read-f8nqz1qr/approval-read-reviewed.zip`. Details, Grenzen und Rückweg: [Prüfprotokoll](../_docs/mandantenfaehigkeit/angebotsfreigabe-lesezugriff-2026-10-01.md).


## Angebotsliste: Freigaben und Statusmetadaten lokal angeschlossen – 01.10.2026

In isolierter Kopie „Meine Freigaben“, Freigabedetails, Download-/Annahmezeitpunkte und die bestehenden Desktop-/Mobil-Freigabeaktionen wieder an die gemeinsame Angebotsliste angebunden. Aktuelle Mandanten-, Objekt- und Aktionsrechte werden berücksichtigt. MariaDB-/Renderregressionen sowie Desktop-/Mobilvergleich bestanden; fünf Bestandsausgaben bytegleich. Keine neue Gestaltung oder fachliche Ablaufänderung.

**Nicht bereitgestellt, nicht aktiviert.** Drei Laufzeitdateien und drei Testdateien ausschließlich unter `/private/tmp/weconnect-offer-list-yg8gz05h`; keine Übernahme in den uploadfähigen Projektordner. Restliche ausgeblendete Listenfunktionen und die reduzierten Detail-/Freigabeseiten bleiben vor Aktivierung anzubinden. Direkter Freigabelesezugriff benötigt noch den konsistenten Abgleich der alten und neuen Rechteprüfung. Nachweise, Dateiumfang und Rückweg: [Prüfprotokoll](../_docs/mandantenfaehigkeit/angebotsliste-freigaben-2026-10-01.md).


## Angebots-Rollenstandards produktiv inaktiv hinterlegt – 01.10.2026

Am 01.10.2026 um 11:08:58 UTC wurde das isoliert geprüfte Paket über Plesk in `../private/offer-role-package-20261001-1105/` bereitgestellt und dort ausgeführt. Archiv-SHA-256 `2c95c8f9bb7f8363fa77d9d426dd0df371e1bfd2eae50d090b2e8e56095ba242`, vollständiges Paketmanifest und PHP-8.5-Syntax vor Ausführung bestätigt. Gemeinsame produktive Klassen `OfferActionCatalog`, `OfferRoleDraftCatalog` und `SysadminAccess` entsprachen dem lokalen Prüfsatz. Neue vollständige Vorschau war konfliktfrei und an den ausdrücklich übernommenen Snapshot gebunden.

**Ergebnis:** Bestehende fünf Wenzel-Rollen erhielten fünf Datenstufen, 195 Aktionswerte und fünf Objektumfänge; Kundenbetreuer `all_read` (alle lesen, eigene bearbeiten). Angebots-Scope und Aktionsrichtlinie wurden jeweils mit `is_enabled=0` angelegt. Nachprüfung bestätigt null fehlende Werte, null Konflikte, beide Freigaben aus und `OfferReadMode::enabled()=false`. Zwölf lesende Resolverprüfungen für fünf Rollenvertreter und globalen Sysadmin bestätigen, dass diese neue Rechteauswertung weiterhin keinen Angebotszugriff freigibt. Das ändert nicht die bisherige operative Angebotsauswertung.

Je fünf Datenstufen-, Aktions- und Umfangsaudits sowie ein Gesamtbeleg sind vorhanden: insgesamt 16. Aktueller globaler Sysadmin wurde vor und innerhalb der Transaktion geprüft; keine Hilfsmitgliedschaft oder zusätzliche Delegation angelegt. Private Vorher-/Nachhernachweise, eingefügte Schlüssel, Auditdaten und geprüftes Nachweismanifest: `../private/offer-role-standards-20261001-110858-c47180150f6b/`. Zusätzliche CLI-Ausgaben `preview.json`, `applied.json`, `production-check.json` im privaten Paketverzeichnis. Zusammengefasster Nachweis: `../_docs/mandantenfaehigkeit/rollenuebernahme-angebote-2026-10-01.json`.

Der Installer fügt nur fehlende passende Vorgaben ein. Abweichende vorhandene Werte, veralteter Hash, fehlende Rolle oder aktivierte Angebotsfreigabe führen zum Abbruch. Alle beteiligten Tabellen müssen InnoDB verwenden; serialisierbare Transaktion, fünf Sekunden InnoDB-Sperrwartezeit, danach vorheriger Sitzungswert wiederhergestellt. Ein Audit-/Nachweisfehler vor Commit rollt alle Einfügungen zurück. Wiederholung mit aktuellem Hash meldet bei vollständigem Bestand `already_prepared`; kein zusätzlicher Audit. Nach einem Verbindungsabbruch immer zuerst den aktuellen Stand und `failure.json` prüfen; `committed=true` bedeutet, dass die Transaktion bereits abgeschlossen wurde.

Neue geprüfte Klasse, CLI, gemeinsame Snapshot-Methode und Integrationstest nach erfolgreicher Ausführung bytegleich mit dem uploadfähigen Projektordner abgeglichen; zuvor parallele Änderungen ausgeschlossen. Dieser Abgleich kann spätere FTP-Projektuploads einschließen. Kein bestehender Controller, Workflow, UI, Layout, Versandpfad oder Aktivierungsflag durch dieses Paket geändert. Die produktive Ausführung verwendete ausschließlich das private Paket; keine Web-Laufzeitdatei wurde dafür ersetzt.

### Wiederverwendbare Befehle

```sh
php tools/prepare-tenant-offer-role-standards.php --external-scope=all_read --json
```

Nur bei fehlenden bestätigten Werten: `--apply --actor=SYSADMIN_ID --expected-snapshot=GEPRUEFTER_SHA256 --evidence-parent=PRIVATER_PFAD` ergänzen. Akteur aktuell ermitteln; keine feste Benutzer-ID verwenden. Bei Ausführung aus einem privaten Paket zusätzlich `--project-root=PROJEKTPFAD` angeben. Das Nachweisverzeichnis muss außerhalb des tatsächlichen Projektverzeichnisses liegen. Keine automatische Ermittlung eines neuen Vorschau-Hashs im Übernahmebefehl; ein zwischenzeitlich geänderter Stand muss abbrechen. Der eigenständige `preview-tenant-offer-role-standards.php` bleibt rein lesend ohne Schreibmodus.

**Rückweg:** Keine pauschale Datenbankwiederherstellung. Beide Freigaben ausgeschaltet lassen. Bestätigte Konfiguration vorzugsweise vorwärts korrigieren. Eine selektive Entfernung ausschließlich anhand `inserted-keys.json`, nach Prüfung aktueller Werte/Revisionen, späterer Audits und Verweise. Bestehende Rollen, Zuweisungen und Auditgeschichte erhalten.

**Lokale Nachweise:** 195 inaktive Werte, exakte Audits/private Nachweise, neutraler Wiederholungsaufruf, Teilvervollständigung, Bestandserhalt, persönliche Ausnahmen, normale/gesperrte/entzogene Akteure, Aktivierungsrennen/veralteter Hash sowie vollständiger Rollback bei vier getrennten Auditfehlern. Bestehende Vorschau-Regression, PHP-Syntax und CLI-Argumentprüfungen bestanden. Keine neue visuelle oder operative Gesamtfreigabe. Nächster Schritt: Rechte an die vorhandenen Angebotswege anbinden und fachlich prüfen, ohne die reduzierte Pilotoberfläche zu aktivieren.

## Angebots-Rollenstandards lesend vorbereiten – 01.10.2026

`php tools/preview-tenant-offer-role-standards.php --external-scope=all_read --json` erstellt eine explizit lesende Momentaufnahme für Wenzel. `all_read` ist der bestätigte Kundenbetreuer-Startwert. Ohne Modus oder bei unbekannten Argumenten/`--apply` bricht das Werkzeug ab. Es enthält keinen Schreibpfad und benötigt weder Migration noch Aktivierung. HTTP-Aufruf ist vor dem Bootstrap gesperrt. Fehlende Tabellen bleiben ein Fehler; keine automatische Schemaanlage.

Die Vorschau unterscheidet fehlende, passende und abweichende Werte; persönliche Ausnahmen und bestehende Rollenzuordnungen werden erhalten. Fünf bestehende Rollen mit 20 Zuordnungen sind produktiv bestätigt; vor der inzwischen abgeschlossenen inaktiven Übernahme fehlten 195 Aktionswerte, fünf Datenstufen und fünf Umfangsregeln sowie Scope/Aktionsrichtlinie für Angebote. Diese wurden bei der oben dokumentierten Übernahme ausgeschaltet angelegt. Alle sonstigen Mandanten-/Ausschreibungsfreigaben unverändert lassen. Keine Wiederholung der lokalen Pilot-Installer auf Produktion: diese aktivieren Rechte und enthalten synthetische Zuordnungen.

Werkzeug und Integrationstest lokal isoliert geprüft und im Projekt hinterlegt; kein produktiver Lauf dieses neuen Tools und keine produktive Rechteänderung in diesem Arbeitspaket. Die Produktivaufnahme erfolgte mit separaten Nur-Lese-Abfragen. Details und Nachweisgrenzen in `../_docs/mandantenfaehigkeit/rollenmatrix-angebote-wenzel.md`. Rückweg des Werkzeugs: neue Klasse/CLI entfernen, keine Datenbereinigung erforderlich; es schreibt keine fachlichen Daten.



## Angebots-Schema nach Sysadmin-Anpassung – produktiv bestätigt am 01.10.2026

Der vollständige Vergleich erklärt die drei bisherigen Signaturmeldungen exakt: Ersteller, interne Versandakteure/Klärer und Freigabe-Benachrichtigungsakteure besaßen bereits den vorgesehenen globalen Benutzerbezug. Tatsächlich fehlte nur die entsprechende Anpassung von `tenant_offer_sent_notifications.actor_id`; gegen die richtige Prüfbasis waren zunächst 22/23 Tabellen passend.

Nach ausdrücklicher Freigabe des konkreten Produktiveingriffs ausschließlich diesen Akteurs-Fremdschlüssel auf `users(id) ON DELETE RESTRICT` umgestellt und das geprüfte Manifest atomar veröffentlicht. Empfänger-, Angebots- und Versandnachweisbezüge bleiben mandantengebunden. Die betroffene Tabelle war vor und nach der Korrektur leer. Kein DML, keine Aktivierung, keine neue Mitgliedschaft/Berechtigung, keine Nachricht, keine Änderung an Workflow, Design oder Layout. Regulärer Serverbefehl `/opt/plesk/php/8.5/bin/php tools/check-tenant-offer-rollout.php`: **Schemastruktur kompatibel, 23/23 Tabellen passend**. `OfferReadMode::enabled()` weiterhin falsch.

Sicherung vor DDL: `../private/offer-schema-366-20261001-101101-9aea52/` mit vorheriger Tabellendefinition, altem/neuem Manifest sowie Vorher-/Nachher-Prüfergebnis. Neues Manifest SHA-256 `fda475d4621c9150cbadf9ec64eda6e4bc9bd765fa6fe83c3bdab4ddb2f66701`. Privates CLI-Skript `../private/offer-schema-366-approved-20261001-1010.php`, SHA-256 `5cc1d4d29638ed7a0405bf7da89cee6a06cfebea55525791629bd1335a6febd4`. PHP-Syntax, Übertragungslänge und Prüfsumme vor Ausführung bestätigt. Fünf Sekunden Metadaten-Sperrwartezeit und Statementzeit; Fremdschlüsselprüfungen blieben eingeschaltet. Das an den alten Ausgangshash gebundene Skript nicht erneut ausführen.

Isolierte MariaDB-Regression bestanden: historische Aufbaupakete unverändert, vollständige Migration 366, produktiver Teilstand, gezielte Einzelkorrektur, Wiederholung, Erhalt von Daten/Rechten/Betriebsfreigaben und Zurückweisung fremder Angebote, Versandnachweise und Empfänger. Zusätzliche Schema- und Zeichensatzabweichungen werden weiterhin erkannt. Geprüfte Prüfbasis, historische Vergleichssignaturen, Migrationsprüfsumme, Test und Paketdokumentation anschließend mit dem Projektordner abgeglichen; keine Anwendungsdateien geändert.

Die automatische Prüfung hatte den Eingriff zunächst bis zur konkreten Freigabe abgewiesen; diese wurde vom Nutzer erteilt. Zwei abgebrochene Terminalübertragungen wurden vor erneutem Start lesend als unveränderter Ausgangsstand bestätigt. Anschließende Übertragung in kleinen Abschnitten als private Serverdatei und kontrollierte Ausführung erfolgreich. Keine offene Freigabe-/Sitzungssperre für diesen abgeschlossenen Schritt.

Rückweg: keinen Datenbank-/Tabellen-Restore durchführen. Globale Akteursreferenz ist mit dem vorgesehenen Berechtigungsmodell kompatibel; eine Rückmigration auf Mitgliedschaft wäre erst nach Prüfung inzwischen entstandener Datensätze zulässig. Ein falsches Manifest vorwärts berichtigen. Kein rückwirklicher Eintrag für angeblich früher vollständig ausgeführte Migration 366 angelegt. Historische Übernahmetools nicht allein aufgrund des nun erfolgreichen Schemaabgleichs erneut starten; `offers.created_by` ist kein unveränderlicher Erstellerbeleg.

**Nachweisgrenze:** Die 23 geprüften Tabellen sind strukturell passend, damit ist die Angebotsumstellung nicht insgesamt freigegeben. Angebotsrechte, bestehende effektive Zugriffe und operative Endabnahme bleiben eigene Aufgaben. Momentaufnahme des regulären Prüflaufs: 600 Erstellerzuordnungen, 474 Angebotszuordnungen, 48 interne Kontakte, 172 Ressourcen, 0 Ressourcenfreigaben, je 1 Mailprofil und Microsoft-Verbindung, 3 Nummernkreise, 0 neue Freigabedokumente/Versandnachweise. Bestandszähler können im Echtbetrieb parallel steigen; dieses DDL-Paket hat keine Erstellerzuordnungen geschrieben.


Stand: 23.09.2026. Die bisherige Bindung der Verwaltung an `APP_ENV=local` entfällt. Migration 340 wurde laut Nutzer am 23.09.2026 produktiv eingespielt. Codebereitstellung und Konfigurationsschalter sind noch zu bestätigen. Migration 341 wurde laut Nutzer ebenfalls produktiv eingespielt und ergänzt die anfängliche Sysadmin-Zuordnung.

## Aktivierung

1. Zusammengehörigen Anwendungsstand und Datenbank sichern. Die Änderung umfasst `TenantAdministrationAvailability`, die sieben Verwaltungscontroller, `OfferSettingsController`, `Layout`, die Benutzer-Bearbeitungsview und die angepassten Mandantenviews.
2. Im regulären Deployment Migration `340_tenant_administration.sql` über `tools/migrate.php` ausführen. Zuvor mit `php tools/migrate.php status` und `php tools/migrate.php migrate --dry-run` alle offenen Migrationen prüfen. Der reguläre Runner führt auch andere offene Migrationen aus. Migration 340 erwartet eine bisher ohne lokale Pilot-Mandantentabellen betriebene Datenbank. Bei vorhandenen Pilot-Tabellen ist ein gesonderter Schemaabgleich erforderlich; weder Tabellen löschen noch die Migration ungeprüft als ausgeführt markieren.
3. Migration `341_tenant_registry_sysadmins.sql` ausführen: Sie vergibt auf ausdrücklichen Nutzerwunsch bestehenden aktiven Sysadmin-Konten die separate Berechtigung für Mandantenpflege und Benutzerzuordnung. Erkennung wie `Auth::isSysadmin()` über Rollencode oder Rollenname `sysadmin`, ohne feste Benutzer-ID. Gesperrte/deaktivierte Konten, Admins und Superadmins erhalten dadurch keinen neuen Grant. Bestehende separate Grants bleiben erhalten. Es handelt sich um eine einmalige Einrichtung: spätere Rollenänderungen synchronisieren diesen separaten Grant nicht; bei Entzug zusätzlich den Eintrag in `tenant_registry_administrators` entfernen.
4. In der produktiven `.env` `TENANT_PERMISSION_UI=1` setzen. `APP_ENV` bleibt auf dem vorhandenen Produktionswert. PHP-FPM/OPcache gemäß regulärem Deployment aktualisieren.
5. Mit dem berechtigten Konto unter `/system/settings/offers` den Abschnitt **Mandanten & Rechte** öffnen. Mandantenpflege und Benutzerzuordnung prüfen. Direkte Zugriffe mit einem nicht berechtigten Konto müssen 403 liefern; bei Ansichtswechsel/Impersonation sind die Ziele gesperrt und die Links ausgeblendet.

Migration 340 legt ausschließlich Verwaltungstabellen einschließlich Rollen, Datenstufen, Aktionsrechten, Entwürfen, Umfangseinstellungen und Änderungsprotokollen an. Wenzel, GlobalMind und WeCombi werden mit gesperrtem operativem Zugang angelegt; bekannte Einstiegsdomains werden vorbelegt. Bestehende Kunden und Angebote erhalten keine neue Zuordnung. Keine Benutzer, Rollen, Mitgliedschaften oder Verwaltungsdelegationen werden automatisch vergeben. Die produktive Mandantentrennung und ihre Betriebsfreigabe sind ein eigener Schritt.

## Grundmandant-Kontext „Verwaltung“ (`TENANT_BASE_CONTEXT`, ab 30.11.2026)

- Schalter in der Server-`.env`: `TENANT_BASE_CONTEXT=1` aktiviert, fehlend oder `0` = aus (Auslieferungszustand). Ohne Schalter verhält sich alles wie bisher.
- Bei aktivem Schalter erscheint im Mandantenumschalter zusätzlich „Verwaltung“ (Kurzzeichen ADM). Wählbar für Benutzer mit Superadmin-/Sysadmin-Rolle oder einem Rollenrecht der Verwaltungsseiten, nur auf Domains, auf denen der Bestandsmandant wählbar ist. Zutritt wird bei jedem Aufruf neu geprüft.
- In der Verwaltung sind nur Grundfunktionen und die Verwaltungsseiten (Benutzer, Rollen, Einstellungen, System, Mandantenverwaltung …) erreichbar; Fachbereiche sind gesperrt. Start ist die Einstellungsübersicht. Mails aus Verwaltungsseiten laufen wie bisher über die Wenzel-Mailkonfiguration.
- Der Wenzel-Kontext bietet die Verwaltung bis zu einem späteren Stichtag weiter an.
- Rückweg: Schalter auf `0`; ausgewählte Sitzungen fallen dann ohne Arbeitsmandant zurück und wählen neu.
- Konzept: `_docs/mandantenfaehigkeit/grundmandant-kontext-verwaltung-2026-11-30.md`. Paket: `_manual/gm5-zm2a-verwaltung-upload.json`.

## Rechteverwaltung und Einrichtung

Aktive Sysadmins besitzen unmittelbar die höchste Verwaltungsberechtigung für alle Mandanten. `TenantAdministrationAuthority` prüft dafür bei jedem Zugriff die aktuelle globale Rolle über Code oder Name `sysadmin`. Keine gesonderte Delegation, Mandantenmitgliedschaft oder operative Mandanten-/Bereichsfreigabe ist zur Administration nötig; das gilt auch für später angelegte Mandanten. Eigene Mitgliedschaften, Rollen und Rechte sind für Sysadmins bearbeitbar. Gesperrte/deaktivierte Konten erhalten diesen Zugriff nicht.

Für andere Benutzer besitzen Mandantenpflege/Benutzerzuordnung und fachliche Rechteverwaltung getrennte Berechtigungen. `tenant_registry_administrators` erlaubt die Stammdatenverwaltung, gewährt jedoch keine fachliche Rechteverwaltung. Letztere verlangt weiterhin einen aktiven Benutzer, eine aktive Mitgliedschaft, einen freigegebenen Mandanten/Bereich sowie eine ausdrückliche Delegation in `tenant_permission_administrators`. Ohne diese Einrichtung liefert **Mandanten & Rechte** für Nicht-Sysadmins 403. Aktions- und Umfangsverwaltung verlangen Delegationsstufe 3. Die Migration richtet diese fachlichen Freigaben bewusst nicht automatisch ein.

Neue Mandanten bleiben deaktiviert. Der Selbstschutz für eigene Mitgliedschaften und Rollen bleibt für Nicht-Sysadmins bestehen. Formularsignatur, CSRF-Prüfung, Konflikterkennung und atomare Änderungsprotokolle bleiben wirksam. Die vorhandenen separaten lokalen Schalter für Design, Mandantenbetrieb, Arbeitsbereiche und operative Angebotswege werden durch diese Freigabe nicht verändert.

## Sysadmin-Verwaltung bereitstellen

Den Anwendungscode zusammen mit Migration `343_tenant_sysadmin_administration.sql` bereitstellen (lokaler Pilot: Migration 035). Sie ändert die Bearbeiterreferenz im Aktionsrechteprotokoll von der Mandantenmitgliedschaft auf das globale Benutzerkonto, damit auch Sysadmins ohne Mitgliedschaft vollständig protokolliert werden. Historische Einträge bleiben erhalten. Keine zusätzliche Sysadmin-Zuordnung per SQL nötig. Migration 341 bleibt als historische Migration unverändert; deren separat vergebene Registry-Grants sind unabhängig und bei einem vollständigen Berechtigungsentzug weiterhin gesondert zu entfernen.

Bei der ersten Rechtekonfiguration kann ein Sysadmin fehlende Angebotsbereichs-/Aktionspolicy-Zeilen anlegen; diese bleiben deaktiviert. Die Verwaltung aktiviert weder Mandanten noch operative Bereiche. Bestehende Fachrollen müssen weiterhin eingerichtet sein. Die Anpassung betrifft Mandanten-, Mitgliedschafts- und Rechteverwaltung, nicht die separaten operativen Rollout-Schalter. Feature-Schalter, Ansichtswechsel-Sperren, Formularsignatur, CSRF und Versionskonflikte bleiben wirksam.

Rollenentzug wirkt bei der nächsten Berechtigungsprüfung; erfolgreiche Schreibprüfungen sperren die betreffenden Datensätze innerhalb der Transaktion. Rückbau: vorherigen Anwendungscode gemeinsam wiederherstellen; der Audit-Fremdschlüssel auf `users` kann bestehen bleiben. Eine Rückkehr zur alten Mitgliedschaftsreferenz setzt voraus, dass alle historischen Bearbeiter eine passende Mitgliedschaft besitzen; keine historischen Protokolle löschen.

## Mail- und Nummernkreisverwaltung (globale Sysadmin-Regel vom 30.09.2026)

Bei aktiviertem `TENANT_OPERATION_UI=1` können aktive globale Sysadmins `/system/settings/tenant-operations?area=numbering` und `?area=mail` ohne zusätzliche Einträge in `tenant_operation_permissions` öffnen und bearbeiten. `TenantAdministrationAuthority` verwendet die gemeinsame Live-Prüfung `App\Auth\SysadminAccess`; Auswahl und Schreibprüfung berücksichtigen alle registrierten Mandanten, auch ohne Mitgliedschaft oder operative Freigabe. Unbekannte Mandanten und Einstellungsbereiche bleiben gesperrt. Die Verwaltung aktiviert keine Mandanten und verändert keine Nummernzähler. Noch nicht eingerichtete Profile/Nummernkreise müssen weiterhin separat vorbereitet werden.

Andere Benutzer behalten ihre expliziten Lese-/Schreibfreigaben. Rollenentzug oder Kontosperre werden beim nächsten Zugriff und erneut innerhalb der Speichertransaktion geprüft; unabhängig vergebene explizite Rechte bleiben nach Rollenentzug bestehen. Ansichtswechsel-/Impersonationssperre, CSRF, signierter Formularbezug, Vorschau, Versionskonflikte und Audit gelten weiterhin.

Bereitstellung gemeinsam mit der zentralen Autorität; die Einstellungsrechte benötigen keine zusätzliche Rechtevergabe oder eigene Migration. Die globale operative Erweiterung einschließlich Migration 366 ist in [Kapitel 07](07-sicherheit-und-notfall.md#globale-sysadmin-regel) beschrieben. Lokal geprüft, noch nicht produktiv bereitgestellt. Die isolierte MariaDB-Regression `tests/tenant_operations_mariadb_test.php` prüft Sysadmin per Code/Name, fehlende Delegationen, gesperrte/deaktivierte Benutzer, Admin-/Superadmin-Abweisung ohne Grant, Leserrechte, Rollenentzug zwischen Vorschau und Speichern, Audit und unveränderte Zähler. Die bestehende Oberfläche wurde nicht geändert.

## Gemeinsame Einstiegsdomains

Migration `342_shared_tenant_entry_domains.sql` erlaubt dieselbe Einstiegsdomain bei mehreren Mandanten. Gemeinsam mit dem angepassten Anwendungscode bereitstellen; Einzelheiten zu Auflösung, Berechtigungsprüfung und Rückbau in Kapitel 32.

## Bestehende Benutzer Wenzel zuordnen

Das separat auszuführende SQL-Skript `_database/maintenance/assign_existing_users_to_wenzel.sql` ergänzt nach Migration 340 für alle zum Ausführungszeitpunkt vorhandenen Benutzer eine aktive Wenzel-Mitgliedschaft. Auch gesperrte/deaktivierte Konten erhalten die Mitgliedschaft; ihr Kontostatus bleibt unverändert. Bereits vorhandene Mitgliedschaften einschließlich deaktivierter Zuordnungen bleiben erhalten. Wiederholtes Ausführen ergänzt nur fehlende Zuordnungen. Später angelegte Benutzer werden nicht automatisch zugeordnet.

Das Skript auf der gewünschten Datenbank im Wartungsfenster ohne parallele Benutzer-/Mitgliedschaftsänderungen ausführen. Die Abschlussabfrage muss genau eine Zeile mit `fehlende_zuordnungen = 0` liefern. Fehlt der Mandant `wenzel`, wird nichts zugeordnet und die Abschlussabfrage liefert keine Zeile. Rollen, fachliche Rechte, Verwaltungsdelegationen und operative Mandantenfreigaben werden nicht vergeben. Der direkte SQL-Backfill schreibt kein personenbezogenes Verwaltungsprotokoll; Ausführung und Ergebnis im Deploymentprotokoll festhalten. Für einen gezielten Rückbau vorher den Mitgliedschaftsbestand sichern, damit bestehende Zuordnungen erhalten bleiben.

## Abschaltung und Rückfall

`TENANT_PERMISSION_UI=0` blendet die Einstiege aus und liefert an allen sieben Verwaltungsseiten vor Datenbankzugriff 404. Gespeicherte Rechte bleiben bestehen; der Schalter widerruft keine fachlichen Rechte. Für einen Code-Rollback den zusammengehörigen vorherigen Anwendungsstand wiederherstellen und OPcache/FPM aktualisieren. Die zusätzlichen Tabellen können bestehen bleiben; keine automatische Rückmigration oder Löschung von Verwaltungsdaten.

## Regressionen

- `php tests/tenant_sysadmin_administration_mariadb_test.php`: aktuelle Sysadmin-Rolle, alle/neue/deaktivierte Mandanten, Verwaltung ohne Delegation oder Mitgliedschaft, eigene Rechte, Audit, Konflikte und Rollenentzug.

- `php tests/settings_tenant_navigation_test.php`: Produktions-/Lokalsichtbarkeit, Abschaltung und Ansichtswechsel.
- `php tests/tenant_administration_availability_test.php`: alle sieben Controller für GET/POST, Login, Abschaltung und Ansichtswechsel/Impersonation.
- `php tests/tenant_administration_migration_mariadb_test.php`: isolierte MariaDB, regulärer Migrationsrunner, wiederholter Lauf, fehlende automatische Grants, Verwaltungsspeicherungen und Audit.
- Bestehende MariaDB-Regressionen für Registry, Mitgliedschaften und Berechtigungsverwaltung prüfen Delegationen, Selbstschutz, Konflikte, Rechteentzug und Audit-Rollback.

Die MariaDB-Tests verbinden sich ausschließlich mit der markierten synthetischen lokalen Instanz. Sie ändern keine produktiven Daten.


## Design und Menüstruktur je Mandant

Einstieg für SYSADMIN: `/system/settings/tenant-design`. Die Mandantenreiter bieten Grunddesign und sämtliche registrierten Mandanten, auch ohne eigene Mitgliedschaft oder gesonderte Designfreigabe. Die globale SYSADMIN-Rolle wird bei jedem Zugriff und beim Speichern erneut geprüft. Andere Benutzer behalten ihre ausdrücklich vergebenen Rechte in `tenant_design_permissions`. Ansichtswechsel/Impersonation sind für beide Verwaltungen gesperrt.

Design bearbeiten → Änderungen als Vorschau prüfen → Musterseite/PDF-Vorschau → Design speichern. Ungespeicherte Entwürfe bleiben benutzer- und mandantengebunden und laufen nach einer Stunde ab. Kopieren, Vererbung vom Grunddesign, Wiederherstellen, Versionsprüfung und Historie bleiben erhalten. `/system/settings/design-patterns?scope=<ID>` öffnet den gespeicherten Stand direkt. Ohne Auswahl wird der erste berechtigte Mandant geöffnet, ersatzweise das freigegebene Grunddesign (`scope=0`). Marken-/Firmenname und Farben kommen aus dem Profil; Status-/Aktionsfarben bleiben global. Vorschauen wechseln keinen operativen Arbeitsmandanten.

„Menüstruktur bearbeiten und prüfen“ öffnet `/system/settings/tenant-menu?tenant=<ID>`. Nur SYSADMIN kann vorhandene Menüpunkte umbenennen, innerhalb ihres Hauptbereichs gruppieren und sortieren sowie ausblenden. Neue Zieladressen sind ausgeschlossen. „Änderungen prüfen“ zeigt einen ungespeicherten Stand in der Übersicht und in der tatsächlichen Desktop-/Mobilnavigation; erst „Menüstruktur speichern“ übernimmt ihn. „Standardstruktur prüfen“ bereitet eine Rücksetzung vor, die ebenfalls gespeichert werden muss. Änderungen sind versioniert und in `tenant_menu_history` protokolliert. Der SYSADMIN-Einstieg im Benutzermenü bleibt unabhängig von ausblendbaren Menüpunkten erreichbar.

Gespeicherte Menüs wirken im aktivierten Arbeitsmandanten-Kontext sowie in den Design-/Menüvorschauen. Ohne aktiven Arbeitsmandanten bleibt das gemeinsame Menü erhalten. Vorhandene Berechtigungs-/Kandidatenfilter und die Zielrouten bleiben maßgeblich; Sichtbarkeit vergibt oder entzieht keine fachlichen Rechte. Persönliche Schnellzugriffe, Hauptbereichsanker und Benutzermenü bleiben unabhängig. Die Designprofile wirken weiterhin in den Vorschauen; eine generelle Umstellung operativer Seiten, Kundenportale oder erzeugter PDFs ist nicht Bestandteil dieser Freigabe.

Bereitstellung: Migrationen `344_tenant_design_patterns.sql` und `345_tenant_menu_structure.sql` im regulären Migrationslauf ausführen, dann `TENANT_PERMISSION_UI=1` und `TENANT_DESIGN_UI=1` setzen. Beide Verwaltungen sind damit auch außerhalb der lokalen Umgebung verfügbar. Migration 344 erhält vorhandene Profile/Rechte und legt sonst ein vollständiges Grunddesign mit Katalogstandardwerten sowie erbende Mandantenprofile an. Individuelle globale Designwerte werden nicht automatisch übernommen; Grunddesign vor Freischaltung prüfen. Für später angelegte Mandanten wird beim ersten SYSADMIN-Zugriff ein leeres, vom Grunddesign erbendes Profil angelegt. Migration 345 legt Menüprofile und Historie ohne Menüänderungen an. Lokal ergänzt der Initialisierer die Menütabellen als Migration 037.

Gemeinsam bereitstellen: Controller/Services/Views für Design und Menü, `NavigationCatalog` und `SettingsNavigationCatalog`, Layout, deklarative Routen sowie vorhandene Designassets. Nach Bereitstellung als SYSADMIN zwei Mandanten unterschiedlich gestalten, Vorschau/Speichern und Menü-Rücksetzung prüfen. Rückbau: `TENANT_DESIGN_UI=0`; Profile und Historie erhalten. Danach gilt wieder die globale Musterseite mit `settings.design`. Keine neuen externen Dienste oder URLs. Noch nicht produktiv bereitgestellt.

## Unternehmens-Standardwerte je Mandant

`/system/settings/customer-defaults` verwaltet Netto-Zahlungsziel und Fakturenlauf getrennt je Mandant. Bündige Mandantenreiter mit markierter Auswahl und der kurze Hinweis im Formular zeigen das Speicherziel; die Auswahl wechselt keinen operativen Arbeitsmandanten. Lesen benötigt weiterhin `settings.view`, Speichern zusätzlich `settings.edit`. SYSADMIN kann alle registrierten Mandanten vorbereiten, andere Benutzer ausschließlich ihre aktiven Mitgliedschaften bei zugänglichen Mandanten. Ein signierter Formularbezug bindet Benutzer, Zielmandant, Version und gegebenenfalls die Arbeitsbereichsrevision. Ansichtswechsel/Impersonation dürfen nicht speichern. Gleichzeitige Änderungen liefern einen Konflikt; Werte und Audit werden gemeinsam gespeichert.

Vor Bereitstellung Migration `346_tenant_customer_defaults.sql` ausführen (lokaler Initialisierer: 041). Sie übernimmt die bisherigen globalen Werte ausschließlich für den historischen Mandanten `wenzel`; andere und später angelegte Mandanten starten unabhängig mit 30 Tagen je Feld. Bestehende mandantenbezogene Einstellungen werden bei Wiederholung nicht überschrieben. Wertebereich: 0–3650 Tage. Ohne Migration zeigt die Verwaltungsseite einen Updatehinweis und erlaubt kein globales Speichern.

Neue Kundenbeziehungen im Mandantenpilot verwenden den expliziten Mandanten; bestehende Kundenbedingungen bleiben unverändert. Angebote mit `tenant_id` verwenden den Angebotsmandanten, auch bei Hintergrund-/PDF-Aufrufen ohne Benutzerkontext, sowie dessen Kundenbeziehung. Angebote ohne gültige Zuordnung im bereits umgestellten Schema werden abgewiesen. Die noch nicht operativ umgestellte Wenzel-Anwendung (ohne Angebots-Mandantenspalte bzw. ohne Kundenpilot) liest die neuen Wenzel-Standardwerte. Diese Änderung aktiviert keinen operativen Mehrmandantenbetrieb und verteilt keine bestehenden Kunden-/Angebotsdaten.

Regressionen: `tests/tenant_customer_defaults_mariadb_test.php` prüft Migration/Wiederholung, Rechteentzug, SYSADMIN, Mandantentrennung, Grenzen, Formularbindung, Versionskonflikte und Audit-Rollback in einer isolierten synthetischen MariaDB. `tests/tenant_customer_defaults_runtime_test.php` prüft Angebotsmandant, getrennte Bedingungen gemeinsamer Kunden, explizite Nulltage und Formularziel. Bestehende Zahlungsbedingungstests bleiben gültig. Rückbau nur mit zusammengehörigem vorherigen Anwendungscode; neue Tabellen und Historie erhalten. Globale Altdaten werden nicht fortgeschrieben; vor einem Rückbau erforderliche Wenzel-Werte kontrolliert übernehmen. Keine neuen externen Dienste.

Die Standardwerteseite verwendet einen kompakten Seitenkopf, einen Rücksprung, zwei Eingabefelder und eine Speichern-Aktion. Der Browserregressionstest `tests/customer_defaults_browser_test.js` prüft bei 1440, 768 und 390 Pixeln Abstände, Bündigkeit, Überlauf und eindeutige Aktionen mit lokalen Assets und synthetischen Werten.


## Einrichtungsvorlagen aus Wenzel

Migration `347_tenant_setup_templates.sql` nach 344–346 zusammen mit dem neuen Anwendungscode bereitstellen. Sie speichert einmalig die **zum Ausführungszeitpunkt vorhandene** Wenzel-Grundkonfiguration als eigenständige Vorlage `wenzel-initial`. Verwendet werden die mandantenbezogenen Unternehmens-Standardwerte (Zahlungsziel/Fakturenlauf), das effektive Mandantendesign aus Grunddesign plus Wenzel-Abweichungen sowie die Wenzel-Menüpräferenzen. Ein erneuter Lauf überschreibt den gespeicherten Stand nicht. Vor Ausführung die Wenzel-Werte in diesen Verwaltungsseiten prüfen; individuelle globale Legacy-Designwerte werden dadurch nicht zusätzlich importiert. Fehlt Wenzel oder das Grunddesign, entsteht keine Vorlage; nach der Migration genau einen Eintrag mit `code='wenzel-initial'` in `tenant_setup_templates` prüfen.

Unter `/system/settings/tenants` → **Neuer Mandant** ist die Wenzel-Vorlage vorausgewählt. Die Übersicht nennt Datenstand und Tageswerte; **Basiswerte verwenden** legt den Mandanten ohne eigene Konfigurationswerte an. Die Übernahme umfasst auch Markenbezeichnung, Logo und PDF-Texte: vor Verwendung für ein anderes Unternehmen dessen Markenangaben anpassen. Bestehende Mandanten werden nicht verändert und bieten keine Vorlagenübernahme an. Die Vorlagenwahl wechselt keinen Arbeitsmandanten.

Die Kopie wird mit eigenen Zielschlüsseln, Bereichshistorien und einem Herkunftsbeleg einschließlich Prüfsumme in derselben Transaktion wie der neue Mandant gespeichert. Ein Fehler rollt die gesamte Anlage zurück. Die vorhandene Registry-Berechtigung wird beim Schreiben erneut geprüft; Formularsignatur, CSRF und Ansichtswechsel-Sperre bleiben maßgeblich. Die signierte Vorlage muss beim Speichern noch denselben Inhalt besitzen. Auch mit Vorlage bleibt der neue Mandant deaktiviert.

Keine Kopie von Benutzern, Mitgliedschaften, Rollen, Rechtefreigaben, Domains, Mail-/Integrationszugängen, Secrets, Nummernkreisen/Zählern, Kunden oder Bewegungsdaten. Noch globale Fachkataloge und Textbausteine gehören nicht zum Umfang dieser Vorlage. Es gibt keine laufende Vererbung von Wenzel und keinen automatischen Abgleich. Das kopierte Design enthält sämtliche aktuellen Designfelder als eigene Werte; die bestehende Designverwaltung kann später ausdrücklich wieder Vererbung einstellen.

`TenantSetupTemplates` kapselt die versionierte Vorlagenstruktur und Übernahme für die spätere Verwendung in einem Einrichteassistenten. Der Assistent selbst und eine Verwaltung zum Aktualisieren/Versionieren weiterer Vorlagen sind noch nicht Bestandteil dieser Änderung. Eine neue Vorlagenversion darf bestehende Kopien nicht überschreiben. Herkunftsbelege und Bereichshistorien bleiben unverändert erhalten.

Lokal registriert `prepare-tenant-foundation.php` dieselbe SQL-Datei als Migration 042. Regressionen: `tenant_setup_templates_mariadb_test.php` (Momentaufnahme, Wiederholung, Unabhängigkeit, Rechte, Fehler-Rollback aller Protokolle), `tenant_setup_templates_controller_test.php` (signierte Auswahl, CSRF und manipulierte Formulare) und `tenant_setup_templates_browser_test.js` (Vorbelegung, Abwahl, Bestand und 1440/768/390 Pixel). Browseraufruf mit der vorhandenen Installation: `NODE_PATH=/private/tmp/weconnect-ui-tests/node_modules node tests/tenant_setup_templates_browser_test.js`.

Rückbau: vorherigen zusammengehörigen Anwendungscode wiederherstellen; Vorlagen, Herkunftsbelege und kopierte Mandantenwerte erhalten. Keine automatische Löschung oder Rückänderung angelegter Mandanten. Keine neuen externen Dienste, Runtime-URLs oder Konfigurationsschalter. Produktivmigration und Bereitstellung wurden hier nicht ausgeführt.

### Grundwert für Unternehmensvorgaben

Ab Migration `348_customer_default_base.sql` steht SYSADMIN der erste Reiter „Grundwert“ zur Verfügung. Er enthält die gemeinsam vererbten Werte für Zahlungsziel und Fakturenlauf, initial aus den aktuellen Wenzel-Unternehmensvorgaben, ersatzweise jeweils 30 Tage. Die Migration erhält alle vorhandenen expliziten Mandanteneinstellungen. Mandanten ohne eigene Zeile erben automatisch; „Grundwert verwenden“ setzt eine vorhandene Vorgabe dauerhaft auf Vererbung zurück. Die beiden fachlich zusammengehörigen Werte werden gemeinsam umgeschaltet. „Eigene Werte“ speichert eine unabhängige Vorgabe, auch bei numerischer Gleichheit mit dem Grundwert. Quellwechsel wirken erst beim Speichern; vorhandene Kundendaten werden nicht umgeschrieben.

Nur SYSADMIN mit `settings.edit` darf den gemeinsamen Grundwert ändern; reguläre Benutzer behalten ihre bisherigen Mandantenrechte. Grundwertänderungen haben eine eigene Historie und laufen wie Mandantenänderungen transaktional. Formulare prüfen sowohl die lokale Version als auch die Grundwertversion. Auch Rückkehr zur Vererbung erhöht die lokale Version, sodass alte Formulare nicht erneut gültig werden.

Bereitstellung: zuerst Migration 346, dann 348 über den regulären Runner. Der lokale Initialisierer führt 348 als `043_local_customer_default_base.sql`. Die Verwaltungsseite fordert 348 an, solange sie fehlt. Regressionen für Vererbung, eigene Werte, Rückkehr zur Vererbung, Nulltage, SYSADMIN-/Rollenentzug, Wiederholbarkeit, Konflikte und Audit-Rollback sind im bestehenden MariaDB-Test enthalten; Browserprüfungen decken den Grundwert-Reiter und das Umschalten der Eingaben ab. Rückbau auf den vorherigen Anwendungscode beendet die Vererbung: Grundwert und eigene Tabellen erhalten und vor einem Rückbau wirksame Mandantenwerte kontrolliert sichern/übernehmen. Noch keine Produktionsbereitstellung.


## Basiswerte bei fehlenden eigenen Unternehmensvorgaben

Mit Migration `348_customer_default_base.sql` (lokal 043) gelten für Zahlungsziel und Fakturenlauf gemeinsame Basiswerte, wenn ein Mandant keine eigene Konfiguration besitzt oder ausdrücklich **Grundwert verwenden** auswählt. Bei erstmaliger Anlage der Basis werden die aktuellen Wenzel-Unternehmensvorgaben übernommen, ersatzweise 30 Tage. Vorhandene Basiswerte und eigene Mandantenwerte werden bei wiederholter Migration nicht überschrieben. SYSADMIN pflegt die Basis im Reiter **Grundwert** der Unternehmens-Standardwerte. Änderungen wirken auf erbende Mandanten; eigene Werte einschließlich 0 Tagen behalten Vorrang. Die Rückkehr von eigenen Werten zur Basis bleibt versioniert und protokolliert. Bestehende Kundenbedingungen werden nicht verändert.

Die Anlageoption **Basiswerte verwenden** erzeugt keine eigenen Konfigurationswerte. Eine ausdrücklich ausgewählte Einrichtungsvorlage erzeugt weiterhin eigene Kopien; diese erben erst nach einer bewussten Rücksetzung. Beim Design gilt bereits das Grunddesign für fehlende eigene Designfelder; ohne eigene Menüpräferenzen gilt die Standardnavigation. Mailzugänge, Rechte und andere sicherheitsrelevante Mandantenbindungen erhalten keinen mandantenübergreifenden Fallback.

Regressionen prüfen zusätzlich zur Basisverwaltung auch die Kombination mit Einrichtungsvorlagen: fehlende Werte folgen Basisänderungen, kopierte/eigene Werte einschließlich 0 bleiben erhalten. Diese Regel ersetzt die frühere Aussage, Mandanten ohne eigene Unternehmensvorgaben verwendeten unabhängig stets 30 Tage. Produktivmigration weiterhin ausstehend.


### Lokaler Integrationsnachweis vom 23.09.2026

In der markierten synthetischen Webinstanz sind die Migrationen `042_local_tenant_setup_templates.sql` und `043_local_customer_default_base.sql` vorhanden; die zugehörige Webkopie wurde aktualisiert. `python3 tests/tenant_setup_http_test.py` prüft nach echter lokaler Anmeldung die Basis-/Mandantenformulare und die Vorlagenauswahl. Ungültiger CSRF-Token, manipulierte Signatur, fremder Formularmandant und unbekannte Vorlage werden abgewiesen. Der Test legt keine Mandanten an und ändert keine Einstellungswerte. Lokale Einstiegspunkte: `/system/settings/customer-defaults?tenant=0` und `/system/settings/tenants`. Produktive Bereitstellung und Migrationen bleiben separat auszuführen.


## Firmendaten in der Mandantenpflege

Einstieg: **Mandantenpflege → Firmendaten**, beim bearbeiteten Mandanten mit vorgewähltem Ziel. `/system/settings/tenant-company-contact?tenant=<ID>` enthält Zentrale, Niederlassungen, PDF-Kontakttitel/Seitenumbruch und Signaturfelder der dem Mandanten zugeordneten anbietenden Unternehmen. Die frühere Karte unter **Kontaktdaten** entfällt. Der alte GET-Pfad `/system/settings/company-contact` leitet zur neuen Verwaltung; alte POST-Formulare werden mit Konflikt abgewiesen und schreiben nicht mehr global.

Voraussetzungen: Migration `349_tenant_company_contacts.sql`, `TENANT_PERMISSION_UI=1`, `offers.templates` und die vorhandene Berechtigung zur zentralen Mandantenpflege. SYSADMIN wird wie in der Mandantenpflege anerkannt. Ansichtswechsel/Impersonation sind gesperrt. Signierter Benutzer-/Mandanten-/Versionsbezug, CSRF, erneute Autorisierung beim Schreiben, Transaktion und Änderungsprotokoll schützen die Speicherung. Die zentrale Verwaltung darf auch deaktivierte Mandanten vorbereiten und aktiviert keinen operativen Zugang.

Migration 349 übernimmt bisherige zentrale Kontakt- und PDF-Werte sowie explizite Unternehmenssignaturen ausschließlich für Wenzel. Vorhandene lokale Pilot-Kontaktprofile bleiben erhalten und erhalten einmalig PDF-Metadaten; die vorhandenen Signaturzeilen werden bei Wiederholung nicht überschrieben. Neue Mandanten beginnen ohne Firmenidentität. Firmenname, UID, Firmenbuchdaten, Anschriften und rechtliche Texte werden weder aus der Wenzel-Einrichtungsvorlage noch als gemeinsame Basis vererbt. Leere Signaturfelder beziehen ihre Angaben aus dem Kontaktprofil desselben Mandanten, nicht mehr aus globalen Firmenvorgaben. Globale Altwerte werden nicht fortgeschrieben.

Signaturen bleiben je Mandant und anbietendem Unternehmen getrennt; die vorhandenen Wenzel-Zuordnungen werden erhalten. Weitere Kandidaten müssen in der bestehenden Ressourcenverwaltung für den Mandanten zugeordnet oder freigegeben sein. Manipulierte Firmen-IDs werden abgewiesen. Die Länderfelder verwenden die gemeinsame Livesuche und erhalten bereits gespeicherte Länderbezeichnungen.

Angebotsbezogene Mail- und Kontaktdatenauflösung verwendet den Angebotsmandanten, auch ohne Sitzungskontext. Ein fehlender Angebotsmandant im umgestellten Schema wird abgewiesen. Im noch nicht mandantenbezogenen Legacy-Betrieb ist Wenzel der explizite historische Bezug. Der bestehende mandantenbezogene PDF-Snapshot liest dasselbe Kontaktprofil; bereits erfasste Stände bleiben unverändert. Der Firmenkontakt-PDF-Pilot bleibt in seinen bestehenden Funktionsgrenzen; diese Verwaltung aktiviert keinen zusätzlichen Versand oder PDF-Rollout.

Lokal ist dieselbe Migration als `044_local_tenant_company_contacts.sql` eingespielt und die Webkopie aktualisiert. Nachweise: `tenant_company_contacts_mariadb_test.php` (Übernahme/Wiederholung, Rechte, Mandantentrennung, Signaturen, Null-/fremde Bezüge, Konflikte, Audit-Rollback und Legacy-Schreibsperre), `tenant_company_contacts_browser_test.js` (Desktop/Tablet/Mobil, Länder-Livesuche), `tenant_company_contacts_http_test.py` (echte lokale Formulare einschließlich unverändertem Speichern und Konflikt), bestehende PDF-/Kontakt-/Signatur- und Routenprüfungen. Der HTTP-Test erhöht die Revision und erzeugt einen Auditbeleg mit unveränderten synthetischen Werten.

Produktiv Anwendung und Migration 349 gemeinsam bereitstellen, nach Sicherung und regulärer Migrationsvorschau. Noch nicht produktiv ausgeführt. Beim Rückbau sind in der neuen Verwaltung geänderte Werte kontrolliert zu sichern bzw. in den alten Speicher zu übernehmen; bloßer Code-Rollback verwendet sonst die alten globalen Stände. Neue Tabellen und Historien erhalten. Keine neuen externen Runtime-URLs oder Dienste.

### Grafiken am Ende des Bausteins „Unternehmen“ (12.11.2026)

Abschnitt **Grafiken am Bausteinende** in derselben Seite: SVG-Dateien und einseitige PDF-Dateien bis 5 MB, höchstens 10 je Mandant, Breite je Grafik in % der Inhaltsbreite (10–100 %, neu 100 %). Sie erscheinen in allen Angebots-PDFs des Mandanten (Wenzel- und Mandantenweg, alle Vorlagen) linksbündig untereinander am Ende des Bausteins „Unternehmen“; von PDF-Dateien wird nur Seite 1 als Vektorgrafik gesetzt. Speichern, Entfernen und Breitenänderung laufen mit **Firmendaten speichern** (Revision, Konfliktprüfung, Transaktion); das Änderungsprotokoll `tenant_company_contact_audit` enthält Dateiname, Typ, Größe, SHA-256 und Breite, nicht den Dateiinhalt. SVG werden bereinigt, externe Verweise abgelehnt; die PDF-Erzeugung lädt keine externen Inhalte. Voraussetzung: Migration `503_tenant_company_contact_graphics.sql` (Inhalte als Datenbank-Blob mit SHA-256, keine Dateiablage). Ohne Migration bleibt der Abschnitt ausgeblendet und PDFs unverändert. Details, Prüfungen und offene Punkte: `_manual/firmenkontakt-grafiken.md`.


### WeCombi als eigener Mandant

Migration `350_wecombi_company_assignment.sql` nach 349 ordnet die vorhandenen anbietenden Unternehmen mit exakt normalisiertem Namen `WeCombi` oder `WeCombi GmbH` in der Firmendatenverwaltung dem registrierten Mandanten `wecombi` zu. Sie übernimmt Wenzels gespeicherte WeCombi-Signaturzeilen, erhält bereits vorhandene Zielwerte und entfernt anschließend die Quellzuordnung. Ein fehlendes WeCombi-Kontaktprofil erhält ausschließlich eindeutig zuordenbare WeCombi-Angaben; die vollständige Signaturanschrift bleibt als Signaturfeld erhalten. Alte Wenzel-Formulare werden über die Profilrevision ungültig. Wiederholung überschreibt keine WeCombi-Bearbeitungen.

Die explizite Firmenidentitätszuordnung verhindert, dass alte Ressourcenfreigaben WeCombi erneut unter Wenzel anzeigen oder beschreibbar machen. Angebote, Angebotsfirmen-IDs, Nummernkreise und kommerzielle Ressourcen-/Historienzuordnungen bleiben unverändert. Deren fachliche Umstellung ist nicht Teil dieser Kontaktkorrektur. Vor Produktivlauf den Unternehmensnamen und die Mandantenkennung prüfen; bei abweichenden Namen greift die gezielte Migration nicht. Kein Match ist kein Löschauftrag.

Lokal als Migration 045 eingespielt. Im aktuellen synthetischen Webbestand gibt es keine WeCombi-Angebotsfirma; der vollständige Transfer mit vorhandenen Daten wird in der wegwerfbaren MariaDB-Regression geprüft. Produktiv noch nicht ausgeführt. Für Rückbau Zuordnungen und Signaturstände vorher sichern; keine automatische Rückübertragung.

### Mandantenvariablen in der zentralen Übersicht

Unter `/system/settings/global-variables` sind die vorhandenen Firmenplatzhalter als **Mandant – Angebots-Mail** mit Beispielen dokumentiert: `{company.name}` (Alias `{company}`), `{company.address}`, `{company.phone}`, `{company.website}`, `{company.url}`, `{company.logo_url}`, `{company.extra}`, `{company.uid}`, `{company.register}`, `{company.court}`, `{company.legal_notes}` und `{company.certifications}`. Auch doppelte Klammern werden unterstützt. Die Werte werden bei Angebots-Mailvorlagen aus dem Angebotsmandanten und dem zugeordneten anbietenden Unternehmen aufgelöst; Pflege über **Mandantenpflege → Firmendaten** mit bestehender Berechtigung. Die Übersicht zeigt Beispiele, keine mandantenübergreifenden Echtdaten. Diese Katalogergänzung erweitert nicht die Platzhalterauflösung in Mustertexten oder im PDF-Pilot und benötigt keine Migration.


## Angebots-Ersteller im Bestandsbetrieb – 01.10.2026, Serverstand bestätigt

Gemeinsamer geprüfter Umfang: `app/Tenancy/OfferCreatorRegistration.php`, `app/Services/OfferFormSaveService.php`, `app/Services/OfferCloneService.php`. Keine Migration, Konfiguration, Mitgliedschaft, neue Runtime-URL oder Aktivierung. Die vorhandene `tenant_offer_creators`-Tabelle wird bei Neuanlage, Duplikat und neuer Version mit dem tatsächlichen Akteur befüllt. Tabellenabfragefehler brechen ab; nur eine tatsächlich fehlende Tabelle behält das Verhalten vor Installation bei. Der direkte Benutzer-Fremdschlüssel aus Migration 366 ist Voraussetzung für die Registrierung globaler Sysadmins ohne Mandantenmitgliedschaft; nicht zum alten Mitgliedschafts-Fremdschlüssel zurückmigrieren.

Vor Bereitstellung die zwei Bestandsdateien frisch per SHA-256 abgleichen, sichern und neue Dateien mit der produktiven PHP-8.5-CLI prüfen. Zuerst die additive Klasse installieren, anschließend die zwei Aufrufer jeweils atomar austauschen. Alte und neue Aufrufer funktionieren mit der zusätzlich vorhandenen Klasse; während des Übergangs keine unvollständige Abhängigkeit und keine Wartungssperre. Der lokal geprüfte Installer prüft ausschließlich die drei festgelegten Pfade und Vorher-/Nachher-Hashes, sichert Altdateien vor Austausch und stoppt bei fremden Änderungen. Die temporäre Arbeitskopie liegt unter `/private/tmp/weconnect-offer-creators.hP7dZ4/`; `install.php` und `delta.json.gz` sind ausschließlich Hilfsartefakte dieser Bereitstellung, keine öffentlichen Endpunkte.

Geprüfte Ziel-Hashes:

- `OfferCreatorRegistration.php`: `2d0f164acb7c10e18a74326812f728adfb417730a0c28059b6ba2e813672ffa8`
- `OfferFormSaveService.php`: `08f2a12fd43953a6a67fcee14d5c06d6d93aebb448d2b4beb2a9ed8259c192ed`
- `OfferCloneService.php`: `8ead0a32f6eece16c3635b51ade4783c09e54ac7d47b454b24f8056fbe4249e0`

Rückweg: ausschließlich die beiden Aufrufer aus der vor Ort verifizierten Sicherung zurückstellen, sofern keine zwischenzeitliche Fremdänderung vorliegt. Die unbenutzte additive Klasse und vorhandene Erstellerdaten können erhalten bleiben. Keine Datenbank zurückspielen und keine Erstellerzuordnungen löschen. Während eines Rückwegs neu entstehende Zuordnungslücken gesondert dokumentieren.

Historische Nachtragung getrennt behandeln: `offers.created_by` kann den heutigen Inhaber enthalten. Auf ausdrückliche Nutzerentscheidung nur eindeutige Anlage-/Versionsprotokolle verwenden. Für 605 ist das Versionsereignis 3068129 ein Beleg; zehn weitere Fälle bleiben ungeklärt. Weder `TenantOfferActorBootstrap` mit pauschaler `created_by`-Übernahme im laufenden Betrieb ausführen noch bestehende Ersteller überschreiben. Vor Nachtragung Datensatz/Mandant/Ereignis erneut unter Sperre prüfen, Wiederholung ohne Überschreiben erlauben und Sicherungs-/Änderungsnachweis führen. Die Nachtragung für 605 wurde am 01.10.2026 um 08:39 UTC gemäß eindeutigem Versionsereignis ausgeführt; Wiederholung meldet `already_present`, genau ein Auditnachweis vorhanden, Angebotsdatensatz unverändert. Die zehn übrigen Fälle bleiben offen.

Status nach erneuter Anmeldung: Alle drei Produktivdateien entsprachen bereits den geprüften Ziel-Hashes; die Installervorschau brach sicher vor dem Dateiaustausch ab. Kein erneuter Austausch. Nachträgliche Protokollprüfung belegt den Upload der drei Dateien über die VS-Code-Erweiterung SFTP am 01.10.2026 um 10:27:08/10:27:10 sowie mehrere Wiederholungen; der konkrete Auslöser bleibt offen. Details und Isolationsregel: `05-deployment-und-updates.md`, Abschnitt „Nachgewiesener VS-Code-Übertragungsweg“. PHP-8.5-Syntax, Autoload/Erstellertabelle und die Bestandsansichten Formular 599/Detail 608 bestätigt. Eine neue produktive Anlage/Kopie/Version wurde nicht als Test ausgelöst; ihr Laufzeitnachweis bleibt offen. Keine Aktivierung des Angebots-Mandantenpiloten, keine neue Freigabe oder Nachricht.

Privat auf dem Server gesichert:

- Geprüfter aktueller Code: `../private/offer-creators-confirmed-20261001-083507/` mit Manifest.
- Geprüftes Bereitstellungspaket: `../private/offer-creators-verified-20261001/`; nicht erneut blind anwenden, der Zielstand liegt bereits vor.
- Hashgeprüfte Altdateien für den begrenzten Rückweg: `../private/offer-creator-evidence-605/rollback/`. Das ist der zuvor abgeglichene Code-Ausgangsstand, keine pauschale Datenbankrücksicherung.
- Einzelnachtragung: `../private/offer-creator-evidence-605/backfill605.php` (SHA-256 `8c09b72d9e430ad1872337eb3a142c50d694c0264451563e3b6a4eca4c26ab1d`), nur CLI. Die Vorschau prüft fest das Versionsereignis 3068129, Mandant 1, Quelle/Wurzel 41 und Version 2; fremde bestehende Zuordnungen werden niemals überschrieben. Lauf mit PHP 8.5 und Argumenten `<httpdocs-Pfad> <privates-Sicherungsverzeichnis>` bleibt ohne `--apply` lesend.
- Historische Sicherung vor Einfügung: `../private/offer-creator-evidence-605/offer-605-before-20261001-083902-20e833.json`; vollständiger Datensatz bleibt ausschließlich privat. Prüfsumme und Details stehen in `_docs/angebot-operative-abnahme.md`.

Korrektur des früheren Hinweises zu 605: Der frische Abgleich zeigt sowohl den ursprünglichen Ersteller als auch `created_by` mit Benutzer-ID 1. Die vorherige Inhaberangabe 6 war nicht belastbar. Die Nachtragung beruht ausschließlich auf dem geprüften Versionsprotokoll, nicht auf dem Inhaberfeld.


## 02.10.2026 – Freigabeanforderungen an interne Kontakte

Lokal geprüfte Ergänzung des noch nicht aktivierten Angebots-Mandantenwegs: Anforderungen gehen an die gewählten Kontaktadressen, auch ohne Benutzerkonto. Persönliche Benachrichtigungseinstellungen bleiben erhalten; dies erteilt keine Entscheidungsberechtigung. Neue Aufträge speichern Kontakt und konkrete Runde. Alte Benutzer-Mailaufträge bleiben kompatibel und werden nicht umgeschrieben.

Fünf Server-Uploaddateien einschließlich separatem SQL-/Signaturpaket im Projektordner. Upload ausschließlich durch den Nutzer. **Keine automatische Migration und keine Aktivierung.** Schemaerweiterung separat sichern, prüfen und erst gezielt ausführen; alte Worker vor ersten Kontaktaufträgen ersetzen. Nachher `php tools/check-tenant-offer-rollout.php --contact-notifications --json` verwenden: erweiterte Prüfbasis 23/23 erwartet. Ohne Zusatzflag bleibt die bisherige Prüfbasis nach Migration 366 maßgeblich. Das globale Manifest wird durch dieses Paket nicht ersetzt. Keine Datenbankrücknahme oder Umdeutung unklarer Zustellungen.

Konkrete Dateien, Ablauf, Rückweg und Prüfgrenzen: [`Paketbeschreibung`](../_database/staged/tenant-offer-contact-notifications/README.md). Lokal PHP-/Workflow-/Schema-/Wiederholprüfungen bestanden; aktueller FTPS-Serververgleich wegen Timeout offen. Keine produktive Migration, Mail oder Abnahme erfolgt.


## 02.10.2026 – bestehende Zustandsregeln der Angebotsfreigabe

Für den Nutzerupload bereitgestellt: **`app/Tenancy/TenantOfferApproval.php`**. Der vorbereitete Mandantendienst erlaubt erneute Freigabeanforderungen auch bei angeforderten, freigegebenen oder versendeten Angeboten, entsprechend dem produktiv lesend bestätigten Bestand. Beim Anfordern bleiben die fünf bestehenden Abschlussstatus erhalten; Zustimmung setzt wie bisher `approved`, Ablehnung ändert nur `approval_pending` auf `review`. Inhaltsbearbeitung, Mandanten-/Aktionsrechte und technische Freigaben bleiben getrennt geschützt. Frühere Archive, Versandnachweise, Kundenlinks und Zeitpunkte werden nicht zurückgesetzt.

Keine neue Migration in diesem Teil. Das Kontakt-Mail-Paket benötigt weiterhin seine dokumentierte separate Schemaerweiterung. Vollständige Bestandsansicht und historische Dokumentbindung bleiben offen: Pilot nicht einschalten. Vor Nutzerupload aktuellen Serverfile-Stand und Sicherung prüfen; der produktive Referenzcode wurde über Plesk gelesen, kein vollständiger Hashabgleich der Zieldatei nachgewiesen. Keine Produktivänderung durch den Agenten. Rückweg nur für den abgegrenzten Dienst-Patch, ohne Datenbankrückspielung und ohne Rücknahme vorausgegangener Sysadmin-/Kontaktauswahlkorrekturen. Tests und Detailumfang: `_docs/mandantenfaehigkeit/angebotsfreigabe-prueferauswahl-2026-10-02.md`.


## 02.10.2026 – Angebotsfreigabe: alte und neue Historie

Lokal geprüft und zum Nutzerupload bereitgestellt: `app/Tenancy/TenantOfferApprovalHistory.php` (neu, zuerst hochladen) und `app/Tenancy/TenantOfferApprovalReadService.php`. Der reine Leser verbindet alte Freigabeprotokolle mit neuen Workflow-Audits sowie alte Mailprotokolle mit Freigabebenachrichtigungen. Tatsächliche Akteure, mehrere Runden, Teilentscheidungen, ausdrückliche Sysadmin-Ausnahmen und ursprüngliche Mailzustände bleiben erhalten. Unklare Detailnachweise werden gekennzeichnet, nicht rekonstruiert. Keine Migration oder Aktivierung; optionale Tabellen dürfen fehlen. Neue Historie noch nicht an die vollständige Bestandsview angeschlossen.

Synthetische MariaDB-/Zugriffs-/Controllerregression bestanden; vollständiger Angebotsworkflow liefert 197 Auditereignisse / 213 Historienzeilen mit sieben Sysadmin-Entscheidungen. Keine Nachrichten oder Datenänderungen produktiv, keine Layoutbearbeitung. Vor Nutzerupload Serverdateien sichern/abgleichen; kein neuer Serverabgleich nachgewiesen. Rückweg ausschließlich Lesedienst-Diff, keine Datenbankrücksicherung. Gesamtumfang und offene Abnahme: `_docs/mandantenfaehigkeit/angebotsfreigabe-prueferauswahl-2026-10-02.md`, Abschnitt „Fortsetzung: Freigabehistorie aus altem und neuem Protokoll“.


## 02.10.2026 – Angebote: gemeinsame Versandhistorie ergänzt

Lokal geprüft und zum Nutzerupload bereitgestellt: `app/Tenancy/TenantOfferApprovalReadService.php`, mit der unveränderten Abhängigkeit `app/Tenancy/TenantOfferApprovalHistory.php` aus dem vorherigen Paket. Sechs Quellen im bisherigen Maildatenvertrag, gemeinsam die neuesten 20: alte Mailprotokolle, Freigabebenachrichtigungen, Kunden-PDF, interner Versand, Kundenlink-Mails und Versandfolgemeldungen. Aktuelle Mandanten-/Objektrechte und gleiche Bezugsobjekte werden geprüft; gespeicherte Empfänger und unklare Versandzustände bleiben unverändert, widerrufene Links bleiben Historie. Keine neue Migration/Aktivierung und keine Änderung an Versandabläufen oder Layouts.

Isolierte MariaDB-, Zugriffs-/Controller- und vollständige Workflowregression bestanden; echter lokaler Leser gegen 54 synthetisch erzeugte Versandnachweise geprüft, korrekte neueste 20, keinerlei Datenänderung durch Lesen. Vier Testdateien bereitgestellt. Keine produktive Nachricht, kein Upload, kein neuer Serverdateiabgleich; vor Nutzerupload sichern/abgleichen. Vollständige Bestandsview und deren Zielsystemabnahme weiterhin offen. Uploadumfang und Rückweg im Projektprotokoll `angebotsfreigabe-prueferauswahl-2026-10-02.md`, Abschnitt „Fortsetzung: vollständige Quellen des Versandprotokolls“.


## 02.10.2026 – Grundwert-Vererbung in Designverwaltung und Vorschauen

Aktueller Ergänzungsstand: [Mandantendesign-Grundwerte](mandantendesign-grundwerte-2026-10-02.md). Acht Laufzeitdateien lokal geprüft und für Nutzerupload bereitgestellt. Der erste Reiter heißt jetzt „Grundwert“; geerbte Felder sind gesperrt, Quellwechsel werden erst gespeichert. `/system/settings/design` bleibt als vollständige globale Einstellungsseite erhalten. Keine neue Migration; `TENANT_DESIGN_UI` ist produktiv noch nicht gesetzt. Produktiver Profilabgleich, Aktivierung und Abnahme stehen aus. Bestehende Designprofil-Verbraucher in einzelnen PDF-Pfaden bleiben erhalten; keine zusätzliche operative Umstellung.


## 02.10.2026 – Angebotsfreigabe: vollständige Bestandsview im inaktiven Mandantenpfad

Fünf Laufzeitänderungen im Projektordner bereitgestellt: `TenantOfferApprovalPageData`, `TenantOfferApprovalResult`, `TenantOfferApproval`, bestehende `offers/approval`-View und `TenantOfferOperationController`. Zusammen mit drei unveränderten vorausgegangenen Abhängigkeiten steht die genaue Uploadreihenfolge in [`angebotsfreigabe-bestandsansicht-upload.json`](angebotsfreigabe-bestandsansicht-upload.json). Keine neue Migration/Route/Assetänderung, keine Aktivierung und kein Upload durch Codex.

Bestehende Karten, Auswahl, Editor und Layout erhalten; Historie, Einzelrechte, signierte Formulare und bestätigte Sysadmin-Ausnahme angeschlossen. Erneute Anforderung verfügbar; endgültige Entscheidung führt wieder zur Angebotsseite. Vorhandene Editor-Textaufbereitung jetzt auch im Mandantendienst, damit keine JSON-Rückmeldung in Mails landet. 24 Legacy-Renderzustände identisch; 40 Meldungskombinationen, 16 Controller-POST-Fälle und vollständiger synthetischer Workflow bestanden. Browser-POST an lokalen HTML-Testempfänger bestätigt; 1440/390 px einschließlich langer Inhalte, Leser/Leer/Sysadmin geprüft.

Pilot bleibt aus: historische Dokumentbindung, vollständige übrige Angebotsansichten (insbesondere Detailseite nach Entscheidung), Mailparität/historische Kontaktzuordnung, offene Formulare und produktive Zielsystemprüfung noch offen. Bei 390 px bestehender Versatz der Entscheidungsbuttons durch längeren Editorplatzhalter sowie enge Tabellenumbrüche dokumentiert; keine eigenmächtige Layoutkorrektur. Keine uneingeschränkte Mobilabnahme. Vor Nutzerupload Serverdateien sichern/abgleichen; Produktivansicht gelesen, aktueller vollständiger Dateihashvergleich nicht nachgewiesen. Rückweg nur abgegrenztes Paket, keine DB-Rücksicherung/keine Wiederholung von Nachrichten. Details: `_docs/mandantenfaehigkeit/angebotsfreigabe-prueferauswahl-2026-10-02.md`, Fortsetzung Bestandsansicht.
