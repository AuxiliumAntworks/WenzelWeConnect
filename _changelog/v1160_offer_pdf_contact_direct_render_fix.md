# v1160 – PDF Kontaktbaustein Ansprechpartner/Auftragskontakt robust rendern

## Behoben

Im PDF-Angebot konnten die Abschnitte **Ansprechpartner** und **Auftragskontakt** trotz vorhandenem Kontakt-Gesamtbaustein fehlen.

## Ursache

Bei Altangeboten oder nach Struktur-/Nummerierungsänderungen konnten technische Kontakt-Unterbausteine fehlen oder durch Parent-/Nummernfilter nicht mehr im Kontakt-Gesamtbaustein landen. Zusätzlich konnte die Profilfilterung bei nicht sauber gemappten Angebotsprofilen alle Ansprechpartner bzw. Auftragskontakte herausfiltern.

## Änderung

- Kontakt-Gesamtbaustein rendert jetzt die drei fachlichen Abschnitte robust:
  - Unternehmen
  - Ansprechpartner
  - Auftragskontakt
- Wenn technische Unterbausteine fehlen, werden Ansprechpartner und Auftragskontakt direkt aus den gepflegten Systemeinstellungen/Daten gerendert.
- Wenn die Angebotsprofil-Zuordnung keine Treffer liefert, wird nicht mehr der gesamte Abschnitt unterdrückt, sondern auf die aktiv gepflegten PDF-Kontakte zurückgegriffen.

## Nicht geändert

- Deckblattlogik
- Signaturlogik
- Angebotsansicht
- Ansprechpartner-Stammdaten
- Auftragskontakt-Stammdaten
