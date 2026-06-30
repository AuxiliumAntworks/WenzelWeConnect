# v1230 · Kommentar-Lead Submit-Fix

## Behoben
- Button „Kommentar als Lead speichern“ reagiert nun sichtbar beim Absenden.
- Formular erhält eindeutige IDs und einen Submit-Handler mit Validierung, Statusmeldung und Button-Sperre während des Speicherns.
- Leerer Kommentar zeigt sofort eine Meldung statt scheinbar ohne Reaktion zu bleiben.
- Backend-Route nutzt nun fachlich korrekt `offers.edit` statt `customers.edit`.

## Build
- Build-ID: `v1230_offer_comment_submit_fix`
