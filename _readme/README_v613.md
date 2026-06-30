# v613 – Excel-Frachtkostenimport

Der XLSX-Reader benötigt auf dem Server:

- PHP `ZipArchive`
- PHP DOM (`DOMDocument`, `DOMXPath`)

Das reale Tabellenblatt wird über die Workbook-Relations ermittelt. Für Formelzellen wird der von Excel gespeicherte Ergebniswert verwendet. Die Datei muss daher vor dem Upload in Excel oder LibreOffice gespeichert worden sein, damit aktuelle Formelwerte im XLSX enthalten sind.
