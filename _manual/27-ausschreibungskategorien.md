# Ausschreibungskategorien

## Fortschrittsanzeige

Ein als Abschluss konfigurierter Status zeigt stets 100 % Fortschritt; standardmäßig gilt dies für „Fertig“, „Abgegeben“, „Gewonnen“, „Verloren“ und „Abgebrochen“. Die Anzeige beschreibt den abgeschlossenen Bearbeitungsablauf, nicht die Erfolgsquote. Fehlende Dokumente oder noch offene Preisanfragen senken diesen Wert nicht und werden dadurch auch nicht automatisch geändert oder geschlossen. Eigene Stati folgen der Einstellung „Abschlussstatus“ in der Statusverwaltung. Bei Rückkehr zu einem offenen Status wird wieder anhand von Basisdaten, Dokumenten, vorhandenen und erledigten Preisanfragen gerechnet (je 20 Prozentpunkte, maximal 80 %). Die Korrektur gilt beim nächsten Seitenaufruf auch für bestehende Ausschreibungen; keine Datenmigration erforderlich. Regression: `php tests/tender_progress_test.php` und `php tests/tender_progress_test.php configured`.

Im Formular zum Anlegen und Bearbeiten einer Ausschreibung stehen „Jahresausschreibungen“, „Projektausschreibungen“, „Spot-Ausschreibung“ und „Ohne Kategorie“ zur Auswahl. Pro Ausschreibung wird genau eine Kategorie gespeichert. Die Basisdaten und die Ausschreibungsübersicht zeigen die Zuordnung. In der Liste steht die Kategorie ohne Präfix direkt unter dem Titel. Der Filter „Kategorie“ bietet alle Kategorien, Jahres-, Projekt-, Spot- und nicht zugeordnete Ausschreibungen; er wirkt gemeinsam mit Suche und Status und bleibt bei Seitenwechsel erhalten. Die erste Listenspalte „Nummer“ zeigt die bestehende Ausschreibungs-ID mit Link zu den Details. Es wird kein neuer Nummernkreis angelegt. Bestehende Datensätze bleiben ohne Kategorie; es erfolgt keine automatische Ableitung aus Titel oder Laufzeit. Die Auswahl kann später geändert oder entfernt werden.

## Auswertung und Excel

Die Ampelkennzeichnungen **Kritisch**, **Demnächst**, **Im Zeitplan** und **Abgeschlossen** in der Ausschreibungsübersicht sind anklickbare Filter. Erneuter Klick auf den aktiven Filter oder „Alle“ hebt den Ampelfilter auf. Suche, Kategorie und weitere Filter bleiben kombinierbar; Trefferzahl und Seitennavigation berücksichtigen die Auswahl im gesamten Bestand. „Abgeschlossen“ umfasst die als final konfigurierten Status und schaltet bei bisheriger Standard-Statusauswahl auf alle Status um, damit auch gewonnene Ausschreibungen erscheinen. Explizite Statusfilter bleiben erhalten. Keine zusätzliche Migration erforderlich. Regression: `php tests/tender_signal_filter_test.php` und `tests/tender_list_browser_test.js`.

Unter `/admin/tenders/analysis` ergänzt die Kategorieauswahl die bestehenden Filter für Zeitraum, Datumsgrundlage (Erstellung oder Abgabefrist) und Kunden/Kundenbetreuer. Sie gilt für Statusübersicht, Monatswerte, Kundenwerte, Kategorieübersicht und Excel-Downloads. Fehlende Datumswerte werden weiterhin außerhalb der Zeitraumzahlen ausgewiesen, nun ebenfalls innerhalb der gewählten Kategorie.

Die Kategorieübersicht zeigt Anzahl und aktuelle Statuswerte sowie die Erfolgsquote `gewonnen / (gewonnen + verloren)`. Ohne Entscheidungen wird „–“ ausgegeben. „Ohne Kategorie“ bleibt sichtbar, sodass die Kategorien mit der Gesamtzahl übereinstimmen. Die abschließende Kundentabelle zeigt die Anzahl je Kategorie. Ausschreibungen werden nicht zu Angebotszahlen addiert; von der Angebotsstatistik führt ein Link zur Ausschreibungsauswertung, sofern die nötigen Rechte bestehen.

Excel-Downloads:

- `/admin/tenders/analysis/kategorien.xlsx`: Kategorie, Gesamt, alle Statuswerte und Erfolgsquote.
- `/admin/tenders/analysis/kunden.xlsx`: Kunde, PLZ, Ort, Gesamt und Kategorieanzahlen mit Summenformeln.

Beide Downloads übernehmen sämtliche Filter. PLZ und Ort stammen aus dem aktuellen Kundenstamm; fehlende Werte bleiben leer. PLZ und Freitext sind Textzellen, führende Nullen bleiben erhalten. Es gelten `tenders.view` und `tenders.analytics`, auch bei direkten Downloadaufrufen. Ungültige Filter liefern HTTP 422. XLSX verwendet den gemeinsamen `TabularXlsxExportService` mit ZipArchive, privaten Downloadheadern und bereinigten temporären Dateien.

## Deployment

Vor dem Einsatz die Migration `332_tender_categories.sql` mit dem regulären Migration Runner ausführen. Sie ergänzt `tenders.category_code` als nullable VARCHAR(30); bestehende Werte bleiben NULL. Die mitgelieferten Kategorien verwenden die stabilen Schlüssel `annual`, `project` und `spot`. Zusätzliche Kategorien erhalten automatisch einen stabilen Schlüssel. Keine neue Rolle oder externe Abhängigkeit.

Zusammen ausliefern: Migration, `TenderCategoryService`, `TenderWriteService`, `TenderCategoryExportService`, `TabularXlsxExportService`, aktualisierte Tender-/Analysecontroller, Schema für neue Tabellen, Renderer, Analyseviews und deklarative Downloadrouten. Der Schreibablauf wurde aus dem Tendercontroller in einen Service ausgelagert; die Kategorie wird vor dem Schreiben serverseitig geprüft. Bestehende Status-, Ansprechpartner- und Zugangsdatenbehandlung bleibt erhalten. Bei einem Code-Rollback kann die zusätzliche nullable Spalte bestehen bleiben; keine Datenspalte löschen.

## Regression

`php tests/tender_category_write_test.php` prüft Anlegen, Bearbeiten, Entfernen, alte Formulare ohne Kategorie, Formularvorbelegung und Zurückweisung ungültiger Werte ohne Datenänderung.

`php tests/tender_categories_test.php` prüft Aggregation, Filterkombinationen, nicht zugeordnete Datensätze, Erfolgsquoten, XLSX-Inhalte, PLZ, Zugriffsschutz und Dateibereinigung. Der bestehende `commercial_status_analysis_browser_test.js` prüft Kategorieauswahl, Exportlinks und Darstellung bei Desktop- und Mobilbreite.

## Fehler beim Speichern

Fehlt `tenders.category_code`, brechen Anlegen und Bearbeiten vor jeder Datenänderung mit einem Formularhinweis auf Migration 332 und HTTP 422 ab. Eingaben bleiben im Formular erhalten. Migration 332 über den regulären Runner ausführen und anschließend erneut speichern. Dieser Fall ist mit `php tests/tender_category_write_test.php missing-schema` und `php tests/tender_edit_error_test.php` geprüft. Ein Bearbeitungsaufruf ohne gültige ID liefert 400 mit einem Link zur Übersicht, ein nicht mehr vorhandener Datensatz 404. Andere Datenbank-/Serverfehler bleiben echte Fehler und werden nicht als fehlende Migration umgedeutet.

„Spot-Ausschreibung“ verwendet die bestehende Kategoriespalte aus Migration 332; dafür ist keine weitere Migration nötig. Nicht mit Tagespreisofferten in der getrennten Angebotsauswertung gleichzusetzen.

## Kategorien in den Einstellungen

Unter **Einstellungen → Ausschreibungskategorien** (`/admin/settings/tender-categories`) können Kategorien angelegt, umbenannt, sortiert und aktiviert/deaktiviert werden. Die Seite ist auch im Einstellungsmenü verlinkt. Niedrigere Sortierwerte erscheinen zuerst. „Ohne Kategorie“ ist eine feste Auffangkategorie und kein veränderbarer Katalogeintrag.

Vor Nutzung Migration **333_tender_category_catalog.sql** über den regulären Runner nach Migration 332 ausführen. Sie erstellt `tender_categories` und übernimmt die drei Standardkategorien mit ihren bisherigen Codes. Vorhandene Angebots-/Ausschreibungszuordnungen werden nicht umgeschrieben. Bis zur Migration bleiben die drei Standardkategorien als Lesefallback verfügbar; die Verwaltungsformulare sind gesperrt und weisen auf die fehlende Migration hin. Ein POST ohne Migration wird mit 422 abgelehnt.

Alle Formulare, Listenfilter, Kennzahlen und Excel-Dateien lesen denselben Katalog. Umbenennung wirkt auch auf historische Auswertungen. Deaktivierte Kategorien werden nicht für neue Zuordnungen angeboten; eine vorhandene inaktive Zuordnung darf beibehalten werden. Filter und Auswertungen berücksichtigen inaktive Kategorien weiterhin unter ihrer Bezeichnung. Es gibt bewusst keine Löschaktion, damit Zuordnungen erhalten bleiben. Neue Kategorien benötigen keine weitere Migration.

GET verlangt `tenders.view` und `offers.templates`, POST zusätzlich `tenders.edit` und einen gültigen CSRF-Token – analog zur bestehenden Statusverwaltung. Serverseitig werden Bezeichnung (1–160 Zeichen, keine doppelte Bezeichnung), Sortierung (0–10000), Aktivierung und stabile Schlüssel geprüft. Fehlermeldungen erhalten Formulareingaben.

Gemeinsam deployen: Migration 333, `TenderCategoryService`, `TenderCategorySettingsController`, Einstellungsview, Routen, Einstellungen-/Navigationslinks sowie aktualisierte Formular-, Listen-, Analyse- und Exportverwendung. Regression: `php tests/tender_category_settings_test.php`, bestehende Schreib-/Kategorie-/Listenregressionen und `commercial_status_analysis_browser_test.js`. Lokale Tests verwenden SQLite; Migration im produktiven MySQL/MariaDB-System über den bestehenden Runner ausführen.

## Umsatzpotenzial und Abschlusswahrscheinlichkeit

Seit 22.09.2026 steht wie bei Angeboten eine interne Umsatzplanung zur Verfügung: erwarteter Umsatz in EUR, Zeitraum **pro Jahr / pro Monat / pro Woche / einmalig** und Abschlusswahrscheinlichkeit **10 / 25 / 50 / 75 / 100 %** oder „Nicht angegeben“. Beträge dürfen leer sein; eine leere Wahrscheinlichkeit bleibt unbestimmt. Deutsches Zahlenformat wird unterstützt. Übersicht und Detail zeigen dieselbe kompakte Darstellung wie Angebote, beispielsweise „€ 300T pro Jahr | 25%“, ohne Fettschrift.

Berechtigte erfassen die Werte beim Anlegen/Bearbeiten oder über „Umsatzplanung bearbeiten“ in der Detailansicht. Der separate Weg `/admin/tenders/sales-potential?id=…` funktioniert unabhängig vom Ausschreibungsstatus, auch bei gewonnenen oder abgeschlossenen Ausschreibungen. Er verändert weder Status noch Fristen, Portalzugänge, Dokumente oder Preise. Allgemeine Formulare ohne Planungsfelder lassen bestehende Werte bestehen. Fehlende Rechte blenden Felder und Werte aus und verhindern direkte Zugriffe. Es gibt keine Ausgabe dieser internen Einschätzungen an öffentliche Preisanfragen oder Kundenportale.

Erforderlich sind `tenders.view` und `tenders.sales_potential`, zum Bearbeiten zusätzlich `tenders.edit`. Migration 339 ergänzt das Planungsrecht für die Rolle `sales_external` sowie eine separat zuweisbare Rolle **Ausschreibungs-Umsatzplanung** (`tender_sales_potential`). Diese Zusatzrolle allein gewährt keinen Zugriff auf Ausschreibungen. Der globale Ablauf bleibt im Mandantenpilot gesperrt. Die separate Speicherung wird als `tender.sales_potential.saved` protokolliert; Anlage und allgemeine Bearbeitung nutzen weiterhin die Ausschreibungsaktivitäten.

Die Übersicht enthält keinen Löschen-Button mehr. Der Bleistift rechts öffnet die Ausschreibungsdetailansicht; die bestehende Löschfunktion in der Detailansicht bleibt berechtigungsgebunden. Die Bezeichnungsspalte wurde zugunsten der übrigen Informationen schmäler gestaltet.

## Kompakte Kategorienverwaltung (23.09.2026)

Unter `/system/settings/tender-categories` stehen bestehende Kategorien in einer gemeinsamen, direkt bearbeitbaren Übersicht. Jede Zeile speichert ausschließlich ihre eigene Kategorie; aktive und inaktive Einträge werden gezählt. Auf kleinen Bildschirmen werden die beschrifteten Felder untereinander dargestellt. Die Neuanlage hat einen getrennten Abschnitt. Rechte, Sortierlogik und Behandlung inaktiver Kategorien bleiben unverändert.

Bereitstellung: aktualisierte View `app/Views/settings/tender-categories.php`; keine neue Migration oder Assets. Regression: `php tests/tender_category_settings_test.php` und `node tests/tender_category_settings_browser_test.js` (Playwright).

## Abschlussstatus und Dashboard

Unter Einstellungen → Ausschreibungsstati kann je Status „Abgeschlossen“ gesetzt oder entfernt werden. „Heute dran“ berücksichtigt diese Einstellung auch für eigene Statuswerte wie „Nicht angeboten“ und blendet abgeschlossene Ausschreibungen aus. Die Einstellung „Aktiv“ ist davon unabhängig. Die Änderung gilt nach Neuladen; bestehende Statusdefinitionen werden nicht automatisch geändert.
