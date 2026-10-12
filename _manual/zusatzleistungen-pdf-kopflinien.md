# Zusatzleistungen: Linien unter den PDF-Spaltenüberschriften

09.10.2026 – Nutzerauftrag ausschließlich für das Angebots-PDF, anschließend präzisiert: eine durchgehende dünne Linie unter „Leistung“ und „Aufpreis / Hinweis“.

Die gemeinsame View `app/Views/offers/service-options/pdf.php` ergänzt unter beiden Überschriften eine neutrale graue Linie (0,2 mm, #999), entsprechend dem vorhandenen `pdf.table.header`-Muster in `app/Views/offers/pdf/styles.php` und `_docs/grafik-und-designregeln.md`, Abschnitt „PDF-Elementnamen“. Die Linie wird als ein gemeinsames HR in einer statischen, beide Spalten überspannenden Zeile innerhalb von THEAD ausgegeben, damit sie im bestehenden mPDF-simpleTables-Modus sichtbar bleibt und bei Seitenumbrüchen wiederholt wird. Die bisherige Unterbrechung zwischen den Spalten entfällt. Normale Zell-Unterrahmen wurden im tatsächlichen Renderer nicht gezeichnet.

Beide Tabellen innerhalb der Zusatzleistungen, einschließlich „Weitere Laufzeiten“, verwenden denselben Kopf. Spaltenbreiten, Schriften, Beschriftungen, Inhalte, Preise, Reihenfolge, Bedingungen und gespeicherte Daten unverändert. Keine Änderungen an Webformularen, Rücksprungnavigation oder sonstigen Seiten. Keine Migration, kein neues Asset und keine Aktivierung erforderlich. Bereits gespeicherte PDFs/Archive werden nicht verändert; die Linien erscheinen bei neuer PDF-Erzeugung.

## Lokale Prüfung

- Ausgangsdatei vor/nach Vorbereitung ausschließlich lesend per SFTP GET mit strikter Hostschlüsselprüfung abgeglichen.
- PHP-Syntax und fünf bestehende Regressionen bestanden: Service-Options-Renderer, zusätzliche Laufzeiten im Gruppen-PDF, zusätzliche Laufzeiten-PDF, Leistungsreihenfolge und Mandanten-PDF-Leistungen.
- Synthetisches Angebot vor/nach Änderung gerendert: beide Spaltenüberschriften unterstrichen, PDF-Textausgabe unverändert. Zusätzlich vierseitige Probe für bisherigen und Mandanten-Renderer, lange Inhalte und wiederholten Tabellenkopf nach Seitenumbruch vollständig visuell geprüft. Schmale A4-Vorschau bei 390 px geprüft. Bestehender SimplePdf-Fallback weiterhin inhaltlich geprüft; dessen einfache Textdarstellung bleibt unverändert. Bereits vorhandene PHP-Deprecation in `SimplePdf::text()` nicht Teil dieses Auftrags.
- Keine produktive Angebotsänderung, Freigabe oder Versandaktion ausgeführt.

## Bereitstellung und offene Abnahme

Zum Nutzerupload liegt ausschließlich die genannte PDF-View als Laufzeitänderung im normalen Projektordner bereit. Paketnachweis: `zusatzleistungen-pdf-kopflinien-upload.json`. Nutzerupload und Prüfung eines neu erzeugten PDFs im Zielsystem bleiben offen. Abschlusskriterium: sichtbare durchgehende dünne Linie unter beiden Spaltenüberschriften auch bei wiederholtem Tabellenkopf.

Rückweg: gesicherte Ausgangsdatei aus `/private/tmp/weconnect-service-header-lines-m93b7f9x/baseline/app/Views/offers/service-options/pdf.php` nach Abgleich paralleler Änderungen zurückübernehmen. Keine Datenbankrücksicherung.

## Präzisierung: durchgehende Linie

Isoliert unter `/private/tmp/weconnect-continuous-header-lrkxprfo` vorbereitet. Aktuelle Serverdatei vor und unmittelbar vor Bereitstellung lesend abgeglichen; identisch mit der lokalen Ausgangsdatei. Fünf bestehende Regressionen und PHP-Syntax bestanden. Vorher-/Nachher-PDF-Text identisch; bestehender und Mandanten-PDF-Pfad, 48 Leistungen über vier Inhaltsseiten mit wiederholten Köpfen sowie 390-px-A4-Vorschau visuell geprüft. Bestehendes `pdf.table.header`-Muster (0,2 mm, #999), Spalten und Inhalte erhalten. Grafikrichtliniencheck ohne Fehler beendet; 468 vorbestehende Risikosignale außerhalb der bearbeiteten PDF-View. Keine Webseite oder Kopf-Rücksprungaktion betroffen.

Nur `app/Views/offers/service-options/pdf.php` hochladen; danach PDF neu erzeugen. Keine Migration oder Cache-/Asset-Aktivierung. Zielsystemabnahme nach Nutzerupload weiterhin offen. Aktueller Rückweg: gesicherte Ausgangsdatei unter `/private/tmp/weconnect-continuous-header-lrkxprfo/baseline/app/Views/offers/service-options/pdf.php`, nur nach Abgleich paralleler Änderungen.
