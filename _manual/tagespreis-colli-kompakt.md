# Kompakte Colliaufstellung der Tagespreisofferte (14.10.2026)

## Auftrag und Wirkung

Die im Tagespreis-PDF gezeigte Stückgut-/Teilladungs-Colliaufstellung erhält engere Datenzeilen. Gewicht, gegebenenfalls Höhe und Größe stehen in derselben Zelle nebeneinander und umbrechen bei Platzmangel. Anzahl, Lademittel, Reihenfolge, Preise, Merkmale und gespeicherte Angebotsdaten bleiben erhalten. Die Jahresofferte und andere Vorlagen behalten ihre bisherige Darstellung. Bereits erzeugte oder versendete PDFs werden nicht verändert.

Die Einstellung „Colliaufstellung im Tagespreis-PDF“ steht in der vorhandenen PDF-Vorlagenpflege der Tagespreisofferte. `legacy` bewahrt die bisherige Ausgabe, `compact` aktiviert die Verdichtung. Die bestehende JSON-Vorlageneinstellung wird validiert, signiert, mit aktueller Berechtigung innerhalb der Transaktion gespeichert und zusammen mit der Änderung protokolliert. Der gemeinsame Fracht-Renderer erhält die Vorlagenwahl ausdrücklich; ohne diese Wahl gilt das bisherige Layout. Migration 437 setzt `compact` einmalig für die Wenzel-Tagesvorlage, sofern noch keine bewusste Wahl gespeichert ist.

## Einführung und Rückweg

1. Die acht Laufzeitdateien des Uploadmanifests übertragen, `OfferPdfCoverLayout.php` zuerst, die übrigen sieben unmittelbar danach; die übrigen Dateien des gemeinsamen Projektordners nicht pauschal hochladen.
2. Den vorhandenen Wert `offer_templates.pdf_cover_layout_json` der betroffenen Wenzel-Tagesvorlage sichern. Danach Migration `437_daily_offer_compact_colli_layout.sql` mit dem regulären Verfahren ausführen. Sie ist wiederholbar und überschreibt eine vorhandene `colli_layout`-Wahl nicht.
3. Die Tagespreis-Vorlageneinstellung und ein neu erzeugtes PDF im Zielsystem kontrollieren: drei Collizeilen, langer Lademittelname, Preisvariante und Seitenumbruch. Jahresofferte im selben Fall vergleichend prüfen. Kein operatives Angebot zum Test ändern oder versenden.
4. Für einen Rückweg in der Vorlageneinstellung „Bisherige Colliaufstellung“ speichern oder nur den gesicherten JSON-Wert dieser Vorlage wiederherstellen. Historische PDF-Dateien und andere Datenbanktabellen nicht zurückspielen.

Die Bereitstellung im Projektordner ist kein Upload; ein Upload ist keine produktive Abnahme. Die Zielsystemprüfung bleibt beim Nutzerupload offen.

## Nachtrag 15.10.2026 – Spaltenkopf und Zusammenfassung

In der kompakten Tagespreis-Colliaufstellung heißt der Spaltenkopf nun „Gewicht / Abmessungen“. In der Zusammenfassung entfällt die dort wiederholte Angabe „Stückgut / Teilladung“. Gesamtgewicht, Mengenangaben und Gesamtpreis bleiben erhalten, auch bei „bis“-Preisen. Die bisherige Ausgabe anderer Vorlagen bleibt erhalten; bereits erzeugte PDFs ändern sich nicht.

Der Nachtrag benötigt keine weitere Migration oder Einstellung. Er setzt die oben beschriebene kompakte Vorlagenwahl voraus. Für diesen Nachtrag sind nur `app/Views/OfferFreightSpotRenderer.php` und `app/Views/offers/spot/ltl-total.php` zu übertragen; die genauen Dateihashes stehen in `tagespreis-colli-beschriftung-upload.json`. Die ältere Paketliste für die ursprüngliche Verdichtung enthält zwischenzeitlich durch parallele Arbeiten veraltete Hashes und ist vor einem gemeinsamen Upload gesondert mit dem aktuellen Gesamtstand abzugleichen.

Gezielter Renderer-Test, bestehende Fracht-PDF-Regressionen und PHP-Syntax bestanden in der isolierten Arbeitskopie. PDF-Vorschauen mit normalem Gesamtpreis sowie „bis“-Preis wurden gerendert und visuell auf Beschriftung, Preis und Umbruch geprüft. Die Zielsystemprüfung nach Nutzerupload bleibt offen. Kein neuer HTTP-Pfad, Zugriff oder Datenbankwert ist betroffen; die NIS2-Einordnung dieses Pakets bleibt auf die Integrität des PDF-Inhalts begrenzt.

## Prüfungen und Grenzen

- In isolierter Arbeitskopie und nach Übernahme: PHP-Syntax der geänderten Laufzeitdateien und der gezielte neue Test bestanden. Die wiederholbare Migration wurde gegen eine eigene synthetische, socketgebundene MariaDB-Datenbank geprüft: nur die Wenzel-Tagesvorlage wurde initialisiert; Jahresvorlage, fremder Mandant und eine vorhandene Wahl blieben unverändert. Bestehende PDF-Spot- und Vorlagen-Rechte-/Speicherregressionen bestanden.
- Ein vorhandener Test `offer_ltl_price_up_to_test.php` scheitert unverändert auch im Ausgangsstand an der alten erwarteten Textbezeichnung „Stückgut / LTL“. Die globale Transportarten-Umbenennung ist ein separates Arbeitspaket.
- mPDF mit drei Colli visuell gerendert: alle Werte in einer Zeile, gut lesbar. 60 Colli mit Höhe und Größe ergaben zwei A4-Seiten; 60 Gewichtsangaben aus dem PDF extrahiert und die zweite Seite visuell auf Umbruch geprüft.
- Die statische Einstellungsansicht wurde erzeugt; ein Browser-Screenshot für Desktop/Mobil war lokal nicht möglich (Chrome-Prozess bricht ab, CUA-Browser nicht verfügbar). Ausgelieferte Oberfläche und PDF im Zielsystem sind noch nicht geprüft. Keine Behauptung einer abgeschlossenen visuellen oder produktiven Abnahme.

## Sicherheit und NIS2-Bezug

Diese Änderung fügt keinen externen Dienst, keine Abhängigkeit, keinen Secret-Zugriff und keinen neuen HTTP-Pfad hinzu. Die Auswahl ist auf erlaubte Werte begrenzt; die vorhandene Vorlagenpflege prüft Konto, Rolle, Mandant, Formularsignatur, Version und Audit weiter. Ein abweichender kompakter Wert wird für andere Vorlagen abgewiesen. Die risikogerechte technische Prüfung betrifft Inhaltsintegrität, Mandantentrennung, Seitenteilung und Verfügbarkeit langer PDFs. Backup und Rückweg betreffen ausschließlich den gespeicherten Vorlagenwert. Die betriebliche Verantwortung für Sicherung, Überwachung, Vorfälle und Meldungen steht in `07-sicherheit-und-notfall.md`.

Rechtsgrundlage für die Einordnung: [NIS2-Richtlinie (EU) 2022/2555, Art. 20, 21, 23](https://eur-lex.europa.eu/eli/dir/2022/2555/oj?locale=de) und das österreichische [NISG 2026 im RIS](https://www.ris.bka.gv.at/GeltendeFassung.wxe?Abfrage=Bundesnormen&Gesetzesnummer=20013065), in Kraft seit 01.10.2026. Der rechtliche Anwendungsbereich für den Betreiber und mögliche Übergangsregeln müssen betrieblich geprüft werden; aus dieser Codeänderung folgt keine NIS2-Konformitätsaussage.
