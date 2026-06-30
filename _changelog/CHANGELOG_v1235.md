# v1235 Dashboard FX Direct Route

## Fix
- Dollarkurs EUR/USD wird jetzt auch auf der direkten Admin-Dashboard-Route `public/admin/index.php` angezeigt.
- Die vorherige Umsetzung lag primär in `public/index.php`; je nach Server-Rewrite wird `/admin/` jedoch direkt über `public/admin/index.php` ausgeliefert.

## Verbesserungen
- Wechselkursanzeige steht jetzt prominent direkt unter dem Dashboard-Header.
- Cache-Tabelle `dashboard_fuel_price_cache` wird bei Bedarf automatisch angelegt.
- Cache-Payload ist kompatibel mit der zentralen Route und der direkten Admin-Route.
- Build-Marker ergänzt: `v1235_dashboard_fx_direct_route`.

## Prüfung
- PHP-Syntaxprüfung für `public/index.php` und `public/admin/index.php` erfolgreich.
