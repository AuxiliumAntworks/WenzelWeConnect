# Changelog v1364 – Tagespreis-PDF: Beschreibung getrennt positioniert

## Änderung

Im PDF-Baustein „Frachtkosten Tagespreis“ werden strukturierte Transporthinweise und die freie Positionsbeschreibung nicht mehr gemeinsam in derselben Tabellenspalte ausgegeben.

### Neue Darstellung

- Die Spalte „Hinweise“ enthält ausschließlich strukturierte Angaben wie ADR, B2B/B2C, Aviso, Ladebordwand und Lademitteltausch.
- Eine vorhandene freie Positionsbeschreibung erscheint direkt unter der zugehörigen Position.
- Der Beschreibungsbereich ist über die Bezeichnung „Beschreibung“, einen hellen Hintergrund und eine dezente linke Linie klar von den Hinweisen getrennt.
- Leere Beschreibungen erzeugen keine zusätzliche PDF-Zeile.
- Die optionale Einzelpreisspalte für Stückgut/LTL bleibt unverändert unterstützt.

## Datenbank

Keine Migration erforderlich.
