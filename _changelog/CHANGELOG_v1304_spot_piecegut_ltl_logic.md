# v1304 – Frachtkosten SPOT: Stückgut als LTL-Logik

## Neu
- Neue Anfrageart **Stückgut** zusätzlich zu **LTL** und **FTL**.
- Stückgut nutzt fachlich dieselbe Eingabe- und Datenlogik wie LTL:
  - Relationen / Länderbereiche
  - mehrere Positionen je Relation
  - Lademittel, Anzahl, Abmessungen, Höhe, Gewicht, Beschreibung
  - ADR, B2C, Aviso, Ladebordwand
  - Positionspreise und berechnete Preisantwort

## Umgesetzt
- Preisanfragen: Auswahl **LTL / Stückgut / FTL** in Neuanlage und Bearbeitung.
- Preisanfragen-Übersicht: Filter **Stückgut** ergänzt.
- Preisanfragen-Detailseite: Typ-Badge und Transportdaten geben **Stückgut** korrekt aus.
- Mail zur Preisanfrage: Art wird als **Stückgut** ausgegeben.
- Übernahme in den Baustein **Frachtkosten SPOT**: Stückgut-Zeilen werden als eigener Typ übernommen, aber wie LTL geflattet.
- Frachtkosten-SPOT-Baustein: Direkteingabe erlaubt bei LTL-/Stückgut-Relationen die Auswahl **LTL** oder **Stückgut**.
- PDF-Ausgabe: Überschrift lautet bei entsprechenden Zeilen **Stückgut Tagespreis** statt LTL.

## Technisch
- Interner Typ: `piecegut`.
- Alias-Unterstützung: `stueckgut`, `stückgut`, `sg` werden auf `piecegut` normalisiert.
- Bestehende LTL- und FTL-Datensätze bleiben unverändert kompatibel.
