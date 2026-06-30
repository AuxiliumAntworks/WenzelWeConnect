# Installation v1338

1. Paket über den bestehenden Release-Prozess einspielen.
2. Migration `_database/migrations/160_lead_follow_up_outlook_events.sql` ausführen. Die Anwendung legt die Tabelle defensiv auch selbst an.
3. Unter **Einstellungen → Microsoft Login → Lead-Kalender** prüfen:
   - „Wiedervorlagen in Wenzel WeLead eintragen“
   - Dauer der Wiedervorlage
   - Kategorie „Wiedervorlage“
4. Mit „Wenzel → Outlook synchronisieren“ können bestehende Wiedervorlagen nachträglich eingetragen werden.

Die Wiedervorlagen blockieren den Outlook-Kalender nicht (`showAs=free`), besitzen aber die konfigurierte Erinnerung.
