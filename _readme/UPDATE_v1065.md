# Update v1065

1. Paket vollständig einspielen.
2. Keine Datenbankmigration erforderlich.
3. Den Lagerlogistik-Baustein des betroffenen Angebots einmal öffnen und speichern.
4. PDF neu erzeugen.

Bestehende Daten werden bereits ohne erneutes Speichern aus älteren Speicherformen gelesen; das erneute Speichern vereinheitlicht sie dauerhaft unter `data_json.warehouse`.
