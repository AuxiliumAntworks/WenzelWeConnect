# v379 – Angebot bearbeiten: Fehler 500 beim Speichern behoben

## Korrektur
- Die Speichern-Logik von `/admin/offers/edit/` wurde gegen fehlende optionale Datenbankspalten abgesichert.
- Optionale Felder werden nur noch geschrieben, wenn die jeweilige Spalte in `offers` tatsächlich existiert.
- Dadurch führt eine noch nicht vollständig ausgeführte Teilmigration nicht mehr zu einem HTTP 500.

## Zusätzlich
- Kompatibilitätsmigration `093_offer_save_optional_columns_guard.sql` ergänzt.
- Prüft und ergänzt bei Bedarf:
  - `offers.sales_reminder_days`
  - `offer_service_options.transit_time`
  - `offer_service_options.scale_json`

## Hintergrund
Der Fehler trat sehr wahrscheinlich auf, weil Live-Datenbank und Codepaket nach den letzten Leistungs-/Staffel-Erweiterungen nicht exakt denselben Schema-Stand hatten.
