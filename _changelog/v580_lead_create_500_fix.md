# v580 – Fehler 500 bei Lead-Anlage behoben

- Formular `/admin/leads/create` lädt Kunden, Angebote, Benutzer und Ansprechpartner jetzt schema-tolerant.
- Optionale bzw. in älteren Installationen noch fehlende Spalten führen nicht mehr zu einem PDO-Fatal-Error.
- `customer_contacts` wird nur abgefragt, wenn die Tabelle vorhanden ist.
- Die Lead-Schema-Initialisierung wird erst nach vollständig erfolgreicher Anlage als abgeschlossen markiert.
- Bestehende Lead-Funktionen LEAD-001 bis LEAD-004 bleiben unverändert.
