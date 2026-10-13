# Angebots-PDF: Ausrichtung von Pfeillisten

Stand 12.10.2026: isoliert umgesetzt, lokal geprüft und im normalen Projektordner für den Nutzerupload bereitgestellt. Kein Upload, keine produktive Abnahme.

## Änderung und Bestandsschutz

Die im Baustein gewählte Textausrichtung wird jetzt unmittelbar auf die Textzellen der gemeinsamen `w-icon-list` angewandt. Bisher erhielten nur Absätze die explizite Ausrichtung; mPDF übernahm den Blocksatz des äußeren Containers nicht in die Listenzellen. Der gemeinsame Editor.js-Renderer kennzeichnet ausschließlich die Textzellen mit `w-icon-list-text`; `OfferContentRenderer::applyTextAlign()` übernimmt den bereits normalisierten Wert. Verschachtelte Listen und Checklisten verwenden denselben Weg. Wiederholte Anwendung ersetzt die vorherige Zellenausrichtung.

Gemeinsames Muster: `_docs/grafik-und-designregeln.md`, „PDF- und Grafikregeln / Listenicons“ und „Tabellen und Seitenumbrüche“. Iconquelle, Icongröße, Einzüge, Zellabstände, Schriftgrößen, Inhalte, Preis-/Tarifspalten und fachliche Abläufe bleiben erhalten. Keine neue Route, kein Frontcontroller-Code, keine Abhängigkeit, kein Datenbankzugriff und keine Änderung an Berechtigungen oder Speicherwegen. Keine Webformular-/Navigationsänderung; `page_back_action()` und responsive Formulare sind deshalb nicht betroffen. CSS-/JS-Assets sind unverändert, keine neue Assetversion erforderlich.

## Nachweise

- Ausgangsreferenz: vom Nutzer gezeigte PDF-Pfeilliste. Vier produktive Quelldateien vor Umsetzung und unmittelbar vor Bereitstellung per SFTP ausschließlich lesend mit strenger Hostschlüsselprüfung verglichen: `app/Helpers/helpers.php`, `app/Views/OfferContentRenderer.php`, `app/Views/OfferPdfDocumentRenderer.php`, `app/Views/offers/pdf/styles.php`; jeweils identisch zur lokalen Ausgangsbasis.
- Isolierte Arbeitskopie: `/private/tmp/weconnect-list-align-8t05vk9s`. Nur synthetische Dokumente und In-Memory-Testdatenbanken; keine operative Bearbeitung, Freigabe oder Nachricht.
- Neue HTML-Regression: vier Ausrichtungen, ungültiger Wert mit bestehendem Linksbündig-Rückfall, drei Listenebenen, Checkliste, leere Inhalte, wiederholte Anwendung, bestehende Links/Texte, unveränderte Iconzellen/Abstände und unveränderte rechtsbündige Preistabelle. Mit dem alten Code erwartungsgemäß fehlgeschlagen, mit der Korrektur bestanden.
- Neue PDF-Integration: beide tatsächlichen Dokumentkompositionen, Haupt-/Nachtext, Verschachtelung und 50 lange Listenpunkte. Je Ausgabeweg Vorher-/Nachher-Proben mit zwei beziehungsweise fünf Seiten. Textfolgen identisch (271 beziehungsweise 1507 Wörter); Seitenzahlen, Anzahl der Textzeilen, linke Zeilenanfänge und vertikale Koordinaten erhalten. 12 beziehungsweise 106 Zeilenenden werden durch Blocksatz verlängert. Sämtliche Textkoordinaten innerhalb der Seiten.
- Betroffene kurze Seite vor/nachher sowie alle vier Inhaltsseiten der langen Liste visuell kontrolliert; kurze PDF-Seite zusätzlich auf 390 Pixel Breite. Unverändertes A4-PDF, keine responsive Webansicht. Synthetische grüne Testicons dienen der Geometrieprüfung; produktive Icons bleiben aus den vorhandenen Einstellungen geladen.
- Syntax der zwei Laufzeitdateien und zwei neuen Tests bestanden. Bestehende Regressionen zu Textausrichtung, Editor.js-HTML-Sicherheit, PDF-Generierungsdienst einschließlich vorhandener Fallback-Prüfungen, PDF-Renderer, Listenabmessungen und Textfluss bestanden. Grafikcheck: unverändert 468 Bestandsmeldungen, kein neuer Befund.
- Maschinenlesbare Nachweise: `_docs/pruefnachweise/angebots-pdf-listen-blocksatz/checks.json` und `geometry.json`. PDF-/PNG-Proben und ausführliche Ausgangsvergleiche verbleiben in der isolierten Arbeitskopie unter `evidence/`.

## Upload und Rückweg

Nur diese beiden Laufzeitdateien gemeinsam hochladen, zuerst Renderer, danach Helper:

1. `app/Views/OfferContentRenderer.php`
2. `app/Helpers/helpers.php`

Uploadmanifest: `angebots-pdf-listen-blocksatz-upload.json`. Tests und Prüf-PDFs nicht auf den Webserver hochladen. Keine Migration, keine zusätzliche Aktivierung, kein pauschaler Projektupload. Der Helper-Marker bleibt mit dem alten Renderer wirkungslos; der neue Renderer lässt alte HTML-Ausgaben ohne Marker unverändert. Vorher Serverdateien sichern, spätere parallele Änderungen erhalten. Rückweg ausschließlich durch Rücknahme des abgegrenzten Dateidiffs; kein Datenbankrestore.

Nach dem Nutzerupload eine regulär neu erzeugte Angebots-PDF mit gewähltem Blocksatz prüfen. Bereits gespeicherte oder archivierte PDFs ändern sich dadurch nicht. Offen sind Upload, Prüfung der neu ausgelieferten Ausgabe und produktive PDF-Musterseitenabnahme. Abschlusskriterium: Die gewählte Ausrichtung erscheint auf mehrzeiligen Pfeillisten, während Icons, Einzüge, Inhalt und Preis-/Tarifspalten dem Bestand entsprechen. Keine Produktiv-Schreibtests ohne passenden Auftrag.

## Sicherheits- und NIS2-Bezug

Risikogerechte sichere Wartung und Wirksamkeitsprüfung gemäß [NIS2, Artikel 21](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de): Ausrichtung ausschließlich aus der bestehenden Whitelist, unveränderte HTML-/Linkbereinigung mit bestandener Sicherheitsregression, keine neuen Runtime-URLs oder Abhängigkeiten, synthetische Tests, lesender Serverabgleich, eng begrenztes Dateipaket und reversibler Rückweg. Zugriffsschutz einschließlich Sysadmin-/MFA-Regeln, Mandantentrennung, Protokollierung, Secrets, Backups und bestehende Vorfallwege sind nicht geändert.

Österreichische Grundlage am 12.10.2026 anhand des [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), der [Übergangsbestimmungen § 51](https://ris.bka.gv.at/eli/bgbl/i/2025/94/P51/NOR40273912) und der [offiziellen Gesetzgebungsinformation](https://www.bundesamt-cybersicherheit.gv.at/faq/gesetzgebung.html) geprüft; Inkrafttreten am 01.10.2026. Die konkrete rechtliche Betroffenheit und organisatorische Zuständigkeiten bleiben je Betreiber/Mandant zu klären, siehe `07-sicherheit-und-notfall.md`, „NIS2 in Entwicklung und Betrieb“. Diese reine Ausgabekorrektur entscheidet darüber nicht und behauptet keine NIS2-Konformität.
