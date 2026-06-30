# v1199 Lead Termin: Ort aus Kundenstammdaten übernehmen

## Neu

Im Lead-Formular wird bei Leadart `Termin` ein Button ergänzt:

- `Ort aus Kundenstammdaten übernehmen`

## Funktion

- Der Button liest die zum ausgewählten Unternehmen gespeicherten Kundenadressen.
- Bei genau einer Adresse wird diese direkt in das Feld `Ort` übernommen.
- Bei mehreren Adressen wird eine Auswahl angezeigt; die Standardadresse wird bevorzugt.
- Bei Microsoft-Teams-Terminen bleibt der Ort weiterhin `Microsoft Teams`; der Button wird ausgeblendet.
- Wenn kein Unternehmen oder keine Kundenadresse vorhanden ist, erscheint ein verständlicher Hinweis.

## Technische Details

- Kundenadressen werden serverseitig aus `customer_addresses` geladen und als JSON-Datenbasis im Formular bereitgestellt.
- Die Übernahme erfolgt rein im Formular; gespeichert wird weiterhin erst über den regulären Speichern-Button.
