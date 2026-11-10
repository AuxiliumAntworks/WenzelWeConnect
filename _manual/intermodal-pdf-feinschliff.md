# Intermodal-PDF-Feinschliff und Vorbelegung „Besonderheiten“

Stand 05.11.2026 – lokal geprüft, bereitgestellt, nicht hochgeladen. Uploadliste: `intermodal-pdf-feinschliff-upload.json`.

- **Keine dicke Linie** über den Relationsköpfen – im Intermodal-Baustein und auf Nutzerentscheidung auch bei
  Tagespreisen (Relationen und Touren, alle PDF-Vorlagen). Grauer Kopfhintergrund bleibt; Tourköpfe haben keinen.
- **Relationskopf** nur „RELATION 01“; eine **grüne senkrechte Linie** (Primärfarbe des Designs, bei Mandanten deren
  Farbe) läuft links entlang der ganzen Relation – nur Intermodal. Sie hängt an jedem Teilblock, damit bei Seitenumbrüchen
  kein leeres Linienstück stehen bleibt (mit 9 Relationen über zwei Seiten geprüft).
- **Richtungssymbol** im Relationskopf größer (→ bzw. bei vice versa ⇄).
- **Preiszeile:** „Anzahl × Lademittel · Fixplatz · Zustand“, z. B. „1 × 30/40\" Einheit · ohne Fixplatz · k. A.“;
  im Kopf steht nur noch die Strecke, bei Direkt zusätzlich eine definierte Beladungsart.
- **Neutral:** keine Angabe „Zustellung B2B/B2C“ in den Merkmalen; das Häkchen B2C ist im Formular ausgeblendet,
  ein gespeicherter Wert bleibt erhalten.
- **Vorbelegung Besonderheiten:** In den Bausteineinstellungen des Bausteins „Intermodale Zustellung“ das Feld
  „Vorbelegung Besonderheiten (neue Relationen)“ (Editor mit Variablen) pflegen. Jede neu angelegte Relation –
  auch per „Komplettladung-Relation hinzufügen“ und in bestehenden Angeboten – übernimmt den aktuellen Text;
  bestehende Relationen bleiben unverändert. Gespeichert in `default_data_json.intermodal_defaults.special_notes`;
  die vorhandene Intermodal-Vorbelegung bleibt beim Speichern der Bausteineinstellungen erhalten (vorher verworfen).
- Sicherung: `../WeConnect-Sicherungen/20261105-intermodal-pdf-feinschliff/` (11 Dateien).
- Nicht visuell geprüft: die Bausteineinstellungsseite selbst (nur Code- und Funktionstest der Speicherung).
