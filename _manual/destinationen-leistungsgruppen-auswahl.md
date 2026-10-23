# Destinationen: neue oder bestehende Leistungsgruppe

Stand 19.10.2026: isoliert umgesetzt und lokal geprüft; im normalen Projektordner zum Nutzerupload bereitgestellt. Nicht hochgeladen und noch nicht im Zielsystem abgenommen.

## Verhalten

Beim Hinzufügen von `route.destinations` erscheint eine Rückfrage, sobald ein aktiver Destinationen-Baustein im Angebot vorhanden ist:

- **In bestehende Leistungsgruppe einfügen:** zulässige Zielgruppe ausdrücklich wählen. Nutzerkorrektur 20.10.2026: keine automatische Zielgruppenerkennung mehr, auch nicht bei nur einer passenden Gruppe. Eine bereits ausdrücklich gewählte gültige Gruppe bleibt vorbelegt. Fehlende Auswahl wird direkt im Dialog markiert und fokussiert. Gruppenkennzeichen entsprechen der Bausteinübersicht. Umsetzung, Upload und offene Zielabnahme: [Leistungsgruppe als Pflichtauswahl](leistungsgruppe-pflichtauswahl.md).
- **Neue Leistungsgruppe:** Leistungsart und optional eigene Bezeichnung auswählen. Gruppe und neuer Destinationen-Baustein entstehen in derselben vorhandenen Transaktion mit gemeinsamem Ereignis. Vorhandene Gruppen, Texte, Preise und Bausteine bleiben erhalten.
- Abbrechen oder Escape speichert nichts. Der erste Destinationen-Baustein und andere Bausteinarten behalten den bisherigen Einfügeweg. Die Rückfrage betrifft die einzelne Bausteinauswahl, nicht das zusätzliche Laden einer vollständigen Vorlage.

Die Anzeige verwendet das bestehende UIkit-Dialogmuster sowie `wc-form-grid`/`wc-field`, bestehende Buttons und Gruppenkennzeichen. Keine neuen CSS-Regeln, keine Änderung des PDF-Layouts oder der Bausteinbearbeitung. Der Rücksprung bleibt einmalig im gemeinsamen Seitenkopf über `page_back_action()`.

## Bestand und Prüfungen

Angebot 669 am 19.10.2026 ausschließlich lesend aufgenommen: Destinationen in Stückgut/SG1, daneben Lagerlogistik/LL1; bestehende Bausteinauswahl mit Zielgruppe und separater Gruppenanlage. Keine produktiven Änderungen, Freigaben, PDF-Erzeugung oder Nachrichten ausgelöst. Drei betroffene Bestandsdateien vor Umsetzung und unmittelbar vor Bereitstellung mit strikter Hostschlüsselprüfung per SFTP gelesen: servergleich zum lokalen Ausgangsstand. Drei neue Laufzeitpfade serverseitig nicht vorhanden.

Arbeitskopie und Ausgangssicherung: `/private/tmp/weconnect-destination-choice-20261019/`. Tests ausschließlich mit synthetischen Daten in einer MariaDB 10.11 über lokalen Unix-Socket, ohne Netzwerklistener, Events oder Produktivkonfiguration.

Bestanden:

- `tests/offer_destination_group_choice_mariadb_test.php`: erster/weiterer Baustein, beide Entscheidungen, Speicherung/erneutes Lesen, Erhalt aller bisherigen Zeilen, deaktivierte Historie, Katalogvorgaben, ungültige Auswahl, aktive Sysadmins ohne Einzelgrant, normale Bearbeiter, gesperrte Konten, Rollenentzug, veraltete Revision, Bearbeitungssperre und vollständiger Rollback bei Auditfehler.
- `tests/tenant_offer_service_groups_mariadb_test.php` einschließlich neuer Fälle: neue/bestehende Gruppe, Mandantengrenzen, fremde Zielgruppe, entzogene Rechte und atomarer Rollback; vorhandene 14 Bestandsvergleiche und übrige Workflowregressionen bestanden. Für diesen lokalen Lauf wurde ausschließlich in der wegwerfbaren Testkopie der bereits geprüfte Socketpfad `-servicegroups` zusätzlich in der Testpfad-Allowlist zugelassen; dieser Harness-Eingriff gehört nicht zum Paket. Regulär verwendet der Test die vorhandene Instanz aus `tools/local-test/mariadb.sh`.
- `tests/offer_destination_group_choice_view_test.php`: fünf Darstellungszustände, ausgeblendete Rückfrage beim ersten Baustein/gesperrter Bearbeitung, Legacy-/Mandantenansicht, einmaliger Header-Rücksprung, Inhalts-Hash des Skripts und isolierte Wiederherstellung fehlgeschlagener Mandanteneingaben. Mit `GROUP_OVERVIEW_BASELINE_ROOT` blieb das übrige Übersichts-HTML nach Abzug des neuen Dialogs bytegleich.
- Browserprüfung über die isolierte Fixture: Desktop 1440 × 1000 und Mobil 390 × 844, bestehende/neue Gruppe, leere und lange Eingaben, Gruppenwechsel, mehrere Destinationengruppen mit Pflichtauswahl, Abbrechen/Escape und erneutes Öffnen. Neue Felder am Desktop nebeneinander mit identischer oberer Kante und 44 px Höhe, mobil untereinander; kein horizontaler Überlauf. Lange Gruppenbezeichnungen bleiben in der nativen Auswahl vollständig zugänglich. Synthetische POST-Ausgabe bestätigt Zielgruppe bzw. neue Leistung/Bezeichnung und Erhalt von CSRF, Revision und signiertem Mandantenkontext. Keine produktiven Schreibtests und kein physisches Mobilgerät.
- PHP-/JavaScript-Syntax aller 14 Paket-/Testdateien; Grafikrichtlinienprüfung ausgeführt (468 Bestandsrisikosignale, keine neue lokale CSS-Gestaltung). Nicht betroffene Ansichten und PDF-Layouts wurden nicht erneut visuell abgenommen.

## Performance und Sicherheit

Die Rückfrage nutzt die bereits geladenen Angebotszeilen und Katalogdaten. Keine zusätzlichen Datenbank- oder externen Aufrufe beim Öffnen, keine Abfragen je Baustein, keine neue Schemaprüfung. Erkennung linear zur Zahl der geladenen Bausteine; das Skript wird nur bei benötigter Rückfrage mit Inhalts-Hash eingebunden. Keine gemessene Beschleunigung behauptet. Neue Gruppen verwenden die vorhandenen Insert-/Zuordnungswege ohne erneutes Laden aller Zeilen zwischen Gruppe und Kind.

Bestehende Zugriffs-, Kontoaktivitäts-, Sysadmin-, Mandanten-, CSRF-, Signatur-, Revisions-, Sperr- und Katalogprüfungen bleiben wirksam. Wiederholtes Einfügen ohne ausdrückliche Entscheidung wird auch serverseitig abgewiesen. Vor dem Upload geöffnete Ladeformulare erhalten bei dieser Aktion einen Hinweis; nach normalem Neuladen steht die Rückfrage zur Verfügung. Andere Formulare werden nicht verändert oder automatisch erneut abgesendet.

NIS2 im betroffenen Umfang: sichere Änderung, unveränderte Zugriffskontrollen, atomare Protokollierung, Rollback und abgegrenzter Dateirückweg. Keine neue Abhängigkeit, Runtime-URL, Secret-Verarbeitung oder Änderung an MFA/Backups. Offizielle österreichische Grundlage am 19.10.2026 geprüft: [NISG 2026](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28, 32 und 51; Inkrafttreten/Übergang richten sich nach § 51. Die [EU-Richtlinie 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) bleibt Referenz; ihr erneuter Direktabruf wurde durch die Websiteprüfung verhindert. Eine konkrete rechtliche Einrichtungszuordnung wird durch dieses kleine Änderungspaket nicht festgestellt. Betriebliche Zuständigkeiten und Meldewege bleiben im [Sicherheits- und Notfallhandbuch](07-sicherheit-und-notfall.md#nis2-in-entwicklung-und-betrieb); keine Konformitätsbehauptung.

## Upload und offene Abnahme

Verbindlicher Umfang mit SHA-256: [destinationen-leistungsgruppen-auswahl-upload.json](destinationen-leistungsgruppen-auswahl-upload.json). Genau sechs Laufzeitdateien; Tests und Dokumentation sind gesondert aufgeführt. Keine Migration, Konfigurationsänderung oder Aktivierung eines Mandantenpfads.

Vor Upload aktuelle Serverdateien sichern und etwaige neue Änderungen abgleichen. Die drei neuen Dateien zuerst übertragen, anschließend `TenantOfferServiceGroupDraft.php` und `OfferServiceGroupService.php`, zuletzt `app/Views/offers/show.php`. Dateien vollständig und möglichst atomar ersetzen. Keine pauschale Synchronisierung paralleler Projektänderungen. Rückweg: nur die gesicherten Bestandsdateien zurücknehmen; neu gespeicherte Gruppen bleiben mit dem bisherigen Leistungsgruppenmodell kompatibel. Keine Datenbankrücksicherung.

Offen bis nach Nutzerupload: normalen Reload von Angebot 669, korrekt versioniertes neues Skript und initialisierte Rückfrage auf Desktop/Mobil lesend prüfen; Dialog wieder abbrechen. Fachliche Schreibabnahme nur mit konkret autorisiertem Testangebot. Bereitstellung ist keine produktive Abnahme.
