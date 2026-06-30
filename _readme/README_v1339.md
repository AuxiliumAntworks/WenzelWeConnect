# Installation v1339

1. Paket über den bestehenden Release-Prozess einspielen.
2. Es ist **keine neue Datenbankmigration** erforderlich.
3. Voraussetzung ist, dass die Migration aus v1338 (`_database/migrations/160_lead_follow_up_outlook_events.sql`) bereits vorhanden ist; die Anwendung legt die Tabelle defensiv selbst an.
4. Einen Lead öffnen und in einem Bearbeitungsverlaufseintrag eine Wiedervorlage anlegen oder ändern.
5. Nach dem Speichern muss die Meldung **„Wiedervorlage synchronisiert“** erscheinen.
6. Bei einem Microsoft-Fehler bleibt die Wenzel-Wiedervorlage gespeichert. Die konkrete Fehlermeldung wird angezeigt und der automatische Kalenderlauf versucht den Abgleich erneut.

Zielkalender ist weiterhin der persönliche Kalender **Wenzel WeLead** des am Lead eingetragenen verantwortlichen Benutzers.
