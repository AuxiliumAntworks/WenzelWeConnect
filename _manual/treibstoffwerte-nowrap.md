# Treibstoffwerte ohne Zeilenumbruch – 16.10.2026

Status: isoliert lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Kein Upload und keine produktive Abnahme.

## Änderung und Upload

Einzige Laufzeitdatei: `app/Views/DashboardReferenceRenderer.php`. In der Dashboard-Treibstofftabelle bleiben Stichtag und alle fünf Preiswerte einschließlich EUR zusammen. Bestehende UIkit-Klasse `uk-text-nowrap` direkt am Datum bzw. an einem umschließenden Text-Span; keine neuen Styles, Assets, Abhängigkeiten oder Änderungen am Zahlenformat. Überschriften, Aktionen, Rechtsausrichtung, mobile Karten und vorhandene Begrenzung auf den aktuellen mobilen Eintrag erhalten. Die separate Detailseite wurde nicht verändert.

Vor Upload die Serverdatei sichern, anschließend ausschließlich diese PHP-Datei übertragen. Keine Migration, Einstellung oder Aktivierung nötig. Keine CSS-/JS-Änderung, daher keine neue Asset-Version erforderlich. Normal neu laden und die tatsächlich ausgelieferte Dashboard-Tabelle auf Desktop und Mobil prüfen. Rückweg: gesicherte PHP-Datei wiederherstellen; keine Datenbankänderung oder Datenrücksicherung.

## Nachweise und Grenzen

- Vorbereitung außerhalb des Uploadordners unter `/private/tmp/weconnect-fuel-nowrap-xz1icb69`; ausschließlich synthetische Browserdaten, keine Datenbank oder produktiven Aktionen.
- Aktuelle Serverdatei ausschließlich per SFTP GET mit strikter Hostschlüsselprüfung gelesen: bytegleich mit dem lokalen Ausgangsstand. Vor Übernahme zusätzlich auf parallele lokale Änderungen geprüft.
- Ursprünglichen Umbruch reproduziert: bei 1440/1800 px jeweils zehn umgebrochene Datenzellen, bei 768 px acht. Danach alle sichtbaren Werte bei 320, 390, 640, 760, 768, 900, 1024, 1440 und 1800 px einzeilig, innerhalb ihrer Zellen und ohne Seitenüberlauf. Bestehende Anzahl mobiler Datensätze bestätigt.
- Desktop-/Mobil-Bildvergleich visuell geprüft; Nachweise unter `_docs/pruefnachweise/treibstoffwerte-nowrap/`. Browserprüfung `tests/dashboard_fuel_nowrap_browser_test.cjs` verwendet die vorhandene synthetische Dashboard-Fixture und lokale Assets. Beispiel: `NODE_PATH=/private/tmp/weconnect-ui-tests/node_modules node tests/dashboard_fuel_nowrap_browser_test.cjs`.
- PHP-Syntax und `dashboard_new_structure_test.php` bestanden. Der zusätzlich ausgeführte `dashboard_tools_services_test.php` scheitert schon im unveränderten Ausgangsstand an der alten Erwartung „Åland (AX)“ statt „Åland“; unabhängig vom Renderer, keine Änderung daran.
- Designregelprüfung: `_docs/grafik-und-designregeln.md`, „Tabellen und Listen“, „Responsive Regeln“ und „Seitenstruktur“. Nutzerauftrag erlaubt ausdrücklich die untrennbaren Datums-/Preiswerte in dieser Tabelle. Gemeinsames Tabellen-/Mobilmuster bleibt erhalten. Dashboard als Einstiegsseite hat vor und nach der Änderung keine Rücksprungaktion; keine neue ergänzt.
- Vollständiger produktiver Seitenrahmen und Zielsystem nach Nutzerupload noch nicht geprüft. Die zunächst dokumentierte fehlende Worttrennung der mobilen Heizöl-Labels wurde im nachfolgenden Beschriftungsauftrag behoben.

## Sicherheit und Betrieb

Reine escaped HTML-Ausgabe; Datenzugriff, aktuelle Berechtigungen, Mandantentrennung, MFA, Protokollierung, Cache und externe Abrufe unverändert. Kleines gesichertes Dateipaket und synthetische Prüfungen begrenzen Wartungs-/Verfügbarkeitsrisiken. NIS2-Bezug: sichere Wartung und Wirksamkeitsnachweis. Offizielle Quellen am 16.10.2026 geprüft: [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065); [EU 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), Direktabruf durch Vorschaltseite begrenzt. Betreiberbezogene rechtliche Betroffenheit und organisatorische Pflichten werden durch diese Darstellungskorrektur nicht entschieden; keine Konformitätsbehauptung. Zuständigkeiten, Backups und Vorfall-/Meldeprozesse bleiben gemäß `07-sicherheit-und-notfall.md` beim Betrieb.

## Nachtrag: „Heizöl EL“

Auf Nutzerauftrag vom 16.10.2026 beide Dashboard-Spaltenköpfe von „Heizöl Extraleicht“ auf „Heizöl EL“ gekürzt. Zusätze bleiben erhalten; ein Leerzeichen vor dem bestehenden Zeilenwechsel trennt die Wörter auch in den automatisch erzeugten mobilen Labels. Gemeinsame Tabellen-/Kartenstruktur und einzeilige Werte erhalten. Dieselbe einzelne Laufzeitdatei wie oben hochladen. Syntax, neun Browserbreiten und Desktop-/Mobil-Sichtprüfung erneut bestanden; Nachweise `heizoel-el-*`. Keine weiteren Assets, Berechtigungs-, Daten- oder Betriebsänderungen; Sicherheitsbewertung oben unverändert. Bereitgestellt, noch nicht hochgeladen oder produktiv abgenommen.
