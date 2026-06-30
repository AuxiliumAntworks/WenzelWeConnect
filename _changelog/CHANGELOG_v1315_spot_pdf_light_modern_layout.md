# v1315 – Frachtkosten SPOT PDF: leichter moderner Look

## Ziel
Die PDF-Ausgabe des Bausteins Frachtkosten SPOT / Tagespreis wurde visuell leichter und moderner aufgebaut. Die Darstellung soll weniger nach klassischer schwerer Tabelle aussehen und besser in ein hochwertiges Angebots-PDF passen.

## Geändert
- Leistungszeitraum und Regellaufzeit jetzt als reduzierte Meta-Zeile mit dezenter Trennlinie statt gefüllter Box.
- Route/Tagespreis-Headline mit schmalem Wenzel-Akzentbalken statt schwerem Hintergrund.
- Positionstabelle optisch entschlackt:
  - keine Außenrahmenbox mehr
  - dezente Linien statt Tabellenraster
  - kleinere, ruhige Spaltenüberschriften
  - mehr Weißraum und klarere Lesbarkeit
- Gesamtpreis nicht mehr als schwere Dark/Green-Box, sondern als elegante Abschlusszeile mit dünner Topline und rechtsbündigem Preis.
- Normale Schriftgröße bleibt im gesamten SPOT-PDF erhalten.

## Fachlich unverändert
- Einzelpreise werden weiterhin nicht je Position angedruckt.
- Gesamtpreis = Summe der Positionspreise.
- Anzahl der Lademittel beeinflusst den Preis weiterhin nicht.
- Disponenten-Kommentar wird nicht angedruckt.
- Optionen ADR/B2C/Aviso/Ladebordwand werden weiterhin strukturiert und dedupliziert ausgegeben.
- `{{pdf_pagebreak}}` im einleitenden Text vor der Matrix bleibt unterstützt.
