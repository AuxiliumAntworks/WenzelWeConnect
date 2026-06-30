# v448 Benutzer-Einladungsmail

- Admin-Benutzerliste um Aktion „Einladung senden“ erweitert.
- Einladungslink mit sicherem Einmal-Token ergänzt.
- Neue öffentliche Route `/admin/login/invite` zum Aktivieren des Zugangs und Setzen eines Passworts.
- Token sind 7 Tage gültig und werden nach Verwendung gesperrt.
- Bestehende offene Token eines Benutzers werden beim erneuten Senden invalidiert.
- Versand nutzt die vorhandenen zentralen Maileinstellungen inklusive SMTP/Microsoft Graph/PHP mail.
- Audit-Logging für erfolgreiche und fehlgeschlagene Einladungen ergänzt.
