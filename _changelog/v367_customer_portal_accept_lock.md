# v367 Kundenportal: angenommene Angebote sperren

## Umsetzung
- Wenn ein Angebot bereits angenommen wurde, werden im Kundenportal keine Aktionsbuttons mehr angezeigt.
- Stattdessen erscheint eine Statusmeldung mit Datum und Uhrzeit der Annahme.
- Grundlage ist bevorzugt `accepted_at`, Fallback ist `customer_response_at`.
- POST-Aktionen auf bereits angenommene Angebote werden serverseitig blockiert und auf die Bestätigungsansicht zurückgeführt.

## Hinweise
- Keine Migration erforderlich.
- Bestehende Ampel-/Badge-Logik bleibt unverändert.
