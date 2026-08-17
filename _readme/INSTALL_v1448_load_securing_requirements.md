# Ladungssicherungsanforderungen

## Installation

1. Datenbankmigration `_database/migrations/261_load_securing_requirements.sql` ausführen.
2. Sicherstellen, dass PHP im Projektverzeichnis `storage/` schreiben darf.

Das Unterverzeichnis `storage/customer-load-securing/<Kunden-ID>/` wird beim ersten
Bildupload automatisch angelegt.

## Funktionsumfang

- Text und Bilder werden zentral beim Unternehmen gepflegt.
- Angebote übernehmen den Unternehmensstandard, können einen abweichenden Text
  definieren oder die Anforderung deaktivieren.
- Die Darstellung im Angebots-PDF wird je Angebot aktiviert.
- Preisanfragen speichern beim Erstellen einen Snapshot der wirksamen
  Ladungssicherungsanforderung und zeigen ihn in Mail und Disponentenansicht.
