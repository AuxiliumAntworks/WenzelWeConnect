# Repository-Anweisungen

## Betriebshandbuch pflegen

Bei jeder Änderung mit Auswirkungen auf Betrieb, Administration oder Übergabe muss im selben Arbeitspaket die Dokumentation unter `_manual/` aktualisiert werden.

Das gilt insbesondere für:

- Servertools, PHP-Erweiterungen, Webserver, Pfade und Dateirechte
- `.env`-Schlüssel, Secrets, Verschlüsselung und Authentifizierung
- Microsoft Entra/Graph/Exchange, Shared Mailboxes, Kalender und OneDrive
- Cronjobs, Webhooks, Backups, Restore und Monitoring
- Deployment, Migrationen, externe Dienste und Datenimporte
- neue Adminbereiche, Rollen oder Notfallabläufe

Immer auch `_manual/CHANGELOG.md` ergänzen. Keine echten Secrets, Tokens, Kennwörter oder personenbezogenen Zugangsdaten dokumentieren. Bei neuen externen Runtime-URLs zusätzlich `_docs/externe-quellen.md` aktualisieren.
