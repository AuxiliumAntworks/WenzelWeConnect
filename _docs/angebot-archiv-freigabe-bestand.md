# Angebote: produktiver Archiv- und Freigabebestand

Stand: 29.09.2026. Ausschließlich lesende Bestandsprüfung auf dem Produktivhost mit PHP 8.5. SQL-Abfragen innerhalb einer `SET TRANSACTION READ ONLY`-Transaktion, Abschluss mit Rollback. Keine Schema- oder Datenänderung, kein PDF-Neuaufbau, kein Versand und keine Freigabeerteilung.

## Zurückgestellte Frachtentwürfe

Der Nutzer hat ausdrücklich angewiesen, die Entwürfe **209, 210 und 430 übrigzulassen**. Die vier fehlenden Matrixstände bleiben offen sichtbar; sie werden weder deaktiviert noch mit angenommenen Preisen gefüllt. Sie werden im laufenden Arbeitspaket nicht weiter repariert und blockieren unabhängige Arbeiten an Freigabe, Archiv und Versand nicht. Dies ist keine fachliche Abnahme dieser Entwürfe.

## Vollständiger Prüfumfang der registrierten PDF-Archive

Auswahl: `offer_documents` mit `document_type='pdf'` und `archive_event IS NOT NULL`. Jedes registrierte Dokument wurde gegen das vorhandene Angebot, dessen positive Mandanten-ID, die Kennzeichnung `is_immutable=1`, den angebotsspezifischen Archivpfad, eine lesbare Datei innerhalb des Archivverzeichnisses, die gespeicherte Dateigröße, den `%PDF-`-Header und die gespeicherte SHA-256-Prüfsumme geprüft.

| Kennzahl | Ergebnis |
| --- | ---: |
| Geprüfte Archivdokumente | 1.068 |
| Davon Freigabearchive (`approved`) | 30 |
| Davon Versandarchive (`sent`) | 1.013 |
| Davon Annahmearchive (`accepted`) | 25 |
| Dokumente ohne Abweichung in diesen Prüfungen | 1.068 |
| Zugehörige unterschiedliche Angebote | 514 |
| Geprüfte Dateibytes | 592.703.176 |
| Dokumente mit Abweichung | 0 |

Grenzen: Das bestätigt die Übereinstimmung mit den gespeicherten Archivnachweisen, nicht die fachliche Richtigkeit jeder PDF-Seite oder die Gleichheit mit dem heutigen Angebotsinhalt. Kein vollständiger PDF-Parser-/Sichttest sämtlicher Archive; keine Inventur unreferenzierter Dateien. Vorhandene historische Versandoriginale bleiben unverändert, auch wenn aktuelle Angebotsdaten inzwischen berichtigt wurden.

## Historische Freigaben und fehlende neue Bindung

Die Schemaabfrage bestätigt produktiv die bestehenden Tabellen `offers`, `offer_approvals`, `offer_documents` und inzwischen auch `tenant_offer_approval_documents`. **Die neue Tabelle ist leer.** Damit fehlt für den historischen Bestand weiterhin die dauerhafte Bindung zwischen Mandant, Angebot, Freigabedokument und `business_hash`; der neue mandantenbezogene Freigabeablauf ist damit noch nicht produktiv nachgewiesen.

Verteilung von `offers.approval_status`: 29 `approved`, 3 `requested`, 2 `rejected`, 562 `not_requested` (596 Angebote).

| Gruppe | Anzahl | Angebots-IDs |
| --- | ---: | --- |
| Freigegeben, mindestens ein Archiv mit Ereignis `approved` | 17 | 35, 50, 52, 57, 58, 77, 91, 144, 146, 162, 378, 401, 427, 428, 429, 459, 474 |
| Freigegeben, kein Archiv mit Ereignis `approved` | 12 | 5, 6, 7, 9, 10, 11, 12, 13, 14, 17, 28, 29 |
| Zur Freigabe vorgelegt | 3 | 531, 562, 566 |

Ein fehlendes `approved`-Archiv bedeutet nicht, dass überhaupt keine PDF vorhanden ist; Versand-/Annahmearchive sind andere Nachweise. Die Zahl 30 zählt Archivstände, die Zahl 17 die derzeit freigegebenen Angebote mit mindestens einem solchen Stand. Historisch angelegte Prüfereinträge allein sind kein Beweis einer Freigabe genau des heutigen Inhalts. Auch bei den 17 Angeboten mit Freigabearchiv fehlt die neue Inhaltsbindung.

## Nächster Umsetzungsschritt

1. Die bereits vorhandenen produktiven Freigabe-/Archivtabellen strukturell gegen den lokal getesteten Stand prüfen. Keine erneute Tabellenanlage; nur nachgewiesene Abweichungen erhalten eine Differenzmigration. Die erfolgreiche Migration 355 für Angebots-Eigentum ersetzt diesen Abgleich nicht.
2. Historische Archive lesbar erhalten. Keine automatische Erzeugung eines heutigen Inhalts-Hashes als angeblich historische Freigabe und keine automatische Auswahl des neuesten PDF als freigegebener Stand.
3. Für die 32 freigegebenen beziehungsweise angeforderten Angebote einen expliziten Übergang vorsehen: Historischer Nachweis bleibt bestehen; für neuen mandantenbezogenen Versand muss die konkrete Dokument-/Inhaltsbindung geprüft oder eine neue Freigaberunde durchgeführt werden. Die vorhandene Angebotsregel `all`/`any` bleibt maßgeblich. Keine Statusrücksetzung in diesem Prüfschritt.
4. Erst nach Schema-/Bestandsübernahme die Freigabe-/Versandkette mit der vorgesehenen Mandanten-Mailinfrastruktur abnehmen. Reale Nachrichten benötigen einen ausdrücklich beauftragten Testempfänger und Versandauftrag.

Codebelege: `TenantOfferApprovalWorkflow::execute()` schreibt/prüft `tenant_offer_approval_documents` und bindet über `businessHash()` den Angebotsinhalt. `OfferPdfArchiveService` behandelt historische Archivstände als unveränderliche Dateien. Die Integritätsprüfung hat bewusst keinen Downloadservice mit Audit-Schreibwirkung aufgerufen, sondern Datensätze und Dateien direkt lesend verglichen.


## 29.09.2026 – Schema-Paket für Freigabe- und Versandnachweise vorbereitet

Das separat abgelegte Paket `_database/staged/tenant-offer-workflow/offer_workflow_01_delivery_evidence.sql` bündelt die lokalen Schritte 036 und 053–058 und schafft acht Nachweistabellen, Versandklärungsfelder/-indizes sowie den Katalogscope `offers.delivery.reconcile` ohne Rechtevergabe. Quellprüfsummen und Ablauf-/Wiederanlaufverfahren liegen daneben. Die lokalen Integrationstests `tenant_offer_release_package_mariadb_test.php` und `tenant_offer_workflow_mariadb_test.php` bestanden: echte Migration, protokollierter Wiederanlauf ohne erneute Ausführung, Bestandserhalt, keine automatische Altfreigabeübernahme und vollständige Freigabe-/Archiv-/Versandkette mit simuliertem Mailtransport.

Korrigierter produktiver Nur-Lese-Abgleich, keine Migration ausgeführt: Die benötigten Grundschlüssel und alle acht Nachweistabellen sind vorhanden; auch Arbeitsbereichsfreigaben, Angebotsersteller/-zuordnungen, interne Mandantenkontakte, Ressourcenregister/-freigaben, Workflow-Audit, Mandanten-Mailkonfiguration, Nummernkreise und `offers.tenant_status_revision` sind vorhanden. Die geprüften 22 Tabellen sind leer. Das aktuelle Migrationsprotokoll weist diese Anlage nicht als jüngere reguläre Migration nach, daher ist vor jeder Befüllung noch der exakte Strukturvergleich erforderlich. Der neue Angebotsweg ist im Code weiterhin auf `APP_ENV=local` begrenzt. Beide Schema-Pakete bleiben außerhalb der automatisch entdeckten Produktionsmigrationen und dürfen auf dem aktuellen Produktivbestand nicht erneut abgespielt werden.

Nächster Schritt: die vorhandenen leeren Strukturen gegen die festgehaltenen lokalen Schemasignaturen prüfen; anschließend die belegbaren Wenzel-Zuordnungen und den kontrollierten Übergang der 32 historischen Freigabe-/Anforderungsfälle vorbereiten. Keine Umstellung von Produktion auf die lokale Umgebung, keine automatische Freigabe heutiger Inhalte und keine Änderung der zurückgestellten Entwürfe 209/210/430.

## 29.09.2026 – Strukturabgleich abgeschlossen

Der produktive, schreibgeschützte Prüflauf bestätigt jetzt alle 22 Tabellen als passend; `offers.tenant_status_revision` ist vorhanden. Die sechs zwischenzeitlich als Kollationsabweichung geführten Tabellen wurden zusätzlich direkt aus `information_schema` geprüft: Tabellenstandard und normale Textfelder sind `utf8mb4_general_ci`, ausdrücklich festgelegte Nummernfelder bleiben `ascii_bin`, JSON-Aliasfelder bleiben `utf8mb4_bin`. Die sechs Tabellen sowie sämtliche Aktivierungszähler des Prüfwerkzeugs stehen auf null. Die vorbereitete Differenzmigration wurde daher nicht ausgeführt.

Damit ist die Strukturprüfung abgeschlossen, nicht die fachliche Aktivierung. Offen bleiben insbesondere Wenzel-Ressourcenbesitz und ausdrückliche Ressourcenfreigaben, belastbare Angebotsersteller/-zuständigkeiten, interne Mandantenkontakte, Mailkonfiguration, Nummernkreise sowie der kontrollierte Übergang der 32 historischen Freigabe-/Anforderungsfälle. Es wurde keine historische Freigabe abgeleitet, kein Arbeitsbereich aktiviert und kein Angebot verändert.

## 29.09.2026 – Bestehende Angebotsressourcen Wenzel zugeordnet

Nach eindeutiger Vorschau wurden alle 172 vorhandenen Ressourcen der neun Angebotsarten in einer serialisierbaren Transaktion Wenzel zugeordnet. Die Nachprüfung bestätigt 172 Quelldatensätze, 172 Wenzel-Besitzzeilen, 0 fehlende, 0 fremde und 0 verwaiste Einträge. Es wurden keine Freigaben für GlobalMind oder WeCombi angelegt; der idempotente Wiederholungslauf fügte null Zeilen ein. Der Gesamtprüfer meldet weiterhin `22/22` passende Tabellen, `offer_resources: 172`, `resource_grants: 0` und `ready_workspaces: 0`.

Damit ist der Ressourcenbesitz abgeschlossen. Weiter offen bleiben belastbare Angebotsersteller/-zuständigkeiten, interne Mandantenkontakte, Mailkonfiguration, Nummernkreise und der kontrollierte Übergang der 32 historischen Freigabe-/Anforderungsfälle. Es wurde kein Angebot, Archiv oder Freigabestatus verändert.

## 30.09.2026 – Wiederholbarer Übergangsprüfer umgesetzt

`TenantOfferApprovalTransitionInventory` und `tools/check-historical-offer-approvals.php` erfassen die historischen Freigabe-/Anforderungsfälle nun in einer eigenen wiederholbaren Nur-Lese-Transaktion. Der Prüfer arbeitet mandantenbezogen, zählt die vorhandenen Prüferentscheidungen und unterscheidet bereits aktuell gebundene Angebote, historische Freigabearchive ohne neue Inhaltsbindung, historisch freigegebene Angebote ohne Freigabearchiv sowie historische Anforderungen ohne neue Inhaltsbindung. Vorhandene, aber widersprüchliche neue Bindungen und beschädigte historische Archive werden separat zur manuellen Prüfung ausgewiesen.

Ein Archiv gilt im Bericht nur dann als intakt, wenn Unveränderlichkeitskennzeichnung, angebotsspezifischer Archivpfad, vorhandene Datei, PDF-Header, Dateigröße und SHA-256 übereinstimmen. Eine neue Bindung gilt nur dann als aktuell, wenn zusätzlich ihr Dokumentereignis zum Status passt und ihr `business_hash` exakt dem heutigen fachlichen Snapshot entspricht. Ein historisches Archiv wird dadurch weiterhin nicht rückwirkend zur Freigabe des heutigen Inhalts erklärt.

Der Prüfer besitzt keinen Schreibmodus. Die damalige Folgeaktion `request_new_approval` für ungebundene historische Fälle ist seit 03.10.2026 ausdrücklich überholt und durch `prepare_compatible_transition` ersetzt; die bestehende Regel `all`/`any` und die vorhandenen Prüferzeilen werden im Bericht sichtbar, aber nicht verändert. Der isolierte MariaDB-Test deckt Mandantenfilter, intaktes und beschädigtes Archiv, aktuellen und veralteten Inhalts-Hash, fehlendes Freigabearchiv sowie unveränderte Daten nach dem Prüflauf ab.

Produktiv bereitgestellt und mit PHP 8.5 ausgeführt: 32 Fälle, davon 29 `approved` und 3 `requested`; 17 mit intaktem historischem Freigabearchiv, 12 freigegeben ohne Freigabearchiv und 3 historische Anforderungen. `already_bound_current`, `archive_integrity_review_required` und `binding_review_required` stehen jeweils auf 0. Die damalige Ausgabe empfahl für alle 32 Fälle eine neue Freigaberunde. Diese Empfehlung widerspricht dem seit 01.10. verbindlichen Bestandsschutz und darf nicht befolgt werden; die Korrektur ist am 03.10. lokal geprüft bereitgestellt. Der Lauf endete mit Rückgabecode 0 und Rollback der Nur-Lese-Transaktion. Bericht und Ausgangsnachweis liegen unter `../private/tenant-offer-approval-inventory-20260930-0605/`; SHA-256 des Berichts: `2a19b5db2190056a86df99e6d440f8d8eb2ba7645e5a09cd442502e9cd060d29`.
