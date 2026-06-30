# WeConnect v1396

## Inhalt

Anpassung der Kundenübersicht `/admin/customers/`:

- getrennte Spalten `Umsatz 26` und `Umsatz`
- nur Beträge in den Tabellenzeilen
- alphabetischer Filter ohne Bezeichnung `Index`
- gleichmäßige Verteilung des Filters über die Seitenbreite
- Straße als zweite Zeile unter PLZ und Ort

Die Umsatzanzeige bleibt auf Benutzer mit `revenue.view` beschränkt. Die performante gruppierte Abfrage für die aktuell sichtbaren Kunden sowie der fünfminütige Sitzungscache bleiben unverändert.

## Installation

Dateien über den bestehenden Programmstand kopieren. Keine Datenbankmigration erforderlich.
