# Installation v1433

1. Anwendung und Datenbank sichern.
2. Paket vollständig über den bestehenden Programmstand kopieren.
3. PHP-FPM beziehungsweise den PHP-/OPcache neu laden.
4. Kontrollieren, ob die Antwort den Header enthält:

   ```text
   X-Wenzel-Build: v1433_mpdf_timeout_route_table_fix
   ```

5. Beide URL-Varianten prüfen:

   ```text
   /admin/offers/pdf?id=41
   /admin/offers/pdf/?id=41
   ```

   Beide müssen dasselbe Angebot als PDF öffnen.

6. Ein Angebot mit mehreren LTL-/FTL-Relationen erzeugen, insbesondere mit einer Relation nahe dem Seitenende.
7. Apache-/Plesk-Protokoll kontrollieren. Folgende Meldungen dürfen nicht mehr auftreten:

   ```text
   Undefined array key "mbw"
   Trying to access array offset on null
   mod_fcgid: read data timeout in 45 seconds
   End of script output before headers: index.php
   ```

## Diagnose

PDF-Läufe ab acht Sekunden schreiben nun eine einzelne Diagnosezeile in das PHP-/Apache-Log:

```text
PDF render slow offer 41: 8.532s; html=... bytes; blocks=...; freight=...
```

Diese Meldung ist kein Fehler. Sie dient dazu, ungewöhnlich große oder langsame Angebote eindeutig zuzuordnen.

## Serverkonfiguration

Eine Erhöhung des FastCGI-Timeouts ist für diese Korrektur nicht erforderlich und ersetzt die technische Ursache nicht. `packTableData` bleibt bewusst deaktiviert; dadurch wird etwas mehr Arbeitsspeicher benötigt, die PDF-Erzeugung ist jedoch deutlich berechenbarer und schneller.

Keine Datenbankmigration erforderlich.
