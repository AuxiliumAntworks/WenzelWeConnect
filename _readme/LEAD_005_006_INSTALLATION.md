# Installation LEAD-005 / LEAD-006

1. Migration `database/migrations/097_lead_outlook_calendar_sync.sql` ausführen (Runtime-Setup ist zusätzlich vorhanden).
2. In Entra ID delegierte Berechtigungen aktivieren: `User.Read`, `Calendars.ReadWrite`, `offline_access`, `openid`, `profile`, `email`.
3. Redirect URI ergänzen: `https://weconnect.wenzel-logistics.com/admin/leads/microsoft/callback`
4. Im Lead-Bereich je User „Microsoft Kalender verbinden“ ausführen.
5. Der Kalender `Wenzel Offer` wird automatisch angelegt.
