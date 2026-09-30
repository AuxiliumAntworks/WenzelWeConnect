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

Der Test läuft ausschließlich gegen die bewachte synthetische MariaDB. Er prüft unveränderte Altzeilen, fehlende automatische Zuordnung und Rechtevergabe, gemeinsame Unternehmen ohne Pflicht-Zusatzprofil, Objekt-Fremdschlüssel, Wiederholbarkeit, alle Schemasignaturen sowie erkannte Strukturdrift.

## Produktiver Ablauf

Zuerst nur Prüfer, Manifest und Quellen bereitstellen; das SQL-Paket noch nicht ausführen. Der Nur-Lese-Abgleich lautet:

```sh
/opt/plesk/php/8.5/bin/php tools/check-tenant-tender-rollout.php --json
```

Rückgabecode `0` bedeutet ausschließlich, dass die vier Ausschreibungsgrundlagen und alle 17 Tabellensignaturen passen. Rückgabecode `2` weist fehlende oder abweichende Struktur aus, Rückgabecode `1` einen technischen Abbruch. Der Bericht zählt Altzuordnungen und vorhandene Workflowdaten getrennt.

Vor einer produktiven Schemaänderung sind der tatsächliche `tenders`-Aufbau, alle eventuell bereits vorhandenen Zieltabelle, das Migrationsprotokoll und die Tabelleninhalte zu sichern. Das Gesamtpaket darf nur auf einem nachgewiesenen Ausgangsstand ohne einzelne bereits vorhandene Paketobjekte laufen. Bei Teilbestand wird eine eng begrenzte Differenzmigration aus dem tatsächlichen Prüfbericht erstellt und erneut isoliert getestet. Anschließend bleiben Bestandszuordnung, Scope-Aktivierung, Rollenrechte und Arbeitsbereichsfreigabe eigene Schritte.
