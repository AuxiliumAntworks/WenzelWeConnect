# v1232 – Kundendetail: Leads & Aktivitäten mit Livefilter

## Neu
- Auf `/admin/customers/show?id=...` wurde im Bereich **Leads & Aktivitäten** eine Filterleiste ergänzt.
- Livesuche über Betreff, Angebot, Verantwortlichen, Lead-Art, Status und Datum.
- Filter nach Lead-Art.
- Filter nach Status.
- Zurücksetzen-Button für alle Filter.
- Dynamische Anzeige der sichtbaren Trefferanzahl.
- Keine Seitenaktualisierung notwendig.

## Technisch
- Jede Lead-Zeile erhält `data-search`, `data-type` und `data-status`.
- Clientseitige Vanilla-JS-Filterung ohne zusätzliche Abhängigkeiten.
- Anzeigegrenze von 50 auf 100 Kundeneinträge erhöht, damit die Historie sinnvoll filterbar bleibt.
- Build-ID aktualisiert auf `v1232_customer_leads_live_filter`.
