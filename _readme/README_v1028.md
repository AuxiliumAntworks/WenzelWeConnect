# Installation v1028

1. Paket vollständig über den bestehenden Projektstand kopieren.
2. Unter `System → Microsoft Login` die Microsoft-Kalenderverbindung je Benutzer herstellen.
3. In der Microsoft-Entra-App muss die delegierte Berechtigung `Calendars.ReadWrite` und die angezeigte Kalender-Redirect-URI eingerichtet sein.
4. Die globalen Lead-Kalendereinstellungen kontrollieren und speichern.
5. Optional „Alle Leads jetzt synchronisieren“ ausführen.

Keine separate SQL-Migration erforderlich; benötigte Tabellen und Spalten werden schema-tolerant angelegt.
