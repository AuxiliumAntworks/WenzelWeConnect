# PDF: letzte Preis-/Tarifspalte rechtsbündig

09.10.2026 – Auftrag von Treibstoff-Aufschlag auf globale letzte Preis-/Tarifspalte im PDF erweitert.

## Umfang

Gemeinsame View `app/Views/offers/blocks/table-pdf.php`: letzte Spalte anhand ihrer Preis-/Tarifüberschrift mit vorhandenem `pdf-table-numeric` ausrichten, einschließlich Kopf und Texttarifen. Betrifft beide PDF-Pfade und Tabellen-/Staffelbausteine, insbesondere Treibstoff, Längen, Mehrkosten, Lade-/Entladung und letzte Versicherungsprämie. Werte, Breiten, Reihenfolge, Abstände, Hinweise und native Klartextausgabe erhalten.

Frachtmatrix-, Spot-/Tour-/FTL-, Seefracht-, Lager- und Zusatzleistungspreise sind im vorhandenen Code bereits rechtsbündig; kein Umbau. Beschreibungs-/Adress-/Kontaktspalten bleiben erhalten. Keine Webansicht, Rücksprungaktion oder Browser-Assets betroffen; Rücksprung-Check vor/nach Änderung nicht anwendbar. Globale Regel in AGENTS.md und Grafikrichtlinie festgehalten.

Die ausdrücklich genannte letzte Spalte ist umgesetzt. Rückfrage noch offen: Sollen darüber hinaus alle bislang linksbündigen Preis-/Prämienspalten in mehrspaltigen Tabellen rechtsbündig werden? Diese zusätzliche Ausweitung ist zurückgestellt; bestehende rechtsbündige Spalten bleiben erhalten.

## Prüfung

- Produktive Angebots-PDF #658 aus vorausgehendem Arbeitsschritt als lesende Inhaltsreferenz. Keine operative Speicherung/Freigabe/Versandaktion.
- Isolierte Arbeitskopie `/private/tmp/weconnect-fuel-right-mtinr953`, synthetische Fixtures, keine Produktivdatenbank. Fünf PDF-Dateien vor Umsetzung lesend per SFTP mit strikter Hostschlüsselprüfung identisch zum lokalen Ausgangsstand. Vor Übergabe erneut verglichen: View/Renderer unverändert; zwischenzeitlich ausgelieferte unabhängige `.transit-price-amount`-Regel in Styles erkannt, erhalten und für abschließende PDF-Probe übernommen. Benötigtes Zahlenmuster unverändert vorhanden.
- PHP-Syntax und sechs Regressionen bestanden: globale Preis-/Tarifausrichtung, Treibstoffhinweis, Längentarif, Mandanten-Tabelle, Mandanten-Staffel, SVS-Abstände. Beide zulässigen Editoren/PDF-Pfade, Null-/Textwerte, eigene Tarifüberschriften, nicht betroffene Text-/Kostenstellenüberschriften und Fortsetzungshinweise abgedeckt. Frühere Längentarif-Regression an globalisierte Regel angepasst.
- Zehnseitige Vorher-/Nachher- und Mandantenprobe: gleiche Inhalte, Seitenzahl und vertikale Textkoordinaten. Aufschlag/Prozentsätze enden identisch bei 548,508 pt. Geänderte erste Seite und schmale 390-Pixel-A4-Ansicht visuell geprüft. Abschließende Probe mit aktueller Server-Styles-View textlich inklusive Layout identisch.
- Grafikcheck Exit 0, 468 vorhandene Risikosignale. Bekannte unabhängige alte Seitenzahl-/Mehrkostenabstandstests nicht erneut ausgeführt. Produktive Design-Musterseite nicht erneut geprüft.

## Bereitstellung und offene Abnahme

Eine Laufzeitdatei laut `pdf-preis-tarif-rechts-upload.json` im normalen Projektordner zum Nutzerupload bereitgestellt. Tests/Proben nicht hochladen. Keine Migration oder Aktivierung; PDF nach Upload regulär neu erzeugen. Historische/versendete PDFs unverändert lassen.

Rückweg: nur den neuen Erkennungsblock am View-Anfang entfernen, parallele Änderungen erhalten. Ausgangsdatei unter `/private/tmp/weconnect-fuel-right-mtinr953/baseline/app/Views/offers/blocks/table-pdf.php`. Kein Datenbankrestore.

Offen: Nutzerupload und lesende Zielsystemprüfung. Abschlusskriterium: letzte Preis-/Tarifspalten einschließlich Köpfen rechtsbündig, übrige Inhalte und Treibstoff-Fortsetzungshinweis erhalten. Lokal geprüft/bereitgestellt ist nicht produktiv abgenommen.

## Ergänzung 09.10.2026 – LVS: Prämie SP in EUR

Auf ausdrücklichen Nutzerauftrag auch diese zusätzliche Prämienüberschrift einschließlich ihrer Werte über `pdf.table.numeric` rechtsbündig. Erkennung der vollständigen Überschrift; keine allgemeine Ausweitung auf weitere mittlere Preisspalten. LP-Prämie, Versicherungssumme, Inhalte und Webansichten unverändert. Keine Webnavigation betroffen; Rücksprungprüfung nicht anwendbar.

Isolierte Arbeitskopie `/var/folders/32/mptqxzfs0zx69b9jl27r9vzh0000gn/T/weconnect-lvs-sp-t1bpgu7k`. Fünf betroffene PDF-Dateien vor Umsetzung und vor Bereitstellung lesend per SFTP mit dem Server abgeglichen: identischer Ausgangsstand. Syntax und sechs vorhandene Regressionen bestanden; globale Ausrichtungsregression um SP-Erwartung ergänzt. Zehnseitige mPDF-Probe vor/nach Änderung und beide PDF-Pfade: identische Inhalte, Seitenzahl und vertikale Textpositionen; beide Ausgabewege koordinatengleich. Betroffene Seite in großer und 390-px-A4-Ansicht visuell geprüft. Grafikcheck erfolgreich, 98 vorbestehende Risikosignale im isolierten PHP-Umfang (keine Assets kopiert). SimplePdf/Klartext bleibt unverändert und über bestehende Regressionen abgesichert. Produktive Musterseite nicht erneut geprüft.

Eine Laufzeitdatei gemäß aktualisiertem Uploadmanifest im Projektordner bereitgestellt. Keine Migration; nach Nutzerupload PDF regulär neu erzeugen. Historische PDFs bleiben erhalten. Upload und Prüfung des neu erzeugten PDFs im Zielsystem offen. Rückweg: nur die SP-Ergänzung in der gemeinsamen Tabellenview entfernen; aktuelle Ausgangsdatei im `baseline`-Unterordner der Arbeitskopie.
