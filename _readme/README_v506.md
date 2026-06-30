# v506 – Versandbuttons bei aufgehobener Bearbeitungssperre freigeben

## Änderung

Die Buttons **PDF senden** und **Link senden** werden wieder freigegeben, wenn die Bearbeitungssperre über **Trotzdem bearbeiten** aufgehoben wurde.

## Bedingung

Die Angebotsfreigabe bleibt zwingend erforderlich.

## Logik

Kundenversand ist erlaubt, wenn:

1. die Angebotsfreigabe den Status `approved` hat
2. und entweder:
   - das Angebot noch nicht an den Kunden gesendet wurde
   - oder die Sperre über `Trotzdem bearbeiten` aufgehoben wurde

## Wichtig

Fehlt die Freigabe, bleiben die Buttons gesperrt.
