# v1360 – Leadstatus „Warte auf Kunde“

- Neuer offener Leadstatus `waiting_customer` mit der Bezeichnung „Warte auf Kunde“.
- Status in Lead-Anlage, Lead-Bearbeitung, Detailansicht, Outlook-Mail-Übernahme, Listenfiltern und Kalenderfiltern ergänzt.
- Direkte Statussteuerung in der Lead-Detailansicht ergänzt.
- Bei „Warte auf Kunde“ kann optional eine Wiedervorlage gesetzt werden.
- Vorhandene Wiedervorlagen werden weiterhin über „Wenzel WeLead“ mit Outlook synchronisiert.
- Bei „Erledigt“ oder „Abgesagt“ wird eine vorhandene Wiedervorlage entfernt.
- Neuer Warnstatus-Stil im globalen Design-System.
- Statusdefinitionen zentralisiert, damit Auswahlfelder und Statusausgabe dieselbe Datenbasis verwenden.
- Neue Migration: `_database/migrations/163_lead_status_waiting_customer.sql`.
