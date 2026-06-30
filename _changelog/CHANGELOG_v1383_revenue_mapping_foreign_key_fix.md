# v1383 – Umsatz-Zuordnung: Fremdschlüssel-Fehler behoben

## Fehlerbild

Beim Zuordnen einer offenen Shipping.net- oder Translogica-Kundennummer konnte folgende Meldung auftreten:

`SQLSTATE[23000]: Integrity constraint violation: 1452 ... fk_revenue_fact_external`

## Ursache

- `customer_external_ids` wird vom zentralen DB-Audit protokolliert.
- Nach dem INSERT der Zuordnung schreibt der Audit-Layer einen Datensatz in `change_logs`.
- Das anschließende `PDO::lastInsertId()` konnte deshalb die ID des Audit-Eintrags statt der ID aus `customer_external_ids` liefern.
- Diese fremde ID wurde beim Aktualisieren historischer Umsätze in `revenue_facts.customer_external_id` eingesetzt und vom Fremdschlüssel korrekt abgewiesen.

## Korrektur

- `lastInsertId()` wird nur noch als unverbindlicher Kandidat behandelt.
- Die Kandidaten-ID wird gegen Quelle, Unternehmen, interne Adresse, Aktivstatus und Kundennummer beziehungsweise externe Referenz geprüft.
- Bei Abweichung wird die tatsächlich gespeicherte Mapping-ID deterministisch aus `customer_external_ids` ermittelt.
- Erst die verifizierte ID wird in `revenue_facts.customer_external_id` geschrieben.
- Die Korrektur gilt für die manuelle Umsatzzuordnung sowie für Nummern, die direkt bei Haupt-, Projekt- und Subadressen gepflegt werden.

## Fachlogik unverändert

- Translogica-Zuordnung ausschließlich über `S_CUSTOMERNO` beziehungsweise die TL-Kundennummer.
- Shipping.net-Zuordnung ausschließlich über die SN-Kundennummer.
- SN-/TL-Adressnummern bleiben reine Referenzinformationen.
- Dublettenprüfung weiterhin über `S_UMSATZ_ID`.

## Datenbank

Keine neue Migration erforderlich. Der bestehende Fremdschlüssel bleibt unverändert und wird weiterhin als Integritätsschutz verwendet.

## Build

- Build-ID: `v1383_revenue_mapping_foreign_key_fix`
