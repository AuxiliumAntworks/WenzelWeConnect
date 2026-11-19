# PDF: Blocksatz in Einleitungsbausteinen

Meldung 12.11.2026 (Angebot 826, Baustein „Einleitung mit Unterschrift“): Zeile „Auf Basis …“ nicht im Blocksatz, obwohl im Quelltext nichts auffällt.

## Festgestellte Ursache

- Gespeicherter Text geprüft (lesend, Hex): nur normale Leerzeichen, kein `<br>`, kein geschütztes Leerzeichen. Ausrichtung der Instanz und des Bausteins: `justify`.
- Einleitungsbausteine erhielten die Ausrichtung in beiden PDF-Wegen nur am umgebenden `div.offer-intro-content`, nicht an den Absätzen (Wenzel-Pfad `OfferPdfDocumentRenderer`, Vorabkomposition der Einleitung; Mandantenpfad `TenantOfferPdfDocument`, Zweig `$isIntro`). mPDF übernimmt `text-align:justify` nicht vom Wrapper in die `<p>` – alle übrigen Textbausteine setzen den Stil deshalb über `OfferContentRenderer::applyTextAlign()` direkt an die Absätze.
- Nachweis: Nachbau in mPDF mit derselben Schrift (im Wenzel-Pfad DejaVu Sans Condensed als Ersatz für nicht registriertes Montserrat) ergibt dieselben Zeilenumbrüche wie das Produktiv-PDF; die Zeilenlängen im Screenshot entsprechen im Verhältnis (Faktor ≈ 1,334) exakt der ungestreckten Ausgabe. Die ganze Einleitung war linksbündig, die Zeile „Auf Basis …“ fiel nur am stärksten auf.

## Korrektur (Entscheidung 12.11.2026: alle Mandanten, alle PDF-Vorlagen)

- Wenzel-Pfad und Mandantenpfad wenden `applyTextAlign()` auch auf den Einleitungstext an (Wenzel-Pfad zusätzlich auf die übersteuerte Kooperations-Einleitung, wie im Mandantenpfad bereits der Fall).
- Wirkung: Einleitungen folgen der Einstellung „Textausrichtung“ des Bausteins (auch zentriert/rechtsbündig). Zeilenumbrüche bleiben gleich, nur die Wortabstände ändern sich. Zeilen vor `<br>` (Unterschriftsblock) und letzte Absatzzeilen werden nicht gestreckt.
- Bestehende, nicht eingefrorene Angebote zeigen den Blocksatz beim nächsten PDF-Aufruf. Freigegebene/versendete, archivierte PDFs bleiben unverändert. Keine Datenänderung, keine Migration.

## Prüfungen

- Neu `tests/offer_pdf_intro_justify_test.php`: beide Renderer richten die Einleitung an den Absätzen aus; echte mPDF-Geometrie (volle Zeilen bündig < 0,5 pt, vorher > 5 pt Abweichung), gleiche Zeilenumbrüche, Unterschriftszeile ungestreckt. Grün mit Änderung, rot im Ausgangsstand.
- 110 Bestandstests mit Bezug zu PDF-Dokument/Einleitung: Ergebnis identisch zum Ausgangsstand (69 grün; die übrigen sind unverändert rot wegen veralteter Fixtures/Parity-Prüfungen bzw. fehlender Test-DB, u. a. `monolith_growth_guard_test.php` wegen `matrix-pdf.php`).
- Visuell: `_manual/nachweise/einleitung-blocksatz-20261112/` (vorher/nachher).

## Offen

- Kein Rendering des vollständigen Angebots 826 lokal (Produktivdaten); Abnahme im Zielsystem steht aus: PDF von Angebot 826 nach Upload öffnen.
- Beobachtet, nicht geändert: Im Wenzel-Pfad ist die eingestellte Schrift „Montserrat“ in mPDF nicht registriert, mPDF verwendet DejaVu Sans Condensed. Gesondert zu klären.
