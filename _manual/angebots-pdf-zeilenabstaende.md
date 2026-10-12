# Angebots-PDF: Zeilenabstände und Lagertrennlinien

Stand 09.10.2026: isoliert umgesetzt und lokal geprüft; sieben PHP-Laufzeitdateien für den Nutzerupload im Projektordner bereitgestellt. Upload und Prüfung der neu ausgelieferten PDF stehen aus.

## Umfang und gemeinsames Muster

Treibstoffzuschläge, Längenzuschläge, Lade- & Entladebedingungen und LVS-Versicherung verwenden das vorhandene kompakte SVS-Tabellenmuster: vertikale Zellabstände 0,7 statt 2 mm. Schriftgröße, Kopfzeile, Spalten, Werte, Reihenfolge und Textinhalte bleiben erhalten. Die genaue Auswahl erfolgt über die bestehenden Bausteincodes. SVS bleibt unverändert kompakt; Mehrkosten und andere Tabellen bleiben unverändert. Bei separat gerenderten Tabellenköpfen wird die Kompaktklasse auch am Tabellenkörper angewandt.

Die Lagerlogistik erhält zwischen aktiven Leistungszeilen eine 0,1-mm-Trennlinie in der bestehenden neutralen PDF-Tabellenfarbe. Im produktiven mPDF-Modus `simpleTables` werden einzelne Zellunterkanten ignoriert; deshalb erfolgt die Linie als horizontale Linie in einer schmalen Tabellenzeile. Die Tabelle bleibt zusammenhängend und umbrechbar, mit wiederholtem Kopf auf Folgeseiten. Gemeinsame Styles: `offers/pdf/styles.php`, Klassen `data-rows-compact`, `pdf-row-divider-cell` und `pdf-row-divider`.

Keine Webformulare, Rücksprungaktionen, Rechte, Speicherwege, Datenbankwerte, CSS-/JS-Assets oder historischen PDFs geändert. Keine Migration und keine Aktivierung. Die Darstellung gilt bei neuer mPDF-Erzeugung; der ausdrücklich gewählte native Text-PDF-Weg behält seine vorhandene vereinfachte Darstellung und vollständigen Klartextwerte.

## Nachweise und Grenzen

- Produktive Angebots-PDF im vorhandenen Browser lesend aufgenommen; alle sieben Referenzdateien vor Umsetzung und vor Übergabe per SFTP mit strikter Hostschlüsselprüfung verglichen: identisch zum lokalen Ausgangsstand.
- Isolierte Arbeitskopie `/private/tmp/weconnect-pdf-row-spacing-20261009`; ausschließlich synthetische Testdaten, keine operative Änderung oder Versandaktion.
- PHP-Syntax aller sieben Laufzeitdateien, kompakte Zeilen beider HTML-PDF-Pfade, bestehende SVS-, Staffel-, Tabellen-, Lagerkatalog-/Renderer-/Service-, Versicherungsstatus- und PDF-Generatorregressionen bestanden. Tests prüfen auch Nullwerte, Sonderzeichen, leere/einzelne Lagerlisten und inaktive Module.
- Vorher-/Nachher-PDF mit vier Tabellen, 30 aktiven Lagerpositionen, mehrzeiligen Inhalten und 95 langen Staffelzeilen gerendert. Beide Ausgabewege liefern gleichen extrahierten Text. Fachliche Inhalte gegenüber vorher vollständig erhalten; lediglich ein wiederholter LVS-Tabellenkopf entfällt, weil die Tabelle nun auf eine Seite passt. Alle Textkoordinaten liegen innerhalb der Seiten. Einzeilige Treibstoffzeilen: 23,339 auf 15,969 pt Zeilenhöhe (rund 32 % weniger).
- Betroffene Seiten, Lager-Folgeseite und lange Staffel visuell geprüft; zusätzlich A4-Probe bei 390 px Breite. Keine responsive Webansicht betroffen. Grafikcheck: 468 bestehende Risikosignale, keine neue Meldung in den geänderten PDF-Views.
- Die alten Tests `offer_length_surcharge_pdf_test.php` und `offer_additional_costs_pdf_test.php` scheitern bereits mit unveränderten Ausgangsdateien an ihrer festen Zwei-Seiten-Erwartung; die vorausgehenden Inhalts-/Spaltenprüfungen bestehen. Keine unbeteiligte Testkorrektur vorgenommen.
- Produktive PDF-Musterseite und neu ausgelieferte Ausgabe nicht abgenommen. Nativer Textfallback auf erhaltene Werte geprüft, dessen Darstellung nicht geändert.

## Upload und Rückweg

Die sieben Laufzeitdateien aus `angebots-pdf-zeilenabstaende-upload.json` gemeinsam hochladen. Zuerst Registry und Styles, dann gemeinsame Tabellen-/Lagerview und Renderer/Adapter. Tests und synthetische PDF-Proben nicht hochladen. Vorher Serverfassungen sichern und zwischenzeitliche Änderungen berücksichtigen. Kein Datenbankrestore erforderlich; Rückweg ausschließlich über den abgegrenzten Diff, parallele Änderungen erhalten.

Offen: Nutzerupload und nachfolgende Prüfung einer regulär neu erzeugten Angebots-PDF im Zielsystem. Abschlusskriterium: vier kompakte Tabellen, sichtbare Lagertrennlinien, vollständige Werte und intakte Seitenumbrüche. Bestehende archivierte PDFs werden nicht verändert oder neu erzeugt.
