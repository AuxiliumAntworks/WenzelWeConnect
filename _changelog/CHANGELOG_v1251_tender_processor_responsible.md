# v1251_tender_processor_responsible

## Ausschreibungen

- Feld **Verantwortlicher User** aus der Ausschreibungsmaske entfernt.
- Fachliche Verantwortung in Ausschreibungen auf **Innendienst** umgestellt.
- Detailseite zeigt jetzt **Verantwortlich / Innendienst** statt separatem User-Verantwortlichen.
- Ausschreibungsübersicht zeigt in der Verantwortlich-Spalte den **Innendienst**.
- Reminder-Empfängerlogik angepasst:
  - Standardempfänger ist jetzt **Innendienst**.
  - Alte Reminder mit internem Wert `owner` werden weiterhin gelesen und auf Innendienst gemappt.
  - Auswahl **Verantwortlicher User** wurde aus allgemeinen Remindern entfernt.
- Standard-Fristreminder ohne eigene Reminder-Regel werden an den Innendienst gesendet.

## Technik

- Keine neue Datenbankmigration erforderlich.
- Bestehende Spalte `owner_user_id` bleibt nur aus Kompatibilitäts-/Audit-Gründen erhalten und wird nicht mehr fachlich angezeigt.
