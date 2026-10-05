# Ausschreibungs-Papierkorb

Stand: 05.10.2026. Nutzerauftrag: „Ausschreibung löschen“ auf der Detailübersicht, vorerst nur für Sysadmins; ausdrücklich als Papierkorb. Lokal vorbereitet, noch nicht hochgeladen oder produktiv abgenommen.

## Bedienung und Rechte

Auf der Ausschreibungsübersicht (Schritt 1, etwa `/system/tenders/show?id=137&tenant=1`) steht nach „PDF“ der rote Button **Ausschreibung löschen**. Nach Bestätigung wird der Vorgang in den Papierkorb des gewählten Mandanten verschoben. Die Ausschreibungsübersicht bietet aktiven globalen Sysadmins den Zugang **Papierkorb**; dort nach Ausschreibung oder Kunde suchen und **Wiederherstellen** wählen.

Anzeige, direkter Aufruf und beide Schreibaktionen prüfen die aktive globale Sysadminrolle. Mitgliedschaft und Einzelgrants sind nicht erforderlich; Superadmin allein genügt nicht. Rollenansicht/Impersonation erlaubt die Aktion nicht. Beim Schreiben wird die gemeinsame Live-Prüfung `SysadminAccess` innerhalb der Transaktion wiederholt. Technische Mandanten-/Modulfreigaben, Anmeldung, CSRF und signierte Akteurs-, Mandanten-, Datensatz- und Versionsbezüge bleiben erforderlich.

## Daten und laufende Abläufe

- Kein physisches Löschen und keine automatische Leerung. Ausschreibung, Status, Dokumente, Notizen, Anfragen, Freigaben, Abgaben, Archive und Dateibytes bleiben erhalten. Verschieben und Wiederherstellen werden mit tatsächlichem Akteur atomar im Aktivitätsprotokoll erfasst.
- Papierkorbeinträge fehlen in aktiven Listen, Kundenzuordnungen, Suche/Anheftungen und Ausschreibungs-Posteingängen. Direkte Fachzugriffe, Dokumentzugriffe, Kundenlinks und neue Ausschreibungserinnerungen sind währenddessen gesperrt. Kundenportal-Login-Erinnerungen gehören zum eigenständigen Portal und bleiben unverändert.
- Wiederherstellen setzt den bisherigen fachlichen Zustand wieder frei. Noch gültige Kundenlinks und fällige Erinnerungen werden nach ihren unveränderten Bestandsregeln wieder verfügbar; es wird beim Wiederherstellen keine Mail ausgelöst. Bereits versendete Nachrichten werden nicht zurückgerufen.
- Laufender oder ungeklärter Paket-/Übersichtsversand und gerade versendete Erinnerungen verhindern das Verschieben. Laufende ältere HTTP-Aktionen und das Verschieben werden pro Ausschreibung über eine Datenbank-Verbindungssperre nacheinander ausgeführt; bei Belegung gibt es einen Konflikthinweis.
- Alte Formulare des verschobenen Vorgangs werden durch eine eigene Papierkorbversion ungültig, auch nach Wiederherstellung. Unberührte Vorgänge behalten ihre Versionsbezüge. Freigabe-Inhaltsprüfsummen schließen diese reine Sichtbarkeitsversion aus: Freigaben und historische Pakete bleiben unverändert prüfbar.
- Historische Kundenrunden bleiben nummeriert und als „Papierkorb“ ohne Öffnen-Link erkennbar. Eine aktive Folgerunde bleibt bedienbar, auch wenn ihre erste Runde im Papierkorb liegt. Ist die neueste Runde im Papierkorb, muss sie vor einer weiteren Folgerunde wiederhergestellt werden.

## Upload und Aktivierung

Der konkrete Umfang und die SHA-256-Werte stehen in `ausschreibungs-papierkorb-upload.json` im Projektstamm. Ausschließlich `upload_files` gemeinsam bereitstellen; Tests und Dokumentation sind getrennt als `verification_files`/`documentation_files` aufgeführt. Keine `.env`, keine Zugangsdaten, keine Testdatenbank oder Vorschau hochladen. Parallele Angebots- und Dokumentänderungen sind nicht Teil dieses Laufzeitpakets und bleiben im Projekt erhalten.

1. Aktuelle betroffene Serverdateien privat sichern und unmittelbar vor dem Upload mit den Ausgangshashes im Manifest vergleichen. Bei Abweichungen zusammenführen. Am 05.10.2026 wurden alle betroffenen bestehenden PHP-Dateien lesend bytegleich mit der Projekt-Ausgangsbasis bestätigt.
2. Neue Klassen/Views zuerst bereitstellen, dann die abhängigen Bestandsdateien und zuletzt `app/Http/routes.php`. Jede Datei vollständig außerhalb ihres aktiven Pfads übertragen, PHP-Syntax prüfen und atomar ersetzen. Keine Teilübertragung aktiver PHP-Dateien. Der additive Schemawechsel erfolgt erst nach dem vollständigen Codepaket; bis dahin ist die Papierkorbfunktion nicht sichtbar und bestehende Vorgänge bleiben unverändert erreichbar.
3. Migration `_database/migrations/378_tender_trash.sql` hochladen. Zuerst `php tools/migrate.php status` und `php tools/migrate.php migrate --dry-run` prüfen. `php tools/migrate.php migrate` führt **alle** offenen Migrationen aus: nur ausführen, wenn ausschließlich die beabsichtigte Migration 378 offen ist oder weitere offene Migrationen bereits separat freigegeben sind. Nicht pauschal baselinen.
4. Migration 378 erstellt ausschließlich die neue InnoDB-Tabelle `tenant_tender_trash` mit Primärschlüssel und Mandanten-/Löschzeitindex. Sie ist wiederholbar, kopiert keine Bestandsdaten und verändert keine bestehenden Tabellen. Keine zusätzliche Umgebungseinstellung, keine Berechtigungsgrants und kein neuer Cronjob erforderlich. Keine CSS-/JS-Änderung; vorhandene Assetversionierung bleibt erhalten.
5. Nach normalem Neuladen die tatsächlich ausgelieferte Detailübersicht und den Papierkorb auf Desktop/Mobil sowie mit Sysadmin und normalem Benutzer prüfen. Anzeige allein gilt nicht als Schreibabnahme. Einen ausdrücklich freigegebenen synthetischen Testvorgang über die Oberfläche verschieben/wiederherstellen, erneut laden und Sichtbarkeit, Daten-/Dokumenterhalt, alte Links und Rollenentzug prüfen. Ausschreibung 137 wurde hierfür nicht verändert.

Keine allgemeine Schreibsperre, keine erzwungene Abmeldung und kein Datenbank-Restore als Einführungsweg. Die neue Tabelle selbst ist klein; produktive Laufzeit/Sperrzeit der Migration ist noch nicht gemessen.

## Rückweg

Vor erster Nutzung kann das gesicherte, mit parallelen Änderungen zusammengeführte Dateipaket wiederhergestellt werden. Die unbenutzte additive Tabelle darf bestehen bleiben.

Sobald Papierkorbeinträge existieren, **keinen alten Programmstand ohne Papierkorbfilter aktivieren und die Tabelle nicht entfernen**: Sonst würden verborgene Vorgänge und Kundenlinks wieder sichtbar. Bei Problemen zunächst nur die neue Schaltfläche/Route zurücknehmen, die Sichtbarkeitsfilter und Daten erhalten und die konkrete Ursache beheben. Gewünschte Wiederherstellungen über die normale Sysadminaktion vornehmen. Kein Zurückspielen einer alten Datenbank und kein pauschales Zurücksetzen der Papierkorbeinträge; zwischenzeitliche Daten und Auditbelege erhalten.

## Prüfungen und offene Abnahme

- Isolierte Arbeitskopie und frische lokale MariaDB 10.11, nur Unix-Socket, Ereignisplaner ausgeschaltet, ausschließlich synthetische Daten. Keine produktive Löschung, keine produktiven Mails, Freigaben oder Statuswechsel.
- `tests/tenant_tender_trash_mariadb_test.php`: Migration wiederholen, Daten-/Nachweiserhalt, Listen und direkte Zugriffe, Kundenlinks, Reminder, falscher Mandant, Sysadmin ohne Mitgliedschaft/Grants, normaler Benutzer, Superadmin, Kontosperre/Rollenentzug, veraltete Formulare, Versandkonflikte, Audit-Rollback, technische Freigaben, Kundenrunden und konkurrierende Altaktion.
- `tests/tender_delete_controller_test.php`, `tests/tender_trash_routes_test.php`, `tests/tender_trash_view_test.php`: Löschen und Wiederherstellen, signierter Kontext, POST/CSRF, falscher Mandant/Akteur/Datensatz, abgelaufene Signatur, Rollenansicht/Impersonation, explizite Routen und Sichtbarkeit.
- Vollständige Ausschreibungsregression `tests/tenant_customer_tenders_mariadb_test.php`, einschließlich `tests/support/tenant_tender_trash_approval_cases.php`, mit `php -d output_buffering=16777216`: ausstehende Freigabe nach Wiederherstellung entscheidbar, freigegebene Paketdateien und gespeicherte Prüfsummen unverändert. Der CLI-Puffer ist für die vorhandenen HTTP-Headertests erforderlich.
- PHP-Syntax, Klassenimporte und Design-System-Audit; Detailnavigation sowie Status-/Metadaten-Controller. Grafikcheck: 467 bestehende Hinweise. Zwei getrennte Bestandsprüfungen scheitern auch im unveränderten Projekt: `tender_specific_portal_controller_test.php` (Testdouble ohne `originalsAvailable`) und `router_declarative_permissions_test.php` (Angebotsfreigabe-Rechteannahme). Diese unabhängigen Altfehler wurden nicht verändert.
- Bestehende Produktivübersicht und erreichbarer alter Freigabeweg lesend aufgenommen. Lokale Detailübersicht und Papierkorb mit gemeinsamen `Ui::button`, Seitenkopf/`page_back_action`, Pagination und `wc-table--responsive` visuell auf Desktop und 390 px geprüft, einschließlich langer Texte und leerem Papierkorb; kein horizontaler Überlauf. Keine Änderung an bestehenden acht Arbeitsschritten oder globalen Assets.
- **Offen:** Nutzerupload, Migration 378 und Prüfung der tatsächlich ausgelieferten Oberfläche einschließlich eines konkret freigegebenen synthetischen Wiederherstellungsfalls. Abschlusskriterium: vollständiges Manifest auf dem Server, Migration registriert, Rechte-/Daten-/Darstellungsprüfung im Zielsystem bestanden. Die lokale Prüfung ersetzt diese Abnahme nicht.

Reproduktion in einer markierten privaten Testinstanz:

```sh
WECONNECT_TRASH_TEST_RUNTIME=/private/tmp/weconnect-test/db WECONNECT_TRASH_TEST_USER=root php tests/tenant_tender_trash_mariadb_test.php
WECONNECT_TEST_MARIADB_RUNTIME=/private/tmp/weconnect-test/db WECONNECT_TEST_MARIADB_USER=root php -d output_buffering=16777216 tests/tenant_customer_tenders_mariadb_test.php
```

Die Tests prüfen Eigentümer, Instanzmarkierung, tatsächliches Datenverzeichnis und deaktivierten Netzwerkzugriff; sie legen zufällig benannte Testdatenbanken an und entfernen ausschließlich diese. Keine Produktionsverbindung verwenden.
