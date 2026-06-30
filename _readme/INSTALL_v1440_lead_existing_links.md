# Installation v1440

1. Paket vollständig über die bestehende Installation kopieren.
2. PHP-/OPcache leeren beziehungsweise PHP-FPM/FastCGI neu laden.
3. Lead-Detailseite öffnen und im HTTP-Header prüfen:

   `X-Wenzel-Build: v1440_lead_existing_links`

4. Unter „Lead-Kette“ die Aktion „Bestehenden Lead verknüpfen“ testen.

Es ist keine Datenbankmigration erforderlich. Voraussetzung ist die bereits vorhandene Spalte `leads.parent_lead_id` aus v1420/v1439.
