# Klassischer Frachtmatriximport: Excel-Zwischenablage

Stand 20.10.2026: isoliert geprüft, im normalen Projektordner zum Nutzerupload bereitgestellt. Nutzerupload inzwischen per lesendem Serververgleich bestätigt; produktive Einfügeabnahme am 20.10.2026 erfolgt, ohne Speichern oder KI-Aufruf.

## Ursache und Korrektur

Bei der gemeldeten Frachtseite kann die Zwischenablage gleichzeitig `text/plain` und `image/png` enthalten. Der bisherige formularweite Paste-Handler bevorzugte das Bild, verhinderte das native Einfügen des Texts und deaktivierte damit „Matrix importieren“. Mit einer synthetischen gemischten Zwischenablage im Chrome-Browser reproduziert; betroffener Servercode per SFTP GET mit strikter Hostschlüsselprüfung abgeglichen.

Im bestehenden Tabellen-Einfügefeld hat vorhandener Klartext jetzt Vorrang. Die native Einfügung erhält Tabulatoren, Dezimalzeichen, Auswahl und Rückgängig-Funktion. Keine eigene Tabellenkonvertierung. Ein reines Bild und der ausdrücklich gewählte Screenshot-Button behalten den KI-Weg. „Datei entfernen“ gibt das vorhandene Textfeld wie bisher frei. Beim Einfügen erfolgt kein KI-Aufruf.

Einzige Laufzeitänderung: `public/assets/admin/freight-matrix-ai-import.js`. PHP-Formular, Design, Beschriftungen, Parser, Preise, Speicherung, Berechtigungen, Mandantengrenzen und Bestätigungsdialog unverändert. Die bestehende Inhaltsversion in `app/Views/offers/freight.php` lädt das geänderte Asset automatisch unter `?v=bbca6e0738ce6eea`; keine zusätzliche Viewänderung nötig.

## Prüfungen

- Isolierte Kopie: `/private/tmp/weconnect-freight-paste-20261020`.
- Erweiterter `tests/freight_matrix_ai_ui_test.js` schlägt vor der Korrektur gezielt mit „Excel text plus image intercepted as screenshot“ fehl und besteht danach. Gemischter Exceltext/Bild, einzelne Zelle, Leerraum, reines Bild, explizites Screenshotziel, Entfernen, klassische FormData ohne KI-Aktion sowie vorhandene Größen-/Format-/Mehrbild-, Lade-, Doppelklick- und Vorschautests.
- `tests/support/freight_matrix_ai_import_page.php`: fehlenden Testwert `$hasHeaderLogo=false` für den aktuellen gemeinsamen Seitenkopf ergänzt; kein Laufzeitcode.
- JavaScript-Syntax, PHP-Syntax der Fixture, `tests/offer_freight_import_feedback_test.php` und `tests/freight_matrix_import_selection_test.php` einschließlich Europaletten-/Einwegpalettenregressionen bestanden.
- Native Chrome-Prüfung mit synthetischer Text-/Bild-Zwischenablage: vorher Bildauswahl und gesperrter Import; nachher Tabelleninhalt und aktiver klassischer Import. Bestehender Bestätigungsdialog erreicht und abgebrochen. Keine Matrix gespeichert.
- Desktop 1280 px und schmale Ansicht 390 px: ganze Formularfläche visuell geprüft, Text und Aktionen erreichbar; vorhandenes `wc-form-grid` und einzelner Kopf-Rücksprung erhalten. Screenshot-Einfügen, Entfernen und anschließendes gemischtes Einfügen auch in der schmalen Ansicht geprüft. Kein HTML/CSS-/Layoutumbau.
- Nach normalem Neuladen neue Asset-URL und initialisierte Komponente lokal bestätigt.
- Nachweise: `desktop-after.png`, `mobile-before.png`, `mobile-after.png`, `import-after.png` in der isolierten Kopie. Die Fixture bildet die Frachtansicht ab, nicht die gesamte produktive Navigation.

Grenzen: Keine native Excel-App kopiert; stattdessen dieselben Clipboard-MIME-Formate synthetisch im echten Browser bereitgestellt. Keine Safari-/Firefox-/Touchgeräteprüfung, kein produktiver Import oder externer KI-Aufruf. Produktive Asset-/Einfügeabnahme am 20.10.2026 bestanden (siehe Nachtrag). Kein neuer Datenbank-Schreibpfad; der unveränderte Import wurde über vorhandene Parser-/FormData-/Fehlerrückgabeprüfungen abgesichert.

## Betrieb, Sicherheit und Performance

Keine Migration, Einstellung, neue Abhängigkeit oder Aktivierung. jsdom 26.1.0 wurde ausschließlich als temporäres Testwerkzeug installiert und gehört nicht zum Upload. Zusätzliche Arbeit besteht aus dem einmaligen Lesen von `text/plain` beim ausdrücklichen Einfügen in das Tabellenfeld; keine Datenbank-, Datei- oder Netzwerkanfrage und kein Hintergrundzugriff auf die Zwischenablage. Keine allgemeine Performanceverbesserung behauptet.

NIS2 im betroffenen Umfang: sichere Wartung, Erhalt der Zugangskontrollen, Datensparsamkeit bei externer Erkennung und überprüfbarer Rückweg. Keine Änderung an MFA, Sysadmin-Regel, CSRF, Audit, Versand, Mandantentrennung oder Betriebsprozessen. Organisatorische Zuständigkeiten und Meldewege bleiben in `07-sicherheit-und-notfall.md`.

Offizielle Grundlagen am 20.10.2026 geprüft: [Richtlinie (EU) 2022/2555](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de), [NISG 2026 § 51](https://ris.bka.gv.at/Dokumente/Bundesnormen/NOR40273912/NOR40273912.html), [Bundesamt für Cybersicherheit: Inkrafttreten und Übergang](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html). Laut Bundesamt vollständig seit 01.10.2026 anwendbar; keine allgemeine Aufschubfrist für geforderte Sicherheitsmaßnahmen. Die konkrete rechtliche Einordnung des Unternehmens ist nicht Gegenstand dieser Einfügekorrektur; keine Konformitätsaussage.

## Nutzerupload und Abschluss

Laufzeitdatei: `public/assets/admin/freight-matrix-ai-import.js`. Zusätzlich Tests und dieses Arbeitspaket samt `CHANGELOG.md` im Projektordner. Genaue Hashliste: `frachtmatrix-excel-zwischenablage-upload.json`. Der normale Befehl „Upload Changed Files“ kann auch parallele Projektänderungen übertragen; das Manifest filtert diesen Befehl nicht.

Nach dem Nutzerupload normal neu laden und die Assetversion sowie Einfügen von Excel-Zellen mit zusätzlichem Bildformat prüfen: Text bleibt editierbar, keine automatische Screenshot-Auswahl, „Matrix importieren“ aktiv. Ein operatives Angebot dabei nicht testweise überschreiben. Erst anschließend produktive Abnahme vermerken.

Rückweg: vorherige einzelne JS-Datei aus `server-handoff/public/assets/admin/freight-matrix-ai-import.js` in der isolierten Sicherung wieder bereitstellen; keine Datenbankrücksicherung. Die alte Fassung enthält wieder den hier beschriebenen Zwischenablagefehler.

## Produktive Nachprüfung am 20.10.2026

Gegen 11:20/11:21 Europe/Vienna: heruntergeladenes JS bytegleich mit dem geprüften Paket, SHA-256 `bbca6e0738ce6eea7dd8549447262b086e773ae1da3303d725015e4fb99b69ba`. Die konkrete Seite lädt das Asset mit `?v=bbca6e0738ce6eea`. Gemischte synthetische Text-/PNG-Zwischenablage im neuen Browser-Tab eingefügt: Text editierbar, kein Screenshot ausgewählt, „Matrix importieren“ aktiv. Testtext danach entfernt und Testtab geschlossen. Kein Produktivdatensatz gespeichert oder importiert, kein KI-Aufruf. Kein nativer Excel-App-Test und keine produktive Mobilprüfung; lokale Desktop-/Mobilnachweise bleiben maßgeblich für die responsive Prüfung.

Der gleichzeitig gemeldete PHP-Ladefehler liegt vor dem Import und ist im Deploymentkapitel gesondert dokumentiert. Nachweis: `/private/tmp/weconnect-freight-error-20261020/live-import-verified.png`.
