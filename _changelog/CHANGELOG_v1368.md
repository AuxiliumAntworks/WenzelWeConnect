# v1368 – Umsatzimport Laufzeit und Diagnose

- Importlaufzeit fuer grosse Umsatzdateien abgesichert.
- CSV-Trenn-, Begrenzungs- und Escapezeichen defensiv normalisiert.
- Externe Kunden-/Adresszuordnungen vor dem Import vorgeladen.
- Konkrete Zeilenfehler bleiben nach Rollback erhalten.
- Erste technische Ursache wird neben der Fehlerreferenz angezeigt.
- Fehler aus mehreren Dateien werden nach „Import jetzt ausführen“ direkt angezeigt.
- Keine Datenbankmigration erforderlich.
