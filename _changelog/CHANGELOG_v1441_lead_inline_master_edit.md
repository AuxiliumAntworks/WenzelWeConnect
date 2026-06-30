# v1441 – Lead-Stammdaten direkt in der Detailansicht bearbeiten

## Ziel

Die Stammdaten eines Leads können im Reiter **Details** bearbeitet werden, ohne die Lead-Detailansicht zu verlassen.

## Änderungen

- Schaltfläche **Stammdaten bearbeiten** im Reiter Details
- Menüpunkt **… Mehr → Details bearbeiten** öffnet denselben Inline-Editor
- Bearbeitbar:
  - Unternehmen per serverseitiger Livesuche
  - Ansprechpartner per serverseitiger Livesuche
  - Angebot
  - verantwortlicher Benutzer
  - Leadart
  - Betreff
  - Status und Ergebnis
  - Beginn, Ende und Wiedervorlage
  - Terminort und Microsoft Teams
  - Beschreibung
- Unternehmenswechsel wird bei bestehender Lead-Kette gesperrt
- Ansprechpartner und Angebot werden serverseitig gegen das gewählte Unternehmen validiert
- Outlook-/Kalendersynchronisierung wird nach relevanten Änderungen angestoßen
- Audit-Protokollierung für Stammdatenänderungen
- Rückkehr nach dem Speichern direkt zu `#lead-tab-details`
- Keine Datenbankmigration erforderlich

Build-ID: `v1441_lead_inline_master_edit`
