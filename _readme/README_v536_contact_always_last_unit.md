# v536 – Kontakt bleibt letzte Hauptgruppe

## Problem

Auf der Angebotsdetailseite konnte der Kontaktbaustein nicht zuverlässig ans Ende geschoben werden.

In der HTML-Ausgabe war sichtbar:

```text
Kontakt
  Unternehmen
  Ansprechpartner
  Auftragskontakt
Übermaße
Mautzuschläge
...
```

Damit stand Kontakt vor Zuschlägen.

## Ursache

Die manuelle Reihenfolge (`structure_manual_order`) hatte Vorrang vor der fachlichen Regel:

```text
Kontakt = Abschlussgruppe
```

## Lösung

`offer_structure_units()` sortiert sichtbare Haupt-Units jetzt mit harter Abschlussregel:

1. Deckblatt / Einleitung vorne
2. normale Hauptmodule nach Reihenfolge
3. Kontakt immer als letzte Haupt-Unit

## Wirkung

Kontakt wird automatisch ans Ende gestellt:

```text
...
Zuschläge / Bedingungen
Kontakt
  Unternehmen
  Ansprechpartner
  Auftragskontakt
```

Die Kontakt-Children bleiben weiterhin unter dem Kontakt-Überbaustein.
