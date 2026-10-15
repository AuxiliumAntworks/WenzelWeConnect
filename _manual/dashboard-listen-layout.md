> Folgeauftrag 15.10.2026: Dieses Paket wurde durch [Kompakte Dashboard-Einträge](dashboard-listen-kompakt.md) ersetzt. Für den aktuellen Upload das dortige Zwei-Dateien-Manifest verwenden.

# Dashboard: lesbare Angebots- und Kundenlisten

Stand 15.10.2026: lokal geprüft und für Nutzerupload bereitgestellt. Noch nicht hochgeladen oder produktiv abgenommen.

## Ursache und Korrektur

Im authentifizierten Zielsystem `/system` wurde der gemeldete Buchstabenumbruch lesend bestätigt. Newsbereich und Schreibtisch lassen schmale Listenkarten auch bei breitem Browser entstehen; das alte Dreispaltenraster reagierte ausschließlich auf die Fensterbreite. Status, Buttons und der reservierte Anheften-Bereich verdrängten den Datensatztext. Der neue Regressionstest scheitert im Ausgangsstand bei 1200 px mit nur 39,2 px Textbreite.

Das vorhandene gemeinsame Muster `.w-dashboard-list-item` in `admin-pro.css` verwendet nun zusätzlich einen benannten Größencontainer pro Dashboard-Listenspalte. Bis 36 rem verfügbarer Breite greift dieselbe Einspaltenanordnung wie bisher im schmalen Browser: Text, Status und Aktionen untereinander. Breite Karten und die bisherige mobile Anordnung bleiben erhalten. Keine neue Komponente, Farben, Typografie, Beschriftungen oder Links. Der Anheften-Button bleibt rechts mit seinem bisherigen Ziel und 44-px-Klickbereich; keine Änderung am JavaScript oder an Rechten. Die bestehenden gleich hohen Listenkarten bleiben erhalten, einschließlich Freiraum bei unterschiedlichen Eintragszahlen.

Referenzen: `_docs/grafik-und-designregeln.md`, „Grundsatz“, „Layout / Tabellen und Listen“, „Lange Namen und Auslassungszeichen“, „Responsive Regeln“, „Implementierungsregeln“. Bestehende UIkit-/w-card-Komponenten und globale Abstandstokens verwendet. Rücksprungprüfung vor/nach: Dashboard als Einstiegsseite hat keine Rücksprungaktion; keine ergänzt oder verschoben. Header und Navigation sind unverändert.

## Upload und Rückweg

Nur **`public/assets/admin/admin-pro.css`** an denselben relativen Pfad unter `httpdocs` hochladen. Vorher die vorhandene Serverdatei sichern. Keine PHP-Dateien, Tests, Dokumentation, Vorschau-Router oder Datenbankdateien hochladen. Keine Migration, Aktivierung, Sitzungsabmeldung oder Wartungsphase erforderlich.

Der Serverstand wurde vor Entwicklung und unmittelbar vor Bereitstellung lesend per HTTPS heruntergeladen; beide Stände stimmen mit der lokalen Ausgangsdatei überein. Die lokale Datei war zuvor unverändert gegenüber dem Repository. Vor Übernahme wurden parallele lokale Änderungen per Ausgangshash ausgeschlossen. Manifest: `dashboard-listen-layout-upload.json`.

`App\Admin\Layout::staticAssetVersion()` bildet für diese Datei bereits einen Inhalts-Hash. Erwartete URL nach Upload: `/assets/admin/admin-pro.css?v=4b57af3c5acf`. Normal neu laden; keinen Hard-Reload voraussetzen. Bei einem Rückbau nur diesen CSS-Patch ausnehmen beziehungsweise die gesicherte CSS-Datei wiederherstellen, sofern keine zwischenzeitlichen Änderungen hinzukamen. Keine Datenbank zurückspielen.

## Prüfnachweise

- Isolierte Arbeitskopie außerhalb des Uploadkontexts, ausschließlich synthetische Daten; Browseranfragen vollständig lokal abgefangen. Kein produktiver Anheften-, Versand-, Freigabe- oder Speichertest.
- `node tests/dashboard_lists_browser_test.cjs`: 36 Kombinationen bei 320/390/640/768/1100/1200/1440/1800/2560 px, mit/ohne News, mit/ohne Anheften sowie leeren Listen. Lesbare Textbreite, Karten-/Seitenüberlauf, Überlappungen, lange Namen/E-Mail-Adressen, unveränderte Detail-/Bearbeiten-/Anlageziele, Anheften mit synthetischem CSRF-/Mandantenkontext, Drag-Markierung und Tastaturfokus bestanden.
- Vollständige betroffene Listenflächen auf 1200/1440 px Desktop und 390 px Mobil visuell geprüft. Vorher-Nachher-Nachweise und Messwerte: `_docs/pruefnachweise/dashboard-listen-layout/`.
- Bestehender `dashboard_kpi_mobile_browser_test.js`: KPI, Feiertage, Datendashboard und Treibstoffpreise bestanden. `dashboard_new_structure_test.php`, `dashboard_greeting_permission_test.php`, PHP-Syntax der Fixture und JavaScript-Syntax bestanden.
- Grafikrichtlinien-Scan: 468 bestehende Warnungen vor/nach; nach Normalisierung verschobener Zeilennummern identisch, keine neue Warnung.
- Bekannter unabhängiger Bestandsfehler: `dashboard_tools_services_test.php` erwartet „Åland (AX)“, die aktuelle Länderanzeige liefert „Åland“. Im unveränderten Ausgangsstand identisch reproduziert. Keine Reparatur außerhalb des beauftragten Layoutumfangs.
- Keine vollständige Testsuite, keine PDF-/Formularänderung und keine erneute Berechtigungsprüfung erforderlich: Laufzeitdiff enthält ausschließlich die begrenzten CSS-Regeln.

## Sicherheit / NIS2

Für dieses Paket relevant: kontrollierte Wartung, geprüfter begrenzter Upload, Schutz paralleler Änderungen, reproduzierbarer Regressionstest und dateibasierter Rückweg. Keine neuen Abhängigkeiten oder externen Runtimequellen, keine Änderung an MFA, Zugriffsschutz, Mandantentrennung, Kryptografie, Protokollierung oder Datenhaltung. Betriebsverantwortliche und Meldewege bleiben gemäß `07-sicherheit-und-notfall.md` zuständig.

Offizielle Grundlagen am 15.10.2026 nachgeschlagen: [NIS2-Richtlinie](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), insbesondere Anwendungsbereich (§§ 24–28), Risikomanagement (§ 32) und Übergangsbestimmungen (§ 51: gestaffeltes Inkrafttreten nach Kundmachung). Die konkrete Betreiber-/Mandantenbetroffenheit bleibt der dokumentierten organisatorischen Prüfung vorbehalten; diese rein darstellungsbezogene Reparatur trifft keine rechtliche Einstufungsentscheidung und behauptet keine NIS2-Konformität.

## Offene Abnahme

1. Nutzerupload der einen CSS-Datei.
2. Danach tatsächlich geladene Asset-URL nach normalem Neuladen kontrollieren; vollständige Angebots-/Kundenlisten im Zielsystem auf Desktop und Mobil visuell abnehmen, einschließlich News und Schreibtisch.
3. Prüfen, dass Details, Bearbeiten, Angebot und Anheften sichtbar und erreichbar bleiben; keine operativen Datensätze allein zur Abnahme verändern.

Bis dahin Status **bereitgestellt, produktive Abnahme offen**. Der produktive Fehler wurde vorab beobachtet; die korrigierte produktive Darstellung wurde noch nicht geprüft.
