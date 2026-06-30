# v451 – Kundenanlage Nummernkreis Hard-Fix

## Behoben
- Kundenanlage brach bei veraltetem oder kollidierendem Kundennummernkreis mit HTTP 500 ab.
- Create-Formular übergibt keine feste Nummernkreis-Vorschau mehr als tatsächliche Nummer.
- Bei Neuanlage wird serverseitig garantiert eine freie Hauptkundennummer verwendet.
- Duplicate-Key-Fehler bei `main_customer_number` werden einmal automatisch mit einer freien Nummer erneut versucht.
- Audit-Logging kann die Kundenanlage nicht mehr abbrechen.

## Technisch
- Neue Hilfsfunktionen `customer_number_exists()` und `reserve_unique_customer_number()`.
- POST-Handling `/admin/customers/create` robust gegen veraltetes `customer_number_next`.
