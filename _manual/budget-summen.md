# Budget: Summen-Abteilungen mit Sub-Abteilungen (18.11.2026)

Nutzerauftrag 18.11.2026: „Summenbaustein mit Sub-Budgetabteilungen“.

## Entscheidungen (Nutzer, 18.11.2026)

- Summen-Abteilung = Budget-Abteilung der Art „Summe“, ohne eigene Erfassung; zeigt die Summe ihrer Sub-Abteilungen.
- Eine Ebene (keine Summe in Summe); eine Sub-Abteilung gehört zu höchstens einer Summe.
- Pflege in den Budget-Einstellungen mit `budget.manage`: Feld „Art“ (Erfassung/Summe) und bei Erfassungs-Abteilungen „Gehört zu Summe“. Keine Startdaten; Summen legt der Nutzer selbst an.
- Anzeige: Übersicht (Summenzeile, Subs eingerückt darunter), eigene Ergebnisseite. Gesamtsicht ohne eigene Zeilen je Summe (Änderung 18.11.2026: „Summen sind in der Gesamttabelle“). Nicht im Export.
- Sichtbarkeit: `budget.view`/`budget.manage` alles; zugeordnete Bearbeiter einer Summe sehen die Summe und ihre Sub-Abteilungen lesend (keine Bearbeitung der Subs).
- Summenseite im Aufbau der Erfassung: Umsatzerlöse Inland/Drittland/EU je Sub-Abteilung eine Zeile + Summe, Aufwendungen je Position summiert, Ergebnis, darunter Sub-Abteilungen mit Status.
- Mandantenumfang: Budgetplanung ist nur für Wenzel freigeschaltet (Schalter je Mandant, Entscheidung 17.11.2026); der Code ist generisch.

## Verhalten im Detail

- Status der Summe: „x von y final abgeschlossen“ (grün, wenn alle abgeschlossen), ohne Subs „Keine Sub-Abteilungen“.
- Summen erhalten keine Erinnerungen; Speichern/Abschluss auf eine Summe wird serverseitig abgewiesen.
- Inaktive Sub-Abteilungen zählen nicht zur Summe. Ist die Summe inaktiv, stehen ihre Subs wieder einzeln in der Übersicht und ihre Bearbeiter erhalten keinen Einblick.
- Gesamtsicht: Gesamtsumme zählt nur Erfassungs-Abteilungen (jede einmal); keine zusätzlichen Zeilen je Summe (Nutzerentscheidung 18.11.2026, zunächst eingebaute Zeilen „DB 1 &lt;Summe&gt;“ wieder entfernt).
- Schutz beim Artwechsel: eine Abteilung mit erfasstem Budget (irgendein Jahr) kann keine Summe werden; eine Summe mit zugeordneten Sub-Abteilungen kann nicht zur Erfassung werden. Kostenstelle bei Summen optional.
- Kompatibilität: Ohne Migration 514 blendet der Code die neuen Felder aus und verhält sich wie bisher (`BudgetAccess::sumsReady()` über `DatabaseSchema`).
- Nicht geändert: Newsletter-Liste „Budget-Bearbeiter“ enthält wie bisher alle zugeordneten Bearbeiter aktiver Budget-Abteilungen, damit auch Bearbeiter von Summen.

## Dateien

| Datei | Änderung |
| --- | --- |
| `_database/migrations/514_budget_department_sums.sql` | neu: Spalten `kind`, `parent_id`, Index, Fremdschlüssel, Check |
| `app/Services/BudgetAccess.php` | `sumsReady()`, `visibleDepartments()` (Subs zugeordneter Summen), `canViewDepartment()` |
| `app/Services/BudgetPlanService.php` | Übersicht mit Summen/Subs, `loadSum()`, Speichersperre für Summen |
| `app/Services/BudgetSettingsService.php` | Art/Zuordnung speichern und prüfen |
| `app/Services/BudgetReminderWorker.php` | keine Erinnerungen an Summen |
| `app/Http/Controller/BudgetController.php` | sichtbare Abteilungen, Summenseite, Export ohne Summen |
| `app/Views/BudgetRenderer.php` | Summenstatus |
| `app/Views/budget/overview.php`, `settings.php`, `sum.php` (neu) | Darstellung |
| `public/assets/admin/budget-planning.css`, `.js` | Einrückung, Summenzeile, Umschalten Art im Formular |
| `tests/budget_department_sums_mariadb_test.php`, `tests/budget_department_sums_browser_test.cjs` | neu |

## Prüfungen (lokal, 18.11.2026, isolierte Arbeitskopie)

- `php tests/budget_department_sums_mariadb_test.php` grün: Verhalten ohne Migration, Migration zweimal, Pflichtfelder/Zuordnung (nur Summe, nur eigener Mandant, nicht sich selbst), Speichersperre, Reihenfolge/Einrückung/Summenwerte, Gesamtsumme ohne Doppelzählung, Summenseite, Rechte (Summen-Bearbeiter, Sub-Bearbeiterin, Sysadmin ohne Zuordnung, gesperrtes Konto), inaktive Sub/Summe, Artwechsel, Audit, Erinnerungen.
- Bestehende Tests `budget_planning_mariadb_test.php`, `budget_help_document_mariadb_test.php`, `budget_newsletter_list_mariadb_test.php`, `budget_planning_browser_test.cjs` grün.
- `node tests/budget_department_sums_browser_test.cjs` (Webinstanz 8091, synthetische Daten) grün: Formular (Kostenstelle optional, Zuordnung gesperrt, Feldpaare fluchten), Übersicht (Reihenfolge, Einrückung Desktop/Mobil, Status, Werte), Gesamtsicht ohne Summenzeilen, Summenseite lesend mit 5 Bereichen, Export (Summe → 404), Rechte, 1440 und 390 px ohne horizontalen Überlauf, Rücksprung im Seitenkopf. Screenshots visuell geprüft.
- `monolith_growth_guard_test.php`, `router_declarative_permissions_test.php`, `tenant_route_policy_test.php` sind im Ausgangsstand und nach der Änderung identisch rot (vorbestehend, keine Routenänderung).

## Upload und Aktivierung

Siehe `budget-summen-upload.json`. Dateien hochladen, dann Migration 514 **einzeln** ausführen (nicht `tools/migrate.php migrate`). Reihenfolge beliebig, da der Code ohne Migration wie bisher läuft. Produktive Abnahme im Browser steht aus.
