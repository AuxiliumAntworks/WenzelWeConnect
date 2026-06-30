# Installation v1432

1. Anwendung und Datenbank sichern.
2. Inhalt des ZIP-Pakets in das bestehende Projektverzeichnis kopieren und vorhandene Dateien überschreiben.
3. PHP-FPM beziehungsweise den verwendeten PHP-Prozess neu laden, damit der Opcode-Cache die neue `public/index.php` übernimmt.
4. Installierte mPDF-Version prüfen:

   ```bash
   composer show mpdf/mpdf
   ```

5. Liegt die Version unter `8.2.5`, mPDF im Projektverzeichnis aktualisieren:

   ```bash
   composer update mpdf/mpdf --with-dependencies
   ```

6. Ein Angebot mit dem Baustein **„Frachtkosten Tagespreise“** und mehreren LTL-/FTL-Relationen als PDF erzeugen.
7. Eine Relation nahe einem Seitenende testen.
8. Anschließend das Apache-/Plesk-Fehlerprotokoll kontrollieren. Die Warnungen zu `mbw` und dem nachfolgenden Null-Offset dürfen nicht mehr erscheinen.

Es ist keine Datenbankmigration erforderlich.

## Kontrolle des Deployments

Die HTTP-Antwort enthält nach erfolgreicher Installation den Header:

`X-Wenzel-Build: v1432_mpdf_mbw_table_warning_fix`
