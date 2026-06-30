# v1371 – Umsatzimport: UTF-8-/Mojibake-Korrektur

## Behoben

- CSV-Felder werden im Auto-Modus einzeln auf UTF-8 geprüft.
- Binärdaten in technischen Vorspalten beeinflussen die Zeichenkodierung der Fachfelder nicht mehr.
- Korrekt kodierte Namen wie `Steirische Landesjägerschaft` bleiben unverändert.
- Typische Fehlkodierungen wie `JÃ¤gerschaft`, `MÃ¼ller` oder `SÃ¶hne` werden sicher normalisiert.
- Bereits importierte Kunden-, Team- und Disponentennamen können unter **Umsätze → Importläufe → Zeichenkodierung reparieren** korrigiert werden.
- Rohdaten-JSON und externe Kundenzuordnungen werden bei der Reparatur ebenfalls berücksichtigt.

## Datenbank

Keine neue Migration erforderlich.
