# v1278_offer_soft_hide_trash

## Neu

- Angebote werden nicht physisch gelöscht, sondern in den Papierkorb verschoben.
- Button **In Papierkorb** ist auch für Standard-User sichtbar.
- Normale Angebotsübersicht blendet Papierkorb-Angebote aus.
- Neuer Bereich **Angebote → Papierkorb**.
- Angebote können aus dem Papierkorb wiederhergestellt werden.

## Technisch

- Neue Spalten in `offers`:
  - `hidden_at`
  - `hidden_by`
  - `hidden_reason`
  - `restored_at`
  - `restored_by`
- Neue Migration: `_database/migrations/153_offer_soft_hide_trash.sql`
- Runtime-Schema-Ensure ergänzt die Spalten bei Bedarf automatisch.
- Audit-Events:
  - `offer.hidden`
  - `offer.restored`

## Sicherheit / Datenhaltung

- Keine Angebotsdaten, Bausteine, PDFs, Mails, Leads, Notizen oder Spot-Preisanfragen werden gelöscht.
- Papierkorb-Aktionen laufen per POST mit CSRF-Schutz.
