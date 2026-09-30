# Angebotsfreigabe und Versand: vorbereitetes Schema-Paket

Stand 29.09.2026. **Lokal gegen den vollständigen Workflow getestet; nicht produktiv angewendet und keine Aktivierungsfreigabe.** Dieses Verzeichnis liegt absichtlich außerhalb von `_database/migrations`: Der reguläre Produktionslauf darf ein noch unvollständiges Umstellungspaket nicht automatisch entdecken.

## Enthalten

`offer_workflow_01_delivery_evidence.sql` bündelt die bereits lokal eingesetzten Schritte 036 und 053–058 in ihrer Abhängigkeitsreihenfolge. Unveränderte Quellinhalte und ihre SHA-256-Werte sind in `sources.json` belegt. SHA-256 des Pakets: `567db8eb017db26c0b8bd73f4d31d68f1397480b654e334338b59f9e4d17dacc`.

Acht neue Tabellen: `tenant_offer_approval_documents`, `tenant_offer_deliveries`, `tenant_offer_customer_links`, `tenant_offer_customer_link_accesses`, `tenant_offer_customer_link_deliveries`, `tenant_offer_internal_deliveries`, `tenant_offer_approval_notifications`, `tenant_offer_sent_notifications`. Hinzu kommen die innerhalb des Pakets benötigten Versand-Klärungsfelder und Indizes sowie der vorhandene Berechtigungskatalogeintrag `offers.delivery.reconcile`. Letzterer gewährt keiner Rolle und keinem Benutzer Zugriff.

Das Paket importiert keine historischen Freigaben, Dokumente, Kundenlinks oder Versandversuche. Keine Aktualisierung von Angebotsstatus, Preisen oder Benutzerrechten. Keine Mail-/Cron-/Domainaktivierung und kein Eingriff in gemeinsame Unternehmen, Ansprechpartner oder Adressen.

## Voraussetzungen und produktiver Abgleich

Für die Fremdschlüssel werden vorhandene InnoDB-Grundtabellen und folgende nicht nullable unsigned-Schlüssel benötigt:

- `offers(tenant_id,id)` mit eindeutigem Index; Migration 355 liefert die Eigentumsbindung.
- `users(id)` und `user_tenant_memberships(user_id,tenant_id)` mit entsprechenden eindeutigen Schlüsseln.
- `app_tenants(id)` und `tenant_permission_scopes(tenant_id,scope_code)` für den vorhandenen Katalog.

Die Typen und eindeutigen Indizes von `offers`, `users`, `user_tenant_memberships` und `tenant_permission_scopes` wurden am 29.09.2026 produktiv lesend bestätigt. Eine zweite tatsächliche Tabellenabfrage am selben Tag fand auch die acht Zieltabellen bereits produktiv und leer vor. Dieses Paket darf deshalb auf dem aktuellen Produktivbestand nicht ausgeführt werden. Vor einer Datenübernahme müssen die vorhandenen Strukturen gegen `_database/staged/tenant-offer-foundations/schema-signatures.json` verglichen werden; nur belegte Differenzen erhalten eine eigene Differenzmigration.

**Vorhandenes leeres Schema ist noch keine Betriebsbereitschaft.** Produktiv vorhanden, aber leer sind unter anderem `tenant_workspace_releases`, `tenant_offer_creators`, `tenant_offer_assignments`, `tenant_internal_contacts`, `tenant_offer_resources`, `tenant_offer_resource_grants`, `tenant_offer_workflow_audit`, `tenant_mail_settings` und die acht Nachweistabellen; `offers.tenant_status_revision` ist ebenfalls vorhanden. Für die gesamte PDF-/Freigabe-/Versandkette müssen Strukturkompatibilität und die tatsächlich verwendeten Ressourcen-, Design-, Lead-, Kontakt-, Mail- und Nummernkreisvoraussetzungen abgeglichen und befüllt werden.

`OfferReadMode::enabled()` verlangt weiterhin `APP_ENV=local` und `TENANT_OFFER_READS=1`. Die Produktionsumstellung benötigt deshalb einen eigenen geprüften Aktivierungsweg. **Produktion niemals auf `APP_ENV=local` umstellen.** Lokale Foundation-Skripte enthalten synthetische Einrichtung und alte Zwischenmodelle; sie dürfen nicht ungeprüft auf Produktion ausgeführt werden, insbesondere keine erneute Mandantenzuordnung gemeinsamer Kundenstammdaten.

## Testnachweis

```sh
php tests/tenant_offer_release_package_mariadb_test.php
php tests/tenant_offer_workflow_mariadb_test.php
```

Beide Läufe bestanden am 29.09.2026 auf der bewachten synthetischen MariaDB 10.11 (Unix-Socket, kein Netzwerk, Event-Scheduler aus). Pakettest nutzt den echten MigrationRunner, prüft genau eine protokollierte Migration und null weitere Migrationen beim zweiten Lauf. Bestehende Angebots-, Archiv-, Prüfer- und Berechtigungstabellen bleiben unverändert; alle acht neuen Tabellen sind vor den Fachtests leer. Danach laufen die vorhandenen vollständigen Tests für Freigabe/Archiv, Kunden-PDF-/Linkversand, internen Versand, Benachrichtigungen, Lead-Folgeereignis, Mandantengrenzen, Replay-/Änderungsschutz, ungewissen Versand und manuelle Klärung gegen das Paket. Mailtransporte sind simuliert.

Der Test ist keine produktive Schema-/Datenkopie und kein Echttest der vorgesehenen Mailinfrastruktur.

## Übernahme und Wiederanlauf

1. Vorhandene Betriebsgrundlagen strukturell gegen die lokalen Signaturen prüfen. Nur nachgewiesene Differenzen migrieren; Ressourceneigentum Wenzel und ausdrückliche Freigaben getrennt übernehmen. Keine pauschale Mitgliedschafts- oder Rollenübernahme.
2. Vollständige DB-/Dateisicherung erstellen und Wiederherstellung nachweisen; Zieltabellen müssen vor Erstinstallation fehlen. Paket unter endgültigem, kollisionsfreiem Migrationsnamen registrieren und den Namen danach beibehalten.
3. Dieses Schema-Paket nur auf einem nachweislich leeren Neuaufbau genau einmal mit Prüfsummenprotokollierung ausführen. Auf dem aktuellen Produktivbestand ist es bereits durch die vorhandenen Tabellen ausgeschlossen. Das getestete Wiederholen bedeutet **Runner-Wiederholung nach erfolgreichem Abschluss**, nicht direktes erneutes Abspielen der SQL-Datei.
4. MariaDB-DDL ist nicht atomar: Bei Teilfehler nicht blind erneut starten und keine Tabellen pauschal löschen. Vorhandene Tabellen/Spalten/Indizes gegen die fehlgeschlagene Stelle abgleichen und ausschließlich fehlende Schritte nach geprüftem Wiederanlaufplan ausführen. Eine Erfolgseintragung erst nach vollständiger Prüfung setzen. Nach angefallenem Betrieb sind leere Tabellen nicht mehr vorauszusetzen.
5. Historische 29 Freigaben und drei Anforderungen gesondert behandeln. Ohne belegten alten Inhaltsstand darf kein heutiger `business_hash` als historische Freigabe eingetragen werden. Archive bleiben lesbar; für neue operative Aktionen ist eine nachgewiesene Bindung oder eine neue Freigaberunde nötig. Keine automatische Statusrücksetzung. Ein maschineller Import der Altfreigaben ist nicht Bestandteil dieses Pakets.
6. Erst nach Abnahme aller Voraussetzungen gezielt für den vorgesehenen Mandanten aktivieren. Echttest benötigt einen ausdrücklich festgelegten Testempfänger und Versandauftrag. Die zurückgestellten Frachtentwürfe 209/210/430 bleiben offen sichtbar.

Querverweise: `_docs/angebot-archiv-freigabe-bestand.md`, `_docs/angebot-operative-abnahme.md`, `_manual/05-deployment-und-updates.md`.
