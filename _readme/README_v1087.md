# Microsoft-Teams-Besprechungen

Bei Leads vom Typ „Termin“ kann die Option „Microsoft-Teams-Besprechung erstellen“ aktiviert werden. Beim Outlook-Abgleich erzeugt Microsoft Graph den Teams-Link automatisch. Voraussetzung ist eine aktive Microsoft-365-Kalenderverbindung mit `Calendars.ReadWrite`.

Nach der Installation kann die Migration `database/migrations/126_lead_teams_meeting.sql` ausgeführt werden. Die Anwendung ergänzt fehlende Felder auch automatisch.
