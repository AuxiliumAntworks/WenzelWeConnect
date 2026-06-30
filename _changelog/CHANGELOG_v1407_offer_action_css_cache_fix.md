# v1407 – Angebots-Aktionsfläche: CSS-Cache korrigiert

## Korrektur
- Cache-Busting für `public/assets/admin/admin-pro.css` von `v=1377` auf `v=1407` erhöht.
- Dadurch werden die in v1405 ergänzten Styles der Angebots-Aktionsfläche zuverlässig neu geladen.
- Diagnose-Buildmarker der Angebotsdetailseite auf `v1407_offer_action_css_cache_fix` aktualisiert.

## Ursache
Die HTML-Struktur der neuen Aktionsfläche wurde bereits ausgeliefert, der Browser bzw. ein vorgeschalteter Cache konnte aber weiterhin die ältere CSS-Datei unter derselben Versionskennung verwenden. Dadurch erschien die Seite unformatiert oder teilweise falsch formatiert.

## Migration
Keine Datenbankmigration erforderlich.
