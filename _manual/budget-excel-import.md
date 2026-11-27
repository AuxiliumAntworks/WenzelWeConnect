# Budgetplanung – Excel-Import der Budgetvorlage

Nutzerauftrag 23.11.2026: „Import über Excel“ für `/system/controlling/budget`, Muster `_importbeispiele/VORLAGE Budget_2026_AL HU-RO-BG_AK.xlsx`.
Löst die frühere Festlegung „Eingabe von Hand (kein Import)“ vom 17.11.2026 ab.

## Entscheidungen (23.11.2026)

| Nr. | Frage | Entscheidung |
| --- | --- | --- |
| 1 | Bereichsnummer bearbeiten (1000 – Strassenverkehre WIEN WEST) | Erledigt: Die Nummer ist bereits unter Einstellungen → Budget → Budget-Abteilungen → „Bearbeiten“ (Feld „Bereichsnummer“) änderbar. Keine Änderung. |
| 2 | Ort | Auf der Erfassungsseite der Abteilung, für Abteilung und Jahr |
| 3 | Inhalt | Kundennamen und Monatswerte aus „… 03_Umsatzerlöse“, Subfrächter Inland/Drittland/EU aus „… 02_DetailBudget“; Minuszeichen der Aufwendungen umgekehrt; Platzhalter „Kunde:“ ohne Namen = leer |
| 4 | Vorhandene Werte | Vorschau mit Abweichungen, nach Bestätigung („Speichern“) wird alles überschrieben |
| 5 | Abweichende Nummer/Jahr | Keine Ablehnung (nur Hinweis) |
| 6 | Rechte | Wie Erfassen: zugeordnete Bearbeiter, `budget.manage`, Superadmin/Sysadmin |
| 7 | Mandanten | Alle Mandanten mit freigeschalteter Budgetplanung (gemeinsamer Code, generisch; aktiv derzeit nur Wenzel) |
| 8 | Notizen | Bleiben unverändert |

Ohne Rückfrage aus dem Bestand übernommen: abgeschlossene Budgets und Summen-Abteilungen erlauben keinen Import (wie Speichern).

## Ablauf

1. Bereich „Excel-Import“ (unter der Aktionsleiste, gemeinsamer Dateiwähler `Ui::filePicker`): Datei wählen → „Vorschau anzeigen“.
2. Die Erfassung zeigt die Werte der Datei (nicht gespeichert), darüber gelber Hinweis „Vorschau Excel-Import – noch nicht gespeichert“, Hinweise zur Datei und die Tabelle „Abweichungen zur gespeicherten Erfassung“ (Bereich, Position, geänderte Monate, Bisher/Neu Gesamt mit `wc-text--changed`). Bereiche mit Abweichungen sind aufgeklappt.
3. „Speichern“ übernimmt alle Werte (bestehende Revisionsprüfung: wurde das Budget inzwischen geändert, wird nichts überschrieben). „Final abschließen“ ist wie gewohnt möglich. „Import verwerfen“ lädt den gespeicherten Stand.

Lesen der Datei (`App\Services\BudgetExcelImport`):
- Blätter über die Endung des Namens („03_Umsatzerlöse“, „02_DetailBudget“); bei mehreren gleichnamigen Blättern das mit passender Bereichsnummer, sonst das erste (Hinweis).
- Monatsspalten über die Kopfzeile Jän … Dez; Zeilen über die Beschriftungen der Vorlage („Umsatzerlöse Inland“ … „restliche Kunden Inland“ usw.). Gelesen werden die in der Datei gespeicherten Zellwerte (keine Formelberechnung).
- Bis zu 10 Kundenzeilen je Bereich (leere Zeilen übersprungen); weitere Zeilen werden als Hinweis gemeldet und nicht übernommen.
- Hinweise: abweichende Bereichsnummer im Blattnamen, abweichendes Wirtschaftsjahr, Aufwendungen ohne Minuszeichen (werden negativ übernommen), Werte in nicht geführten Zeilen (z. B. CMR, Personal, Gemeinkosten).
- Fehler am Feld: keine Datei, nicht .xlsx, größer 10 MB, keine gültige Arbeitsmappe, Makros, fehlendes Blatt oder fehlende Zeile. Ungültige Zellwerte werden am betroffenen Monatsfeld rot markiert (mit Blatt und Zelle).

## Sicherheit / NIS2

- Rechteprüfung im Controller (`canEditDepartment`) und beim Speichern erneut in der Transaktion (bestehend). CSRF wie alle Formulare.
- Upload nur `.xlsx`, max. 10 MB, Zip-Prüfung (max. 2000 Einträge, 60 MB entpackt, keine Pfade mit `..`, keine Makros), XML ohne Netzwerkzugriff. Die Datei wird nicht gespeichert, nur der temporäre Upload gelesen.
- Protokoll: `budget.import.preview` (Datei, SHA-256, Anzahl abweichender Zeilen) und beim Speichern `budget.plan.saved` mit `import_file`.

## Prüfungen (lokal, 23.11.2026)

- `php tests/budget_excel_import_test.php [Vorlage]`: 27 Prüfungen grün (Leser, Vorzeichen, Hinweise, Fehler, Abweichungen, Original-Vorlage).
- `node tests/budget_excel_import_browser_test.cjs` gegen isolierte Webinstanz (synthetische Daten, Port 8096): grün. Geprüft: Pflichtfeld (roter Rand am sichtbaren Dateiwähler, Meldung, Fokus), Serverfehler am Feld, Vorschau (Status 200, nichts gespeichert, Werte, Hinweise, 7 Abweichungen, aufgeklappte Bereiche), Verwerfen, Konflikt (409, nichts überschrieben), Speichern (Werte ersetzt, Notiz unverändert, Protokoll), Mobil 390 px ohne horizontales Scrollen, Rücksprung im Kopf, Bearbeiter ja / fremde Abteilung 403, abgeschlossenes Budget ohne Import.
- Unverändert grün (Arbeitskopie = Ausgangsstand): `budget_planning_mariadb_test`, `budget_department_sums_mariadb_test`, `budget_help_document_mariadb_test`, `budget_newsletter_list_mariadb_test`, `tenant_route_policy_test`, `check-class-imports`, `php_runtime_policy_test`.
- Im Ausgangsstand bereits rot, durch dieses Paket unverändert: `monolith_growth_guard_test` (identische Ausgabe), `router_declarative_permissions_test` („GET /system/login/device-request must not be declared public“).
- Nachweise: `_manual/nachweise/budget-excel-import-20261123/`.

Nicht geprüft: Darstellung und Ablauf auf dem Produktivsystem (nach Upload zu prüfen), Dateien aus anderen Excel-Versionen als der Mustervorlage.

## Upload

Siehe `budget-excel-import-upload.json`. Keine Migration. Sicherung: `../WeConnect-Sicherungen/20261123-budget-excel-import/` (Serverstand per Hash = lokaler Stand).
