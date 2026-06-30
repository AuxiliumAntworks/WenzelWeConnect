# v1286 – Preisanfrage senden: ID-/Redirect-Fix

## Problem
Beim Senden einer neuen Schnell-/Spot-Preisanfrage konnte im Adminbereich die Seite **„Preisanfrage nicht gefunden“** erscheinen.

Wahrscheinliche Ursache: Nach dem INSERT wurde die neue Datensatz-ID nicht zuverlässig ermittelt. Dadurch konnte die Anwendung auf `/admin/offers/price-requests/show?id=0` bzw. eine nicht ladbare ID weiterleiten.

## Umsetzung
- ID-Ermittlung nach dem INSERT abgesichert.
- Fallback über `SELECT LAST_INSERT_ID()` ergänzt.
- Zusätzlicher Fallback über den gerade gespeicherten Datensatz ergänzt.
- Erstellung der Preisanfrage und Zuordnung der Disponenten transaktional abgesichert.
- Mailversand erfolgt erst nach erfolgreichem Commit und nur mit validierter Request-ID.
- Bestehende Tabellenstruktur defensiv nachgezogen:
  - `spot_price_requests.id` als `AUTO_INCREMENT`
  - `spot_price_request_dispatchers.id` als `AUTO_INCREMENT`
- Nach dem Erstellen wird die Preisanfrage vor dem Redirect nochmals geladen. Wenn das nicht gelingt, erscheint eine konkrete technische Fehlermeldung statt einer irreführenden 404-Seite.

## Geänderte Datei
- `public/index.php`

## Prüfung
- `php -l` für alle PHP-Dateien: OK
- ZIP-Integrität: OK
