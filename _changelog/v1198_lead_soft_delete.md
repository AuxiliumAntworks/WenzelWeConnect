# v1198 – Lead löschen

## Neu

- Funktion **Lead löschen** ergänzt.
- Leads werden nicht hart aus der Datenbank entfernt, sondern per Soft Delete markiert.
- Neue Felder in `leads`:
  - `deleted_at`
  - `deleted_by`
  - `delete_reason`
- Gelöschte Leads werden aus aktiven Lead-Listen und Kalenderansichten ausgeblendet.
- Löschung wird als Verlaufseintrag dokumentiert.
- Löschung wird im Audit-Log protokolliert.
- Lead-Dokumente, Verlauf, Mailprotokoll und Outlook-Bezüge bleiben nachvollziehbar erhalten.

## UI

- In der Lead-Detailansicht gibt es den Button **Lead löschen**.
- In der Lead-Liste gibt es eine Trash-Aktion je aktivem Lead.
- Statusfilter **Gelöscht** zeigt gelöschte Leads zur Nachvollziehbarkeit.
- Gelöschte Leads sind in der Detailansicht als gelöscht gekennzeichnet.

## Migration

- `_database/migrations/141_lead_soft_delete.sql`
