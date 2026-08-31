# Repository-Anweisungen

## Verbindliche Architekturregel: Monolith nicht erweitern

Diese Regel gilt repositoryweit und für jede neue Funktion, Weiterentwicklung sowie fachliche Fehlerbehebung:

- Keine neue Route, Geschäftslogik, Datenbankabfrage, Formularverarbeitung oder fachliche HTML-/JavaScript-Ausgabe in `public/index.php` ergänzen.
- Die unter `app/Services/RouteHandlers/` liegenden Übergangs-Handler dürfen nicht um neue Fachlogik erweitert werden. Muss ein dort vorhandener Ablauf weiterentwickelt werden, ist der betroffene Teil zuerst in einen benannten Controller, Service und gegebenenfalls eine View unter `app/` auszulagern.
- Neue HTTP-Pfade ausschließlich deklarativ in `app/Http/routes.php` mit expliziter Zugriffsregel registrieren.
- Controller koordinieren Request und Response; Geschäfts- und Integrationslogik gehört in Services; Darstellung gehört in Views beziehungsweise klar abgegrenzte Frontend-Assets.
- Gemeinsam verwendete Logik nicht in neue globale Funktionen des Frontcontrollers schreiben, sondern in wiederverwendbare Klassen unter `app/` verschieben.
- Jede Weiterentwicklung benötigt zur neuen Struktur passende Regressionstests. Bestehende Tests dürfen nicht wieder auf fachliche Route-Blöcke in `public/index.php` ausgerichtet werden.

Ausnahmen sind ausschließlich technisch notwendige Änderungen am frühen Bootstrap, an Sicherheitsheadern oder an der Router-Initialisierung. Eine solche Ausnahme darf keine Fachlogik enthalten und muss im selben Arbeitspaket in `_manual/CHANGELOG.md` begründet werden.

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
