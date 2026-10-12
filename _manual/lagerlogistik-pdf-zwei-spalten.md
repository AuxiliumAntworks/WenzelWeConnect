# Lagerlogistik-PDF: zweispaltige Leistungsausgabe

Stand 09.10.2026: isoliert umgesetzt und lokal geprüft. Zwei Laufzeitdateien für den Nutzerupload; Upload und produktive Abnahme noch offen.

## Umfang

Ausdrücklicher Nutzerauftrag ausschließlich für das Angebots-PDF: erste Spalte Leistung und darunter die Details in kleiner Schrift; zweite Spalte Preis und darunter die Einheit in kleiner Schrift. Gemeinsame Lagerview für beide mPDF-Ausgabewege, Breiten 70/30. Beschreibung, Lagerung, Lademittel, Lagerbereich und Basis bleiben vollständig erhalten. Die zusätzliche Modulart unter einer abweichenden Bezeichnung entfällt gemäß dem Folgeauftrag unten in allen Zeilen. Fehlende Details erzeugen keine zusätzliche Platzhalterzeile. Nullpreise und „auf Anfrage“ behalten ihre bisherige Bedeutung und zeigen die zugehörige Einheit.

Muster aus `_docs/grafik-und-designregeln.md`, „Tabellen und Listen“ und „PDF-Elementnamen“: Informationen je Zelle bündeln, `pdf.text.small` mit 8 pt, Preis rechtsbündig, frei umbrechbare Tabelle. Gemeinsame PDF-Styles um `.pdf-text-small` ergänzt. Bestehende Trennlinien und wiederholte Köpfe erhalten. Der Tabellenkopf ist gemäß Folgeauftrag unten ohne Hintergrund und mit dünner Unterlinie gestaltet. Der vorhandene EUR-Preistext bleibt erhalten; keine zusätzliche Angleichung an das Eurozeichen. Keine pauschale Richtlinienkonformität behauptet.

Bearbeitungsoberfläche, Rücksprünge, Rechte, gespeicherte Daten, Reihenfolge, Status und historische PDFs unverändert. Kein Webformular bearbeitet; Desktop-/Mobil-Rücksprungprüfung daher nicht betroffen. Keine CSS-/JS-Assetdatei geändert; PDF-CSS wird bei jeder Erzeugung serverseitig eingebettet.

## Prüfungen

- Aktuell geöffnetes produktives Angebots-PDF lesend aufgenommen, Lagerlogistik auf Seite 7 visuell geprüft; keine Angebotsdaten gespeichert und kein Versand/Freigabevorgang ausgelöst.
- Betroffene View und PDF-Styles vor Umsetzung sowie vor Bereitstellung per SFTP ausschließlich lesend mit dem Server abgeglichen. Isolierte Kopie: `/private/tmp/weconnect-warehouse-columns-20261009`.
- PHP-Syntax beider Laufzeitdateien und Rendererregression bestanden. `offer_warehouse_renderer_test.php`, `offer_pdf_compact_rows_test.php`, `tenant_offer_pdf_warehouse_test.php`, `offer_warehouse_service_test.php` bestanden: zwei Spalten, Detailzuordnung, Einheiten unter Preisen, Sonderzeichen, Null/Leerpreis, Inaktivfilter, Leerzustand, Trennlinien und isolierter Mandantenkatalog.
- Vorher-/Nachher-mPDF mit synthetischen Daten: normale Leistungen, mehrzeilige Details, lange Bezeichnungen, 38 lange Positionen über fünf Seiten, wiederholte Köpfe und leere Leistungsliste. Alle sieben Nachherseiten sowie beide Seiten der Mandantenprobe visuell geprüft; zusätzlich schmale A4-Darstellung mit 390 px. Vollständiger Wortbestand gegenüber vorher gleich, ausgenommen entfallene Spaltenüberschriften/Leerplatzhalter und Anzahl wiederholter Köpfe. Alle Textkoordinaten innerhalb der Seiten.
- Grafikcheck: 468 bestehende Risikosignale; keine Fundstelle in den beiden betroffenen PDF-Dateien.
- Prüfgrenze: Der eigenständige native SimplePdf-Textweg verwendet die geänderte HTML-View nicht. Er hat bereits vorher keinen eigenen strukturierten Lagerlogistik-Zweig in `OfferBlockRenderer::structuredPlain()`. Dieser unveränderte Bestandsmangel wird hier nicht nebenläufig erweitert; keine vollständige Textfallback-Abnahme behauptet.

## Upload und Rückweg

Nur diese zwei Dateien gemeinsam hochladen, in dieser Reihenfolge:

1. `app/Views/offers/pdf/styles.php`
2. `app/Views/offers/warehouse/pdf.php`

Hashes: `lagerlogistik-pdf-zwei-spalten-upload.json`. Kein Projekt-Gesamtupload; Tests und Proben nicht hochladen. Keine Migration, Einstellung oder Aktivierung. Vor Upload aktuelle Serverfassungen sichern und zwischenzeitliche Änderungen erhalten. Rückweg: ausschließlich diesen View-/Styles-Diff zurücknehmen; kein Datenbankrestore und keine Änderung historischer PDFs.

Offene Abnahme nach Nutzerupload: regulär neu erzeugtes Angebots-PDF im Zielsystem prüfen, einschließlich kleiner Details/Einheiten, Null/Leerpreis, Trennlinien und Seitenumbrüchen. Bis dahin ist die Änderung lokal geprüft und bereitgestellt, nicht produktiv abgenommen.

## Folgeauftrag 09.10.2026: zusätzliche Modulart in allen Zeilen entfernen

Die zusätzliche Katalog-/Modulartbezeichnung unter dem Leistungsnamen wird in jeder PDF-Leistungszeile weggelassen (z. B. „Lagerkosten“). Leistungsnamen selbst, freie Beschreibungen, weitere Details, Preise und Einheiten bleiben erhalten. Beide mPDF-Ausgabewege verwenden dieselbe geänderte View. Keine Anpassung von Katalog, Datenbank oder Bearbeitungsansicht; gemeinsames Zweispalten-/Kleintextmuster und Trennlinien unverändert.

Isoliert geprüft: PHP-Syntax, bestehende Rendererregression mit Prüfung aller Zusatzlabels, Mandanten-PDF-Test und kompakte PDF-Zeilen. Sieben gerenderte Seiten einschließlich langer Leistungen/Seitenumbrüche und Leerzustand visuell geprüft, zusätzlich 390-px-A4-Darstellung. Vorher-/Nachher-Wortvergleich: ausschließlich Zusatzlabels entfernt, sonst keine Wortverluste; alle Textkoordinaten innerhalb der Seiten. Grafikcheck ohne Fundstelle in der View. Keine Rücksprung-/Webansicht betroffen. Native Textfallback-Grenze wie oben unverändert.

Aktueller Serverstand vor Umsetzung und vor Bereitstellung lesend abgeglichen. Delta-Upload ausschließlich `app/Views/offers/warehouse/pdf.php`; die Zweispalten-Styles sind auf dem abgeglichenen Server bereits vorhanden. Keine Migration. Prüfsummen in `lagerlogistik-pdf-modulart-entfernt-upload.json`. Der Gesamtumfang in der bisherigen Zweispalten-Uploadliste ist ebenfalls aktualisiert. Rückweg nur durch Rücknahme dieses kleinen View-Diffs; parallele Änderungen erhalten. Datei im Projektordner bereitgestellt, nicht hochgeladen. Offen: neu ausgelieferte PDF im Zielsystem nach Nutzerupload auf alle Leistungszeilen prüfen.

## Folgeauftrag 09.10.2026: Tabellenkopf ohne dunklen Hintergrund

Spaltenbezeichnungen „Leistungen“ und „Preis“ dunkel auf ungefülltem Hintergrund, mit einer durchgehenden dünnen Linie darunter. Verwendet die bestehenden gemeinsamen PDF-Klassen `pdf-row-divider-cell` und `pdf-row-divider` (0,1 mm) auch im wiederholten Tabellenkopf. Der explizite Auftrag wählt den ungefüllten Kopf gegenüber der neutral hellen Fläche aus `_docs/grafik-und-designregeln.md`, Abschnitt „PDF-Elementnamen“. Keine neue lokale CSS-Variante, keine Änderungen an Datenzeilen, Breiten oder Schriftgrößen. Die zuvor beauftragte Entfernung zusätzlicher Modulartbezeichnungen bleibt enthalten.

PHP-Syntax, Lager-Rendererregression und Mandanten-PDF-Test bestanden. Lagerteil der kompakten Zeilenregression separat bestanden. Der Gesamttest `offer_pdf_compact_rows_test.php` scheitert bereits im unveränderten Ausgangsprojekt vor dem Lagerteil an der Mehrkosten-Erwartung (`surcharge.additional_costs`); diese fremde Prüfung nicht geändert. Vorher-/Nachher-Wortbestand identisch, alle Textkoordinaten innerhalb der Seiten. Sieben gerenderte Lagerseiten mit Folgeseiten/Leerzustand und die betroffene Mandanten-PDF-Seite visuell geprüft; zusätzlich schmale A4-Ansicht mit 390 px. Grafikcheck ohne Fundstelle in der View (468 bestehende Signale). Kein Webformular/Rücksprung betroffen; native Textfallback-Prüfgrenze unverändert.

Delta-Upload: nur `app/Views/offers/warehouse/pdf.php`. Gemeinsame Styles bereits auf dem lesend abgeglichenen Server vorhanden. Serverstand vor Änderung und vor Bereitstellung stabil; gegenüber dem Server enthält diese View zusätzlich die bereits beauftragte Entfernung der Modulart-Zusatzzeile. Keine Migration oder Asset-Version nötig. Uploadmanifest: `lagerlogistik-pdf-kopf-linie-upload.json`; vorherige Manifeste aktualisiert. Rückweg nur über den abgegrenzten View-Diff, ohne Datenbankrestore. Lokal geprüft und im Projektordner bereitgestellt. Nutzerupload und Prüfung der neu ausgelieferten PDF bleiben offen; Abschlusskriterium ist der ungefüllte Kopf mit sichtbarer Unterlinie einschließlich Folgeseiten.

## Folgeauftrag 09.10.2026: Lagerangaben als Label-Wert-Tabelle

Lagerstandort, Auftragsmail, optionales Verfügbarkeitsdatum und Hinweis erhalten jeweils eine eigene Zeile mit Beschriftung links (25 %) und Wert rechts (75 %). Leere Angaben erzeugen keine Zeile. Das ersetzt die schmalen nebeneinanderstehenden Metadatenzellen; die Werndorf-Mailadresse steht in der geprüften A4-Ausgabe ungetrennt. Mehrzeilige Hinweise, Escaping, Werte und Datumsformat bleiben erhalten. Vorhandene Hintergrundfarbe, feine Rahmen, Schrift und Zellabstände weiterverwendet; Leistungs-/Preistabelle unverändert. Bezug: gemeinsames `pdf.label-value`-/`pdf.meta`-Muster in `_docs/grafik-und-designregeln.md`, „PDF-Elementnamen“. Keine Webformular-, Navigations- oder Rücksprungänderung; Rücksprungprüfung vor/nach Änderung nicht anwendbar.

Nutzerscreenshot als Produktivreferenz; aktuelle Serverview vor Umsetzung und vor Bereitstellung ausschließlich lesend mit strikter Hostschlüsselprüfung abgeglichen und jeweils identisch zum lokalen Ausgangsstand. Isolierte Arbeitskopie `/private/tmp/weconnect-warehouse-meta-opmer7xd` und synthetische SQLite-Daten verwendet. PHP-Syntax, Lager-Renderer-, Lager-Service- und Mandanten-PDF-Regression bestanden. Vierseitige Vorher-/Nachher-Probe mit Originaltext des Auftrags, langen Namen, mehrzeiligen Hinweisen, optionalem Datum, langen Leistungslisten und Leerzustand sowie betroffene Mandanten-PDF-Seite visuell geprüft. Zusätzlich schmale A4-Ansicht (390 px); Textkoordinaten zeigen fluchtende Label-/Wertzeilen und ungetrennte Mailadresse. Seitenzahl und vollständiger Zeichenbestand vor/nach Änderung identisch. Keine Datenänderung, Freigabe oder Nachricht in Produktion.

Der übergreifende Test `offer_pdf_compact_rows_test.php` scheitert vor und nach dieser Änderung an der unveränderten Mehrkosten-Erwartung (`surcharge.additional_costs`); außerhalb dieses Auftrags. Grafikcheck Exit 0 mit 459 vorbestehenden Risikosignalen. Native Textfallback-Grenze aus dem ursprünglichen Abschnitt bleibt unverändert; keine vollständige Fallback-Abnahme behauptet. Die produktive Musterseite wurde nicht erneut geprüft.

Eine Laufzeitdatei zum Nutzerupload bereitgestellt: `app/Views/offers/warehouse/pdf.php`. Aktuelles Delta-Manifest: `lagerlogistik-pdf-metadaten-upload.json`. Keine Migration, Assetversion oder Aktivierung; PDF nach Upload neu erzeugen. Historische PDFs werden nicht geändert. Rückweg: abgegrenzten Metadaten-Diff nach Abgleich paralleler Änderungen zurücknehmen, Ausgangsdatei unter `/private/tmp/weconnect-warehouse-meta-opmer7xd/baseline/app/Views/offers/warehouse/pdf.php`. Keine Datenbankrücksicherung.

Offen: Nutzerupload und lesende Zielsystemabnahme des neu erzeugten Angebots-PDF. Abschlusskriterium: drei kompakte Label-Wert-Zeilen mit ungetrennter Werndorf-Mailadresse, zusätzliche Datumzeile nur bei vorhandenem Datum, Leistungs-/Preistabelle erhalten. Lokal geprüft und bereitgestellt ist nicht produktiv abgenommen.
