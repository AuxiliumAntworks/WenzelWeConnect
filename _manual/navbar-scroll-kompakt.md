# Kompakte Navbar beim Scrollen – 10.10.2026

Auf Nutzerauftrag schrumpft die gemeinsame Navbar ab mehr als 80 px Scrollposition. Bei Rückkehr auf höchstens 16 px erscheint die ursprüngliche Größe. Nach Folgeauftrag „Buttons noch kleiner“ oberhalb 600 px: 40 px Navbar, Logo maximal 24 px und 32 × 32 px Aktionsflächen. Bis 600 px: 36 px Navbar, Logo maximal 22 px und 28 × 28 px Klickflächen. Diese Ausnahme steht in `_docs/grafik-und-designregeln.md`, Abschnitte „Navigation“ und „Barrierearmut und Bedienbarkeit“; sie gilt nur für die Navbar im Scrollzustand.

Gemeinsame Komponenten `navigation-panel.css`/`.js` erhalten Farben, Menüs, Reihenfolge, Beschriftungen, Links, Fokus und Berechtigungen. Ein rein visueller Platzhalter erhält den Dokumentfluss; keine Inhaltssprünge durch schrumpfende Navigation. Untermenüs und vorhandene Mandantenleisten folgen der tatsächlichen Höhe. Unveränderte Seitenköpfe und Rücksprünge bleiben in ihren bisherigen Komponenten; keine Fachseite oder Formularaktion geändert.

## Bereitstellung und Rückweg

Für den Folgeauftrag liegt ausschließlich diese geänderte Laufzeitdatei im normalen Projektordner bereit:

- `public/assets/admin/navigation-panel.css`

Konkrete Hashes: `navbar-scroll-kompakt-upload.json`. Dateien vor dem Nutzerupload sichern, vollständig temporär übertragen und jeweils atomar ersetzen; Für diesen Folgeauftrag nur die CSS-Datei übertragen. Das unveränderte `navigation-panel.js` aus dem ersten Paket ist laut erneutem lesendem Serververgleich bereits vorhanden. Die bestehende Asset-Versionierung über `filemtime()` liefert für die geänderten Dateien neue URLs; Dateizeitpunkte beim Upload nicht auf alte Serverwerte zurücksetzen. Keine Migration, Einstellung, zusätzliche Abhängigkeit oder Betriebsunterbrechung. Zum Rückweg ausschließlich die gesicherte CSS-Datei wiederherstellen, keine Datenbankänderung. Bestehende Sitzungen und offene Eingaben werden nicht zurückgesetzt.

Isolierte Vorbereitung und Ausgangssicherungen: `/private/tmp/weconnect-navbar-compact-4hr20u36`. Beide lesenden FTPS-Abgleiche bestätigten Gleichheit der beiden Assetdateien und des damaligen Layoutstands mit dem lokalen Ausgangsstand. Vor Übernahme lokale Ausgangshashes der Assets nochmals geprüft. Eine zwischenzeitliche parallele Ergänzung im Layout (Ansichtseinstellungen) bleibt vollständig unangetastet; `Layout.php` gehört nicht zum Uploadpaket. Kein Upload durch den Agenten.

## Nachweise und offene Abnahme

- Erweiterter `tests/navbar_scroll_browser_test.js` bestanden: 1440, 1024, 600, 390 und 320 px, jeweils mit Vorschau- und echter Mandantenumschaltung; kompakte Höhe/Logogröße/Klickflächen, Schwellwerte, unveränderte Eingabe, Dokumentfluss, Dropdown, mobiles Menü, Mandantenmenü, angedockte Mandantenleiste und Rückkehr zum Seitenanfang. Synthetische Daten, keine Produktivschreibtests.
- Desktop-/Mobil-Screenshots vor und nach dem Scrollen visuell verglichen. Fixture verwendet das bestehende dunkle Signaturlogo; die produktive weiße Logovariante wurde vorab im Kundenbereich lesend angesehen. Produktive Darstellung nach Upload bleibt gesondert offen.
- JavaScript-Syntax, PHP-Syntax, `submenu_navigation_test.php` und `settings_navigation_test.php` bestanden. Grafikprüfung durchgeführt: 468 bestehende Risikosignale; keine neuen Farb-, Radius- oder Dekorationsregeln in diesem Paket.
- `navbar_portrait_browser_test.js` prüft die mobilen Grundzustände, scheitert später beim Schließen des Schreibtischs: Navbarcontainer 1680 statt 1360 px. Derselbe Fehler mit unveränderten Ausgangsdateien bestätigt. Separater Bestandsfehler, kein Nebenumbau. Abschluss dieses Punkts erfordert einen eigenen Auftrag zur Breitenkorrektur.
- **Offen:** Nach Nutzerupload bei normalem Neuladen die neuen Zeitversions-URLs beider Assets und die tatsächlich ausgelieferte Navbar auf Desktop/Mobil prüfen, inklusive Scrollen, Menüs, Mandantenleiste und Rückkehr nach oben. Erst danach produktiv abgenommen. Derzeit lokal geprüft und bereitgestellt.

## Sicherheit und NIS2

Reine clientseitige Darstellung mit passivem Scrolllistener; keine neuen Netzwerkzugriffe, Datenspeicher, Secrets, Rechte, Mandantengrenzen, externen Runtime-Quellen oder Bibliotheken. Sicherheitsmaßnahmen im betroffenen Umfang: isolierte synthetische Prüfungen, unveränderte serverseitige Zugriffspfade, lesender Serververgleich, Konkurrenzprüfung bei Übergabe und dateibasierter Rückweg. Betriebliches Monitoring und Vorfallwege bleiben gemäß `07-sicherheit-und-notfall.md` beim Betreiber.

Offizielle Grundlagen am 10.10.2026 geprüft: [NIS2, insbesondere Art. 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und [österreichisches NISG 2026, insbesondere §§ 24–28 und 51](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065). § 51 regelt das Inkrafttreten nach neun Monaten zum folgenden Monatsersten sowie Übergänge für bestehende Stellen. Konkrete Unternehmensbetroffenheit und organisatorische Verpflichtungen bleiben betreiberbezogen offen; diese Darstellungskorrektur trifft keine rechtliche Einstufung und behauptet keine NIS2-Konformität.

## Folgeauftrag: kleinere Buttons

Die ersten Scrollassets wurden auf dem Server lesend als identisch mit dem zuletzt bereitgestellten Paket bestätigt. Die Folgeänderung beschränkt sich auf CSS-Maße; JavaScript und gemeinsames Layout bleiben unverändert. Erneut sämtliche zehn Breiten-/Mandantenvarianten inklusive Menüs, Scrollschwellen, Eingabeerhalt und angedockter Mandantenleiste bestanden. Desktop und Mobil visuell verglichen, JavaScript-Testsyntax und Grafikprüfung (weiterhin 468 Bestandssignale) geprüft. Rücksprung-/Seitenkopfkomponenten unberührt. Neue CSS-Version über Änderungszeitpunkt lokal nachgewiesen. Frühere Sicherheits-/NIS2-Einordnung bleibt unverändert; keine neue Laufzeitabhängigkeit oder Datenverarbeitung. Nur die Folgeänderung ist noch nicht hochgeladen oder produktiv abgenommen.
