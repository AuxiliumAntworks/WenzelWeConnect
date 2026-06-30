# v529 – Reihenfolge der Bausteingruppen wartbar

## Änderung

Das Wartungsmodul **Angebotsstruktur** wurde erweitert.

Seite:

```text
/admin/settings/offer-structure
```

## Neu

Die Gruppenreihenfolge ist dort explizit wartbar:

- Hauptgruppen getrennt von Untergruppen
- Parent/Überbaustein sichtbar
- Sortierwert editierbar
- Pfeile ↑/↓ je Gruppe
- Verschieben nur auf derselben Ebene

## Beispiel Hauptgruppen

- Deckblatt / Einleitung
- Logistik-Bausteine
- Zuschläge & Mehrkosten
- Allgemein / Sonstige Bausteine
- Bedingungen
- Kontakt

## Beispiel Untergruppen

Unter **Logistik-Bausteine**:

- Destinationen
- Frachtkosten
- Laufzeiten
- Zusatzleistungen
- Schiene
- Seefracht
- Luftfracht

Unter **Kontakt**:

- Unternehmen
- Ansprechpartner
- Auftragskontakt

## Technisch

Die Reihenfolge kommt aus:

```sql
offer_structure_rules.sort_order
```

Die Parent-Zuordnung kommt aus:

```sql
offer_structure_rules.parent_key
```

Die Struktur-Engine verwendet diese Werte für Sortierung, Nummerierung und Parent/Child-Zuordnung.
