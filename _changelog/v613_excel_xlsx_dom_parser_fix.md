# v613 – XLSX-Reader für Frachtkosten-Import korrigiert

- XLSX-Parsing von SimpleXML-Unterknoten auf DOMDocument/DOMXPath umgestellt.
- XML-Namespaces werden zuverlässig verarbeitet; gültige Excel-Zeilen bleiben nicht mehr leer.
- Erstes Tabellenblatt wird über `workbook.xml` und die Workbook-Relationships aufgelöst.
- Reale Excel-Zeilennummern bleiben erhalten, damit Land, Preisart, Zonen, PLZ und Matrixkopf korrekt erkannt werden.
- Formelzellen verwenden den im XLSX gespeicherten Ergebniswert aus `<v>`; damit werden ausschließlich die Werte der Spalten `Gesamt` importiert.
- Fehlermeldung „Excel-Datei enthält keine lesbaren Zeilen“ bei `Matrix_LDM.xlsx` behoben.
