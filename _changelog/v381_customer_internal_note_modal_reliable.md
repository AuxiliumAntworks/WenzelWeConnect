# v381 – Kundennotiz-Popup zuverlässig anzeigen

## Korrigiert
- Interne Kundennotiz wird bei Kundenauswahl jetzt zusätzlich live per Admin-Endpoint geladen.
- Popup ist nicht mehr ausschließlich vom `data-internal-note` im Select abhängig.
- Change- und Input-Event werden berücksichtigt.
- Fallback-Hinweis unter dem Kundenfeld eingebaut, falls ein Browser/JS-Konflikt das Modal blockiert.
- Editor.js-/JSON-Inhalte werden serverseitig als Klartext zurückgegeben.

## Neuer Endpoint
- `/admin/offers/customer-internal-note?customer_id=ID`
