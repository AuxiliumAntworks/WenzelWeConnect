# v1292 – SPOT-Preisanfrage Übernahme repariert

## Behoben
- Die Übernahme von Schnell-/Spot-Preisanfragen in den Frachtbaustein SPOT verwendet jetzt ausschließlich übernahmefähige Preiszeilen.
- Preisanfragen mit Einzelpreisen können übernommen werden, auch wenn leere Platzhalterpositionen vorhanden sind.
- Die erste übernehmbare Preisanfrage wird automatisch vorausgewählt.
- Wenn keine Preisanfrage ausgewählt wurde, erscheint eine konkrete Meldung.

## Fachliche Korrektur
- Ein berechneter Gesamtpreis wird nicht als Einzelpreis auf mehrere Angebotszeilen verteilt.
- Alte Gesamtpreis-Datensätze werden nur übernommen, wenn daraus genau eine Spot-Zeile entsteht.
