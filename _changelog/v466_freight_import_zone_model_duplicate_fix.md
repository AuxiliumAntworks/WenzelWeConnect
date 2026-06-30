# v466 – Fracht-Import: vorhandenes Zonenmodell wiederverwenden

## Behoben
- Fehler `SQLSTATE[23000] 1062 Duplicate entry ... uq_freight_zone_model_country_name` beim Frachtkosten-Import.
- Der Import versucht vorhandene Zonenmodelle mit gleichem Land + Name nicht mehr neu anzulegen.
- Bestehende Zonenmodelle werden sauber gefunden und wiederverwendet.
- Fehlende Zonen/PLZ-Bereiche werden idempotent ergänzt.
- Parallele/alte Datensätze führen nicht mehr zu HTTP 500.

## Technisch
- Neue Helper:
  - `wenzel_import_get_zone_model_by_country_name()`
  - `wenzel_import_ensure_zone_model_content()`
- `wenzel_import_create_zone_model()` arbeitet jetzt als `find-or-create`.
