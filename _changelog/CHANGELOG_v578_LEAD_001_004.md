# v578 – LEAD-001 bis LEAD-004

- Neuer Hauptbereich **Leads** mit Übersicht, Filterung, Detailansicht, Anlage und Bearbeitung.
- Leadarten: Telefonat, Termin und Mail.
- Stati: Offen, Geplant, Erledigt, Abgesagt und Keine Rückmeldung.
- Verknüpfung mit Kunde, Kundenansprechpartner, Angebot und verantwortlichem User.
- Kundenansicht um „Leads & Aktivitäten“ und Schnellaktionen erweitert.
- Erfolgreicher Versand eines Angebots als PDF oder Kundenportal-Link legt automatisch einen erledigten Mail-Lead an.
- Interne Angebotsmails und User-Kopien erzeugen bewusst keinen Lead.
- Runtime-Schema-Ensure plus Migration `095_lead_001_004.sql`.
- Outlook-/Microsoft-365-Kalendersynchronisierung ist nicht Bestandteil dieses Pakets; sie folgt mit LEAD-005/006.
