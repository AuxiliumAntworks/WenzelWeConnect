# Treibstoff-PDF: Hinweis ohne Spaltenumbruch

Stand 09.10.2026: vier PHP-Dateien im Projektordner bereitgestellt; Nutzerupload und neue Zielsystemausgabe offen.

Die produktive PDF zeigt „je weitere € 0,035 ein weiteres % Zuschlag“ vollständig in der ersten Drittelspalte; dadurch bricht „Zuschlag“ um. Ausschließlich Treibstoff-Hinweiszeilen mit „je weitere“ und ansonsten leeren Zellen werden nun in voller Tabellenbreite ausgegeben. Preiszeilen behalten ihre drei Spalten, Schriftgröße und Abstände. Beide HTML-PDF-Pfade verwenden dieselbe View. Keine Datenänderung, kein Zwangs-Nowrap, keine Schriftverkleinerung, kein dynamischer Colspan. Sehr lange andere Hinweise dürfen weiterhin an der vollen Seitenbreite umbrechen. Webformulare und Kopf-Rücksprünge bleiben unberührt.

## Prüfung

Produktive PDF lesend visuell geprüft. Vier Quelldateien vor Umsetzung und Bereitstellung ausschließlich lesend mit dem Server abgeglichen (identisch). Isolierte Arbeitskopie `/private/tmp/weconnect-fuel-note-20261009`. Neuer Regressionstest reproduziert den Fehler und prüft beide Ausgabewege, nachfolgende Preiszeilen, leere Spalten, zusätzliche Werte, mehrere Hinweise, Abgrenzung zu anderen Staffeln und vollständige Klartextwerte. Bestehende Kompakt-/SVS-/Staffelregressionen und Syntax bestanden. Tatsächlich gerenderte PDF vor/nachher textgleich; der vollständige Satz liegt in beiden Ausgabewegen auf einer Grundlinie. A4- und 390-px-Probe sowie Seitenumbruchprobe visuell geprüft. Die vorhandene Trennung von Tabellenkopf/-körper und deren Seitenumbruchverhalten bleibt bestehen. Keine produktive Angebotsspeicherung oder PDF-Neuerzeugung durch den Agenten. Grafikcheck ohne neues Signal in betroffenen Views.

## Upload und Abschluss

Vier Dateien aus `treibstoff-pdf-hinweis-upload.json` gemeinsam hochladen, Adapter-Signatur/View vor den Aufrufern. Vorher Serverversionen sichern und parallele Änderungen erhalten. Keine Migration, keine CSS-/JS-Assetänderung. Änderung gilt für neu erzeugte mPDF-Ausgaben, historische PDFs bleiben erhalten. Der native Textweg bleibt unverändert. Rückweg: nur diesen Diff zurücknehmen, kein Datenbankrestore.

Offen: Nutzerupload und visuelle Prüfung der regulär neu erzeugten Angebots-PDF im Zielsystem. Abschlusskriterium: der genannte Satz steht in einer Zeile, Preise und Ausrichtung bleiben erhalten.
