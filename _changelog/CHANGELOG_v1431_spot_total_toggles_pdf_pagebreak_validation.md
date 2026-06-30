# v1431 – Getrennte Gesamtpreise, sauberer PDF-Seitenumbruch und transportartbezogene Prüfung

## PDF-Preisausgabe

Die PDF-Ausgabe des Bausteins **„Frachtkosten Tagespreise / Frachtkosten SPOT“** besitzt nun vier voneinander unabhängige Optionen:

- Einzelpreise für Stückgut / LTL
- Einzelpreise für FTL
- Gesamtpreis Stückgut / LTL
- Gesamtpreis FTL

Die beiden Gesamtpreise werden getrennt berechnet und – abhängig von der jeweiligen Einstellung – als **„Gesamtpreis Stückgut / LTL“** beziehungsweise **„Gesamtpreis FTL“** ausgegeben. Das Ausblenden einer Transportart beeinflusst die andere nicht.

Bestehende Angebote bleiben kompatibel: Solange die neuen Gesamtpreisoptionen noch nicht gespeichert wurden, sind beide Gesamtpreise standardmäßig aktiviert. Eine Datenbankmigration ist nicht erforderlich.

## PDF-Seitenumbruch und Relationskopf

- Der grüne Balken liegt nicht mehr auf dem äußeren Relationscontainer, sondern direkt auf der Kopftabelle der Relation.
- Passt eine Relation nicht mehr auf die aktuelle Seite, wird sie nach Möglichkeit geschlossen auf die nächste Seite verschoben.
- Dadurch kann kein einzelner grüner Balken mehr am Ende der vorherigen Seite zurückbleiben.
- Der Bereich **„Abgang / Abholung → Ziel / Zustellung“** hat nun über alle drei Spalten einen durchgehend weißen Hintergrund.

## Angebotsprüfung

Die Prüfung richtet sich nun nach den tatsächlich angebotenen Transportarten:

- Wird ausschließlich Stückgut/LTL angeboten, wird nur der Stückgut-/LTL-Bereich geprüft.
- Wird ausschließlich FTL angeboten, wird nur der FTL-Bereich geprüft.
- Werden beide Bereiche verwendet, werden beide Bereiche separat geprüft.
- Ein leerer, nicht verwendeter Bereich löst keinen Fehler mehr aus.
- Länder-Defaultwerte wie `AT → AT` gelten ohne Adresse oder PLZ nicht als erfasste Relation.
- FTL-Fahrzeugangaben werden korrekt erkannt, auch wenn das technische Feld `loading_unit_code` leer ist.

Die bisherige pauschale Meldung **„Tagespreisposition unvollständig“** wurde durch eindeutige Meldungen für Stückgut/LTL und FTL ersetzt.

## Technik

- Build-ID: `v1431_spot_total_toggles_pdf_pagebreak_validation`
- Keine Datenbankmigration erforderlich
