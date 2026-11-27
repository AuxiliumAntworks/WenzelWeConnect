# Budgetplanung (17.11.2026)

Nutzerauftrag 17.11.2026: Budgetplanung je Abteilung in WeConnect – Umsatzerlöse und Aufwendungen je Monat 1–12 mit errechneter Gesamtsumme, Gesamtsicht über alle Abteilungen, Unterpunkt unter „Umsätze“, eigene Berechtigung. Grundlage ist die Excel-Vorlage `VORLAGE Budget_2026_AL HU-RO-BG_AK.xlsx` (Ablage: `Kalkulation/Budget`).

## Entscheidungen (Nutzer, 17.11.2026)

| Thema | Entscheidung |
| --- | --- |
| Mandanten | Nur Wenzel. Technisch generisch: alle Daten mit `tenant_id`, Schalter `budget_settings.is_enabled` je Mandant; Migration 506 schaltet nur den Hauptmandanten mit Code `wenzel` ein. |
| Abteilungen | Eigene, pflegbare Budget-Abteilungen (Bereichsnummer, Bezeichnung, Abteilungs-/Bereichsleitung, eine Kostenstelle), unabhängig von den WeConnect-Abteilungen. |
| Umfang aus dem Excel | Blatt „02_DetailBudget“ und „03_Umsatzerlöse“: Umsatzerlöse Inland/Drittland/EU mit je bis zu 10 Kundenzeilen (Freitext) und „restliche Kunden“, Aufwendungen Subfrächter Inland/Drittland/EU. Nur DB 1. „CMR Versicherung / Timocom“ (5014) entfällt (Nutzerentscheidung 18.11.2026). |
| Entfallen | Personal (bestehend, Prämienrückstellung, neue MitarbeiterInnen), Gemeinkosten, DB 2/DB 3, Zielvorgabe DB %, Blätter Personal/Investitionen/Prämie. |
| Berechnung | Nutzerentscheidung 18.11.2026: Aufwendungen werden als positive Zahl erfasst und von den Umsatzerlösen abgezogen. DB 1 = Umsatzerlöse − Aufwendungen, Marge = DB 1 / Umsatzerlöse; Jahresmarge gewichtet (nicht Mittel der Monatsprozente). Darstellung (Nutzerentscheidung 25.11.2026): In Ergebnistabellen (Abteilung, Summenseite, Gesamtsicht, auch Live-Rechnung) und in der Spalte „Aufwendungen“ der Abteilungslisten werden Aufwendungen immer negativ und rot angezeigt; die Erfassung bleibt positiv. |
| Konten | Laut Blatt „Importdatei“, EU und Drittland richtig zugeordnet (Vorlage vertauscht): 4000 Inland, 4050 Drittland, 4200 EU, 5000/5002/5001 Subfrächter Inland/Drittland/EU; Buchungsart 1001. |
| Planungsjahr | Je Kalenderjahr. Kein Vorjahresvergleich (Nutzerentscheidung 18.11.2026: „Plan Vorjahr“ entfällt in Erfassung, Ergebnis, Übersicht und Gesamtsicht). Keine Übernahme von Startwerten. |
| Erfassung | Von Hand oder per Excel-Import der Budgetvorlage (seit 23.11.2026, Vorschau, übernommen erst mit „Speichern“, Details `budget-excel-import.md`). Speichern jederzeit; „Final abschließen“ per Button, danach keine Änderung mehr. |
| Abschluss | Je Abteilung und Jahr, durch zugeordnete Bearbeiter oder Verwalter; nur wenn alle drei Aufwandszeilen für alle zwölf Monate erfasst sind (0 erlaubt). Bestätigungsdialog. |
| Wiederöffnen | Nur `budget.manage` (inkl. Superadmin/Sysadmin), Begründung optional, protokolliert. |
| Rechte | `budget.view` (alle Abteilungen und Gesamtsicht lesen, exportieren), `budget.manage` (alles inkl. Einstellungen und Wiederöffnen). Rolle `admin` erhält beide per Migration. Superadmins dürfen alles. Bearbeiter werden manuell je Abteilung zugeordnet und brauchen kein Recht. |
| Navigation | Nutzerentscheidung 18.11.2026: eigener Hauptpunkt „Controlling“ mit den Unterpunkten „Budget“ (`/system/controlling/budget`) und „Umsätze“ (`/system/revenue`, bisher Direkteinstieg). Jeder sieht nur die Unterpunkte, für die er berechtigt ist; ohne beide entfällt der Hauptpunkt. Kein Budget-Reiter mehr im Umsatzbereich. Bearbeiter sehen nur ihre zugeordneten Abteilungen, keine Gesamtsicht und keine Zahlen anderer Abteilungen. Die bisherigen Adressen `/system/revenue/budget` und `…/department` leiten per GET weiter. |
| Verständigungen | Abschluss → Verständigungsadresse (Start: budgeting@wenzel-logistics.com); Wiedereröffnung → zugeordnete Bearbeiter; Erinnerungen → Bearbeiter offener Abteilungen, Kopie an die Verständigungsadresse (ohne Bearbeiter nur an diese). Versand über das Systempostfach des Mandanten (Mandanten-Mailtransport). |
| Erinnerungen | Abgabetermin je Planjahr; X Tage vorher (Start 14, 7, 1) und optional täglich nach Fristablauf (Start: ein). In den Einstellungen änderbar. |
| Export | „Importdatei“-Format (.xlsx): Kopfzeile Kostenstelle, Konto, Buchungsart, Notiz, Jän … Dez. Spalte „Notiz“ enthält wie in der Vorlage die Positionsbezeichnung; die Bereichsnotizen werden nicht exportiert (Nutzerentscheidung 18.11.2026). Vorzeichen (Nutzerentscheidung 25.11.2026): Erlöse positiv, Aufwendungen negativ – abweichend vom ×-1 der Excel-Vorlage; vor dem ersten Import mit der Buchhaltung abklären, ob das Importsystem das erwartet. Je Abteilung und gesamt (alle Abteilungen untereinander). |
| Bereiche | Nutzerentscheidung 18.11.2026: Umsatzerlöse Inland, Drittland, EU, Aufwendungen und Ergebnis sind einzeln zuklappbar (globale `wc-accordion`), beim Seitenaufruf alle zugeklappt (Folgeentscheidung 18.11.2026), kein gespeicherter Zustand. Bereiche mit Feldfehlern werden nach einer Server-Rückmeldung offen dargestellt; ein zugeklappter Bereich mit Fehler- oder Pflichtfeld öffnet sich beim Speichern/Abschließen automatisch. |
| Zeilenbeschriftung | Nutzerentscheidung 18.11.2026: Aufwandszeilen in Erfassung, Ergebnis und Gesamtsicht kurz („Subfrächter Inland/Drittland/EU“); die vollständige Bezeichnung („Aufwendungen für Subfrächter …“) steht als Tooltip (Maus, Tastaturfokus, Antippen; `uk-tooltip` mit `tabindex`, wie `OfferStatusRenderer`) und als zugänglicher Name. Der Export behält die vollständige Bezeichnung wie die Vorlage. |
| Zeilenhöhe | Ausdrücklich freigegebene Ausnahme (Nutzerentscheidung 18.11.2026) von „Klickflächen mindestens 44 px“ (`_docs/grafik-und-designregeln.md`): Eingabefelder der Budget-Tabellen auf dem Desktop mit `--wc-control-height-sm` (36 px), Zeilen ca. 41 px statt 52 px. Nur diese Tabellen, mobil weiterhin 44 px. Dazu: rechter Randabstand nach „Gesamt“, Zeilen-Hover einschließlich der fixierten Spalte „Kunde“/„Position“. |
| Schrift | Nutzervorgabe 18.11.2026: Erfassungstabellen auf dem Desktop mit kleinerer Schrift (`--wc-font-size-xs`), damit Beträge bis 99.999.999 (ohne Cent) bei 1440 px ohne Scrollen in die Monatsspalten passen (gemessen). |
| Spalten | Nutzervorgabe 18.11.2026: Die Spalten aller fünf Bereiche haben immer dieselbe Breite (Desktop, festes Tabellenlayout). Passt ein Betrag nicht, steigt die Mindestbreite für alle Monatsspalten bzw. die Gesamtspalte in allen Bereichen gemeinsam; keine Zahl wird abgeschnitten. Mobil weiterhin Karten je Zeile. |
| Notizen | Nutzerentscheidung 18.11.2026: keine Notiz je Zeile; je eine Notiz für Umsatzerlöse Inland, Drittland, EU und für Aufwendungen, mit Editor.js. Bewusste Ausnahme von der Textarea-Regel: keine Variablenauswahl (freier Text ohne Vorlagenzweck, Nutzerentscheidung). Ausgabe über `editorjs_html()` (bereinigt). Tabelle `budget_plan_notes` (Migration 509); die Spalte `budget_plan_lines.note` bleibt ungenutzt bestehen. |

## Bedienung

- `/system/controlling/budget` – Übersicht: Planjahr wählen, Budget-Abteilungen mit Status, Umsatz, Aufwand, DB 1, Marge; Gesamtsicht (nur `budget.view`/`budget.manage`); „Export alle Abteilungen“.
- `/system/controlling/budget/department?id=…&year=…` – Erfassung je Abteilung: Kundenzeilen und „restliche Kunden“ je Gebiet, Aufwendungen (positiv), Ergebnis mit DB 1 und Marge (Live-Summen), Notiz je Bereich (Editor.js), Speichern, Final abschließen, Export. Abgeschlossene Budgets sind schreibgeschützt; Verwalter sehen „Wieder öffnen“ und das Protokoll.
- `/system/settings/budget` (Einstellungen → Controlling → Budgetplanung, `budget.manage`) – Verständigungsadresse, Erinnerungstage, tägliche Erinnerung nach Frist, Planungsjahre mit Abgabetermin, Budget-Abteilungen mit Bearbeitern (Livesuche, mehrere).
- Beträge: deutsche Schreibweise (`1.234,56`, `-6.000`) oder `1234.56`; Fehler werden am Feld markiert, der Fokus springt auf das erste fehlerhafte Feld.

## Betrieb

- Migration `_database/migrations/506_budget_planning.sql` (additiv, wiederholbar). Danach ist die Budgetplanung für Wenzel sofort sichtbar (Rolle `admin`, Superadmin/Sysadmin).
- **Nicht** `php tools/migrate.php migrate` verwenden: Das produktive `schema_migrations` enthält nur wenige historische Einträge sowie `tender_workflow_01_schema.sql` aus `_database/staged/`. Der Runner bricht deshalb mit „Ausgeführte Migration fehlt im Repository: tender_workflow_01_schema.sql“ ab, ohne etwas zu ändern. Ohne diesen Abbruch würde er hunderte ältere Dateien als offen ansehen. 506 wird wie 355/505/507 einzeln ausgeführt (Inhalt der Datei).
- Produktiver Ist-Stand 18.11.2026 (lesend geprüft): alle 30 Paketdateien per SHA-256 identisch mit dem Projektordner (Upload 17.11.2026); die 8 Tabellen am 18.11.2026 10:25 angelegt, Spaltenstruktur 81/81 identisch mit der lokal geprüften Migration; `budget.view`/`budget.manage` der Rolle `admin` zugeordnet; `budget_settings` für Mandant 1 aktiv (budgeting@wenzel-logistics.com, 14,7,1, täglich nach Frist). 506 ist nicht in `schema_migrations` eingetragen (wie 505/507).
- Erinnerungen per Cron, täglich (empfohlen 07:30 Europe/Vienna), aus dem Projektverzeichnis:

```sh
/opt/plesk/php/8.5/bin/php tools/budget-reminders.php --preview
/opt/plesk/php/8.5/bin/php tools/budget-reminders.php --send
```

  `--preview` zeigt fällige Erinnerungen ohne Versand (optional `--date=YYYY-MM-DD`), `--tenant=ID` schränkt ein. `budget_reminder_deliveries` verhindert Doppelversand je Abteilung, Jahr und Zyklus (`before-14`, `after-2027-01-16`, …). Läuft der Cron an einem Tag nicht, entfällt die Erinnerung dieses Tages (kein Nachholen). Fehlgeschlagene Mails stehen mit Status `failed` im Versandprotokoll und im Mail-Log.
- Abschluss- und Wiederöffnungsmails werden nach dem Speichern synchron versendet; ein Versandfehler macht den Abschluss nicht rückgängig, sondern erscheint als Hinweis und im Protokoll („Mail nicht versendet“).
- Lokal (`APP_ENV=local`) ist externer Mailversand gesperrt.
- Weitere Mandanten: Schalter `budget_settings.is_enabled` wäre per Migration zu setzen; die bestehende Bereichsgrenze (`TenantAreaBoundary`) sperrt `/system/revenue` außerhalb des Hauptmandanten derzeit ohnehin.

### Budget-Abteilungen Wenzel (Migration 508, 18.11.2026)

Nutzerentscheidung 18.11.2026: Abteilungen laut Liste „WENZEL logistics GmbH“; Bereichsnummer = Kostenstelle, fortlaufend ab 1000 in Listenreihenfolge; Bearbeiter = Abteilungsleitung, Klaus Kurzmann = Benutzer 21; Anlage per Migration. 1000 „Strassenverkehre WIEN WEST“ war bereits in der Oberfläche angelegt (Bearbeiter Mucka, ohne Leitungsname) und bleibt unverändert. `508_budget_departments_wenzel.sql` legt 1001–1027 an (Leitung als Text wie in der Liste) und ordnet zu: Platzer (16) 1002–1005, Kurzmann (21) 1006–1011, Hofer (22) 1013, Pink (3) 1014–1024 – nur bei passendem Namen, aktivem Konto und aktiver Wenzel-Mitgliedschaft. Ohne Benutzerkonto, daher ohne Bearbeiter: 1001 (Ambrus), 1012 (Kos), 1025/1026 (Walaszek), 1027 (Stiller). Namen exakt wie in der Liste übernommen, auch „Strassenverkehre, UNGARN/…“ mit Komma; Korrekturen in den Einstellungen. Produktiv einzeln ausführen (nicht `tools/migrate.php migrate`). Lokal gegen die isolierte MariaDB dreimal geprüft (Bestandsabteilung unverändert, gesperrte/inaktive Konten nicht zugeordnet, Wiederholung ohne Änderung).

### Hilfedokument (18.11.2026)

Eigenes, vom Controller gepflegtes Hilfedokument (Text und Bilder) für alle Budgetseiten, sichtbar für alle mit Budgetzugriff: [budget-hilfe.md](budget-hilfe.md).

### Mail an Bearbeiter (18.11.2026)

Einladung der Budget-Benutzer per Newsletter-System. Dafür gibt es die dynamische Liste „Budget-Bearbeiter“ und die Variable `{budget_link}`. Verschickt wird aus dem Newsletter-Tool (`newsletters.manage`) oder über den Button „Mail an Bearbeiter“ in der Übersicht (`budget.manage`, eingeschränkter Editor). Migration 512. Details: [budget-mail-bearbeiter.md](budget-mail-bearbeiter.md).

### Hervorhebung „Meine Abteilung“ (18.11.2026)

In der Übersicht `/system/controlling/budget` sind Abteilungen, denen der angemeldete Benutzer in den Budget-Einstellungen als Bearbeiter zugeordnet ist (Erfassung oder Summe, nur aktive), hellblau mit Randakzent hinterlegt (globales Muster `wc-record-highlight`) und tragen das Badge „Meine Abteilung“. Subs, die man nur über eine Summe sieht, werden nicht hervorgehoben. Keine Zuordnung → keine Hervorhebung (auch nicht für Sysadmin/Verwalter).

### Summen-Abteilungen (Migration 514, 18.11.2026)

Eine Budget-Abteilung kann die Art „Summe“ haben (Einstellungen → Budget-Abteilung → „Art“). Eine Summe hat keine eigene Erfassung, keine Erinnerungen und keinen Export; die Kostenstelle ist optional. Erfassungs-Abteilungen werden ihr über „Gehört zu Summe“ zugeordnet (eine Ebene, keine Summe in Summe). Übersicht: Summenzeile an ihrer Sortierposition mit Status „x von y final abgeschlossen“, Sub-Abteilungen eingerückt darunter. Einstellungsliste „Budget-Abteilungen“ (25.11.2026): ebenfalls Summenzeile hinterlegt, Sub-Abteilungen eingerückt direkt darunter (auch inaktive), ohne Hinweis „Gehört zu …“. Summenseite (lesend, Aufbau wie die Erfassung): Umsatzerlöse je Sub-Abteilung, Aufwendungen je Position summiert, Ergebnis, Liste der Sub-Abteilungen. Gesamtsicht: keine eigenen Zeilen je Summe (Nutzerentscheidung 18.11.2026), die Subs sind in der Gesamttabelle enthalten; jede Abteilung zählt einmal. Inaktive Sub-Abteilungen zählen nicht; bei inaktiver Summe stehen ihre Subs wieder einzeln. Bearbeiter einer Summe sehen Summe und Sub-Abteilungen lesend, bearbeiten aber nur eigene Abteilungen. Eine Abteilung mit erfasstem Budget kann keine Summe werden; eine Summe mit zugeordneten Subs kann nicht zurück zur Erfassung. Ohne ausgeführte Migration 514 bleibt alles wie bisher (Felder ausgeblendet). Details: [budget-summen.md](budget-summen.md).

## Technik

| Teil | Datei |
| --- | --- |
| Positionen, Konten | `app/Services/BudgetPositionCatalog.php` |
| Berechnung, Eingabeprüfung | `app/Services/BudgetPlanCalculator.php` |
| Zugriff (Rechte, Zuordnung, Mandant, Prüfung in der Transaktion) | `app/Services/BudgetAccess.php` |
| Speichern, Abschluss, Wiederöffnen, Übersicht | `app/Services/BudgetPlanService.php` |
| Einstellungen, Jahre, Abteilungen | `app/Services/BudgetSettingsService.php` |
| Mails, Erinnerungen, Export | `BudgetNotificationService.php`, `BudgetReminderWorker.php`, `BudgetExportService.php`, `tools/budget-reminders.php` |
| Controller, Views, Assets | `app/Http/Controller/BudgetController.php`, `app/Views/budget/*.php` (Summenseite `sum.php`), `app/Views/BudgetRenderer.php`, `public/assets/admin/budget-planning.{css,js}` |
| Navigation | `RevenueRenderer::moduleNav`, `NavigationCatalog` (Hauptpunkt „Umsätze“), `SettingsNavigationCatalog` (Gruppe „Controlling“) |

Schreibzugriffe prüfen innerhalb der Transaktion erneut: aktives Konto, Mandantenschalter, Recht bzw. Zuordnung (gesperrte Konten und entzogene Zuordnungen wirken sofort), Revision (gleichzeitige Bearbeitung → Hinweis „inzwischen geändert“, Eingaben bleiben sichtbar). Protokoll: `audit_logs` (`budget.*`), `budget_plan_events`.

Datenbankzugriffe: Übersicht und Erfassung laden Pläne und Zeilen je Seite in zwei Abfragen (aktuelles Jahr und Vorjahr gemeinsam), keine Abfragen je Zeile; Speichern schreibt die Zeilen in einer Mehrzeilen-Anweisung. Der Erinnerungsworker fragt je Planjahr die offenen Abteilungen und je Abteilung die Empfänger ab (täglicher Lauf, kleine Mengen).

## NIS2 / Sicherheit

Zugriffsschutz serverseitig je Route und Aktion (keine reine Menüsteuerung), Mandantentrennung über `tenant_id` in allen Abfragen, CSRF auf allen Formularen, Protokollierung von Speichern/Abschluss/Wiederöffnen/Einstellungen/Export, Formelinjektion im Export ausgeschlossen (Text immer als Textzelle). Keine neuen Secrets oder externen Dienste.

## Prüfungen (lokal, 17.11.2026)

- `php tests/budget_planning_mariadb_test.php` – Migration zweimal, Rechte (Sysadmin ohne Grant, Admin, Leser, Bearbeiter, ohne Recht, gesperrtes Konto, entzogene Zuordnung, Mandantenschalter), fremder Mandant, Eingabeformate, Summen/Marge, Speichern/Revision/Konflikt, unvollständiger und vollständiger Abschluss, Schreibschutz auch für Sysadmin, Wiederöffnen, Vorjahr, Gesamtsicht, Export (Vorzeichen, Konten, xlsx-Aufbau), Mails, Erinnerungen (Vorschau, einmaliger Versand, abgeschlossene Abteilungen, nach Frist, abgeschaltet).
- `node tests/budget_planning_browser_test.cjs` (isolierte Webinstanz, synthetische Daten) – Einstellungen inkl. Pflichtfeldmarkierung und Bearbeiter-Livesuche, Erfassung mit Live-Summen, Feldfehler/Fokus, Speichern/Neuladen, Abschluss mit fehlenden Monaten, Abschluss, Wiederöffnen, Export, Rollen (Bearbeiter ohne Umsatzrecht, Leser), 1440 und 390 px ohne horizontalen Seitenüberlauf, Rücksprung im Seitenkopf.
- `php tests/revenue_navigation_renderer_test.php`, `settings_tenant_navigation_test.php`, `tenant_route_policy_test.php`, `database_schema_request_cache_test.php`, `composer check` grün. `monolith_growth_guard_test.php` und `router_declarative_permissions_test.php` sind bereits im Ausgangsstand rot; Fehlerliste vor/nach identisch (je 11 bekannte Fehler).

## Offene Punkte

- Desktop-Erfassung (18.11.2026 erledigt): ohne Notiz- und Vorjahresspalte passen 12 Monate + Gesamt bei 1440 px ohne Scrollen (gemessen, auch mit Cent-Beträgen). Bei langen Beträgen werden die Spalten in allen Bereichen gemeinsam breiter, damit keine Ziffer verdeckt wird; bei Millionenbeträgen (gemessen ca. 360–390 px) bzw. unter ca. 1440 px Breite (1280 px: 90 px) scrollen die Tabellen innerhalb der Fläche, Bezeichnungsspalte bleibt fixiert.
- Hochgeladen und Migration 506 ausgeführt (Ist-Stand 18.11.2026, siehe Betrieb). Offen: Planjahr/Abteilungen anlegen, Cronjob, produktive Abnahme im Browser; Abschluss-/Erinnerungsmail produktiv noch nicht versendet.
- Bereinigung des Migrationsregisters (fehlende Einträge, `tender_workflow_01_schema.sql`) ist ein eigener, offener Deployment-Abgleich (siehe `04-betrieb-und-backup.md`).
