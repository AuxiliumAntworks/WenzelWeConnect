# v450 – Kundenanlage: Nummernkreis-/Weiterleitungsfehler nach Anlage behoben

## Behoben
- Fehler 500 nach erfolgreicher Kundenanlage abgefangen.
- Kundennummern-Initialisierung gegen ältere/abweichende `offer_settings`-Tabellenstände abgesichert.
- Automatische Kundennummernvergabe mit Fallback versehen, damit ein Nummernkreisproblem die Kundenanlage nicht mehr blockiert.
- Detailseite `/admin/customers/show` robust gemacht, falls optionale Tabellen `customer_system_numbers`, `customer_contacts` oder `customer_addresses` fehlen.
- Kundendetail-Ausgabe gegen fehlende optionale Kundenspalten abgesichert.

## Technisch
- Neue Kompatibilitätsfunktion `upsert_offer_setting_compat()` für dynamische `offer_settings`-Spalten.
- `reserve_customer_number()` fängt Nummernkreisfehler ab und erzeugt im Fehlerfall eine sichere Zeitstempelnummer.
