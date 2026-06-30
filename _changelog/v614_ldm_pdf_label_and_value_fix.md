# v614 – LDM-Ausgabe im PDF korrigiert

- LDM-Staffeln werden im PDF als Dezimalwerte ausgegeben, z. B. `1,00`, `1,50`, `2,00`.
- Der intern zur Sortierung gespeicherte Wert `100` wird nicht mehr als sichtbare Menge ausgegeben.
- Die erste Spaltenüberschrift wird aus der Tarifbasis abgeleitet:
  - LDM: `Lademeter`
  - KG: `Gewicht`
  - SHIPMENT: `Sendung`
  - Standard: `Paletten`
- Korrektur gilt für mPDF und den nativen PDF-Fallback.
