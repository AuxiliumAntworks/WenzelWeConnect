# v1035 – Angebotsversand im Outlook-Kalender

- Automatische Angebotsversände werden in den Kalender **Wenzel Offer** übertragen.
- Eigene Outlook-Kategorie **Angebot gesendet**.
- Betreffschema: `Kundenname * Angebot Angebotsnummer * Angebotstitel gesendet`.
- Angebotsversände werden sofort nach erfolgreichem Versand synchronisiert.
- Bestehende Angebotsversände der letzten 365 Tage werden vom automatischen Cronlauf nachgezogen.
- Änderungen oder Löschungen dieser Systemereignisse in Outlook werden beim nächsten Webhook-/Delta-Abgleich automatisch auf den Wenzel-Stand zurückgesetzt beziehungsweise neu angelegt.
- Angebotsversände werden nicht aus Outlook in das Lead-Modul zurückgeschrieben.
- Keine Datenbankmigration erforderlich.
