# v1058 – Kategorien und Angebotsstruktur klar getrennt

## Kategorie
Die bisherige „Bausteinart“ heißt nun „Kategorie“ und dient ausschließlich für:
- fachliche Gruppierung
- Filter und Auswahl
- Pflicht-/Prüflogik
- Auswertungen

## Strukturzuordnung
Die Strukturzuordnung bestimmt ausschließlich:
- Haupt-, Sub- oder Überbaustein
- Parent-Zuordnung
- Nummerierung
- Reihenfolge und PDF-Gruppierung

Die Verknüpfung erfolgt über `offer_blocks.structure_area_key` zu `offer_structure_rules.area_key`.

## Technische Klasse
Die technische Klasse wird primär aus Editor-Konfiguration und Bausteincode ermittelt. Die Kategorie wird nur für technisch nicht eindeutig konfigurierte Altbausteine als Fallback verwendet.

Keine Datenbankmigration erforderlich.
