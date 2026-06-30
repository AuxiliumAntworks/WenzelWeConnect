# v1086 – Ort für Termin-Leads

- Neues Feld **Ort** in der Lead-Erfassung und -Bearbeitung.
- Das Feld wird nur bei Leadart **Termin** eingeblendet und ist dort verpflichtend.
- Speicherung in `leads.location`.
- Anzeige in Lead-Detailansicht und Lead-PDF.
- Übergabe an Microsoft Outlook als Terminort.
- Migration: `database/migrations/125_lead_appointment_location.sql`.
