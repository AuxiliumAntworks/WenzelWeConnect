# Logistikkosten-PDF: Einrückung und Tabellenfläche

09.10.2026: isoliert umgesetzt, lokal geprüft und im Projektordner zum Nutzerupload bereitgestellt. Upload und produktive Abnahme offen.

## Umfang und gemeinsames Muster

In der gemeinsamen Lagerlogistik-PDF-View entfällt der linke Zellinnenabstand bei Lagerangaben, Leistungskopf, Leistungsnamen/Details und Leerzustand. Graue Hintergrundfüllung beider Spalten der Lagerangaben entfernt. Rahmen, Trennlinien, Werte, Preise, Einheiten, Spaltenbreiten und rechte Spalte bleiben erhalten. Die feine vorhandene Rahmenbreite der Lagerangaben bleibt sichtbar; sie ist kein Zellinnenabstand.

Referenz: `_docs/grafik-und-designregeln.md`, „PDF-Elementnamen“ und „Tabellen und Seitenumbrüche“; bestehendes Label-Wert-/Zweispaltenmuster und bündige erste PDF-Spalte. Vorhandene Inline-Abstände gezielt angepasst, keine neue Stylevariante. Der ausdrückliche Auftrag ersetzt die bisherige graue Fläche nur für diesen Bereich. Beide mPDF-Wege verwenden dieselbe View. Keine Webseite, Formularaktion oder Assetdatei geändert; Rücksprungprüfung vor/nach Änderung auf Desktop/Mobil nicht anwendbar.

## Nachweise

- Geöffnetes produktives Angebots-PDF #658, Seite 6, vor Umsetzung lesend visuell geprüft. Keine operativen Daten verändert.
- View vor Umsetzung und unmittelbar vor Bereitstellung lesend per SFTP mit strikter Hostschlüsselprüfung verglichen: jeweils identisch zum lokalen Ausgangsstand.
- Isolierte Arbeitskopie und Sicherung: `/private/tmp/weconnect-logistics-clean-7e1bq6jp`; synthetische Tests mit Datenbankstubs/SQLite, keine produktiven Schreibtests.
- PHP-Syntax, `offer_warehouse_renderer_test.php`, `offer_warehouse_service_test.php` und `tenant_offer_pdf_warehouse_test.php` bestanden. Mandantenprobe bestätigt isolierten Katalog und keine Live-Datenbankabfragen.
- Vierseitige Vorher-/Nachher-Probe: vollständiger Wortbestand und Seitenzahl identisch. Alle vier Nachherseiten, betroffene Mandanten-PDF-Seite und schmale A4-Ansicht mit 390 px visuell geprüft. Lange Namen, mehrzeilige Hinweise, optionale Datumszeile, Seitenumbrüche, Nullpreise, Anfragepreis und Leerzustand enthalten.
- Textkoordinaten: Leistungskopf und erste Datenspalte bei 42,520 pt wie Überschrift statt zuvor 47,770 pt. Metadatenlabels ohne Innenabstand, nur vorhandene 0,75-pt-Rahmenbreite; rechte Spalten unverändert.
- Grafikcheck Exit 0, 468 vorbestehende Risikosignale; keine Fundstelle in der bearbeiteten View. Produktive Design-Musterseite nicht erneut geprüft. Nativer SimplePdf-Textfallback unverändert; die bekannte fehlende strukturierte Lagerlogistik-Ausgabe wird durch diesen View-Diff nicht verändert oder als abgenommen behauptet.

## Upload und offener Abschluss

Nur `app/Views/offers/warehouse/pdf.php` hochladen; Prüfsumme in `logistikkosten-pdf-flaeche-upload.json`. Keine Migration, Einstellung, Aktivierung oder Assetversion erforderlich. PDF danach regulär neu erzeugen; gespeicherte/versendete PDFs bleiben erhalten. Tests und temporäre Proben nicht hochladen.

Offen: Nutzerupload und lesende Sichtprüfung des neu erzeugten Zielsystem-PDFs. Abschlusskriterium: erste Spalte ohne Zellinnenabstand, Lagerangaben ohne graue Füllung, vollständige unveränderte Inhalte einschließlich Folgeseiten. Lokal geprüft/bereitgestellt ist nicht produktiv abgenommen.

Rückweg: nach Abgleich paralleler Änderungen nur den abgegrenzten View-Diff zurücknehmen; Ausgangsdatei unter `baseline/app/Views/offers/warehouse/pdf.php` in der genannten Arbeitskopie. Kein Datenbankrestore.

## Folgeauftrag: Lagerangaben vom Tabellenbeginn absetzen

09.10.2026: Zwischen dem kompakten Informationsblock (Lagerstandort, Auftragsmail, optionalem Datum und Hinweis) und dem Leistungskopf beträgt der Abstand jetzt 16 px statt 7 px. Bezug: globaler Blockabstand aus `_docs/grafik-und-designregeln.md`, „Abstände“, sowie bestehendes `pdf.meta`-/`pdf.label-value`-Muster. Ungefüllte Darstellung und entfernte linke Zellinnenabstände des vorigen Auftrags erhalten. Bei fehlenden Angaben entsteht kein zusätzlicher Abstand.

Die optional abgefragten Gestaltungsvarianten blieben unbeantwortet; nach Wartezeit wurde die angekündigte Empfehlung mit mehr Abstand und ohne zusätzliche Hintergrundfläche umgesetzt. Keine weiteren Änderungen an Rahmen, Tabelleninhalt oder Webnavigation; Rücksprungprüfung nicht anwendbar.

Isolierte Arbeitskopie `/private/tmp/weconnect-logistics-meta-separation-s_lsrp7s`. Syntax, Lager-Renderer- und Mandanten-PDF-Regression bestanden. Alle vier synthetischen Nachherseiten und schmale 390-px-A4-Ansicht visuell geprüft, einschließlich langer Angaben, mehrseitiger Leistungen und Leerzustand. Vollständiger PDF-Wortbestand und vier Seiten gegenüber vorher identisch. Der Tabellenkopf verschiebt sich um 6,75 pt nach unten; Metadaten bleiben auf derselben Position. Grafikcheck Exit 0 mit unveränderten 468 Bestandssignalen. Sonstige Prüfgrenzen aus dem vorherigen Abschnitt gelten weiter.

Serverview vor Umsetzung und Bereitstellung lesend abgeglichen: unverändert gegenüber dem Stand vor dem vorigen, noch nicht hochgeladenen Auftrag. Das bereitgestellte Paket enthält deshalb beide beauftragten Änderungen. Aktuelle lokale View vor Übernahme ebenfalls unverändert; parallele Arbeiten erhalten. Uploadumfang weiterhin nur `app/Views/offers/warehouse/pdf.php`; Manifest aktualisiert. Keine Migration/Assetversion. Upload und Zielsystemabnahme bleiben offen; neu erzeugtes PDF muss den klaren Abstand zwischen Lagerangaben und Leistungskopf zeigen. Rückweg für diesen Folgeauftrag: nur den Abstandsdiff zurücknehmen, Sicherung unter `baseline/` der genannten Arbeitskopie.
