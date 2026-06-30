# v593 – Kalender-Synchronisierung in Microsoft Login integriert

## Änderungen

- Die persönliche Outlook-Kalenderverbindung wurde aus der Lead-Übersicht entfernt.
- Die Kalender-Synchronisierung ist jetzt zentral unter **System & Kontrolle → Microsoft Login** integriert.
- Der Bereich zeigt:
  - Verbindungsstatus des aktuell angemeldeten Users
  - verbundenes Microsoft-365-Konto
  - verwendeten Kalender „Wenzel Offer“
  - benötigte Microsoft-Graph-Berechtigungen
  - separate Redirect-URI für die Kalender-Autorisierung
  - letzten Synchronisationsfehler, sofern vorhanden
- Verbindung und Trennung des persönlichen Kalenders erfolgen direkt auf der Microsoft-Login-Seite.
- OAuth-Erfolg und OAuth-Fehler leiten zurück zur zentralen Microsoft-Login-Seite.
- Die Lead-Übersicht bleibt auf Lead-Verwaltung und Filterung fokussiert.

## Technische Hinweise

Die bestehende Microsoft-Entra-App benötigt weiterhin beide Web Redirect URIs:

- Login: `/admin/login/microsoft/callback`
- Kalender: `/admin/leads/microsoft/callback`

Die Kalenderverbindung bleibt benutzerspezifisch in `user_m365_calendar_connections` gespeichert.
