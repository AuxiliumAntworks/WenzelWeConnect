# v1402 – Frachtkosten Tagespreis: leerer Start und einheitliche Bereichsköpfe

## Frachtkosten Tagespreis
- Neue Bausteine laden ohne automatisch erzeugte LTL-/Stückgut- oder FTL-Relation.
- Bereits gespeicherte künstliche Leerzeilen aus früheren Paketständen werden beim Öffnen herausgefiltert.
- Wird ein vollständig leerer Baustein gespeichert, bleibt `spot_rows` leer; es wird keine Standardzeile mit `Anzahl = 1` mehr erzeugt.
- Stückgut/LTL und FTL zeigen bis zur bewussten Anlage einer Relation nur einen ruhigen Leerzustand.

## Bedienoberfläche
- Die Bereichsköpfe „Stückgut / LTL“ und „FTL“ verwenden denselben Aufbau, dieselbe Buttonposition und dieselbe visuelle Hierarchie.
- Beide Bereiche verwenden die Aktion „Relation hinzufügen“.
- Relationenkarten besitzen in beiden Transportarten denselben Kopfaufbau und werden automatisch als „Relation 1“, „Relation 2“ usw. nummeriert.
- Nach dem Entfernen der letzten Relation wird der Leerzustand wieder eingeblendet.

## Technik
- Keine Datenbankmigration erforderlich.
- Bestehende ausgefüllte Tagespreis-Daten bleiben unverändert erhalten.
