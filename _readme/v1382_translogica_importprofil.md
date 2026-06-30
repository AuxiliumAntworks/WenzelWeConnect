# v1382 – Importprofil Translogica-Umsätze

## Profil

- **Name:** Translogica Umsatzexport (Header-CSV)
- **Quelle:** fest `translogica`
- **Parser:** Kopfzeilen-Mapping
- **Trennzeichen:** Komma
- **Encoding:** UTF-8
- **Dateimuster:** `^Translogica[_ -]+Umsaetze(?:[_ -].*)?\.csv$`
- **Zuordnungsschlüssel:** `S_ID_TRANSLOGICA_ADR`
- **Dubletten-/Upsert-Schlüssel:** `S_UMSATZ_ID`
- **Periode:** `S_DATE`
- **Währung:** EUR (Systemstandard)

## Feldmapping

| Internes Feld | CSV-Spalte |
|---|---|
| Externe Umsatz-ID | `S_UMSATZ_ID` |
| Translogica-Adress-ID | `S_ID_TRANSLOGICA_ADR` |
| Kundennummer Quelle | `S_CUSTOMERNO` |
| Kundenname Quelle | `S_KUNDE` |
| Team | `S_TEAM` |
| Disponent | `S_DISPATCHER` |
| Periode | `S_DATE` |
| Umsatz | `S_TOTAL_SALES` |
| Kosten | `S_TOTAL_COSTS` |
| Deckungsbeitrag | `S_CONTRIBUTIONMARGIN` |
| Deckungsbeitrag in Prozent | `S_CONTRIBUTIONMARGIN_PERCENT` |

`SOURCE_LINE` wird bewusst nicht importiert. Das Feld dient ausschließlich zur Rückverfolgung auf die ursprüngliche Quelldatei.

## Validierung der bereitgestellten Datei

- 35.483 Datenzeilen
- 35.483 eindeutige Umsatz-IDs
- keine fehlende Translogica-Adress-ID
- alle Datumswerte gültig
- alle Betragswerte numerisch
- Deckungsbeitrag entspricht in sämtlichen Datensätzen `Umsatz - Kosten`
- importierter DB-Prozentsatz entspricht in sämtlichen Datensätzen dem rechnerischen Wert

## Installation

Migration `170_translogica_revenue_import_profile.sql` ausführen. Danach wird die Datei `Translogica_Umsaetze_2010-2025.csv` automatisch dem neuen Profil zugeordnet.
