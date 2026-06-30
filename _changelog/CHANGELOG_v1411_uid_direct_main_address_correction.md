# v1411 – UID-Prüfbericht: Hauptadresse direkt korrigieren

## Neu
- Im UID-Prüfbericht steht bei einer strukturiert lesbaren VIES-Abweichung zusätzlich der primäre Button **„Hauptadresse korrigieren“** zur Verfügung.
- Die bestehende Hauptadresse wird dabei direkt durch Straße, PLZ, Ort und Land aus VIES ersetzt.
- Es wird bei dieser Aktion keine zusätzliche Projekt- oder Niederlassungsadresse angelegt.

## Weiterhin verfügbar
- **Als Projektadresse korrigieren** sichert die bisherige Hauptadresse als Projektadresse.
- **Als Niederlassungsadresse korrigieren** sichert die bisherige Hauptadresse als Niederlassungsadresse.

## Sicherheit und Protokoll
- Die direkte Korrektur nutzt denselben transaktionalen und revisionssicheren Workflow.
- Vorher-/Nachher-Daten, Benutzer und Zeitpunkt werden im Prüfdatensatz gespeichert.
- Bereits korrigierte Datensätze können nicht nochmals verarbeitet werden.
- Keine Datenbankmigration erforderlich; `address_correction_type` speichert für den direkten Weg den Wert `main`.
