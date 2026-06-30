# v1295 – Tagespreis/SPOT: PDF-Optionen, Laufzeit, Lademittel-Format

## Fachliche Änderungen

- Direkt im Frachtkosten-SPOT-Baustein wurde ein Feld **Laufzeit** ergänzt.
- Die Laufzeit wird im PDF direkt unter **Leistungszeitraum** angedruckt.
- ADR/B2C/Aviso/Ladebordwand werden im PDF immer explizit ausgegeben:
  - ADR aktiv: `Gefahrengut (ADR)`
  - ADR nicht aktiv: `kein Gefahrengut (ADR)`
  - B2C aktiv: `Zustellung B2C`
  - B2C nicht aktiv: `Zustellung B2B`
  - Aviso aktiv: `Aviso`
  - Aviso nicht aktiv: `kein Aviso`
  - Ladebordwand aktiv: `Ladebordwand`
  - Ladebordwand nicht aktiv: `keine Ladebordwand`
- Lademittel und Abmessungen werden im PDF getrennt ausgegeben, z. B.:
  - `Europalette 80 x 60 cm`
  - `800 × 600 cm`
- Bereits bestehende alte Beschreibungs-/Optionszeilen werden defensiv bereinigt, damit die Ausgabe nicht doppelt erscheint.
- Dispatcher-Kommentare bleiben im Kunden-PDF unterdrückt.
- Einzelpreise bleiben in den Positionszeilen ausgeblendet; der Gesamtpreis wird nur gesammelt unterhalb der Aufstellung ausgegeben.

## Technische Änderungen

- `spot_transit_time` als gespeichertes Feld in der SPOT-Baustein-Datenstruktur ergänzt.
- Strukturierte Optionsflags für SPOT-Zeilen ergänzt bzw. stabilisiert: `adr`, `b2c`, `aviso`, `tail_lift`, `pallet_exchange`.
- FTL-Beladungsart (`loading_type`) wird beim Speichern/Bearbeiten erhalten.
- PDF-/Plaintext-Ausgabe nutzt strukturierte Optionsdaten statt unkontrollierter Beschreibungstexte.
