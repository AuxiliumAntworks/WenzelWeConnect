# v1289_price_request_hy093_live_total

## Behoben

- Neue Preisanfrage konnte beim Senden an Disponenten mit `SQLSTATE[HY093]: Invalid parameter number` abbrechen.
- Ursache: In der Mailstatus-Aktualisierung wurde derselbe benannte PDO-Parameter innerhalb eines Statements mehrfach verwendet. Der Parameter wurde eindeutig getrennt.
- Der Mailversand bzw. die Mailstatus-Protokollierung kann die bereits gespeicherte Preisanfrage nicht mehr nachträglich als "nicht gespeichert" erscheinen lassen. Fehler werden protokolliert, blockieren aber nicht die Anlage.

## Verbessert

- Die berechnete Preisantwort wird live während der Eingabe der Einzelpreise aktualisiert.
- LTL: Summe aus den Preisen der LTL-Positionen.
- FTL: Summe aus den Preisen der FTL-Relationen.
- Die Live-Summe ist reine Anzeige; maßgeblich gespeichert bleiben die Einzelpreise in den Positionen/Relationen.

## Fachliche Korrektur

- Eine Preisanfrage wird nicht mehr automatisch als beantwortet behandelt, nur weil einzelne Positionspreise vorhanden sind.
- Automatische Antwortlogik greift erst, wenn alle erwarteten Positions-/Relationspreise vollständig vorhanden sind oder eine Antwortnotiz bzw. ein Status gesetzt wurde.

## Geänderte Dateien

- `public/index.php`
