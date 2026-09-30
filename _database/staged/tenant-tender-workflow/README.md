# Ausschreibungen: kontrollierte Schema-Referenz

Stand 30.09.2026. Dieses Verzeichnis liegt absichtlich außerhalb von `_database/migrations`. `tender_workflow_01_schema.sql` ist eine zusammenhängende Referenz für die Mandantenbindung von Ausschreibungen und 17 Tabellen des geprüften Fachablaufs: Schreibnachweis, Dokumente und Versionen, Preisabfragen und Antwortanhänge, Freigaberunden mit `1 von X`/`X von X`, Abgabe, Ergebnis, Korrektur, Abschlussarchiv, Mailversand und Kundenlink.

## Bewusste Grenzen

Das Paket übernimmt keine bestehende Ausschreibung, erzeugt keine Workflowzeile, legt keine Mandantenberechtigung an und aktiviert keinen Arbeitsbereich. `tenders.tenant_id` startet für Altzeilen mit `NULL`. Die fachliche Zuordnung bestehender Ausschreibungen zu Wenzel benötigt eine getrennte, belegte Inventur und einen eigenen bestätigten Übernahmeschritt.

Unternehmen, Ansprechpartner, Adressen und Beziehungen bleiben gemeinsame Stammdaten. Die Ausschreibung verweist deshalb mit `customer_id` auf `customers(id)`. Ein optionales Profil in `customer_tenant_relations` ist keine Voraussetzung für Anlage, Bearbeitung oder Mandantenzuordnung einer Ausschreibung. Die unabhängige `tenant_id` trennt ausschließlich den operativen Vorgang.

Die `INSERT`-Anweisungen für Ausschreibungs-Scopes aus den lokalen Pilotdateien sind absichtlich nicht enthalten. Rollen- und Benutzerrechte werden erst nach Strukturabgleich und fachlicher Zuordnung über die Rechteverwaltung vergeben. Die Anwendung bleibt zusätzlich durch Arbeitsbereich, Mandantenmitgliedschaft und bestehende globale Rechte geschützt.

## Quellen und Prüfung

`sources.json` hält die Prüfsummen aller 15 lokalen Pilotquellen sowie die drei bewussten Transformationen fest. `schema-signatures.json` enthält die erwarteten Strukturen der 17 neuen Tabellen, unabhängig von automatisch vergebenen Constraint- und Indexnamen.

```sh
php tests/tenant_tender_rollout_package_mariadb_test.php
```

Der Test läuft ausschließlich gegen die bewachte synthetische MariaDB. Er führt auch den produktiv vorgesehenen Installer aus und prüft dessen Vorschau, private Sicherungsnachweise, den SHA-256-Vergleich aller bisherigen Ausschreibungsfelder, fehlende automatische Zuordnung und Rechtevergabe, gemeinsame Unternehmen ohne Pflicht-Zusatzprofil, Objekt-Fremdschlüssel, Wiederholschutz, alle Schemasignaturen sowie erkannte Strukturdrift.

## Produktiver Ablauf

Zuerst Prüfer, Installer, Manifest und Quellen gemeinsam bereitstellen. Die nur lesende Installationsvorschau lautet:

```sh
/opt/plesk/php/8.5/bin/php tools/apply-tenant-tender-rollout.php --json
```

`can_apply=true` wird nur für den vollständig leeren, kompatiblen Ausgangsstand ausgegeben: Paketprüfsumme und Abhängigkeiten stimmen, alle vier Ausschreibungsgrundlagen und alle 17 Workflowtabellen fehlen, das Migrationsregister ist kompatibel und unbelegt, sämtliche Kundenreferenzen sind gültig und Ausschreibungsrechte sowie Arbeitsbereiche sind inaktiv. Bei jeder Teilstruktur oder Abweichung bricht der Installer vor der ersten Änderung ab.

Erst nach gesicherter Vorschau wird genau dieses bestätigte Kommando ausgeführt:

```sh
/opt/plesk/php/8.5/bin/php tools/apply-tenant-tender-rollout.php --apply --confirm=INSTALL_TENANT_TENDER_SCHEMA_V1 --json
```

Unter einem Datenbank-Lock legt der Installer vor dem ersten DDL-Schritt ein privates Verzeichnis `../private/tenant-tender-schema-<Zeit>-<Zufall>/` mit Ausgangsprüfung, `SHOW CREATE TABLE` der acht betroffenen Grundlagen, JSON- und SQL-Sicherung aller bisherigen Ausschreibungszeilen sowie einer Kopie des exakten Pakets an. Nach der Schemaanlage prüft er die 17 Signaturen, den Migrationsnachweis, unveränderte Anzahl und SHA-256 aller bisherigen Ausschreibungsfelder, ausschließlich leere Workflowtabellen sowie weiterhin null Zuordnungen, Rechte und Arbeitsbereichsfreigaben. `manifest.sha256` sichert sämtliche Nachweisdateien. Ein zweiter Lauf wird abgewiesen.

Der unabhängige Nur-Lese-Abgleich lautet anschließend:

```sh
/opt/plesk/php/8.5/bin/php tools/check-tenant-tender-rollout.php --json
```

Rückgabecode `0` bedeutet ausschließlich, dass die vier Ausschreibungsgrundlagen und alle 17 Tabellensignaturen passen. Rückgabecode `2` weist fehlende oder abweichende Struktur aus, Rückgabecode `1` einen technischen Abbruch. Der Bericht zählt Altzuordnungen und vorhandene Workflowdaten getrennt.

Bei Teilbestand wird der Installer nicht umgangen. Stattdessen wird eine eng begrenzte Differenzmigration aus dem tatsächlichen Prüfbericht erstellt und erneut isoliert getestet. Nach erfolgreicher Strukturinstallation bleiben Bestandszuordnung, Scope-Aktivierung, Rollenrechte und Arbeitsbereichsfreigabe eigene Schritte.

## Produktiver Nachweis 30.09.2026

Der bestätigte Installer wurde auf dem vollständig leeren Ausgangsstand ausgeführt. Zum Ausführungszeitpunkt waren 121 Ausschreibungen mit 121 gültigen gemeinsamen Kundenreferenzen vorhanden. 20 SQL-Anweisungen liefen in 188 ms. Die Nachprüfung meldet 17/17 passende Tabellen, exakt einen passenden Migrationsnachweis, den unveränderten Altbestands-Hash `d36da1120596eb1542cb22dd2c14575bc062eabb24294cefae46b8b344ae9103`, 121 unzugeordnete Ausschreibungen sowie jeweils 0 Workflowbelege, Ausschreibungs-Scopes und bereite Arbeitsbereiche. Der unabhängige Prüfer endete mit Rückgabecode 0; die erneute Installationsvorschau mit Rückgabecode 2 und `can_apply=false`.

Private Nachweise relativ zu `~/httpdocs`: Migration `../private/tenant-tender-schema-20260930-052834-c6bbe1/`, Deployment `../private/tenant-tender-schema-deploy-20260930-0725/`. SHA-256 des Deployment-Manifests: `b2da84ff231b3b9996388192d33fe502b1a1fb73f59e75673420033f3798a0bf`. Die fachliche Bestandszuordnung und jede Aktivierung bleiben ausständig.

## Getrennte Bestandszuordnung zu Wenzel

Nach erfolgreicher Strukturinstallation prüft das eigenständige Werkzeug ausschließlich die historische Eigentumszuordnung:

```sh
/opt/plesk/php/8.5/bin/php tools/assign-existing-tenders-to-wenzel.php --json
```

Die Vorschau verlangt den eindeutigen primären Mandanten `wenzel`, 17/17 passende Workflowtabellen, gültige gemeinsame Kundenreferenzen, null Fremdmandantenzuordnungen, null Workflowzeilen, null aktivierte Ausschreibungs-Scopes und null bereite Arbeitsbereiche. Bereits Wenzel zugeordnete Zeilen sind für eine sichere Wiederholung zulässig; jeder andere Mandant sperrt den Lauf.

Der bestätigte Schreibmodus lautet:

```sh
/opt/plesk/php/8.5/bin/php tools/assign-existing-tenders-to-wenzel.php --apply --confirm=ASSIGN_EXISTING_TENDERS_TO_WENZEL_V1 --json
```

Unter benanntem Datenbank-Lock und serialisierbarer Transaktion werden nur Zeilen mit `tenders.tenant_id IS NULL` auf Wenzel gesetzt. Vor dem Update entstehen im privaten Verzeichnis `../private/tenant-tender-assignment-<Zeit>-<Zufall>/` die Vorschau, der gesperrte Ausgangsstand, alle bisherigen Mandantenzuordnungen als JSON und SQL sowie ein eng begrenztes Rollback-Script. Vor Commit und nochmals danach müssen alle Nicht-Mandantenfelder denselben SHA-256 besitzen und Rechte, Arbeitsbereiche sowie alle 17 Workflowtabellen leer bleiben. `manifest.sha256` schützt die Nachweise. Der Wiederholungslauf ist wirkungslos und weist `assigned: 0` aus.

Lokale Regression:

```sh
php tests/tenant_tender_historical_assignment_mariadb_test.php
```

### Produktiver Nachweis 30.09.2026

Die Vorschau meldete 121 Ausschreibungen, davon 121 unzugeordnet und 0 fremdzugeordnet, bei 17 leeren Workflowtabellen, 0 aktiven Ausschreibungs-Scopes und 0 bereiten Arbeitsbereichen. Der bestätigte Lauf ordnete alle 121 Zeilen Wenzel zu. Der SHA-256 aller Felder außer `tenant_id` blieb mit `a75876b0b186a3d69599922b09ee8a31e10371e1876001613628da9d27470e1c` identisch. Der unabhängige Rolloutprüfer bestätigt 17/17 passende Tabellen, 121/121 gültige gemeinsame Kundenreferenzen, 121 zugeordnete und 0 unzugeordnete Ausschreibungen sowie sämtliche Aktivierungszähler auf 0. Der bestätigte Wiederholungslauf änderte 0 Zeilen.

Private Nachweise relativ zu `~/httpdocs`: Erstzuordnung `../private/tenant-tender-assignment-20260930-072529-f04f96/`, Wiederholung `../private/tenant-tender-assignment-20260930-072701-202fdf/`, Bereitstellung `../private/tenant-tender-assignment-deploy-20260930-072356/`. SHA-256 des Bereitstellungsmanifests: `434ede7db97e3cf79b8fd15042afae209b98ffd2fdefbef629fe4e072ea29a5b`. Die beiden Zuordnungsmanifeste und das Bereitstellungsmanifest wurden vollständig mit `OK` geprüft. Rechtevergabe und Arbeitsbereichsaktivierung bleiben weiterhin getrennt und wurden nicht ausgeführt.

## Deaktivierten Ausschreibungs-Rechtekatalog vorbereiten

Nach der Bestandszuordnung kann der Sysadmin die elf tatsächlich verwendeten Mandantenbereiche zur späteren Konfiguration registrieren. Die Vorschau ist nur lesend:

```sh
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-tender-permission-catalog.php --json
```

Sie verlangt die vollständige Wenzel-Zuordnung aller vorhandenen Ausschreibungen, Wenzel als Primärmandanten, null unzugeordnete oder fremde Ausschreibungen, null bereite Arbeitsbereiche, null aktive Ausschreibungs-Scopes, null bestehende Rollen-/Benutzer-/Administratorrechte und keine unbekannten `tenders.*`-Scopes. Der bestätigte Lauf lautet:

```sh
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-tender-permission-catalog.php --apply --confirm=PREPARE_TENDER_PERMISSION_CATALOG_V1 --json
```

Der Lauf ergänzt ausschließlich fehlende Zeilen in `tenant_permission_scopes` für `tenders`, Dokumente, Freigabe, Abgabe, Ergebnis, beide Korrekturwege, Archiv, Versand, Versandklärung und Kundenlink. Jede Zeile wird mit `is_enabled=0` angelegt. Es entstehen keine Rollenstandards, persönlichen Ausnahmen, Administratorfreigaben oder Arbeitsbereichsfreigaben. Der Sysadmin kann die vorbereiteten Bereiche anschließend unter **Einstellungen → Mandanten & Rechte → Datenstufen und Ausnahmen** konfigurieren; die Oberfläche kennzeichnet sie bis zur getrennten Aktivierung als **Vorbereitet, operativ gesperrt**.

Private Vorher-/Nachher-Berichte, ein eng begrenztes Rollback-Script und `manifest.sha256` liegen unter `../private/tenant-tender-permission-catalog-<Zeit>-<Zufall>/`. Ein identischer Wiederholungslauf erzeugt null Katalogzeilen. Regression: `php tests/tenant_tender_permission_catalog_mariadb_test.php` und `php tests/tenant_tender_permission_catalog_view_test.php`. Die fachlichen Rollenwerte und die operative Aktivierung bleiben nach diesem Schritt ausdrücklich offen.

### Produktiver Nachweis 30.09.2026

Die erste Vorschau stoppte wegen einer nachträglich neu angelegten, noch unzugeordneten Ausschreibung. Nach ihrer getrennten gesicherten Wenzel-Zuordnung waren 122/122 Ausschreibungen zugeordnet. Der bestätigte Kataloglauf registrierte elf Bereiche mit `is_enabled=0`; Rollenrechte, Benutzer-Ausnahmen, Administratorfreigaben, bereite Arbeitsbereiche und Workflowzeilen blieben 0. Der bestätigte Wiederholungslauf erzeugte keine weitere Zeile und endete mit Rückgabecode 0. Der unabhängige Prüfer bestätigt 17/17 passende Tabellen und 122 gültige gemeinsame Kundenreferenzen.

Nachweise relativ zu `~/httpdocs`: Nachzuordnung `../private/tenant-tender-assignment-20260930-082054-ac176c/`, Erstlauf `../private/tenant-tender-permission-catalog-20260930-082129-a8e008/`, Wiederholung `../private/tenant-tender-permission-catalog-20260930-082809-d2b16d/` und Bereitstellung `../private/tenant-tender-permission-catalog-deploy-20260930-081914/`. SHA-256 des Bereitstellungsmanifests: `03e2c4de77dede66227f5769c089ab82f1b392bf543a09a9b0bfa27ed73a0452`; alle Manifesteinträge wurden mit `OK` geprüft. Der Katalog aktiviert weiterhin keinen Ausschreibungszugriff.

## Ausschreibungs-Rollenstandards ohne Aktivierung vorbereiten

Die fünf bekannten Rollen Administrator, Innendienst, Außendienst, Lesender Zugriff und Disponent werden mit den 55 Werten aus `_docs/mandantenfaehigkeit/rollenmatrix-ausschreibungen-wenzel.md` vorbereitet. Die Vorschau ist nur lesend:

```sh
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-tender-role-standards.php --json
```

Der Schreibmodus benötigt die ID eines aktiven globalen Sysadmins als Audit-Akteur:

```sh
/opt/plesk/php/8.5/bin/php tools/prepare-tenant-tender-role-standards.php --apply --actor=<SYSADMIN-ID> --confirm=PREPARE_TENDER_ROLE_STANDARDS_V1 --json
```

Das Werkzeug ergänzt nur fehlende Rollen und exakt passende fehlende Rollenwerte. Abweichende Namen oder Werte, aktive Ausschreibungsbereiche, Benutzerzuordnungen, persönliche Ausnahmen, Administratorfreigaben, fremde/unzugeordnete Ausschreibungen oder ein bereiter Arbeitsbereich sperren den Lauf. Jeder neu angelegte Rollenwert erhält einen Auditdatensatz. Benutzer werden keiner Rolle zugeordnet; alle Bereiche bleiben deaktiviert. Private Vorher-/Nachherberichte, begrenztes Rollback und Manifest liegen unter `../private/tenant-tender-role-standards-<Zeit>-<Zufall>/`. Regression: `php tests/tenant_tender_role_standards_mariadb_test.php`.

### Produktiver Nachweis der Rollenstandards 30.09.2026

Die Vorschau bestätigte fünf fehlende Rollen, 55 fehlende Werte, keine Konflikte und einen vollständig inaktiven Ausschreibungsbetrieb. Der erste Schreibversuch wurde wegen einer Fremdschlüsselverletzung vollständig zurückgerollt; die Rollen-ID wird deshalb nach jedem Insert über Mandant und Rollencode eindeutig zurückgelesen. Der erneut lokal geprüfte Lauf legte anschließend fünf Rollen, 55 Werte und 55 Auditzeilen an. Ein identischer Wiederholungslauf erzeugte 0 Rollen und 0 Werte. Die unabhängige Nachprüfung bestätigt 17/17 Tabellen, 122/122 Wenzel-Ausschreibungen und gemeinsame Kundenbezüge sowie jeweils 0 aktivierte Bereiche, Benutzerzuordnungen, persönliche Ausnahmen, Rechteadministratoren, bereite Arbeitsbereiche und Workflowzeilen.

Nachweise relativ zu `~/httpdocs`: zurückgerollter Erstversuch `../private/tenant-tender-role-standards-20260930-093957-8e83e2/`, erfolgreicher Lauf `../private/tenant-tender-role-standards-20260930-095243-a81bac/`, Wiederholung `../private/tenant-tender-role-standards-20260930-095326-bb8778/` und Bereitstellung `../private/tenant-tender-role-standards-deploy-20260930-1045/`. SHA-256 des Bereitstellungsmanifests: `5e3506cfb075998c1d5454ea4c8920fc6915654cb20a8bf1683b39d821763d33`; sämtliche Manifestzeilen wurden mit `OK` geprüft. Es wurde kein Ausschreibungszugriff aktiviert.

## Bestehende Benutzer einmalig den Ausschreibungsrollen zuordnen

Die Vorschau bildet ausschließlich aktive Benutzer mit aktiver Wenzel-Mitgliedschaft ab. Die einmalige Priorität lautet `sysadmin`/`superadmin` → Administrator, danach Innendienst, Außendienst, Disponent und Lesender Zugriff. Dies ist keine dauerhafte Vererbung globaler Rollen; jede Mandantenrolle bleibt anschließend unter **Einstellungen → Mandanten & Rechte → Mitgliedschaften** änderbar.

```sh
/opt/plesk/php/8.5/bin/php tools/assign-tenant-tender-user-roles.php --json
/opt/plesk/php/8.5/bin/php tools/assign-tenant-tender-user-roles.php --apply --actor=<SYSADMIN-ID> --confirm=ASSIGN_TENDER_USER_ROLES_V1 --json
```

Der Lauf stoppt bei fehlender aktiver Mitgliedschaft, unbekannter globaler Rolle, widersprüchlicher Mandantenrolle, abweichenden Rollenstandards, persönlichen Ausnahmen, Rechteadministratoren, Fremdzuordnungen, aktiven Ausschreibungsbereichen, aktivem Mandant oder bereitem Arbeitsbereich. Jede Zuordnung verwendet die vorhandene Mitgliedschaftsverwaltung samt Revision und Audit. Teilweise bereits exakt ausgeführte Läufe können sicher fortgesetzt werden; eine identische Wiederholung erzeugt keine weitere Zuordnung und keinen weiteren Auditdatensatz. Der Lauf aktiviert weder Mandant, Ausschreibungsbereiche noch Arbeitsbereich. Private Nachweise liegen unter `../private/tenant-tender-user-roles-<Zeit>-<Zufall>/`. Regression: `php tests/tenant_tender_user_role_assignment_mariadb_test.php`.

### Produktive Benutzerzuordnung und Aktivierung 30.09.2026

Der geschützte Benutzerlauf ordnete zunächst 20 aktive Wenzel-Mitglieder genau einer der fünf Mandantenrollen zu; eine bestätigte Wiederholung erzeugte keine weitere Zuordnung. Nach der späteren administrativen Deaktivierung eines Benutzers weist die Aktivierung 19 aktive Mitgliedschaften und 19 exakte Rollenbelegungen aus. Die Rollenzuordnung bleibt über die vorhandene Mandantenverwaltung änderbar und ist keine dauerhafte Ableitung aus globalen Rollen. Nachweise: `../private/tenant-tender-user-roles-20260930-105243-d1bec3/` und `../private/tenant-tender-user-roles-20260930-105336-69b497/`.

Der Ausschreibungsmodus verwendet `TenantTenderMode` und den eigenen Laufzeitschalter `TENANT_TENDER_WORKFLOWS=1`. `TENANT_WORKSPACE_UI=1` schaltet den geprüften Arbeitsmandanten ein; der Angebots-Pilot bleibt davon getrennt und `TENANT_OFFER_READS` wurde produktiv nicht aktiviert.

Vor der Freigabe prüft `tools/activate-tenant-tenders.php` Primärmandant, Einstiegsdomain, vollständige Ausschreibungszuordnung, den exakten 11er-Katalog, fünf Rollen, 55 Rollenwerte und je eine Rolle pro aktivem Mitglied. Der bestätigte, serialisierbare Lauf aktiviert Mandant, Arbeitsbereich und neun nicht-mailbezogene Ausschreibungsbereiche gemeinsam und schreibt einen Registry-Auditdatensatz. Die Bereiche `tenders.delivery` und `tenders.delivery.reconcile` bleiben bis zur einsatzbereiten Wenzel-Mailkonfiguration deaktiviert. Teilstände oder Drift stoppen den Lauf; identische Wiederholung ist wirkungslos.

```sh
/opt/plesk/php/8.5/bin/php tools/activate-tenant-tenders.php --json
/opt/plesk/php/8.5/bin/php tools/activate-tenant-tenders.php --apply --actor=<SYSADMIN-ID> --confirm=ACTIVATE_WENZEL_TENDERS_WITHOUT_MAIL_V1 --json
```

Der produktive Erstlauf endete mit `state=active_without_mail`; Register, Detail und Freigabeeingang wurden im angemeldeten Browser geprüft. Der Wiederholungslauf meldete `changed=false`. Nachweise: `../private/tenant-tender-activation-20260930-114451-04d177/`, `../private/tenant-tender-activation-20260930-114848-5044ea/` und `.env`-Sicherung `../private/tenant-tender-env-20260930-1220/.env.before`. Alle Dateien des Erstnachweises bestanden `sha256sum -c manifest.sha256`.
