# v1329 – Fehler 500 Ansprechpartner

- Fatal Error auf `/admin/customer-contacts/` behoben.
- Der Kunden-Routenblock wurde irrtümlich auf der globalen Ansprechpartner-Seite mit einer nicht vorhandenen `$id` aufgerufen.
- Der Routenblock wird nun ausschließlich im Kundenprofil `/admin/customers/show?id=...` mit gültiger Kunden-ID ausgegeben.
- Bestehende Livesuche, Pagination und Ansprechpartner-Anlage bleiben unverändert.
