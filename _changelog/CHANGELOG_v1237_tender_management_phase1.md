# v1237 – Ausschreibungen / Tender Management Phase 1

## Neu
- Eigener Hauptbereich **Ausschreibungen** in der Navigation.
- Ausschreibungs-Cockpit mit Suche, Statusfilter, Ampel, Frist, Dokumentanzahl und offenen Preisanfragen.
- Ausschreibungen anlegen und bearbeiten mit Kunde, Kundenansprechpartner, Titel, Link, Status, Priorität, Frist, Reminder-Tage, Verantwortlichem, Innendienst und Außendienst.
- Dokumentenmanagement mit Mehrfachupload und Bereichen: Originaldokumente, bearbeitete Versionen, Preisanfrage-Dokumente, Ergebnisdokumente und Archiv.
- Strukturierte Preisanfragen mit Art, Referenz, Ansprechpartner aus Wenzel-Kontakten, interner Antwortfrist, Beschreibung und Dokumentfreigabe.
- Mailversand an den ausgewählten Ansprechpartner mit externem Bearbeitungslink.
- Externe Anfragebearbeitung über Token-Link: Empfänger sieht nur Anfrage und freigegebene Dokumente.
- Chat je Preisanfrage.
- Interne Antwort kann per Daumen-hoch als Ergebnis übernommen werden; Ansprechpartner erhält Erfolgsmeldung per Mail.
- Aktivitätsprotokoll je Ausschreibung.
- Deadline-Reminder-Logik mit Cron-/Admin-Auslöser `/cron/tender-reminders` bzw. `/admin/tenders?send_reminders=1`.

## Technik
- Neue Migration: `_database/migrations/145_tender_management_phase1.sql`.
- Laufzeitabsicherung: `wenzel_tender_schema_ensure()` legt benötigte Tabellen defensiv an.
- Neue Build-ID: `v1237_tender_management_phase1`.
