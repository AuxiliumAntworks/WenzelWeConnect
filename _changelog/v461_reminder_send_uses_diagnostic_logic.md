# v461 Reminder-Versand nutzt Prüftabellen-Logik

## Problem
Die Reminder-Prüftabelle zeigte beim Außendienst-Reminder korrekt `versandbereit`, aber `Reminder jetzt prüfen` meldete weiterhin `0 fällig`.

## Ursache
Prüftabelle und Versandroutine verwendeten unterschiedliche Selektionslogiken. Die Diagnose arbeitete feld- und statusrobust, die Versandroutine filterte weiterhin über eine separate SQL-Selektion.

## Lösung
- Kunden- und Außendienst-Reminder-Versand verwenden jetzt dieselbe Entscheidungslogik wie die Prüftabelle.
- Ein Angebot mit Diagnose `fällig / versandbereit` wird auch durch `Reminder jetzt prüfen` verarbeitet.
- Fehlerhafte Empfänger werden weiterhin als Fehler gezählt und protokolliert.
- Reminder-Sent-/Due-Felder werden nach erfolgreichem Versand robust aktualisiert.
