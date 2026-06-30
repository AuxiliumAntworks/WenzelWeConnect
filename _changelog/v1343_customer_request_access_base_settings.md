# v1343 – Anfragezugang in den Kunden-Basiseinstellungen

## Änderung

- Das Register **„Anfragezugang“** wurde aus der Registerleiste der Kundenakte entfernt.
- Die vollständige Verwaltung des Anfragezugangs befindet sich nun auf **Kunde bearbeiten** bei den Basiseinstellungen.
- Dort bleiben verfügbar:
  - Zugriffscode und direkter Anfrage-Link
  - Kopierfunktionen
  - Aktiv-/Deaktivstatus
  - optionales Gültigkeitsdatum
  - Nutzungsanzahl und letzte Verwendung
  - Code neu generieren
- Nach Generierung oder Speicherung erfolgt der Rücksprung direkt zum Bereich `#customer-request-access` in den Basiseinstellungen.
- In der Kundenübersicht wird nur noch der Status des Anfragezugangs angezeigt; ein Link führt zu den Basiseinstellungen.

## Technik

- Build-ID: `v1343_customer_request_access_in_base_settings`
- Keine Datenbankänderung erforderlich.
- Bestehende Codes, Links, Nutzungsdaten und Berechtigungen bleiben unverändert.
