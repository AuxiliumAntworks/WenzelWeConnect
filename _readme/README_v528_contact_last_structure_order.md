# v528 – Kontakt als letzte Hauptgruppe

## Änderung

Die globale Angebotsstruktur wurde korrigiert:

1. Deckblatt / Einleitung
2. Logistik-Bausteine
3. Zuschläge & Mehrkosten
4. Allgemeine/Sonstige Bausteine
5. Bedingungen
6. Kontakt

## Kontakt

Kontakt ist jetzt bewusst die letzte Hauptgruppe:

- Kontakt
  - Unternehmen
  - Ansprechpartner
  - Auftragskontakt

## Technisch

Sortierung in `offer_structure_rules`:

- `general` = 700
- `terms` = 800
- `contact_container` = 950
- `contact_company` = 960
- `contact_persons` = 970
- `contact_booking` = 980

## Bestehende Installationen

Migration:

```sql
115_offer_structure_contact_last.sql
```

korrigiert vorhandene Datenbankwerte.
