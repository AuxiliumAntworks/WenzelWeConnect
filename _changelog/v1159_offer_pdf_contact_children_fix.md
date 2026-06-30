# v1159 – PDF: Ansprechpartner und Auftragskontakt im Kontaktbaustein sichern

## Problem
Im PDF-Angebot wurden im Kontakt-Gesamtbaustein die Bereiche **Ansprechpartner** und **Auftragskontakt** nicht angedruckt, wenn bei älteren Angeboten die technischen Kontakt-Unterbausteine fehlten.

## Lösung
Die PDF-Datenermittlung sichert vor dem Rendern des Angebots die Kontaktstruktur ab:

- vorhandener Kontakt-Gesamtbaustein wird erkannt
- fehlende Child-Platzhalter werden ergänzt:
  - Firmenkontakt
  - Ansprechpartner
  - Auftragskontakt
- danach rendert die bestehende PDF-Logik die Kontaktbereiche normal mit

## Wichtig
- Keine Änderung an der Deckblatt-/Signatur-Logik.
- Keine Änderung an der Einstellung „im PDF andrucken“ für Innen-/Außendienst.
- Die Korrektur betrifft den Kontaktbaustein im Angebots-PDF.
