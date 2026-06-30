# v618 – Lead-Ergebnis als Auswahlfeld mit Wiedervorlage

## Umsetzung
- Das Ergebnisfeld im Lead-Formular ist nun ein Auswahlfeld.
- Optionen:
  - kein Bedarf
  - Neuen Termin vereinbaren
  - Angebot legen
  - Auftrag erteilt
- Bei Auswahl „Neuen Termin vereinbaren“ wird die Wiedervorlage eingeblendet, optisch hervorgehoben und als Pflichtfeld behandelt.
- Serverseitige Absicherung: Speichern ohne Wiedervorlage ist bei „Neuen Termin vereinbaren“ nicht möglich.
- Bestehende freie Ergebniswerte bleiben als bisheriger Wert sichtbar und können weiter gespeichert werden.

## Datenbank
- Keine Migration erforderlich.
