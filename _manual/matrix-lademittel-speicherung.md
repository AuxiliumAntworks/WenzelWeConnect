# Lademittelauswahl nach dem Speichern

12.10.2026: lokal geprüft, zum Nutzerupload vorbereitet. Kein Upload und keine produktive Änderung durchgeführt.

## Befund und begrenzte Korrektur

Im Abschnitt „Gewicht, Lademittel und Matrixdaten“ wurde der gespeicherte Lademittelcode beim Rendern nicht aus den Angebotsbausteindaten übernommen. Dadurch erschien nach der Auswahl „Gewicht in kg“ und dem Speichern erneut das ursprüngliche Lademittel der Tarifmatrix. Ein erneutes Speichern konnte die falsche Auswahl anschließend wieder übertragen. Die Angebotsdaten enthielten zunächst den richtig gespeicherten Wert.

`app/Views/offers/freight.php` übernimmt jetzt auch `freight_matrix_basis_pallet_type_code`, entsprechend dem bereits vorhandenen Verhalten für Name, Maße und Gewichte. Explizit leere Auswahl bleibt leer; historische Bausteine ohne diesen Schlüssel behalten den bisherigen Katalogvorschlag. Eine zusätzliche Zeile in der vorhandenen Datenzuordnung, keine Layout-, Asset-, Rechte-, Preis- oder PDF-Änderung.

Der Nutzer hat den betroffenen Vorgang ausdrücklich als Wechsel von „Europalette“ zu „Gewicht in kg“ bestätigt. Die numerischen Felder „Gewicht von kg / Gewicht bis kg“ wurden ergänzend mit 125,50 und 24000 kg geprüft: Bausteindaten, Matrixstand und erneut gerendertes Formular enthalten diese Werte bereits im Ausgangsstand korrekt.

## Nachweise

- Betroffene Live-Seite ausschließlich gelesen, vorhandener Rücksprung im gemeinsamen Kopf bestätigt. Produktive SFTP-Dateien stimmen mit dem lokalen Ausgangsstand überein. Kein Speichern oder Versand eines operativen Angebots. Eine ergänzende gezielte SELECT-Abfrage über phpMyAdmin lieferte wegen abgelaufener Plesk-Sitzung keine Daten; daraus wurde kein Datenbankbefund abgeleitet.
- `tests/offer_freight_basis_weight_mariadb_test.php`: synthetischer Angebotsbaustein in socketgebundener isolierter MariaDB; tatsächlicher Speicher-Service mit `AuditedPDO`, Matrixstand und Formularrendering. Regression scheitert vor der Korrektur an der zurückspringenden Lademittelauswahl, besteht danach. Zahlenwerte bleiben korrekt.
- `tests/offer_freight_basis_browser_test.js`: bei 1440/390 px gespeicherte Auswahl „Gewicht in kg“, explizit leere Auswahl und Katalogrückfall geprüft; Werte der beiden Gewichtsfelder, unveränderte übrige Formularübertragung, vorhandener Header-Rücksprung und keine JavaScript-Fehler. Gesamte Formularfläche vorher/nachher visuell verglichen; nur der korrekte Auswahlwert ändert sich. Das bestehende UIkit-/Header-Muster bleibt erhalten; keine neue Gestaltung. Die übrigen alten Raster-/Akkordeonmuster wurden nicht umgebaut.
- PHP-Syntaxprüfung der View und neuen Testdateien bestanden. Bildnachweise unter `_docs/pruefnachweise/matrix-lademittel-speicherung/`. Browser-Vergleich benötigt `BASIS_BASELINE_ROOT` mit der gesicherten Ausgangsview und ihren relativen Partial-/Asset-Pfaden; ohne diese Variable erfolgt die aktuelle Funktionsprüfung.

## Upload und Rückweg

Genau **eine Laufzeitdatei** gemäß `matrix-lademittel-speicherung-upload.json`: `app/Views/offers/freight.php`. Keine neue Migration, keine Asset-Version oder Aktivierung. Diese aktuelle gemeinsame View enthält weiterhin die vorher bereitgestellten Gewichtsmatrix-/Sperrigkeitsänderungen. Deren bereits dokumentierte Voraussetzungen bleiben bestehen.

Vor Upload die aktuelle Serverview sichern und mit dem Manifest-Ausgangshash vergleichen. Der Nutzer lädt selbst hoch. Danach normal neu laden und die tatsächlich angezeigte gespeicherte Lademittelauswahl prüfen. Produktive Schreibtests ausschließlich anhand eines ausdrücklich autorisierten Testfalls. Rückweg: gesicherte View wiederherstellen, keine Datenbank zurücksetzen; inzwischen erfolgte Änderungen berücksichtigen.

## Sicherheitsumfang / NIS2 und offene Punkte

Nur vorhandene Angebotsdaten werden in die bestehende escaped Auswahl übernommen. Zugriffsschutz, CSRF, Sysadmin-Prüfung, Mandanten-/Datensatzgrenzen, Logging und Speichertransaktionen unverändert. Keine neue Abhängigkeit, kein Secret und keine Schemaänderung. Sichere Wartung und Wiederherstellbarkeit im abgegrenzten Umfang durch reproduzierbare Regression und Ein-Datei-Rückweg belegt. Die im vorherigen Arbeitspaket am selben Tag geprüften offiziellen NIS2/NISG-Grundlagen und organisatorischen Zuständigkeiten aus `07-sicherheit-und-notfall.md` gelten weiter; keine Konformitätsaussage.

Offen: Nutzerupload und Zielsystemabnahme. Abschlusskriterium: aktuelle View im Zielsystem und korrekte gespeicherte Lademittelauswahl nach normalem Neuladen; autorisierter Speichern-/Wiederladen-Fall ohne Änderung der übrigen Matrixwerte.
