# Installation v1442

1. Inhalt des ZIP-Pakets in das Webroot der Anwendung kopieren und bestehende Dateien ersetzen.
2. PHP-/OPcache leeren beziehungsweise den PHP-FPM-/FastCGI-Prozess neu laden.
3. Browser-Cache hart aktualisieren, damit `lead-detail-workspace-v1442.css` geladen wird.
4. Lead-Detailansicht öffnen und im Bereich „Lead-Kette“ prüfen:
   - Folgeleads oben mit Pfeil nach oben
   - aktueller Lead in der Mitte
   - voriger Lead unten mit Pfeil nach unten

Erwarteter Build-Header:

`X-Wenzel-Build: v1442_lead_chain_direction_order`

Keine Datenbankmigration erforderlich.
