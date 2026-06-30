# v1318 – Frachtkosten Tagespreise: Such-Popup und leere Relation bereinigt

## Geändert

- Button **Schnell-Preisanfrage suchen** öffnet die Such-/Auswahlseite jetzt in einem eigenen Fenster.
- Nach Klick auf **Übernehmen** wird die Preisanfrage in den Frachtkosten-SPOT-Baustein übernommen.
- Das Ursprungsfenster mit dem Angebotsbaustein wird automatisch aktualisiert.
- Das Suchfenster schließt sich danach automatisch.

## Behoben

- Bei neuen Frachtkosten-SPOT-Bausteinen vorhandene leere LTL-/Stückgut-Standardrelation wird bei der Übernahme nicht mehr mitgeschleppt.
- Übernommene LTL-/Stückgut-Daten werden dadurch nicht mehr zusätzlich zu einer leeren Relation angezeigt.
- Reine Defaultwerte wie `Anzahl = 1` und `AT → AT` zählen nicht mehr als echte bestehende Position.

## Technisch

- Popup-Workflow über `popup=1` abgesichert.
- Fallback vorhanden, falls Popups blockiert werden oder kein `window.opener` verfügbar ist.
- Existing rows werden vor der Übernahme über eine Business-Data-Prüfung bereinigt.
