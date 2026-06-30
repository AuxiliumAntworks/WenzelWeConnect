# v518 – Nummerierung und Reihung komplett automatisch

## Grundsatz

Die manuelle Funktion **Nummerierung setzen** wurde aus der Angebotsoberfläche entfernt.

Nummerierung und Reihenfolge laufen jetzt vollautomatisch über die Angebotsstruktur.

## Automatische Struktur

Die Reihung wird aus dem fachlichen Bereich berechnet:

1. Deckblatt / Einleitung
2. Logistik Straße
   - Destinationen
   - Frachtkosten / Spot
   - Laufzeiten
   - Zusatzleistungen
3. Schiene
4. Seefracht / Schiff
5. Luftfracht
6. Allgemeine Bausteine
7. Kontakt
   - Unternehmen
   - Ansprechpartner
   - Auftragskontakt
8. Bedingungen

## Wann wird automatisch sortiert?

Automatische Reihung und Nummerierung laufen bei:

- Angebotsseite öffnen
- Baustein laden
- Vorlage laden
- Baustein entfernen
- Baustein speichern
- Speichern und weiter
- interner Legacy-Route `/admin/offers/renumber-blocks`

## Verschieben mit Pfeilen

In der Bausteinliste gibt es Pfeile:

- ↑ nach oben
- ↓ nach unten

Diese Pfeile verschieben nur innerhalb desselben Struktur-/Fachbereichs.

Beispiele:

- Frachtkosten können innerhalb der Logistik/Frachtlogik verschoben werden.
- Schiene kann innerhalb des Schienenbereichs verschoben werden.
- Kontakt-Unterbausteine bleiben im Kontaktbereich.
- Ein Überbaustein wird mit seinen Subbausteinen als Einheit bewegt.

## Überbausteine

Wenn ein Überbaustein verschoben wird, werden seine Subbausteine mitgeführt.

Beispiele:

- Logistik-Leistungen + Destinationen/Fracht/Laufzeit/Zusatzleistungen
- Kontakt + Unternehmen/Ansprechpartner/Auftragskontakt

## Einstellungen / Bausteinbibliothek

Die Bausteinbibliothek wurde mitgedacht:

- alte Buttons „Vorlagen nummerieren“ und „Alles neu nummerieren“ wurden aus der Oberfläche entfernt
- Anzeige „Automatische Struktur aktiv“
- Bausteine werden weiterhin über Bausteinart, Code, Editor-Typ und Strukturregeln eingeordnet

## Technische Hinweise

Neue/erweiterte Funktionen:

- `offer_structure_manual_rank()`
- `offer_structure_block_data_patch()`
- `offer_structure_container_child_ids()`
- `offer_structure_group_move_set()`
- `offer_structure_move_block()`

Die manuelle Reihenfolge wird als `manual_rank` im `data_json` des Bausteins gespeichert.
