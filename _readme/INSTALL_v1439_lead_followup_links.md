# Installation v1439

1. Vollständiges Paket in das Webroot einspielen.
2. Vorhandene Dateien überschreiben.
3. Datenbankmigrationen ausführen; neu ist:
   - `_database/migrations/180_lead_general_followup_links.sql`
4. PHP-/OPcache leeren.
5. Build prüfen:
   - `X-Wenzel-Build: v1439_lead_followup_links`

## Funktionstest

1. Einen bestehenden Lead öffnen.
2. Unter **Mehr** muss **Details bearbeiten** sichtbar sein.
3. **Folgelead erstellen** öffnen.
4. Unternehmen, Kontakt, Angebot und Verantwortlicher müssen vorbelegt sein.
5. Lead speichern.
6. Im Ausgangslead und im neuen Lead muss der Bereich **Lead-Kette** die Verknüpfung anzeigen.
