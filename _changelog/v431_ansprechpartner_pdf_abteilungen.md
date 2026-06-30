# v431 Ansprechpartner PDF Abteilungen

## Änderung
- PDF-Ausgabe der Ansprechpartner korrigiert.
- Gruppierung erfolgt jetzt vorrangig nach `wenzel_contact_areas` = Abteilung/Bereich.
- Historische Rollen-Abteilungen wie `Innendienst` oder `Außendienst` werden nicht mehr als falsche Abteilungsüberschrift verwendet.
- Fallback bleibt erhalten: echte ältere Abteilungen werden weiter verwendet; reine Rollen fallen auf `Ansprechpartner` zurück.

## Betroffene Datei
- `public/index.php`

## Hintergrund
Die Kontaktverwaltung unterscheidet inzwischen zwischen:
- Abteilung/Bereich (`wenzel_contact_areas`)
- Rolle (`wenzel_contact_roles`)
- alten Kontakt-Abteilungen (`wenzel_contact_departments`)

Die PDF-Logik hat bisher noch primär die alte Kontakt-Abteilung verwendet. Dadurch konnten Rollen wie Innendienst/Außendienst fälschlich als Abteilungen in der PDF-Ausgabe erscheinen.
