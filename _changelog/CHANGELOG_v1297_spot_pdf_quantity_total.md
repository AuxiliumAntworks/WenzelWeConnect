# v1297 – SPOT-PDF: Gesamtpreis multipliziert Anzahl × Einzelpreis

## Korrektur
- Tagespreis-/SPOT-Gesamtpreis im PDF wird jetzt ausdrücklich als Summe aus **Anzahl der Lademittel × Einzelpreis je Position** berechnet.
- Das Feld `price` wird fachlich als **Einzelpreis** behandelt, nicht als bereits fertiger Positionsgesamtpreis.
- Leere oder ungültige Mengen werden defensiv als `1` behandelt, damit vorhandene Einzelpreise nicht auf `0,00 EUR` fallen.

## Zusätzlich
- Preis-/Mengenparser robuster gemacht für Eingaben wie `85,00 EUR`, `EUR 85,00`, `1.250,50`.
- Berechnete Preisantwort in Preisanfragen multipliziert LTL-Menge jetzt ebenfalls mit dem Einzelpreis.
- Live-Gesamtpreis bei Preisantworten aktualisiert sich auch bei Änderung der Anzahl.
- Eingabefelder/Tabellenüberschriften im SPOT-Kontext auf **Einzelpreis** präzisiert.

## Build
- Build-ID: `v1297_spot_pdf_quantity_total`
