# v477 – Ansprechpartner-Baustein: vollständige globale Ausgabe

## Änderung
Der Baustein **Ansprechpartner** lädt nicht mehr nur die im Angebot zugeordneten Innen-/Außendienstkontakte.

## Neue Logik
- Datenquelle: globale Wenzel-Ansprechpartner aus den Einstellungen
- Ausgabe: Abteilung → Rolle → Ansprechpartner alphabetisch
- Wenn `show_on_pdf_default` vorhanden und gepflegt ist, wird diese PDF-Freigabe bevorzugt.
- Wenn dadurch keine Kontakte gefunden werden, wird auf alle aktiven Kontakte zurückgefallen, damit ältere Datenstände nicht unvollständig bleiben.

## Wichtig
Die Angebotszuordnung von Innen-/Außendienst bleibt weiterhin für Deckblatt, Signatur, Reminder und Angebotsverantwortung erhalten. Der PDF-Baustein Ansprechpartner ist eine globale Kontaktliste.
