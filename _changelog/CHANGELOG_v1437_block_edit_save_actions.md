# v1437 – Bausteinbearbeitung: eindeutige Speicher- und Abschlussaktionen

## Ziel

Die Bearbeitung eines Angebotsbausteins erhält klar unterscheidbare Aktionen für Zwischenspeichern, Weiterarbeiten, fachlichen Abschluss und Rückkehr zur Angebotsübersicht.

## Neue Aktionen

- **Baustein speichern**
  - speichert alle Änderungen
  - bleibt im aktuellen Baustein
  - Bearbeitungsstatus bleibt unverändert

- **Speichern und zur Übersicht**
  - speichert alle Änderungen
  - öffnet anschließend die Angebotsübersicht
  - Bearbeitungsstatus bleibt unverändert

- **Speichern und weiter**
  - speichert alle Änderungen
  - öffnet den nächsten aktiven Baustein
  - Bearbeitungsstatus bleibt unverändert

- **Fertig, speichern und weiter**
  - setzt den aktuellen Baustein automatisch auf `complete`
  - speichert alle Änderungen
  - öffnet den nächsten aktiven Baustein
  - beim letzten Baustein erfolgt die Rückkehr zur Angebotsübersicht

## UX

- Sticky-Aktionsleiste am unteren Fensterrand auf Desktop und Tablet
- eindeutige Farbsemantik:
  - Weiß: reines Zwischenspeichern
  - Anthrazit: speichern und Übersicht öffnen
  - Dunkelblau: speichern und weiterarbeiten
  - Wenzel-Grün: Baustein fachlich abschließen
- responsive Einspalten-Darstellung auf kleinen Displays
- ungespeicherter Rücksprung ist ausdrücklich als **Ohne Speichern zurück** bezeichnet
- nach Abschluss wird im nächsten Baustein eine Erfolgsmeldung angezeigt

## Technik

- die gedrückte Submit-Aktion hat Vorrang vor dem Hidden-Fallback
- funktioniert auch ohne JavaScript
- bestehende `save_next`-POSTs bleiben kompatibel
- keine Datenbankmigration erforderlich
- Build-ID: `v1437_block_edit_save_actions`
