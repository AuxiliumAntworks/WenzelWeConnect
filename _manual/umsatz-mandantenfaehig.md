# Umsatzdaten mandantenfähig (19.11.2026)

Nutzerauftrag 19.11.2026: „Umsatzdaten mandantenfähig machen“. Gilt für alle Mandanten, generisch ohne mandantenspezifische Codezweige.

## Entscheidungen (19.11.2026)

- Mandant einer Buchung kommt aus der Quelle. Gesetzt wird er vom künftigen Translogica-Umsatzimport (TL-Firma → Mandant). Shipping.net liefert derzeit nur Wenzel-Umsätze (Entscheidung 19.11.2026). Einen Umsatzimport gibt es im aktuellen Codestand nicht.
- Mandantenfähig: das komplette Umsatzmodul `/system/revenue` (Übersicht, Buchungen, Buchungsdetail, Diagramme, Prüfung Datei) und die Umsatzvorschau auf der Kundenseite.
- Zuordnungen: Die Liste offener Buchungen gilt je Mandant. Die Pflege der Kundennummern (`customer_external_ids`) bleibt gemeinsam für alle Mandanten. Eine Zuordnung wirkt deshalb auf Buchungen aller Mandanten mit diesem Schlüssel.
- Rechte wie bei der Kundenvorschau: `revenue.view` bzw. `revenue.manage` plus Mandanten-Leserecht „Umsätze“ (Rolle oder persönliche Ausnahme). Ein aktiver globaler Sysadmin sieht alles. Es gibt keine automatische Rechtevergabe und keine Grundwerte für Rollen.
- „Umsätze“ ist ein eigener Fachbereich in den Mandantenfreigaben (Designfreigabe 19.11.2026). Voraussetzungen: Kundendaten freigeschaltet, Mandantenweg umgesetzt, Notschalter an, Rollen mit Umsatzrechten.
- Notschalter `TENANT_REVENUE_READS`, Standard aus.
- Bisheriger Weg bei eingeschaltetem Schalter ohne Freigabe: Der Bestandsmandant (Wenzel) sieht nur Buchungen mit seinem Mandanten. Andere Mandanten haben keinen Zugriff (403).

## Verhalten

| Zustand | Umsatzmodul und Kundenseite |
| --- | --- |
| `TENANT_REVENUE_READS` aus | wie bisher: alle Buchungen, nur `revenue.view`/`revenue.manage`; Kundenseite im Mandantenweg ohne Umsatz (wie bisher) |
| an, Bereich für aktuellen Mandanten freigeschaltet | nur Buchungen dieses Mandanten und nur mit Leserecht „Umsätze“; Sysadmin immer |
| an, nicht freigeschaltet, Bestandsmandant oder kein Arbeitsmandant | nur Buchungen des Bestandsmandanten |
| an, nicht freigeschaltet, anderer Mandant | kein Zugriff (403) |
| an, Migration 524 fehlt | kein Zugriff (sicherer Zustand) |

Buchungen ohne Mandant (`tenant_id` NULL) erscheinen bei eingeschaltetem Schalter nirgends.

## Technik

- `App\Tenancy\TenantRevenueAccess`: gemeinsame Regel. Der Filter wird in derselben SQL-Abfrage geprüft (`TenantScopeReadFilter`, Bereich `revenue`).
- `RevenueController`, `RevenuePageService`, `RevenueReportingService` (`tenant_scope`), `RevenueFileComparisonService`, `CustomerDetailSections` (bisheriger Weg), `TenantCustomerRevenue` (Mandantenweg).
- `TenantAreaReleases`: Bereich `revenue` „Umsätze“. `TenantAreaBoundary`: Präfix `/system/revenue`. Die Umsatzrouten in `routes.php` sind als `tenantReady` markiert.
- `TenantBaseSetup`: Die Grundausstattung neuer Mandanten legt den Bereich `revenue` deaktiviert an.
- Rechteverwaltung: Beschriftung „Umsätze“.
- `RevenueReportingService::isReady` verwendet jetzt `DatabaseSchema` statt `SHOW TABLES`.
- Migration `524_revenue_tenant_scope.sql`: `revenue_facts.tenant_id` mit FK und zwei Indizes, CHECK-Bedingungen der Freigabetabellen um `revenue` erweitert, Bereich `revenue` je Mandant deaktiviert. Additiv, wiederholbar.

## Aktivierung (nach Upload)

1. Migration 523 (falls noch nicht ausgeführt), dann Migration 524 jeweils **einzeln** ausführen, nicht `tools/migrate.php migrate`.
2. Dateien gemäß `_manual/umsatz-mandantenfaehig-upload.json` hochladen. Der Schalter ist aus, das Verhalten bleibt wie bisher.
3. Leserechte „Umsätze“ je Mandant und Rolle in der Rechteverwaltung vergeben.
4. `.env`: `TENANT_REVENUE_READS=1`. Ab hier sieht Wenzel nur Wenzel-Buchungen, und GlobalMind/WeCombi sind im Umsatzmodul gesperrt, bis der Bereich freigeschaltet ist.
5. Unter `/system/settings/tenant-releases` den Bereich „Umsätze“ je Mandant mit Begründung freischalten. Wenzel kann das erst, wenn die Kundendaten freigeschaltet sind.

Rückfall: `TENANT_REVENUE_READS=0`, danach gilt wieder das bisherige Verhalten. Sicherung: `../WeConnect-Sicherungen/20261119-umsatz-mandantenfaehig/`.

## Prüfungen (lokal, 19.11.2026)

- `tests/revenue_tenant_scope_mariadb_test.php` OK (53 Prüfungen): Migrationen 523/524 zweifach und 524 vor 523, Filter je Zustand, Rollen-, Ausnahme-, gesperrt- und Sysadmin-Fälle, Seiten, Dateiprüfung, Kundenseite, Freischalten/Sperren mit Protokoll.
- `tests/tenant_customer_revenue_mariadb_test.php`: an die neue Regel angepasst (Schalter und Freischaltung nötig), OK.
- `tests/revenue_tenant_scope_browser_test.cjs` OK auf Desktop 1440 und Mobil 390, auf einer eigenen synthetischen Instanz (Kopie der lokalen Testdatenbank, Testdomain `wc-umsatz.local.invalid`). Screenshots: `_manual/nachweise/umsatz-mandantenfaehig-20261119/`.
- Regression: 70 betroffene Bestandstests in Ausgangsstand und Arbeitskopie, mit leerer isolierter Datenbank. Ergebnis identisch (63 grün). Die 7 Fehlschläge bestehen schon im Ausgangsstand und haben keinen Umsatzbezug: customer_show_new_structure, monolith_completion, monolith_growth_guard, router_declarative_permissions, system_cron_key, tenant_area_releases_mariadb (bricht vor seinen Freigabeabläufen ab), tenant_start_values_registry_web.

## Offen

- Shipping.net (Nutzerentscheidung 19.11.2026): liefert derzeit nur Umsätze von Wenzel. Ein künftiger Shipping.net-Import setzt den Mandanten Wenzel als Einstellung je Quelle bzw. Importprofil, nicht fest im Code, damit später weitere Mandanten möglich sind. Einen Umsatzimport gibt es im aktuellen Codestand nicht.
- Der Eindeutigkeitsschlüssel `(source, external_revenue_id)` ist noch ohne Mandant. Er wird mit dem Translogica-Umsatzimport festgelegt.
- Nicht geprüft: Zielsystem nach Upload, echte Rollenbenutzer im Browser (abgedeckt durch den MariaDB-Test).
