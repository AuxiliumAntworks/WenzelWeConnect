# v584 – Lead HY093 Parameter Fix

- Runtime-Seeding für Leadarten und Stati verwendet keine vorbereiteten Mehrfachausführungen mehr.
- Alle mehrfach verwendeten benannten PDO-Platzhalter im Lead-Modul wurden durch eindeutige Parameternamen ersetzt.
- Betroffen: Lead-Suche, manuelle Lead-Anlage und automatische Mail-Leads.
- Behebt `SQLSTATE[HY093]: Invalid parameter number` bei `/admin/leads/create`.
