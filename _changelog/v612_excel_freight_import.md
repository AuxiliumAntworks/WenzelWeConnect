# v612 – Excel-Frachtkostenimport

- XLSX/XLSM-Unterstützung im bestehenden Frachtkosten-Import ergänzt.
- Schema der Datei `Matrix_LDM.xlsx` umgesetzt:
  - Zeile 1: Land
  - Zeile 2: Preisart (Lademittel oder Sendung)
  - Zeile 3: Zonen
  - Zeilen 4–7: PLZ-Bereiche
  - Zeile 8: Matrixkopf mit Fracht, RP und Gesamt
  - ab Zeile 9: Preisstaffeln
- Je Zone wird ausschließlich die Spalte `Gesamt` importiert.
- `LDM` wird als `Lademeter` und als Tarifbasis `LDM` erkannt.
- Dezimale LDM-Staffeln wie 1,5 / 2,5 bleiben über die Zeilenbezeichnung erhalten.
- CSV-Import bleibt vollständig kompatibel.
- Altes binäres XLS wird nicht direkt unterstützt; Datei muss als XLSX gespeichert werden.
