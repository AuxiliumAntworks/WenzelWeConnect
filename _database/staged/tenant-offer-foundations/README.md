# Angebotsbetrieb: Schema-Referenz für Neuaufbau und Abgleich

## Schema-Prüfbasis nach Migration 366 – 01.10.2026

`schema-signatures.json` erwartet jetzt den vollständig lokal nachgewiesenen Stand nach `366_global_sysadmin_actors.sql`. `schema-signatures-pre-366.json` erhält die unveränderte Prüfbasis der historischen Aufbaupakete für deren Regression; sie ist keine alternative Freigabe für den aktuellen Betrieb. Die SQL-Aufbaupakete bleiben unverändert. `sources.json` hält die zusätzlich erforderliche Migration mit Prüfsumme fest. Bei einem Neuaufbau muss Migration 366 nach der Anlage aller optionalen Workflowtabellen ausgeführt werden; ihre frühere Ausführung ohne diese Tabellen genügt nicht.

Produktiv lesend nachgewiesen: Drei bisher gemeldete Abweichungen entsprechen exakt der vorgesehenen Änderung (Ersteller, interne Versandakteure/Klärer, Freigabe-Benachrichtigungsakteure). Nur `tenant_offer_sent_notifications.actor_id` verweist noch über `(actor_id,tenant_id)` auf `user_tenant_memberships`; nach aktueller Prüfbasis passen deshalb 22/23 Tabellen. Die Tabelle war bei der Abfrage leer. Die vorgeschlagene Einzelkorrektur ersetzt ausschließlich diesen Akteurs-Fremdschlüssel durch `actor_id → users.id ON DELETE RESTRICT`. Empfänger-, Angebots- und Versandnachweisbezüge bleiben mandantengebunden.

Die Regression baut die unveränderten historischen Pakete auf, prüft deren alte Signaturen, führt Migration 366 aus, bildet den produktiven Teilstand exakt nach und korrigiert ihn gezielt. Daten-/Rechte-/Aktivierungserhalt, Wiederholung, globale Akteursreferenzen ohne Mitgliedschaft sowie Zurückweisung fremder Angebote, Versandnachweise und Empfänger sind nachgewiesen. Zusätzliche Schema- und Zeichensatzabweichungen werden weiterhin erkannt. Diese Strukturprüfung allein ist keine operative Angebotsfreigabe.

**Produktiv abgeschlossen nach ausdrücklicher Nutzerfreigabe:** Am 01.10.2026 ausschließlich den noch alten Akteurs-FK in `tenant_offer_sent_notifications` korrigiert und das geprüfte Manifest atomar veröffentlicht. Vorher alle 23 Tabellen und leeren Tabellenbestand erneut abgeglichen; Tabellendefinition und Manifest privat gesichert unter `../private/offer-schema-366-20261001-101101-9aea52/`. PHP-8.5-Syntax und Übertragungsvollständigkeit des privaten CLI-Skripts geprüft, Metadaten-Sperrwartezeit und Statementzeit auf fünf Sekunden begrenzt. Regulärer Prüfbefehl anschließend: **23/23 passend**, Angebots-Pilot weiterhin aus, keine Nachricht ausgelöst. Es wurde kein Migrationsprotokolleintrag für eine vermeintlich frühere vollständige Migration 366 nachgetragen.

Rückweg: kein Datenbank-Restore. Eine Rückkehr zum Mitgliedschafts-FK darf nur erfolgen, wenn inzwischen alle gespeicherten Akteure diese Beziehung besitzen; normalerweise den kompatiblen globalen Akteurs-FK erhalten und einen Prüferfehler vorwärts korrigieren. Kein allgemeines Migrationskommando ausführen und keine bereits vorhandenen Aufbaupakete erneut abspielen.

Historische Hilfstools zur Datenübernahme nicht allein wegen eines erfolgreichen Schemaabgleichs erneut ausführen. Insbesondere ist `offers.created_by` veränderlich und kein genereller Erstellerbeleg; maßgeblich sind eindeutige Anlage-/Versionsprotokolle gemäß Nutzerentscheidung.



Stand 29.09.2026. Dieses Verzeichnis liegt absichtlich außerhalb von `_database/migrations`. `offer_foundations_01_schema.sql` ist die lokal geprüfte Schema-Referenz für 15 Betriebsgrundlagen und `offers.tenant_status_revision`; es übernimmt keine Bestandsdaten, erteilt keine Rechte und aktiviert keinen Mandanten.

**Nicht als Gesamtpaket auf dem aktuellen Produktivbestand ausführen:** Eine tatsächliche Nur-Lese-Prüfung am 29.09.2026 hat die damaligen 14 Tabellen, `offers.tenant_status_revision` sowie alle acht Tabellen des getrennten Workflow-Pakets bereits produktiv vorgefunden. Nur `tenant_mail_m365_connections` ist später als additive Betriebsgrundlage hinzugekommen und wird über die getrennte Differenzdatei `production-differences/02_tenant_mail_m365_connections.sql` angelegt. Ein erneutes Ausführen des Gesamtpakets würde an den Bestandsobjekten scheitern.

## Umfang und Grenzen

Enthalten sind Arbeitsbereichsfreigabe, unveränderliche Angebotsersteller und Außendienstzuordnungen, interne Mandantenkontakte, Ressourcenbesitz/-freigaben, Workflow-/Statusaudit, Mail- und Nummernkreiseinstellungen. Die Tabellen starten leer; `tenant_workspace_releases.is_ready` startet mit `0`. Bestehende Firmen, Ansprechpartner, Adressen, Angebote, Rollen und Berechtigungen bleiben unangetastet.

Historische Angebotsersteller werden ausdrücklich nicht aus bearbeitbaren Verantwortlichkeitsfeldern abgeleitet. Ressourcen werden in diesem Paket nicht automatisch Wenzel zugeordnet, Maildaten nicht vom Hauptmandanten kopiert und Nummernkreise nicht angenommen. Diese Daten benötigen belegte, getrennte Übernahmen. Die vorhandenen Tabellen allein machen den neuen Angebotsweg nicht betriebsbereit; `OfferReadMode` ist weiterhin lokal begrenzt.

`sources.json` belegt Quelle und Prüfsumme des zusammengefassten SQL-Pakets. `schema-signatures.json` enthält die lokal erwartete, von automatisch erzeugten Constraint-/Indexnamen unabhängige Strukturkennung für dieses und das Workflow-Paket.

## Test und nächster Produktivschritt

```sh
php tests/tenant_offer_foundations_package_mariadb_test.php
```

Der Test läuft ausschließlich auf der bewachten synthetischen MariaDB. Er prüft Bestandsschutz, leere/deaktivierte Starts, Fremdschlüsselgrenzen, alle neun Ressourcenarten, ausdrückliche Freigabe/Widerruf, Nummernkreisgrenzen und das Zusammenspiel mit dem Workflow-Paket. Die berechneten Schemasignaturen müssen exakt dem Manifest entsprechen.

`production-differences/01_utf8mb4_general_ci.sql` ist ausschließlich für den am 29.09.2026 nachgewiesenen Produktivunterschied bestimmt: sechs leere Tabellen erbten dort `utf8mb3_general_ci` vom alten Datenbankstandard. Die Differenzmigration ändert nur diese geerbten VARCHAR-/TEXT-/ENUM-Felder und die sechs Tabellenvorgaben auf `utf8mb4_general_ci`; ausdrücklich als ASCII definierte Nummernfelder und MariaDB-JSON-Felder mit `utf8mb4_bin` bleiben erhalten. Der zusammengesetzte Nummernkreis-Fremdschlüssel wird für die Änderung beider beteiligter ENUM-Spalten kontrolliert entfernt und mit derselben Bindung wieder angelegt. `production-differences/02_tenant_mail_m365_connections.sql` ergänzt ausschließlich die neue, anfangs leere Verbindungstabelle. Der Test verlangt danach 23 passende Signaturen.

Produktiv waren 22 Tabellen bereits passend. Nach Sicherung wird ausschließlich die fehlende Verbindungstabelle mit Differenzdatei 02 ergänzt; anschließend muss der Strukturvergleich `23/23` ergeben. Das Neuaufbaupaket wird nicht abgespielt. Arbeitsbereiche bleiben bis zur fachlichen Endabnahme deaktiviert.

Der schreibgeschützte Abgleich lautet nach Bereitstellung der zugehörigen Klasse und des Manifests:

```sh
/opt/plesk/php/8.5/bin/php tools/check-tenant-offer-rollout.php --json
```

Rückgabecode `0` bedeutet ausschließlich strukturelle Übereinstimmung. Leere Zuordnungen werden im Abschnitt `activation` getrennt ausgewiesen und sind keine Freigabe zur Aktivierung.

## Produktiver Strukturabgleich am 29.09.2026

Der unmittelbar vor einer geplanten Differenzmigration wiederholte Prüflauf meldete bereits `22/22` passende Tabellen. Eine zusätzliche Direktabfrage bestätigte für die sechs zuvor auffälligen Tabellen `utf8mb4_general_ci`; `tenant_number_ranges.prefix`, `tenant_number_ranges.format` und `tenant_number_reservations.number` blieben `ascii_bin`, die JSON-Aliasfelder `values_json`, `before_values` und `after_values` blieben `utf8mb4_bin`. Alle sechs Tabellen enthielten weiterhin null Datensätze.

Deshalb wurde `production-differences/01_utf8mb4_general_ci.sql` **nicht** produktiv ausgeführt. Die Datei bleibt als geprüfter, eng begrenzter Reparaturweg für Installationen mit genau dem dokumentierten `utf8mb3`-Ausgangszustand erhalten. Vor jedem Einsatz sind die Leere-Voraussetzung und die tatsächlichen Spaltenkollationen erneut zu prüfen.

Der auf Produktion bereitgestellte Prüfer verwendet weiterhin das Signaturmanifest mit SHA-256 `40717c16e8751078f00ba83c316c7dfe8612ab0b75e57f91cc5530985f5aec2f`. Sicherungen relativ zu `~/httpdocs`: `../private/tenant-offer-schema-files-before-20260929-1910/files.tar.gz` für die ersetzten Paketquellen und `../private/tenant-offer-charset-before-20260929-1912/definitions.sql` für die sechs Tabellendefinitionen. Es wurden weder Zuordnungen befüllt noch Arbeitsbereiche aktiviert.

## Kontrollierte Zuordnung bestehender Angebotsressourcen

`tools/assign-wenzel-offer-resources.php` inventarisiert alle neun von `TenantOfferResources` verwendeten Ressourcenarten und ordnet ausschließlich bisher nicht registrierte Bestandszeilen Wenzel zu. Der historische Produktivlauf kontrollierte die damaligen 22 Schemasignaturen; der aktuelle Prüfer verlangt nach Ergänzung der Microsoft-Verbindungstabelle 23. Zusätzlich werden eindeutiger Mandantencode `wenzel`, unbekannte Ressourcenarten, Fremdbesitz, verwaiste Registereinträge und aktive Arbeitsbereiche geprüft. Ein Konflikt bricht ab; bestehender Besitz wird nicht überschrieben.

```sh
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-offer-resources.php --json
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-offer-resources.php --apply --confirm=ASSIGN_EXISTING_OFFER_RESOURCES_TO_WENZEL --json
```

Der Schreibmodus verwendet eine Datenbank-Sperre, eine serialisierbare Transaktion und eine vollständige Nachprüfung. Ein Wiederholungslauf ist idempotent. Vor dem Produktivlauf den JSON-Prüfbericht und `tenant_offer_resources`/`tenant_offer_resource_grants` sichern. Regression: `php tests/tenant_offer_resource_ownership_mariadb_test.php`.

Produktiv abgeschlossen am 29.09.2026: 172 von 172 Bestandsressourcen sind Wenzel zugeordnet; keine Ressource fehlt, besitzt einen anderen Mandanten oder verweist auf einen gelöschten Quelldatensatz. Das Freigaberegister und alle Arbeitsbereichsfreigaben bleiben leer. Der bestätigte Wiederholungslauf fügte null Zeilen ein. Nachweis relativ zu `~/httpdocs`: `../private/tenant-offer-resource-ownership-before-20260929-1930/` mit Vorprüfung, leerem Registerauszug, Schreiblaufergebnis, Nachprüfung und Wiederholungslauf.

## Interne Kontakte, Ersteller und Außendienst

`tools/assign-wenzel-offer-actors.php` trennt drei belegte Quellen: sämtliche bestehenden `wenzel_contacts` als Wenzel-interne Kontakte, das historisch verwendete `offers.created_by` (kein unveränderlicher Erstellerbeleg; siehe Hinweis oben) als Ersteller und aktuelle `offer_contact_assignments` mit Rolle `sales` als Außendienstzuordnung. Eine Verkaufszuordnung wird nur übernommen, wenn genau ein aktiver Benutzer über `users.wenzel_contact_id` und eine aktive Mitgliedschaft im Angebotsmandanten bestimmt ist.

```sh
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-offer-actors.php --json
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-offer-actors.php --apply --confirm=ASSIGN_EXISTING_OFFER_ACTORS_TO_WENZEL --json
```

Der Prüflauf bricht bei fehlenden/mehrdeutigen Benutzern, ungültigen Erstellern, abweichenden bereits registrierten Erstellern, zusätzlichen nicht belegten Außendienstzuordnungen, verwaisten Kontakten oder aktivem Arbeitsbereich ab. Der Schreibmodus ergänzt nur fehlende Zeilen und ist idempotent. Inaktive historische interne Kontakte werden Wenzel zugeordnet, bleiben durch die bestehenden Laufzeitfilter aber nicht auswählbar. Regression: `php tests/tenant_offer_actor_bootstrap_mariadb_test.php`.

Produktiv abgeschlossen am 29.09.2026: 48 interne Kontakte, 597 Angebotsersteller und 474 aktuelle Außendienstzuordnungen sind Wenzel zugeordnet. Die Nachprüfung meldet in allen drei Mengen 0 fehlende, 0 widersprüchliche und 0 zusätzliche Einträge; der bestätigte Wiederholungslauf fügte 0 Zeilen ein. Angebotsdaten, Kontaktrollen, Benutzer, Rechte, Freigaben und Arbeitsbereichsstatus wurden nicht verändert. Nachweis relativ zu `~/httpdocs`: `../private/tenant-offer-actors-before-20260929-1950/`.

## Primärmandant und Wenzel-Nummernkreise

`tools/assign-wenzel-number-ranges.php` übernimmt die belegten globalen Zähler in den Wenzel-Mandantenkontext. Bei Angeboten wird der tatsächlich verwendete Aussteller geprüft: Der aktuelle Bestand nutzt ausschließlich Aussteller 1 mit Präfix `WEL`; historische `AN`-Nummern werden nicht verändert. Mehrere aktuell verwendete Ausstellerpräfixe, abweichende bestehende Zielzeilen, ein anderer Primärmandant oder ein freigeschalteter Arbeitsbereich führen zum Abbruch.

```sh
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-number-ranges.php --json
/opt/plesk/php/8.5/bin/php tools/assign-wenzel-number-ranges.php --apply --confirm=ASSIGN_WENZEL_NUMBER_RANGES --json
```

Der Schreibmodus ergänzt nur den fehlenden Primärmandanten und fehlende Wenzel-Zähler. Globale Zähler, vorhandene Nummern, andere Mandanten, Rechte, Mailprofile und Arbeitsbereiche bleiben unverändert. Regression: `php tests/tenant_number_range_bootstrap_mariadb_test.php`.

Produktiv abgeschlossen am 29.09.2026: Wenzel ist als Primärmandant registriert; die drei Bereiche `WEL`/585, `K`/15726 und `KV`/3 sind vollständig vorhanden. Nachprüfung und bestätigter Wiederholungslauf melden 3 passende Bereiche, 0 Konflikte, 0 fehlende Bereiche, 0 Reservierungen und 0 erneute Einfügungen. Nachweis relativ zu `~/httpdocs`: `../private/tenant-number-ranges-before-20260929-2035/`.
