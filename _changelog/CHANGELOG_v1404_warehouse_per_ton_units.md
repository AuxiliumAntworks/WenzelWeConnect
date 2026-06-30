# v1404 – Lagerlogistik: Abrechnung je Tonne

## Erweiterung

Der Lagerlogistik-Baustein unterstützt nun die Abrechnungseinheit **je Tonne**.

### Lagerkosten

Neue Einheiten:

- je Tag je Tonne
- je Woche je Tonne
- je Monat je Tonne
- je Jahr je Tonne

Die bestehenden Varianten je Lademittel und pauschal bleiben erhalten.

### Weitere Lagerlogistik-Module

Die Einheit **je Tonne** wurde zusätzlich ergänzt bei:

- Einlagern
- Auslagern
- Auftragsabwicklung und Dokumentation
- Kommissions-Auslagerung und Bereitstellung Transport
- Seriennummernerfassung
- Beauftragte Sonderleistungen

## Technische Hinweise

- Speicherung erfolgt weiterhin innerhalb der bestehenden JSON-Daten des Bausteins.
- Keine Datenbankmigration erforderlich.
- Bestehende Lagerlogistik-Bausteine und Vorlagen bleiben kompatibel.
- Erfassung, Bearbeitung und PDF-Ausgabe verwenden dieselbe zentrale Einheitendefinition.
