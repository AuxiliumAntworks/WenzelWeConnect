# v1287 – Preisanfrage speichern stabilisiert, Superadmin-Löschung

## Behoben
- Neue schnelle Preisanfrage konnte nach Klick auf „Preisanfrage an Disponenten senden“ unter bestimmten Tabellenständen mit „Preisanfrage konnte nicht gespeichert werden“ abbrechen.
- Die Schema-Reparatur für `spot_price_requests` und `spot_price_request_dispatchers` wurde robuster gemacht:
  - fehlende Basisspalten werden nachgezogen,
  - ID-Spalten werden defensiv geprüft,
  - AUTO_INCREMENT wird repariert, sofern der Datenbankstand es zulässt,
  - wenn AUTO_INCREMENT auf Alt-Tabellen trotzdem nicht greift, wird eine manuelle ID als Fallback gesetzt.
- Disponenten-Zuordnungen werden ebenfalls robust gespeichert, auch wenn `spot_price_request_dispatchers.id` in Altständen nicht korrekt als AUTO_INCREMENT definiert ist.

## Neu
- Superadmins können Preisanfragen löschen.
- Lösch-Button in der Preisanfragen-Übersicht für Superadmins.
- Lösch-Button auf der Preisanfragen-Detailseite für Superadmins.
- Serverseitige Absicherung: Direktaufruf der Löschroute ist für Nicht-Superadmins gesperrt.

## Technisch
- Neue Route: `/admin/offers/price-requests/delete`
- Abhängige Disponenten-Zuordnungen werden beim Löschen entfernt.
- Löschaktion wird im Audit-Log protokolliert.
- Build-ID: `v1287_price_request_save_delete_fix`
