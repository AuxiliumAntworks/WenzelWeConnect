# v1013 – Frachtimport mit bestehendem Zonenmodell

- Excel-Metazeile `Land | PL` wird korrekt erkannt; `Paletten` wird nicht mehr fälschlich als Land `PA` interpretiert.
- Tarifmatrizen ohne PLZ-Zuordnungen legen kein leeres Zonenmodell mehr an.
- Für den Import muss ein bestehendes aktives Zonenmodell desselben Landes mit exakt denselben Zonennummern gewählt werden.
- Passende Zonenmodelle werden automatisch ermittelt und in der Importmaske angeboten.
- Hinweise `Zone X enthält keine PLZ-Bereiche` werden bei reinen Tarifmatrizen nicht mehr ausgegeben.
- Lademittel und Gewicht aus den Excel-Metadaten werden für die Finalisierung vorbelegt.
