# v1337 – Installation

1. Paket vollständig über den bestehenden Stand kopieren.
2. Migration `_database/migrations/159_global_tab_design.sql` ausführen.
3. Unter **Einstellungen → Design & PDF → Registerkarten** den gewünschten Stil auswählen und speichern.
4. Einen Kundenakt unter `/admin/customers/show?id=...` öffnen und alle Registerkarten prüfen.
5. Besonders prüfen:
   - Angebote werden dem richtigen Unternehmen zugeordnet angezeigt.
   - UID-Sprungziel öffnet die Registerkarte UID.
   - gespeicherte Routen öffnen die Registerkarte Routen.
   - mobile Darstellung ist horizontal scrollbar.

Die Anwendung enthält Defaultwerte und bleibt auch vor Ausführung der Migration funktionsfähig. Die Migration legt die neuen Designschlüssel jedoch sauber im zentralen Datenbestand an.
