# Microsoft-Kalender in den zentralen Einstellungen

Nach dem Update befindet sich die persönliche Kalender-Verbindung unter:

`System & Kontrolle → Microsoft Login`

Dort werden sowohl die allgemeine Microsoft-Login-Konfiguration als auch die persönliche Outlook-Kalenderverbindung verwaltet.

## Microsoft Graph Scopes

`openid profile email offline_access User.Read Calendars.ReadWrite`

## Entra Redirect URIs

- `https://weconnect.wenzel-logistics.com/admin/login/microsoft/callback`
- `https://weconnect.wenzel-logistics.com/admin/leads/microsoft/callback`
