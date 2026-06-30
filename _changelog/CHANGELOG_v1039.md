# v1039 – Outlook-Löschungen beim manuellen Abgleich

- Der manuelle Vollabgleich vergleicht jetzt den aktuellen Outlook-Kalenderbestand mit allen in Wenzel gespeicherten Microsoft-Event-IDs im Synchronisationsfenster.
- Gelöschte, bereits mit Leads verknüpfte Termine werden als `deleted_in_outlook` gekennzeichnet.
- Noch nicht typisierte Outlook-Eingänge werden bei Löschung aus der offenen Eingangsliste entfernt und intern als `deleted_in_outlook` markiert.
- Geschützte Systemtermine „Angebot gesendet“ werden weiterhin automatisch wiederhergestellt.
- Das Abgleichergebnis zeigt zusätzlich die Anzahl erkannter Löschungen.
