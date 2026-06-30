# v1147 – Gesendete Angebote erneut senden

## Änderung

Die Versandsperre wurde korrigiert: Ein bereits gesendetes Angebot darf weiterhin erneut per PDF-Mail oder Kundenportal-Link gesendet werden.

## Fachliche Logik

- Freigabe bleibt Voraussetzung für Kundenversand.
- Status `sent` / gesendet sperrt den erneuten Versand nicht mehr.
- Die bestehende Bearbeitungssperre für gesendete Angebote bleibt erhalten.
- Bearbeitung und Versand sind damit sauber getrennt.

## Geändert

- `public/index.php`
