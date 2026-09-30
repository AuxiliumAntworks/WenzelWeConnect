# Lead-Auswertung

Stand: 30.09.2026

## Aufruf und Berechnung

In der Leadübersicht öffnet **Auswertung** die Seite `/system/leads/statistics`. Von- und Bis-Datum sind frei wählbar; voreingestellt ist der aktuelle Monat bis heute nach Europe/Vienna. Das Bis-Datum zählt vollständig mit. Ungültige oder umgekehrte Zeiträume werden mit HTTP 422 und einer Meldung im Formular zurückgewiesen.

- Datumsbasis ist `start_at` (Terminbeginn), ersatzweise `created_at`. Wiedervorlagen und Verlaufseinträge erzeugen keine zusätzlichen Zählungen.
- Gezählt wird jeder sichtbare, einem vorhandenen Unternehmen zugeordnete Lead genau einmal, unabhängig von der Paginierung der Leadliste. Alle Status sind enthalten; gelöschte Leads sind ausgeschlossen.
- Die Seite zeigt Gesamtzahl, Anzahl und Anteil je Lead-Art sowie die Gesamtzahl und Arten je verantwortlichem Mitarbeiter (`responsible_user_id`). Es gelten die aktuell gespeicherten Zuordnungen und Arten, keine historische Rekonstruktion zum Stichtag.
- `source=offer_mail` erscheint als **Angebot gesendet**, getrennt von normalen Mails. Unbekannte ältere Arten bleiben in den Summen enthalten.
- Mitarbeiter werden nach Benutzer-ID getrennt gezählt, auch bei gleichen Namen oder inzwischen inaktiven Konten. Fehlende Verantwortliche erscheinen als **Nicht zugewiesen**; fehlende Benutzerstammdaten als **Mitarbeiter #ID**.

## Zugriff und Bereitstellung

Die neue GET-Route erfordert Anmeldung und `customers.view`. Sie entspricht der bestehenden Leadübersicht: im bisherigen Betriebsmodus deren Gesamtbestand; bei aktiviertem lokalem Mandanten-Lesemodus (`OfferReadMode`) ausschließlich der aktive, geprüfte Mandant und dieselben Zeilengrenzen aus `LeadReadFilter` wie `TenantLeadReader`. Damit gelten auch Kontakt-/Adressbindungen, Rechte auf verknüpfte Angebote und Ausschreibungen, Informationsrechte und entzogene Mitgliedschaften. Der Ansichtswechsel bleibt im Mandantenmodus gesperrt. Die Seite sendet `Cache-Control: no-store`.

Gemeinsam ausliefern: `app/Http/routes.php`, `app/Http/Controller/LeadStatisticsController.php`, `app/Services/LeadStatisticsService.php`, `app/Views/leads/statistics.php` und die Einstiegslinks in `app/Views/leads/index.php` sowie `app/Views/tenancy/leads.php`. Keine Migration, neue Konfiguration, externen Dienste oder geänderten CSS-/JS-Assets erforderlich. Der Frontcontroller wird nicht erweitert.

Die Darstellung verwendet den gemeinsamen Seitenkopf mit `page_back_action()`, `wc-filter-surface` mit dem kompakten Filterraster, eine kompakte `wc-card` für die Gesamtsumme sowie helle `wc-card`-Tabellenflächen mit angehängtem Tabellenkopf. Die Mitarbeiter-Auswertung steht unter der Lead-Art-Auswertung über die volle Inhaltsbreite. Ab 1200 px zeigt sie eine Zeile je Mitarbeiter, eine Spalte je Lead-Art, eine Gesamtspalte und eine Summenzeile. Fehlende Kombinationen erscheinen mit 0. Unter 1200 px wird je Mitarbeiter eine zweispaltige Tabelle mit Lead-Art, Anzahl und Gesamtsumme dargestellt. Die Lead-Art-Übersicht behält unter 960 px ihre kompakte Liste. Beschriftungen sind linksbündig, Zahlen samt Spaltenüberschriften rechtsbündig. Es werden ausschließlich vorhandene globale Komponenten und UIkit-Hilfsklassen verwendet, keine neuen Styles oder Assets.

## Verifikation

- `php tests/lead_statistics_test.php`: Datumsgrenzen, Validierung, mehr als eine Listenseite, Typen, abgeschlossene/gelöschte Leads, Mitarbeiter und Routenzugriff.
- `php tests/tenant_customer_leads_mariadb_test.php`: isolierte synthetische MariaDB; gleiche Anzahl wie Mandantenliste, fremder Mandant, Informationsrechte und widerrufene Mitgliedschaft.
- `node tests/lead_statistics_browser_test.js`: installiertes Chrome mit Playwright, 1440/800/390/320 px, lange Namen und Escaping, Leer-/Fehlerzustand, Mandantenparameter und Formularabsendung per Tastatur.
- Bestehende Leadlisten- und Routenregressionen, PHP-Syntax und Design-System-Audit bestanden. Desktop/Mobil anhand lokaler Screenshots visuell geprüft. Grafikcheck: 465 Bestandssignale, keines in der neuen View.

Lokal umgesetzt und mit synthetischen Daten geprüft. Keine produktive Bereitstellung oder vollständige Testsuite durchgeführt.

## 30.09.2026 – Formatierung nach Produktivprüfung

Die Produktivansicht wurde im Browser geprüft. Die Layoutkorrektur liegt lokal vor; auszuliefern ist nur `app/Views/leads/statistics.php`. Berechnung, Rechte und Datumsbasis bleiben erhalten. Lokale Browserprüfung mit synthetischen Daten bei 320/390/800/960/1200/1440 px; lange Namen, acht Mitarbeiter mit allen Arten, Leer-/Fehlerzustand, Mandantenhinweis und Tastaturabsendung einschließlich Mandantenparameter geprüft. Desktop und Mobil visuell kontrolliert, kein Seiten- oder Tabellenüberlauf. PHP-Syntax, Berechnungsregression und Design-System-Audit bestanden; Grafikcheck weiterhin 465 Bestandssignale. Die Browser-Testdatei und ihre Fixture wurden angepasst; in diesem Korrekturlauf erfolgte die Browserprüfung über den verbundenen Chrome. Keine Bereitstellung oder Prüfung der korrigierten Produktivseite durchgeführt.

## 30.09.2026 – Mitarbeiter als Kreuztabelle

Auf Nutzerwunsch ersetzen eigene Zahlenspalten die Badge-Aufschlüsselung. Die Gesamtsumme jeder Art und aller Leads steht in der Tabellenfußzeile. Alle Arten, einschließlich unbekannter Bestandsarten und Nullwerte, werden in identischer Reihenfolge dargestellt. Desktop und Mobil lokal mit synthetischen Daten bei 320/390/800/960/1200/1440 px geprüft; lange Namen, acht Mitarbeiter mit allen Arten, Zahlenzuordnung und Summen kontrolliert. Globale Tabellen-/Headerkomponenten bleiben erhalten; keine neuen Assets. Berechnungsregression, Syntax und Design-System-Audit bestanden; Grafikcheck unverändert 465 Bestandssignale. Browserregression an die Matrix angepasst. Noch nicht produktiv bereitgestellt; nur die Auswertungs-View ausliefern.

## 30.09.2026 – Unternehmen aus Tabellenwerten öffnen

Die Anzahlen in der Lead-Art-Auswertung und Mitarbeitertabelle sind Links nach `/system/leads/statistics/companies`. Eine Mitarbeiter-/Art-Zelle filtert nach dem gespeicherten Verantwortlichen und der gewählten Art; Mitarbeiter-Gesamtsummen zeigen alle Arten dieses Mitarbeiters, Art-Summen alle Mitarbeiter, die Gesamtsumme den gesamten Zeitraum. `employee=0` steht ausdrücklich für nicht zugewiesene Leads; ein fehlender Mitarbeiterparameter bedeutet alle Mitarbeiter. Auch Nullwerte öffnen die Detailseite mit Leerzustand.

Die Detailseite übernimmt `from`, `to`, den optionalen geprüften Mandanten sowie `employee` und `type`. Sie zeigt jedes Unternehmen genau einmal, alphabetisch nach Name und ID sortiert, mit Kundennummer, Anzahl passender Leads und letztem Lead-Datum. Gleichnamige Unternehmen bleiben durch ihre IDs getrennt. Es gibt keine Begrenzung auf die erste Listenseite. Die Anzahl der Unternehmen ist deshalb nicht mit der angeklickten Leadanzahl gleichzusetzen: vier Telefonate können beispielsweise zwei Unternehmen betreffen. **Details** und das globale Zeilenlink-Muster öffnen die vorhandene Unternehmensseite. **Zur Auswertung** im gemeinsamen Seitenkopf erhält den Zeitraum und Mandanten.

Leadanzahl und Unternehmensliste verwenden dieselbe Zeitraumvalidierung, Sichtbarkeitsgrenze und Art-Zuordnung; `offer_mail` bleibt getrennt von normalen Mails. Bestehende Datumsbasis und Berücksichtigung aller Status bleiben erhalten. Die Seite behauptet nicht, dass ein geplantes oder abgesagtes Ereignis tatsächlich stattgefunden hat. Mitarbeiter werden nur über sichtbare Leads bezeichnet; bei einer leeren Zelle kann der Name aus anderen sichtbaren Leads desselben Mitarbeiters im Zeitraum kommen, andernfalls bleibt die neutrale ID-Anzeige. Anmeldung, `customers.view`, `Cache-Control: no-store`, Mandantenprüfung und Sperre bei Ansichtswechsel gelten wie in der Auswertung.

Gemeinsam bereitstellen: `app/Http/routes.php`, `app/Http/Controller/LeadStatisticsController.php`, `app/Services/LeadStatisticsService.php`, `app/Views/leads/statistics.php` und die neue View `app/Views/leads/statistics-companies.php`. Keine Migration oder neuen Runtime-Assets. Die neue View nutzt gemeinsame Header-, Button-, Tabellen- und Zeilenlink-Komponenten; mobil wird die Unternehmenstabelle in beschriftete Datensätze aufgelöst.

Prüfung: PHP-/JS-Syntax, Datums-/Aggregations-/Unternehmensregression, Routenrechte und isolierte MariaDB-Mandantenregression bestanden. Gleiche Zell-/Detailsummen, getrennte gleichnamige Firmen, Datumsgrenzen, inaktive/nicht zugewiesene Mitarbeiter, historische Arten, Nullwerte, ungültige Filter und entzogene Rechte geprüft. Im verbundenen Chrome mit synthetischen Daten Klick auf Mitarbeiter/Art, Rücksprung mit Zeitraum/Mandant, Tastatur und Leerzustand geprüft; Matrix und Detailseite bei 320/390/800/960/1200/1440 px ohne Seiten- oder Tabellenüberlauf. Desktop/Mobil visuell kontrolliert. Design-System-Audit bestanden; Grafikcheck weiterhin 465 Bestandssignale. Keine vollständige Testsuite oder produktive Bereitstellung.

## 30.09.2026 – Ruhigere Formatierung der Lead-Auswertung

Die Live-Ansicht zeigte viele schwebende Zahlenbuttons, hohe Tabellenzeilen und unterschiedlich breite Datumsfelder. Die Auswertung verwendet nun flache, unterstrichene Zahlenlinks mit den vorhandenen UIkit-Link-/Abstandsklassen innerhalb der gemeinsamen `wc-table`. Nullwerte sind zurückhaltend dargestellt, Summen bleiben fett. Zahlenzellen verzichten auf doppelte Innenabstände; die Klickfläche bleibt bei den geprüften Breiten mindestens 44 × 44 px. Namen erhalten eine eigene Spaltenbreite. Datumsfelder verwenden gleich große Drittel des gemeinsamen `wc-form-grid`, Aktionen stehen auf Eingabehöhe. Keine neue CSS-Variante, keine Änderung globaler Styles oder fachlicher Abfragen.

Desktop und Mobil visuell mit synthetischen Daten geprüft; Browsermessungen bei 320/390/800/960/1200/1440 px ohne Seiten-/Tabellenüberlauf, einschließlich langer Namen und erreichbarer Zahlenlinks. Tastaturfokus und Aufruf der Unternehmensliste geprüft. PHP-Syntax, Lead-Regression, JS-Syntax und Design-System-Audit bestanden; Grafikcheck unverändert 465 Bestandssignale. Browserregression um Klickflächen/Schatten und gleich breite Datumsfelder ergänzt, in dieser Sitzung über den verbundenen Browser geprüft statt als eigenständiges Node-Skript ausgeführt. Keine vollständige Testsuite und keine produktive Abnahme der Änderung.

Bereitstellung: Für diese reine Formatierung `app/Views/leads/statistics.php` aktualisieren; vorhandene Drilldown-Implementierung vorausgesetzt. Keine Migration und kein Asset-Update. Lokal umgesetzt, nicht produktiv bereitgestellt.

