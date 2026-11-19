# Hilfedokument Budgetplanung (18.11.2026)

Nutzerauftrag 18.11.2026: Für den Bereich `/system/controlling/budget` pflegt der Controller (Andreas Maurel) ein eigenes Hilfedokument selbst, mit Text und Bildern im Editor. Das Dokument erscheint in den Hilfeseiten.

## Entscheidungen (Nutzer, 18.11.2026)

| Frage | Entscheidung |
| --- | --- |
| Mandanten | je Mandant ein Dokument (generisch, Datenbank); produktiv ist die Budgetplanung nur für Mandant 1 (Wenzel) eingeschaltet |
| Bearbeiten | Recht `budget.manage` (inkl. Superadmin und aktiver globaler Sysadmin); Andreas Maurel ist Superadmin. Keine festen Benutzer-IDs |
| Editor | Jodit wie bei den News (Bild-/Screenshot-Upload, Einfügen, Ziehen, Variablenauswahl) |
| Variablen | `{budget.year}` Planjahr, `{budget.deadline}` Abgabetermin, `{budget.notify_email}` Verständigungsadresse, `{user.name}` Name des Lesers |
| Sichtbarkeit | für alle mit Budgetzugriff (budget.view, budget.manage, zugeordnete Bearbeiter), **unabhängig** vom globalen Hilfemodus (produktiv „nur Sysadmins“) |
| Umfang | ein Dokument für Übersicht, Abteilungserfassung und Budget-Einstellungen |
| Bearbeiten-Einstieg | beides: Link „Hilfe bearbeiten“ im Hilfeartikel und in der Hilfe-Schublade sowie Abschnitt „Hilfedokument“ in `/system/settings/budget`; eigene Bearbeitungsseite |
| Hilfe-Center | Budgetnutzer ohne Hilfefreigabe erhalten den Menüpunkt „Hilfe & Handbuch“ und sehen dort nur den Budgetartikel |
| Startinhalt | leer; bis zum ersten Speichern Hinweis „Für die Budgetplanung ist noch keine Hilfe hinterlegt.“ |

Ohne gesonderte Rückfrage aus bestehenden Bezeichnungen übernommen: Artikeltitel „Budgetplanung“ (Seitentitel des Moduls), Kategorie „Controlling“ (Hauptmenüpunkt seit 18.11.2026), Abschnitt in den Einstellungen nach „Budget-Abteilungen“.

## Bedienung

- Pflegen: Einstellungen → Budgetplanung → Abschnitt „Hilfedokument“ → „Hilfe bearbeiten“, oder im Hilfeartikel bzw. in der Hilfe-Schublade auf „Hilfe bearbeiten“. Seite `/system/controlling/budget/help/edit`; „Zurück“ führt dorthin zurück, woher man kam.
- Bilder: Bildsymbol in der Werkzeugleiste, Einfügen aus der Zwischenablage oder Ziehen. PNG, JPG, WebP bis 8 MB und 40 Megapixel, bis zu 30 Bilder je Dokument.
- Lesen: „?“ im Seitenkopf aller Budgetseiten öffnet die Schublade; „Vollständigen Artikel öffnen“ führt zu `/system/help/article?slug=controlling/budget`. Bilder lassen sich vergrößern.
- Gleichzeitige Bearbeitung: Hat jemand anderes inzwischen gespeichert, erscheint ein Hinweis, die eigenen Eingaben bleiben im Editor erhalten.
- Ein vollständig geleerter Text blendet wieder den Hinweis ein.

## Technik

- Migration `511_budget_help_document.sql` (additiv): `budget_help_documents` (ein Datensatz je Mandant, HTML, Revision) und `budget_help_images` (Bilder je Mandant). Kein Startdatensatz.
- Bilddateien: `storage/budget-help-images/<Mandant>/` (Verzeichnisse 0700, Dateien 0600, wird beim ersten Upload angelegt; nicht öffentlich ausgeliefert). Auslieferung nur über `/system/controlling/budget/help/image` mit Prüfung von Mandant, Budgetzugriff und SHA-256.
- `App\Help\BudgetHelpService` (Laden, Speichern, Bereinigen per Allowlist wie News, Variablen, Bilder), `App\Http\Controller\BudgetHelpController`, View `budget/help-edit.php`.
- Routen: `GET /system/controlling/budget/help/edit`, `POST …/help/save`, `POST …/help/image-upload` (alle `budget.manage`), `GET …/help/image` (Login, Prüfung im Service). In Fremdmandanten-Kontexten bleiben die Pfade wie das ganze Budgetmodul über `TenantAreaBoundary` gesperrt.
- Hilfesystem: `HelpService::canOpenCenter()` (Hilfefreigabe oder Budgetzugriff) für Menüpunkt, Hilfe-Center und Schublade; `HelpService::canShowContext()` zeigt das „?“ für reine Budgetnutzer nur auf Budgetseiten. `HelpController::context()` liefert auf Budgetseiten das Budgetdokument mit `edit_url` für Verwalter. Dateibasierte Artikel bleiben unverändert an den globalen Hilfemodus gebunden.
- `news-editor.js` liest optionale Datenattribute (`data-editor-upload-url`, `-upload-fields`, `-image-url`, `-image-attribute`, `-label`, `-placeholder`); ohne sie gelten die bisherigen News-Werte unverändert.
- Performance: Die Sichtbarkeitsprüfung je Seite nutzt das ohnehin für die Navigation berechnete `BudgetAccess::menuVisible()` (je Request zwischengespeichert) und zwei gecachte Tabellenprüfungen; das Dokument wird nur in Hilfe-Endpunkten geladen.

## NIS2 / Sicherheit

- Schreiben nur mit `budget.manage`; Konto, Recht und Mandantenfreischaltung werden in der Schreibtransaktion erneut geprüft (`BudgetAccess::recheck`). CSRF auf allen POSTs.
- HTML-Allowlist serverseitig (keine Skripte, Ereignis-Attribute, fremde Bildquellen, `javascript:`-Links); Bilder nur über eigene IDs des Mandanten und eigener Entwürfe.
- Bildprüfung per Inhaltstyp und Bildheader, Pfad- und Symlink-Schutz, SHA-256-Abgleich vor Auslieferung, `nosniff`, `no-store`.
- Protokoll: `audit_logs` Ereignis `budget.help_saved` (Revision, Bildanzahl, Zeichenzahl; kein Inhalt).
- Sicherung: Die Bildablage liegt unter `storage/` und ist damit Teil der bestehenden Dateisicherung; NIS2-Konformität ist damit nicht behauptet.

## Prüfungen (lokal, 18.11.2026)

- `tests/budget_help_document_mariadb_test.php` (isolierte MariaDB): Migration zweimal, Sichtbarkeit vor/nach Migration, Leser/Bearbeiter/ohne Recht/Sysadmin, Allowlist, Fremdbild, Revisionskonflikt, Doppelabsenden, Variablen, Bildfreigabe, manipulierte Datei, Fremdmandant, Leeren, gesperrtes Konto, Rollenentzug – bestanden.
- `tests/budget_help_browser_test.cjs` (isolierte Webkopie, Hilfemodus „nur Sysadmins“): Pflege aus den Einstellungen mit Bild-Upload, Speichern, Leser und zugeordneter Bearbeiter auf 1440 und 390 px, Schublade, Artikel, Bildvergrößerung, kein Bearbeiten-Link für Leser, 403 auf der Bearbeitungsseite, kein „?“ außerhalb des Budgetbereichs, kein horizontaler Überlauf; Regression News-Editor (Beschriftung, Upload an `/system/news/image-upload`) – bestanden.
- `tests/help_module_test.php`, `tests/budget_planning_mariadb_test.php`, `tests/news_content_test.php`, `tests/news_structure_test.php`, `tests/database_schema_request_cache_test.php`, `tests/tenant_route_policy_test.php`, `composer check` – bestanden.
- Unverändert rot wie im Ausgangsstand: `tests/monolith_growth_guard_test.php` („Status-/Sperrdienste …“), `tests/router_declarative_permissions_test.php` (`/system/login/device-request`). `tests/news_mariadb_test.php` nicht ausgeführt (benötigt eine nicht laufende separate MariaDB-Instanz, auch im Ausgangsstand).
- Nachweise: `_manual/nachweise/budget-hilfe-20261118/`.

## Bereitstellung

Bereitgestellt im Projektordner, **nicht hochgeladen, nicht ausgeführt, nicht produktiv abgenommen**. Upload laut `budget-hilfe-upload.json`. Migration 511 produktiv **einzeln** ausführen, nicht `tools/migrate.php migrate`. Ohne Migration bleibt alles wie bisher (Hilfedokument unsichtbar).

Sicherung der überschriebenen Dateien (Serverstand per Hash = lokaler Ausgangsstand): `../WeConnect-Sicherungen/20261118-budget-hilfe/`.

## Offene Punkte

- Produktive Abnahme nach Upload und Migration: Andreas Maurel legt den ersten Text an; Sichtprüfung durch einen Abteilungs-Bearbeiter.
