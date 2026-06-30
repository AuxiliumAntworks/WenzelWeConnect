# v1430 – Getrennte LTL-/FTL-Preisausgabe und eindeutige Relationen im PDF

## Getrennte PDF-Einstellungen

- Der bisher gemeinsame Schalter wurde in zwei unabhängige Optionen aufgeteilt:
  - **Einzelpreise für Stückgut / LTL im PDF andrucken**
  - **Einzelpreise für FTL im PDF andrucken**
- LTL-/Stückgut-Einzelpreise und FTL-Relationspreise beeinflussen einander nicht mehr.
- Der Gesamtpreis **„Gesamtpreis Tagespreis SPOT“** wird unabhängig von beiden Schaltern weiterhin separat ausgegeben.
- Bestehende Daten aus v1429 bleiben kompatibel: Ein aktivierter gemeinsamer Alt-Schalter wird beim ersten Laden auf beide neuen Optionen übernommen. Nach dem nächsten Speichern werden beide Werte getrennt persistiert.
- Keine Datenbankmigration erforderlich.

## Eindeutigere Relationsdarstellung

- Jede Relation erhält eine fortlaufende Kennzeichnung: **Relation 01, Relation 02, ...**
- Transportart und Relation sind im Kopf eindeutig gekennzeichnet.
- Abgang und Ziel werden in jeder Relation ausdrücklich als **„Abgang / Abholung“** und **„Ziel / Zustellung“** gegenübergestellt.
- Mehrere Abhol- oder Zustellstellen werden innerhalb der jeweiligen Relationsseite vollständig nummeriert ausgegeben.
- Getrennte LTL-Relationen mit identischer Strecke bleiben durch eine interne Relationskennung getrennt.
- Jede FTL-Zeile wird als eigenständige Relation behandelt, auch wenn mehrere FTL-Relationen dieselbe Strecke verwenden.

## Fachgerechte FTL-Ausgabe

- FTL wird nicht mehr in die LTL-Spalten „Anzahl / Lademittel / Gewicht“ gepresst.
- Eigene FTL-Spalten:
  - **Fahrzeug / Trailer**
  - **Beladungsart**
  - **Leistungsmerkmale**
  - optional **Relationspreis**
- Die strukturierte Beladungsart wird nicht mehr zusätzlich in der freien Beschreibung wiederholt.
- Freie FTL-Hinweise erscheinen als **„Beschreibung der Relation“**.

## Stabilität

- Beim Übernehmen einer Schnell-Preisanfrage werden Abgangs- und Zieladressen nun pro Relation ausdrücklich normalisiert; dadurch werden undefinierte Relationsvariablen vermieden.
- Der Build-Marker wurde auf `v1430_spot_separate_ltl_ftl_pdf_relations` aktualisiert.
