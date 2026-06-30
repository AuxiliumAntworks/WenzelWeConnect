# v1435 – PDF-Diagnose über Systemeinstellungen steuerbar

## Ziel

Die temporären mPDF-Laufzeitmeldungen werden im Normalbetrieb nicht mehr in das Apache-/PHP-Fehlerprotokoll geschrieben. Bei einer späteren Fehlersuche kann die Diagnose gezielt über die Systemoberfläche aktiviert werden.

## Änderungen

- Neue globale Einstellung `pdf_debug_logging_enabled` in `offer_settings`.
- Neue Bedienung unter **Einstellungen → System → Systemstatus → PDF-Diagnose**.
- Standardwert ist `0` beziehungsweise **deaktiviert**.
- Folgende Diagnosemeldungen werden nur bei aktivierter Einstellung protokolliert:
  - Start der PDF-Erzeugung
  - Initialisierung von mPDF
  - Laden des Briefpapiers
  - Aufbau und Größe des HTML
  - Start und Ende jedes HTML-Segments
  - Seitenzahl
  - Start und Ende der PDF-Ausgabe
  - Laufzeitwarnung bei langsamen PDF-Läufen
- Protokolliert werden ausschließlich Angebots-ID und technische Metadaten. Angebotsinhalte werden nicht ins Protokoll geschrieben.
- Echte Fehler bleiben unabhängig von der Einstellung sichtbar, beispielsweise:
  - Briefpapier kann nicht geladen werden
  - unerwartete Ausgabe vor dem PDF
  - mPDF-Ausnahme
- Änderung der Einstellung wird im Audit-Protokoll als `system.pdf_debug_setting_updated` gespeichert.
- Keine Datenbankmigration erforderlich; der Schlüssel wird beim ersten Speichern automatisch angelegt.

## Build

`v1435_pdf_debug_setting`
