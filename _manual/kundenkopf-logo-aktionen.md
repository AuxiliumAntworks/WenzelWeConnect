# Kundenkopf: Logo und Bedienaktionen

Stand 15.10.2026: lokal geprüft und im normalen Projektordner zum Nutzerupload bereitgestellt. Kein Upload, keine produktive Abnahme.

## Auftrag und Änderung

Korrektur des vom Nutzer gezeigten Kundenkopfs auf `/system/customers/show?id=207`. Ausgangsbeleg: Nutzerscreenshot und zwei rein lesende SFTP-Abgleiche der vier betroffenen Dateien; Server und lokaler Ausgangsstand waren jeweils identisch. Umsetzung in `/private/tmp/weconnect-customer-header-20261015/work`, außerhalb des Uploadkontexts.

Das Firmenlogo war ein Element der Aktionsleiste. Es drängte den Rücksprung nach links und vergrößerte die obere Aktionszeile. Die gemeinsame `Layout::pageStart()`-Komponente erhält einen optionalen, getrennten Logoplatz. Nur die Kundendetailansicht nutzt ihn. Am Desktop stehen die Bedienaktionen rechts neben dem Logo; mobil stehen Rücksprung und Logo unter dem Text, Hilfe/Anheften bleiben rechts oben. Die neue Logo-Variante korrigiert zusätzlich die Kollision zwischen alten Flex-Regeln und dem mobilen Raster sowie den von der Desktopregel geerbten Iconabstand.

Bestehende Headerhöhe (160/220 px), Motiv, Titel, Untertitel, vollständiger Titel-Tooltip, Logoquelle und Alternativtext bleiben erhalten. Größen und Abstände verwenden die vorhandenen Tokens; keine neuen externen Quellen oder Abhängigkeiten. Das Plus bleibt die vorhandene Anheftfunktion, keine Neuanlage. `page_back_action('/system/customers', 'Zur Übersicht')` bleibt der einzige Rücksprung; der doppelte Link „Zur Liste“ in der fachlichen Aktionsfläche entfällt gemäß globaler Rücksprungregel.

Referenz: `_docs/grafik-und-designregeln.md`, „Seitenstruktur“, „Standard-Seitenheader mit Wenzel-Motiv“ und „Prüfcheckliste“. Seiten ohne den optionalen Logoplatz erhalten unverändertes Markup und unveränderte CSS-Regeln. Die allgemeine Headerhöhe wird ausdrücklich nicht reduziert.

## Prüfungen

- Syntax aller geänderten PHP-Dateien sowie der Preview; Design-System-Audit bestanden.
- `customer_detail_header_test.php`: tatsächliche Kundenview übergibt Logo getrennt vom Rücksprung, mit und ohne Logo.
- `page_start_view_contract_test.php`: 17 Fälle bestanden; bestehende Kunden-, Lead-, Angebots- und Kicker-Headerprüfungen bestanden.
- `customer_header_logo_browser_test.cjs`: 56 Fälle bei 1920/1440/1024/960/768/390/320 px, Logo vorhanden/fehlend, normaler/extrem langer Name und Hilfe sichtbar/verborgen. Tatsächliche `Layout::pageStart()`-Methode, gemeinsame Assets, echte Workspace-Anheftinitialisierung und Titel-Tooltip; nur Shell/Auth/Netzwerk durch synthetische Testadapter ersetzt. Höhe, Überlauf, Text-/Logo-/Aktionsgeometrie der Logo-Variante, Erreichbarkeit des Rücksprungs per Tastatur, Ziel, geladene Bilder und escaped Alternativtext geprüft.
- Bestehender `page_header_height_browser_test.js` bestanden (320–1920 px).
- Vorher-/Nachher-Bilder visuell auf Desktop, 390 und 320 px geprüft; ohne Logo sind die vier gespeicherten Vergleichsbilder pixelgleich. Die visuellen Tests verwenden ausschließlich synthetische Firmen-/Logodaten; keine operativen Kundendaten bearbeitet.
- Grafikrichtlinien-Scanner ausgeführt: 468 allgemeine Bestands-/Mustersignale, kein fehlerfreier Gesamtscan behauptet. Der gemeinsame erlaubte Wenzel-Header wird ebenfalls als Suchtreffer gemeldet. Unbeteiligte Bestandstreffer bleiben außerhalb dieses Auftrags.

Belege: `/private/tmp/weconnect-customer-header-20261015/evidence/` (`before`, `after`, Falllisten und Grafikscanner). Reproduzierbare Tests liegen im Projekt unter `tests/`; Playwright und ein vorhandener Chromium-/Chrome-Pfad werden über `NODE_PATH` bzw. `PLAYWRIGHT_CHROMIUM_EXECUTABLE` bereitgestellt.

## Upload und Rückweg

Genau vier Laufzeitdateien laut [Uploadliste](kundenkopf-logo-aktionen-upload.json), keine Migration, kein Job und keine neue Einstellung. CSS und `app/Admin/Layout.php` zuerst bereitstellen, danach Controller und Kundenview unmittelbar zusammen; die View benötigt den neuen optionalen Layoutparameter. Der vorhandene SHA-256-Assetmechanismus erzeugt automatisch eine neue CSS-URL. Keine Browser-Cacheleerung als Einführungsweg erforderlich.

Vor Upload den aktuellen Serverstand sichern. Bei Rücknahme alle vier zusammengehörigen Dateien aus der unmittelbar vorherigen Sicherung wiederherstellen; zuerst die View, dann Controller/Layout/CSS. Keine Datenbankrücksicherung. Zwischenzeitliche fremde Dateiänderungen vorher abgleichen; keine pauschalen Projekt- oder Ordneruploads. Der Agent hat den Upload nicht gestartet.

## Offene Abnahme

- Nutzerupload ausstehend.
- Danach die tatsächlich ausgelieferte Kundendetailseite bei normalem Neuladen auf Desktop und Mobil prüfen: neuer CSS-Hash, geladenes Logo, genau ein Rücksprung, Hilfe/Anheften und langer Titel ohne Kollision in der Logo-Variante. Prüfung durch den Agenten, sobald ein zugänglicher Browser vorliegt.
- Kein verbundener Browser verfügbar; der authentifizierte Zielstand war über das Webtool nicht zugänglich. Deshalb keine produktive Darstellungs- oder Funktionsabnahme behauptet. Der übrige Kundenakt wurde nicht vollständig visuell abgenommen; seine Fachinhalte und Schreibwege bleiben unverändert.

## Sicherheit und NIS2 im betroffenen Umfang

Reine Darstellungskorrektur ohne neue Route, Datenbankzugriff, Schreibaktion oder Berechtigungsentscheidung. Bestehende Mandanten-/Sysadminprüfung, Anmeldung/MFA/Gerätepflicht, geschützter Logo-Endpunkt und Escaping bleiben erhalten. Keine neuen Secrets, Bibliotheken oder Runtime-URLs. Isolierte Entwicklung, rein lesender Serververgleich, reproduzierbare synthetische Prüfungen und Dateirückweg dokumentieren sichere Wartung und Verfügbarkeit. Keine Sicherheitsfreigabe allein aus Syntax oder Screenshots abgeleitet.

Offizielle Grundlagen am 15.10.2026 nachgeschlagen: [NIS2-Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), insbesondere Art. 21; [NISG 2026, geltende RIS-Fassung](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere §§ 24–28 (Betroffenheit), 32–34 und 51 (gestaffeltes Inkrafttreten/Übergang). Diese Darstellungsänderung trifft keine neue rechtliche Einstufung oder Fristentscheidung. Organisatorische Betroffenheit und Pflichten bleiben beim Betreiber; keine NIS2-Konformitätsbehauptung. Zuständigkeiten, Vorfälle und Meldeprozesse weiterhin nach [Sicherheit und Notfall](07-sicherheit-und-notfall.md).
