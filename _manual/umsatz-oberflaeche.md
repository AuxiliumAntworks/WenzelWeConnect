# Umsatzmodul: Filter, Reiter, Livesuche in Buchungen (20.11.2026)

Status: lokal geprüft, im Projektordner bereitgestellt; nicht hochgeladen, nicht produktiv abgenommen. Alle Mandanten (Nutzerentscheidung).

## Aufträge und Entscheidungen
1. „Korrigieren“ (Screenshot Übersicht mit gewähltem Unternehmen): Felder oben ausrichten, Beschriftungshöhe wie Livesuche-Kennzeichnung (Muster `.wc-form-grid--pickers`), Firmenfeld ab 960 px über zwei Spalten. Kontrollkästchen der Buchungsfilter auf Höhe der Eingabefelder. Spaltenmindestbreite bleibt 170 px (sonst abgeschnittene Auswahltexte); bei schmaleren Ansichten rückt ein Feld in die nächste Zeile.
2. Reiter „Zuordnungen“, „Prüfung Datei“, „Budgetplanung“ nur aus der Reiterleiste entfernt; Seiten bleiben über vorhandene Links erreichbar.
3. Buchungen: Livesuche (gemeinsame company-picker-Komponente) ganz vorne, danach „Auswertungsebene“ wie in der Übersicht; Reiter „Buchungen“ übernimmt Unternehmen/Konzern, Zeitraum (als Von/Bis) und Quelle.
4. Externe IDs (Adressnummer, externe Umsatz-ID) nur noch in den Buchungsdetails; Spalte heißt „Quelle“.

## Dateien
`wc-design-system.css` (Abschnitt Umsatzfilter), `RevenueRenderer.php` (Reiter, gemeinsame Felder `customerField`/`scopeField`), `revenue/overview.php`, `revenue/bookings.php`, `RevenuePageService.php` (Name der Auswahl), Test `revenue_navigation_renderer_test.php`. `RevenueRenderer.php` enthält auch den offenen Stand der Budget-Pakete (Reiter Budgetplanung entfernt).

## Prüfungen
Renderer-/Modultests grün. Browser lokal mit synthetischen Daten: Beschriftungen und Eingabeoberkanten je Zeile gleich (1440, 1180, 1024, 390 px), keine Überlappung, kein horizontaler Scroll, keine JS-Fehler; Übernahme Übersicht → Buchungen (Unternehmen und Konzern), neue Auswahl und Filtern in Buchungen. Nachweise `nachweise/umsatz-oberflaeche-20261120/`. Zielsystem nicht geprüft.

Sicherung: `../WeConnect-Sicherungen/20261120-umsatz-oberflaeche/`.
