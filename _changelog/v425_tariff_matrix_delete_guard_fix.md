# v425 – Tarifmatrix: Zonen löschen endgültig stabilisiert

## Problem
Auf `/admin/settings/tariff-matrix` wurde eine Zone zwar technisch gelöscht, konnte aber direkt wieder aus dem Zonenmodell/Länder-Zonenbestand synchronisiert werden. Ursache war ein Cache-Effekt in `db_table_exists()` beim Lazy-Anlegen der Guard-Tabelle `freight_tariff_deleted_zones`.

## Fix
- `freight_deleted_zone_guard_ready()` prüft die Guard-Tabelle jetzt ohne gecachten Tabellenstatus.
- Die Guard-Tabelle wird zuverlässig im selben Request erkannt.
- Der Lösch-Guard wird vor dem Entfernen der Zone geschrieben.
- Der Papierkorb-Button sendet zusätzlich direkt `delete_zone_id` aus dem Hauptformular.
- Die bestehende Sortierung bleibt unverändert stabil.
