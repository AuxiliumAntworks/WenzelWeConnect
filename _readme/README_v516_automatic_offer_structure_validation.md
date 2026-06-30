# v516 – Automatische Angebotsstruktur, Prüfung und Ansprechpartner nach Bereich

## Ziel

Die Angebotslogik darf nicht mehr global einzelne Bausteine als fehlend melden, wenn diese fachlich nur für bestimmte Angebotsarten relevant sind.

Beispiel:

- Frachtkosten-Tabelle vorhanden
- Frachtkosten Spot fehlt

Dann darf **Frachtkosten Spot** nicht als fehlend angezeigt werden.

## Neue Logik

Es gibt jetzt eine automatische Angebotsstruktur-Erkennung.

Erkannte Profile:

- Straße / normale Fracht
- Straße / Spot
- Schiene
- Seefracht / Schiff
- Luftfracht
- Allgemein

## Bausteinprüfung

Die Bausteinprüfung berücksichtigt jetzt Alternativen und Angebotsprofile.

Beispiel:

- `freight_costs` und `freight_spot` gelten als Alternativen.
- Schiene-Bausteine werden nur geprüft, wenn Schiene im Angebot vorkommt.
- Seefracht-Bausteine werden nur geprüft, wenn Seefracht/Schiff im Angebot vorkommt.

## Automatische Sortierung

Die Angebotsstruktur sortiert Bausteine automatisch in logische Bereiche:

1. Vorseiten
2. Logistik Straße
   - Destinationen
   - Frachtkosten-Tabelle oder Spot
   - Laufzeiten
   - Zusatzleistungen
3. Schiene
4. Seefracht
5. Luftfracht
6. Allgemeine Bausteine
7. Kontakt
   - Unternehmen
   - Ansprechpartner
   - Auftragskontakt
8. Bedingungen

Die Automatik greift bei:

- Baustein laden
- Pflichtbaustein aus Prüfung laden
- Vorlage laden
- Nummerierung setzen

## Ansprechpartner

Der Ansprechpartner-Baustein ist jetzt abhängig vom Angebotsprofil.

Beispiele:

- Straße/Spot/Fracht → Straßen-/Stückgut-/Logistik-Kontakte
- Schiene → Schienenkontakte
- Seefracht → Seefracht-/Schiffkontakte
- Luftfracht → Luftfrachtkontakte

Allgemeine Kontakte wie Geschäftsführung, Leitung, Zentrale, Innen-/Außendienst bleiben sichtbar.

## Hinweis zu „Pflichtbaustein laden“

Die Funktion bleibt technisch vorhanden, ist aber nur noch als Korrektur-/Diagnosefunktion gedacht.
Der fachlich saubere Weg sind Vorlagen und automatische Strukturregeln.

## Neue Kernfunktionen

- `offer_structure_block_area()`
- `offer_structure_detect_profiles()`
- `offer_structure_group_is_alternative_optional()`
- `offer_structure_sort_blocks()`
- `offer_structure_apply_auto()`
- `offer_structure_contact_matches_profiles()`
- `offer_structure_profiles_for_offer()`

## Noch bewusst nicht umgesetzt

Eine vollständige Admin-Oberfläche für frei konfigurierbare Strukturprofile ist noch nicht enthalten.
Die Logik ist aber so vorbereitet, dass später aus fixen Regeln administrierbare Profile werden können.
