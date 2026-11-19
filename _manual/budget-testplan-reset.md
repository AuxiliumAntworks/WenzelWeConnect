# Budget: Testerfassung WIEN WEST 2027 zurücksetzen (Migration 510)

Nutzerauftrag 18.11.2026: Die Erfassung `/system/controlling/budget/department?id=1&year=2027` war eine Testeingabe und wird zurückgesetzt.
Entscheidung: Plan ganz löschen – die Abteilung steht danach wieder auf „Nicht begonnen“. Betrifft nur Mandant Wenzel (ein Datensatz), kein Code.

## Produktivstand vor der Migration (lesend geprüft 18.11.2026)

- `budget_plans` id 1: Mandant 1, Budget-Abteilung 1 „Strassenverkehre WIEN WEST“, Jahr 2027, Status `open` („In Bearbeitung“), angelegt 18.11.2026 13:08 von Benutzer 19.
- `budget_plan_lines`: 2 Testzeilen – Umsatz Inland Kunde „XYZ“ Jänner 100.000,00; Subfrächter Inland Jänner 90.000,00.
- Keine Notizen, keine Abschluss-/Wiedereröffnungsereignisse, keine Erinnerungen. Es ist der einzige Budgetplan im System.

## Migration

`_database/migrations/510_budget_reset_test_plan_wien_west_2027.sql` löscht die beiden Zeilen und den Plan – nur wenn der Plan noch exakt dem geprüften Teststand entspricht (offen, keine Ereignisse/Notizen, keine weiteren oder geänderten Werte). Andernfalls ändert sie nichts. Wiederholbar.

Produktiv **einzeln ausführen** (nicht `tools/migrate.php migrate`, siehe Register-Hinweis in `04-betrieb-und-backup.md`).

## Prüfungen (lokal)

- Isolierte MariaDB 10.11, Tabellen aus 506/509: Teststand → Plan 1 und Zeilen 1/2 gelöscht, anderer Plan unverändert; Wiederholung ohne Änderung.
- Schutzfälle ohne jede Änderung: zusätzlicher Monatswert, weitere Zeile, Notiz, Status abgeschlossen, Ereignis, geänderter Betrag.
- `MigrationRunner::splitStatements`: 4 Anweisungen.

## Sicherung

`../WeConnect-Sicherungen/20261118-budget-reset-testplan/` (Plan- und Zeilendaten als JSON, SHA256SUMS, LIESMICH mit Rücksicherungs-INSERTs).

## Kontrolle nach Ausführung

Budget-Übersicht 2027: „Strassenverkehre WIEN WEST“ zeigt „Nicht begonnen“; Erfassung ist leer. Lesend: `SELECT COUNT(*) FROM budget_plans WHERE department_id=1 AND year=2027` = 0.
