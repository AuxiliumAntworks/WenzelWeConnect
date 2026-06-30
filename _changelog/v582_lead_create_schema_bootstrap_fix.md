# v582 – Lead-Anlage: Schema-Bootstrap stabilisiert

- Lead-Tabellen werden getrennt und fehlertolerant geprüft.
- Abweichende ältere `lead_types`- oder `lead_statuses`-Tabellen blockieren `/admin/leads/create` nicht mehr.
- Stammdaten werden nur bei vollständig passenden Spalten geschrieben.
- Fehlende Kernstruktur erzeugt eine verständliche Migrationsmeldung statt HTTP 500.
- Migration: `database/migrations/095_lead_001_004.sql`.
