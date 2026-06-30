# Installation v1377

1. Paket vollständig über den bestehenden Systemstand einspielen.
2. Datenbankmigration `168_revenue_chart_colors.sql` ausführen beziehungsweise den regulären Migrationslauf starten.
3. Browser-Cache für CSS und JavaScript leeren, falls alte Assets sichtbar bleiben.
4. Unter **Einstellungen → Design & PDF → Diagrammfarben** die gewünschten Farben kontrollieren und speichern.
5. Kundenakt öffnen und im Register **Umsätze** ein Jahr auswählen.

Die Migration enthält nur neue Einträge in `design_settings`. Umsatzdaten werden nicht verändert.
