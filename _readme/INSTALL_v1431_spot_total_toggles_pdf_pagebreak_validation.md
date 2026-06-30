# Installation v1431

1. Vorhandene Anwendung und Datenbank sichern.
2. Inhalt des ZIP-Pakets in das bestehende Projektverzeichnis kopieren und vorhandene Dateien überschreiben.
3. PHP-FPM beziehungsweise den verwendeten PHP-Prozess neu laden, damit der Opcode-Cache die neue `public/index.php` übernimmt.
4. Einen Tagespreisbaustein öffnen und die vier Optionen unter **PDF-Preisausgabe** prüfen.
5. PDF mit einer LTL- und einer FTL-Relation erzeugen und die getrennten Gesamtpreise testen.
6. Eine Relation nahe einem Seitenende testen; auf der vorherigen Seite darf kein grüner Balken verbleiben.
7. Angebotsprüfung jeweils mit nur LTL, nur FTL und mit beiden Transportarten durchführen.

Es ist keine Datenbankmigration erforderlich.

## Kontrolle des Deployments

Die HTTP-Antwort enthält nach erfolgreicher Installation den Header:

`X-Wenzel-Build: v1431_spot_total_toggles_pdf_pagebreak_validation`
