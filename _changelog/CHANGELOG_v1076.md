# v1076 – Ansprechpartner für Lagerlogistik im PDF

- Angebotsprofil `warehouse`/`warehouse_logistics` ergänzt.
- Aktiver Baustein `warehouse.logistics` wird über Strukturzuordnung, Bausteincode und Editor erkannt.
- Ansprechpartner aus den Bereichen Lager, Lagerlogistik, Warehouse und Kontraktlogistik werden bei aktiver Lagerlogistik im PDF ausgegeben.
- Lagerkontakte gelten als spezifische Bereichskontakte und werden ohne aktive Lagerlogistik nicht pauschal eingeblendet.
- Bestehende PDF-Kennzeichnung `show_on_pdf_default` bleibt unverändert wirksam.
- Keine Datenbankmigration erforderlich.
