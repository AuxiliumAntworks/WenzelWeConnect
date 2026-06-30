# v1325 – VIES-Prüfung für ausländische UID-Nummern korrigiert

## Fehlerbild

Bei gültigen ausländischen UID-Nummern können einzelne nationale Register über VIES zwar die Gültigkeit bestätigen, für Firmenname und Adresse aber nur Platzhalter wie `---` liefern. Diese Platzhalter wurden bisher als echte Firmendaten interpretiert, angezeigt und in das Kundenformular übernommen.

Beispiel vor der Korrektur:

- Name: `---`
- Adresse: `---`
- Übernommen: `---, DE`
- Prüfdatum: `2026-06-22+02:00`

## Korrekturen

- VIES-Platzhalter wie `---`, `--`, `N/A`, `not available` und vergleichbare Werte werden serverseitig erkannt und entfernt.
- Platzhalter werden nicht mehr in Kundenname, rechtlichen Namen, Straße, PLZ oder Ort übernommen.
- Bereits vorhandene Kundendaten bleiben unverändert, wenn VIES keine Stammdaten bereitstellt.
- Die UID und das aus der UID abgeleitete Land werden weiterhin übernommen.
- Das Ergebnis unterscheidet nun zwischen:
  - UID gültig und Firmendaten verfügbar
  - UID gültig, aber Firmendaten vom Mitgliedstaat nicht bereitgestellt
  - UID ungültig
- Das UID-Prüfprotokoll kennzeichnet fehlende VIES-Stammdaten als `UID gültig · Stammdaten fehlen` statt als Datenabweichung.
- Das Prüfdatum wird auf das Format `TT.MM.JJJJ` normalisiert.
- Dieselbe Logik wurde im öffentlichen Anfrageformular ergänzt.

## Datenbank

Keine Migration erforderlich.

## Build-ID

`v1325_vies_foreign_uid_placeholder_fix`
