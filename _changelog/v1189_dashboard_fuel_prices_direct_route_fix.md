# v1189 Dashboard Treibstoffpreise Direct-Route Fix

## Problem
Die Treibstoffpreis-Tabelle wurde in der Haupt-Dashboard-Route eingebunden, aber nicht in der direkten Admin-Dashboard-Route `public/admin/index.php`.

Je nach Serverrouting wird `/admin` über `public/admin/index.php` geladen. In diesem Fall war die Tabelle am Dashboard nicht sichtbar.

## Lösung
- Treibstoffpreis-Cache und Renderer zusätzlich in `public/admin/index.php` integriert.
- Tabelle wird dort ganz unten vor dem Footer angezeigt.
- Cache bleibt 60 Minuten gültig.
- Superadmins erhalten weiterhin den Button „Aktualisieren“.
- Migration `139_dashboard_fuel_price_cache.sql` bleibt unverändert.

## Prüfung
- `public/admin/index.php`: PHP-Syntaxprüfung erfolgreich
- `public/index.php`: PHP-Syntaxprüfung erfolgreich
