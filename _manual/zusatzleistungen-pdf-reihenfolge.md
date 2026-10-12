# Zusatzleistungen: Reihenfolge im PDF

Stand 09.10.2026: isoliert umgesetzt und lokal geprüft; zwei Laufzeitdateien im Projektordner zum Nutzerupload bereitgestellt. Kein Upload und keine produktive Datenänderung durch den Agenten.

## Umfang

Im Zusatzleistungsbaustein erscheinen zuerst die zusätzlichen Laufzeiten unter der bestehenden Überschrift „Weitere Laufzeiten“, danach die Zusatzleistungen. Die Reihenfolge innerhalb beider Gruppen, Preise, Beschreibungen, Staffeln und Länder bleiben erhalten. Gemeinsame kompakte 50:50-PDF-Tabelle verwendet; keine neuen Styles oder Beschriftungen. Gilt für Legacy-/Mandanten-HTML-PDF und den nativen Textfallback.

Die bestehende Einstellung „Seitenumbruch vor weiteren Laufzeiten im PDF“ behält ihre Bedeutung. Bei aktiviertem Umbruch und beiden gefüllten Bereichen bleibt der Umbruch vor den nun zuerst dargestellten Laufzeiten; Zusatzleistungen folgen danach. Die bisherige Ausnahme für einzelne/leere Bereiche bleibt erhalten. Es wird kein gespeicherter Schalter geändert.

Webformulare und ihre Rücksprungaktionen sind nicht betroffen; keine CSS-/JavaScript-Datei oder Cacheversion geändert. Historische/archivierte PDFs bleiben erhalten, die Änderung wirkt bei neuer PDF-Erzeugung. Keine Migration und kein Aktivierungsschalter.

## Prüfungen und Grenzen

- Vier produktive Referenzdateien vor Umsetzung und vor Übergabe ausschließlich lesend per SFTP mit strikter Hostschlüsselprüfung verglichen; mit lokalem Ausgangsstand identisch. Vorhandene produktive PDF im Browser lesend aufgenommen.
- Isolierte Arbeitskopie `/private/tmp/weconnect-pdf-service-order-20261009` mit eigenen App-/Composer-Dateien und synthetischen SQLite-Daten. Neuer Reihenfolgetest scheitert gegen die Ausgangsfassung und besteht nach Änderung.
- Regressionen für beide HTML-PDF-Pfade, nativen Fallback, stabile Gruppenreihenfolge, unveränderte Werte, leere/einzelne Gruppen, unabhängigen Laufzeitbaustein, gruppiertes Gesamtdokument, Mindestpreise und zusätzliche Laufzeiten bestanden. Gespeicherte Umbruchoption einschließlich SQLite-Roundtrip, alter Formulare, leerer Bereiche und tatsächlicher mPDF-/SimplePdf-Seitenanzahl geprüft. PHP-Syntax bestanden.
- Vorher/Nachher des gruppierten Gesamtdokuments, beide PDF-Pfade, mehrseitige lange Inhalte, native PDF und aktivierter Seitenumbruch gerendert und visuell kontrolliert. A4-Probe zusätzlich in 390-Pixel-Breite geprüft; keine responsive Webansicht verändert. Bestehende PHP-8.5-Deprecation bei `SimplePdf::text()` unverändert.
- Ein ausdrücklich aktivierter Umbruch kann bei sehr kurzem vorangehendem Inhalt eine nur knapp gefüllte vorherige Seite erzeugen. Das folgt der bestehenden Option „vor weiteren Laufzeiten“; kein automatisches Verschieben zwischen die Bereiche.
- Produktive PDF-Musterseite und neu ausgelieferte Zielausgabe noch nicht geprüft. Keine operativen Angebotsänderungen, Versand-, Freigabe- oder Statuswechseltests.

## Upload, Rückweg und Abschluss

Nur die zwei Laufzeitdateien aus `zusatzleistungen-pdf-reihenfolge-upload.json` zusammen hochladen. Vorher Serverfassungen sichern und zwischenzeitliche Änderungen abgleichen. Tests, synthetische PDFs und temporäre Dateien nicht hochladen. Keine Migration erforderlich. Rückweg: diesen abgegrenzten Diff zurücknehmen, parallele Änderungen erhalten; kein Datenbankrestore.

Offen: Nutzerupload und anschließende Prüfung einer regulär neu erzeugten vollständigen Angebots-PDF im Zielsystem. Abschlusskriterium: zusätzliche Laufzeiten vor Zusatzleistungen, unveränderte Inhalte, passende Umbruchposition bei aktivierter Option und keine abgeschnittenen Angaben.
