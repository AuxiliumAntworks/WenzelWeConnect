# v1137 – KAL-200 Frachtkosten im Angebot neu aufsetzen

## Neu
- Frachtkosten-Assistent im Angebot ergänzt: Absendebereich, Empfängerland/-bereich, Lademittel, Gewicht, Höhe und Stapelbarkeit erfassen.
- Assistent sucht automatisch eine passende aktive Stammmatrix anhand der Frachtdaten.
- Wenn keine Matrix gefunden wird, wird der Import-/Anlageweg klar angezeigt.
- Automatische Namenslogik vorbereitet: Absendebereich → Empfängerbereich, optional mit Zonenanzahl.

## Architektur
- Neue Angebotsmatrix-Schicht vorbereitet:
  - `offer_freight_matrices`
  - `offer_freight_matrix_rows`
  - `offer_freight_matrix_cells`
  - `offer_freight_price_adjustments`
- Angebotsmatrix-Snapshot wird aus den bestehenden Angebotsfrachtzeilen synchronisiert.
- Stammmatrix bleibt unverändert; Angebotsbearbeitung arbeitet weiterhin auf Angebotsdaten.

## Preiswartung
- Zonenweise Preiserhöhungen werden zusätzlich in `offer_freight_price_adjustments` protokolliert.
- Snapshot wird nach Übernahme, Speichern, Zeilenlöschung, Zeilenergänzung, Excel-Import, Grunddatenänderung und zonenweiser Preiserhöhung synchronisiert.

## Sicherheit
- Bestehende Live-Tabellen bleiben kompatibel.
- Neue Tabellen werden defensiv mit `CREATE TABLE IF NOT EXISTS` angelegt.
- PDF-Ausgabe bleibt auf der bestehenden stabilen Angebotsfrachtlogik, während die neue Angebotsmatrix-Schicht parallel aufgebaut wird.
