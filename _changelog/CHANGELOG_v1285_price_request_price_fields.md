# v1285 – Preisfelder in Preisanfragen

## Fachliche Korrektur
- In der Bearbeitung von Preisanfragen wurde ein eigener Bereich **Preisantwort** ergänzt.
- Bearbeitbar sind jetzt direkt in der Preisanfrage:
  - Status
  - Gesamtpreis / Kondition
  - Antwort / Notiz der Disposition
- Zusätzlich wurden positionsbezogene Preisfelder ergänzt:
  - LTL: Preis je Lademittelposition
  - FTL: Preis je FTL-Relation

## Übernahmelogik
- Bei der Übernahme in den Baustein **Frachtpreise SPOT** werden Positionspreise bevorzugt verwendet.
- Ist kein Positionspreis vorhanden, wird der Gesamtpreis / die Kondition als Fallback verwendet.
- Preisanfragen gelten als übernehmbar, sobald ein Gesamtpreis oder mindestens ein Positionspreis vorhanden ist.

## Anzeige
- Die Zusammenfassung der Preisanfrage zeigt Preise bei LTL-Positionen und FTL-Relationen an.
- Die Übersicht erkennt jetzt auch positionsbezogene Preise als „Preis vorhanden“.
- Hinweistext bei nicht übernehmbaren Preisanfragen wurde angepasst.

## Technisch
- Speicherung erfolgt ohne neue Datenbankspalten: positionsbezogene Preise werden im vorhandenen `data_json` gespeichert.
- Bestehende Preisanfragen bleiben kompatibel.
