# v1296 – Ansprechpartner-Baustein bleibt nach Löschen entfernt

## Problem
Der Baustein **Ansprechpartner** konnte im Angebot zwar entfernt werden, wurde aber bei der PDF-Erzeugung beziehungsweise durch die Kontakt-Gesamtbaustein-Sicherung wieder automatisch erzeugt bzw. angedruckt.

## Ursache
Die Funktion `ensure_contact_group_child_blocks_for_offer()` hat fehlende Kontakt-Child-Bausteine immer wieder nachgezogen. Zusätzlich hat die PDF-Ausgabe des Kontakt-Gesamtbausteins fehlende Abschnitte direkt als Fallback gerendert.

Das war für Altangebote sinnvoll, aber falsch, wenn ein User einen Child-Baustein bewusst gelöscht hat.

## Umsetzung
- Bewusst deaktivierte Kontakt-Child-Bausteine werden jetzt als Löschentscheidung respektiert.
- `Ansprechpartner` wird nach dem Löschen nicht mehr automatisch neu erzeugt.
- Der PDF-Fallback rendert gelöschte Kontakt-Abschnitte nicht mehr erneut.
- Beim Entfernen eines Kontakt-Child-Bausteins wird dieser zusätzlich aus `contact_child_ids` des Kontakt-Gesamtbausteins ausgetragen.
- Gilt analog für:
  - Firmenkontakt
  - Ansprechpartner
  - Auftragskontakt

## Geänderte Dateien
- `public/index.php`
