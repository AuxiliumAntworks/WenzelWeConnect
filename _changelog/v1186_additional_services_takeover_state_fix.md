# v1186 Zusatzleistungen Übernahme-Zustand Fix

- Button „Leistungen übernehmen und bearbeiten“ speichert die Zusatzleistungen jetzt als direkte Snapshot-Aktion.
- Nach der Übernahme wird der Baustein mit `services_snapshot=1` neu geöffnet und erkennt zuverlässig die angebotsspezifische Kopie.
- Zusätzlicher Marker und `formaction` verhindern, dass der Button als normaler Speichern-Button ohne Snapshot verarbeitet wird.
- Der zentrale Hinweis wird nach erfolgreicher Übernahme nicht mehr angezeigt; stattdessen erscheint die editierbare Angebotsmaske.
