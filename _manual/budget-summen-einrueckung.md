# Budget-Einstellungen: Sub-Abteilungen eingerückt unter ihrer Summe (25.11.2026)

**Auftrag:** Einrückung der Kostenstellen in Summenbereichen auf `/system/settings/budget` (Abschnitt „Budget-Abteilungen“).

**Entscheidungen (Nutzer, 25.11.2026):** Darstellung wie die Budgetübersicht. Sub-Abteilungen stehen direkt unter ihrer Summe und sind eingerückt, die Summenzeile ist hinterlegt. Der Hinweis „Gehört zu …“ entfällt bei eingerückten Zeilen. Gilt für alle Mandanten.

## Umsetzung
- `BudgetSettingsService::listOrder()` legt die Listenreihenfolge fest. Grundlage ist die bisherige Reihenfolge (aktive zuerst, Sortierung, Nummer). Jede Sub-Abteilung folgt direkt ihrer Summe, auch eine inaktive Sub unter einer aktiven Summe. Zuordnungen zu einer Nicht-Summe oder einer fehlenden Abteilung bleiben oben, mit „Gehört zu …“.
- `BudgetController::settings()` übergibt `departmentList`. Der Editor und die Auswahl „Gehört zu Summe“ verwenden weiter `departments`.
- View `budget/settings.php`: Tabelle `wc-budget-tree`, Zeilenklassen `is-sum-department` und `is-sub-department`.
- `budget-planning.css`: dieselbe Hinterlegung und Einrückung wie in der Übersicht. Desktop: Einzug der ersten Zelle (Zellabstand + `--wc-space-5`). Mobil: Karte um `--wc-space-5` eingerückt, die Breite ist um denselben Wert reduziert. Damit gibt es keinen Überlauf.

## Prüfung
- `php tests/budget_settings_list_order_test.php` ist grün (Reihenfolge, Grenzfälle, View-Ausgabe).
- Die echte View wurde mit synthetischen Daten und den echten Stylesheets gerendert, mit Screenshots bei 1440 und 390 px und Positionsmessung. Sub-Text 24 px eingerückt, mobile Sub-Karte schließt bündig am Container (365 px). Kein horizontaler Seitenüberlauf. Nachweise liegen in `nachweise/budget-summen-einrueckung-20261125/`.
- Nicht ausgeführt: `tests/budget_department_sums_browser_test.cjs` (Erwartung angepasst), weil die isolierte Webinstanz nicht verfügbar war. Ebenfalls nicht geprüft: der Produktivstand nach dem Upload.

## Hinweis außerhalb des Auftrags
In der Budgetübersicht (`.wc-budget-list`) ist die mobile Sub-Karte ebenfalls `width: 100%` mit zusätzlichem `margin-left` und ragt dadurch rechts um 24 px in den Tabellencontainer. Das wurde nicht geändert und ist gesondert abzustimmen.

## Upload
Manifest `budget-summen-einrueckung-upload.json`. Keine Migration. Sicherung: `../WeConnect-Sicherungen/20261125-budget-summen-einrueckung/`.
