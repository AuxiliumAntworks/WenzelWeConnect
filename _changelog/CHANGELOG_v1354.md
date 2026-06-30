# v1354 – Microsoft-Berechtigungen bedarfsgesteuert

- Die bestehende Microsoft-Standard-Verbindung verwendet wieder ausschließlich das bisherige Berechtigungsprofil.
- `Mail.Send`, `Mail.Read.Shared` und `Mail.Send.Shared` werden nicht mehr pauschal angefordert.
- Drei getrennte OAuth-Profile:
  - Standard/Kalender
  - zusätzliches persönliches Mailkonto
  - optionale Shared-Mailbox-Funktionen
- Refresh-Token-Aufrufe übermitteln keinen Scope mehr und behalten dadurch die ursprünglich genehmigten Rechte.
- Legacy-Verbindungen aus v1352 werden auf das tatsächliche Standardprofil korrigiert.
- Persönliche Postfächer werden nur bei tatsächlich gewährtem `Mail.Send` als Graph-Absender angeboten.
- Shared Mailboxes können erst nach der bewussten optionalen Freigabe hinzugefügt werden.
- Exakte Scope-Prüfung verhindert, dass `Mail.Send.Shared` fälschlich als `Mail.Send` erkannt wird.
- Keine Datenbankmigration erforderlich.
