# v541 – UID-Prüfung mit Vergleich Firmenname und Adresse

## Neu

Bei jeder UID-/VIES-Prüfung werden die Kundendaten mit den VIES-Daten verglichen.

Verglichen werden:

- Firmenname im System gegen Firmenname laut VIES
- Adresse im System gegen Adresse laut VIES

## Normalisierung

Der Vergleich normalisiert unter anderem:

- Groß-/Kleinschreibung
- Umlaute
- `&` gegen `UND`
- `GmbH`, `G.M.B.H.`, `GesmbH`
- `Str.` gegen `Straße`
- Sonderzeichen/Mehrfach-Leerzeichen

## Bewertung

Gespeichert werden:

- `name_match_score`
- `address_match_score`
- `name_match_status`
- `address_match_status`
- `comparison_status`
- `comparison_summary`
- `system_name`
- `system_address`

Statuswerte:

- `ok`
- `warning`
- `critical`
- `invalid`
- `unknown`

## Anzeige

Im Kundenbereich wird das UID-Prüfprotokoll erweitert:

- UID-Ergebnis
- Firmenname-Vergleich
- Adress-Vergleich
- VIES-Name/-Adresse
- Gesamtbewertung

Bei Warnung/kritischer Abweichung erscheint oben ein Hinweis.
