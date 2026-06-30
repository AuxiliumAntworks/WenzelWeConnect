# v1356 – Modulare Angebotsprüfung

## Neu

- Eigener Einstellungsbereich **Einstellungen → Angebotsprüfung**.
- Globale Grundprüfungen können aktiviert/deaktiviert und als blockierend oder Hinweis definiert werden.
- Automatische Erkennung der aktiven Prüfmodule:
  - Basis
  - Reguläre Fracht
  - Tagespreis
- Mischangebote kombinieren die Regeln aller enthaltenen Module.
- Zusätzliche Bausteine bleiben erlaubt und werden nicht als Strukturfehler gewertet.

## Tagespreis-Mindeststruktur

- Deckblatt „Kundendaten“
- Hauptbaustein „Logistik-Leistungen“
- „Frachtkosten Tagespreis“ als Unterbaustein
- mindestens eine vollständige Tagespreisposition
- „Offert- & Übernahmebedingungen für Tagespreise“
- Hauptbaustein „Kontakt“
- Unterbausteine „Unternehmen“ und „Auftragskontakt“

## Korrekturen

- Leere, automatisch angelegte Tagespreisrelationen zählen nicht mehr als gültige Position.
- Globale Pflichtkategorien für reguläre Fracht werden bei reinen Tagespreisangeboten nicht mehr pauschal verlangt.
- Treibstoffzuschlagsprüfung wird nur bei regulärer Fracht aktiviert.
- Hierarchie der Logistik- und Kontakt-Unterbausteine wird geprüft.
