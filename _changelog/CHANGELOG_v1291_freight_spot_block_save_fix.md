# v1291 – Frachtkosten SPOT: Baustein speichern repariert

## Behoben

- Der Baustein **Frachtkosten SPOT** konnte in der Angebotsbearbeitung unter Umständen nicht korrekt gespeichert werden.
- Ursache 1: Im Spot-Baustein war die Übernahme aus Schnell-Preisanfragen als eigenes `<form>` innerhalb des bestehenden Baustein-Speicherformulars gerendert. Verschachtelte Formulare sind ungültiges HTML und können Browser-seitig dazu führen, dass der normale Speicher-Button nicht mehr dem korrekten Formular zugeordnet wird.
- Ursache 2: Die neue LTL-/FTL-Relationsstruktur wurde beim Speichern nicht als Spot-Formular erkannt, weil die Speicherlogik noch auf ältere flache Felder wie `spot_quantity` geprüft hat.

## Geändert

- Die Übernahme aus Schnell-Preisanfragen verwendet jetzt keinen verschachtelten Formularblock mehr.
- Der Übernahme-Button nutzt `formaction` innerhalb des bestehenden Bausteinformulars.
- Beim Speichern werden jetzt auch folgende Felder als Spot-Eingabe erkannt:
  - `spot_ltl_relations_marker`
  - `spot_ftl_relations_marker`
  - `spot_ltl_relations`
  - `spot_ftl_relations`
  - `spot_other_rows`
- Beim Klick auf „Ausgewählte Preisanfrage übernehmen“ bleiben noch nicht gespeicherte Direktwerte der aktuellen Bearbeitungsseite erhalten und werden vor der Übernahme in den Payload übernommen.
- Der Spot-Baustein wird beim Speichern ausdrücklich mit `editor = freight_spot` persistiert.

## Prüfung

- Alle PHP-Dateien wurden mit `php -l` geprüft.
- ZIP-Integrität geprüft.
