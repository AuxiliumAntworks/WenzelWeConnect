# v1184 Zusatzleistungen als Angebotskopie

## Ziel

Der Baustein `Zusatzleistungen` darf nicht nur eine Live-Ansicht aus den zentralen Leistungen sein. Einzelne Leistungen müssen in das konkrete Angebot übernommen werden können, damit sie dort bearbeitet, ergänzt oder entfernt werden können.

## Änderungen

- Zusatzleistungen können über den Button **Leistungen ins Angebot übernehmen** als Angebotskopie gespeichert werden.
- Nach der Übernahme werden die Leistungen im Baustein als editierbare Angebotsdaten angezeigt.
- Bearbeitbar je Angebot:
  - Titel
  - Laufzeit
  - Beschreibung
  - Parameter/Aufpreis
  - Mindestwert
  - Staffeldaten
  - Länder-Gültigkeit
- PDF-/HTML-/Plain-Ausgabe verwendet nach Übernahme die Angebotskopie und nicht mehr automatisch die zentrale Leistungsdatenbank.
- Ohne Übernahme bleibt die bisherige Live-Ansicht der zentralen Leistungen erhalten.
- Die im Baustein Laufzeiten ausgewählte enthaltene Leistung wird beim Übernehmen weiterhin aus den kostenpflichtigen Zusatzleistungen ausgeschlossen.

## Technische Details

- Neue Snapshot-Metadaten in `offer_block_instances.data_json`:
  - `additional_services_offer_specific`
  - `service_options_offer_specific`
  - `service_options_source = offer_snapshot`
- Neue Helper für Snapshot-/Ausgabelogik:
  - `offer_additional_services_snapshot_for_block()`
  - `offer_additional_services_use_offer_snapshot()`
  - `offer_service_options_non_empty()`

## Prüfung

- `public/index.php`: PHP-Syntaxprüfung erfolgreich
