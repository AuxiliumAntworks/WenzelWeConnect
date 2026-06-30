# v400 Audit-Protokollierung wieder aktiviert

## Problem
Nach v399 wurde der DB-Vorher/Nachher-Vergleich nur über einen Shutdown-Hook finalisiert. Auf dem Live-System wurde dadurch nach dem Speichern kein Eintrag mehr in `change_logs` geschrieben.

## Lösung
- Audit wird weiterhin vor dem Speichern vorbereitet.
- Nach fachlichen Save-Events wie `offer.saved`, `customer.updated`, `user.saved` usw. wird der gepufferte Vorher-Stand sofort gegen den aktuellen DB-Stand verglichen.
- Der Shutdown-Hook bleibt nur als Fallback bestehen.
- `change_logs` wird zur Laufzeit auf fehlende Spalten geprüft und bei Bedarf repariert.
- Migration `097_change_logging_finalize_fix.sql` ergänzt fehlende Spalten idempotent.

## Ergebnis
- Protokollierung schreibt wieder Einträge.
- Es werden weiterhin nur echte DB-Änderungen protokolliert.
- Keine Rückkehr zur fehlerhaften POST-Feldzählung.
