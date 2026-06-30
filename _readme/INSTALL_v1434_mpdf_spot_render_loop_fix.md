# Installation v1434

1. Anwendung und Datenbank sichern.
2. Paket vollständig über den bestehenden Programmstand kopieren.
3. PHP-FPM beziehungsweise PHP-/OPcache neu laden.
4. Im Browser die Entwicklerwerkzeuge öffnen und beim PDF-Aufruf den Response-Header kontrollieren:

   ```text
   X-Wenzel-Build: v1434_mpdf_spot_render_loop_fix
   ```

5. Angebot 41 erneut öffnen:

   ```text
   /admin/offers/pdf?id=41
   ```

6. Zusätzlich ein Angebot mit mehreren LTL- und FTL-Relationen prüfen, bei dem eine Relation nahe am Seitenende beginnt.

## Erwartetes Ergebnis

- PDF wird vor dem 45-Sekunden-FastCGI-Limit ausgeliefert.
- Kein `End of script output before headers`.
- Keine `mbw`-Warnserie.
- Der gesamte Tagespreisbaustein kann über mehrere Seiten umbrechen.
- Der kompakte Relationskopf bleibt zusammen.
- Kein einzelner grüner Balken am Ende der vorherigen Seite.
- Abgang, Pfeil und Ziel behalten durchgehend weißen Hintergrund.

## Diagnoseprotokoll

Nach einem PDF-Aufruf müssen im Apache-/Plesk-Log Zeilen mit folgendem Ablauf erscheinen:

```text
PDF render start offer 41
PDF mPDF initialized offer 41
PDF HTML ready offer 41
PDF WriteHTML segment start
PDF WriteHTML segment done
PDF Output start
PDF Output done
```

Die letzte Zeile muss `PDF Output done` sein. Falls der Lauf dennoch abbricht, die letzten Zeilen ab `PDF render start offer 41` sichern; damit ist der verbleibende Engpass ohne weitere Vermutung eindeutig lokalisierbar.

Keine Datenbankmigration erforderlich.
