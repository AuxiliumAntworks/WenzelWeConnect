# Frachtmatrix-Import mit KI-Erkennung – Prompt und Prüfvertrag

Stand 14.10.2026: lokal implementiert und mit synthetischen Antworten geprüft; noch kein Upload, echter Modelltest oder produktive Abnahme. Der folgende Entwurf bleibt als fachlicher Prüfvertrag erhalten. Die konkrete Umsetzung und ihre Grenzen stehen im [Übergabehandbuch](../_manual/frachtmatrix-ki-import.md).

**Aktueller Folgeauftrag 14.10.2026:** Sendungspreise bleiben unverändert Sendungspreise, auch nach Speicherung und erneutem Laden. Keine implizite Umrechnung in irgendeinem Importformat. Zwischenablage-Screenshots, sichtbare Ladeanzeige und ausschließlich visuelle Umschaltung der KI-Preisvorschau: [aktuelles Übergabepaket](../_manual/frachtmatrix-ki-bedienung-preisbasis.md). Ältere Planungsabschnitte unten sind keine Aktivierungsanweisung; aktuelle Fachregeln und Paketstatus haben Vorrang.

**Verbindliche Nutzerentscheidung zur Umsetzung:** eigener Button „Mit KI erkennen“ mit Vorschau und Bestätigung; vorhandene Excel-/CSV-Textquellen, keine Excel-Dateien/PDFs/Bilder. Kein automatischer Fallback, auch wenn der nachstehende Architekturentwurf ihn als Möglichkeit erwähnt. Promptpflege im vorhandenen Bereich `/system/settings/ai` unter „Frachtmatrizenimport“.

**Umsetzungspräzisierungen:** Der Standardtext aus Abschnitt 3.1 liegt unverändert in `app/Resources/ai/freight-matrix-instructions.txt`. Das technische Schema ergänzt `collection_weight_up_to` für die ausdrücklich beschriftete Rückholerspalte. Unterstützt werden nur eindeutig im bisherigen Speicherformat abbildbare Varianten; unbekannte Gewichtsbereiche, fehlende Sonderwerte oder nicht zugeordnete Zahlen führen zum sicheren Abbruch. Details, Grenzen und Prüfnachweise im Übergabehandbuch.

**Folgeauftrag 14.10.2026:** Screenshots als PNG/JPG/WebP zusätzlich zugelassen. Der Bildmodus ergänzt den Prompt um eine vollständige Zellabschrift und ein Lesbarkeitskennzeichen; Bild und Werte werden gemeinsam vorgelegt. Zellprüfung bezieht sich bei Bildern auf die Abschrift und beweist keine fehlerfreie OCR. Das Grundschema liegt nach Korrektur des fehlenden Serveruploads direkt in `FreightMatrixAiSchema.php`; die JSON-Datei bleibt lokale Testreferenz. [Details und Nachweisgrenzen](../_manual/frachtmatrix-ki-screenshots.md).

## 1. Ausgangslage (Analyse der bestehenden Importfilter)

Der heutige Import (`FreightMatrixImportSelection::validate()` → `FreightMatrixParser::validate()`) wählt anhand fester Textmuster einen von zehn Parsern. Jede neue Quellvariante braucht bisher einen eigenen Parser oder eine Sonderregel.

| Schema (`validation['schema']`) | Parser | Erkennungsmerkmal heute | Zeilen | Spalten | Preisbedeutung |
| --- | --- | --- | --- | --- | --- |
| `legacy` | `FreightMatrixParser` | Kopf „Zonen \| Land \| 1 \| 2 …“, Spalte FP/VP | Palettenanzahl | Zonennummern | FP je Palette, VP je Sendung; beide unverändert |
| `excel_metadata` / `simple_country_zones` | `FreightMatrixParser` | Metazeilen „Land/LM/Gewicht…“ oder „AT \| Zone 1 …“, PLZ-Zeilen | Anzahl Lademittel | Zone n | wie gewählte Preisbasis |
| `loading_measure` | `FreightMatrixParser` / `ImportSelection` | „LDM \| Zone 1“ oder „0,5 LDM“ in Zeilen | Lademeter (dezimal) | Zone n | VP je Sendung; unverändert |
| `europallet_tariff` | `FreightMatrixEuropalletParser` | „Preise pro Euro-/Einwegpalette“, Titel „Paletten Tarif AT …“, Einheit „Pal.“ | Palettenanzahl | Zone n + PLZ-Block | FP/VP |
| `zone_blocks` | `FreightMatrixZoneBlockParser` | „Zone n:“-Blöcke mit „Palettenanzahl“/„Frachtpreis:“ | **Zonen als Blöcke** (verdreht) | Mengen horizontal | Sendungspreis; unverändert |
| `single_price_zones` | `FreightMatrixSinglePriceParser` | „Zone n“ ohne Mengenspalte, eine Preiszeile | genau 1 Lademittel | Zone n + PLZ | Stückpreis |
| `pallet_tier_text_zones` | `FreightMatrixPalletTierParser` | „1 Pal.“, „bis n Pal.“, „Komplett“ | Palettenobergrenze | Zone n + Regionstext | Sendungsgesamtpreis, keine Division |
| `pallet_weight_text_zones` | `FreightMatrixPalletWeightParser` | „EWP – 100 kg“ | Höchstgewicht je Palette | Zone n + Regionstext | je Einwegpalette |
| `parcel_weight_zones` | `FreightMatrixParcelParser` | „Zone“-Kopf + „bis n kg“-Zeilen, PLZ „80xx–81xx“ | Paketgewicht bis | Zone n | je Paket |
| `freight_weight_zones` / `…_text_zones` | `FreightMatrixWeightParser` (nur bei Auswahl GW) | „bis n kg“ / nackte Zahl, optional „je weitere 100 kg“ als letzte Zeile | Sendungsgewicht bis | Zone n + PLZ oder Region | Sendungsgesamtpreis |
| `parcel_country_weights` | `FreightMatrixCountryParcelParser` | Spaltenköpfe „bis n kg“, Länder als Zeilen, Spalte „Rückholer“, `**` Inselzuschlag | **Länder** | Gewicht bis | je Paket |
| `ibc_destinations` | `FreightMatrixDestinationParser` | „PLZ \| 1 IBC \| 2 IBC …“ | **Zielorte** | IBC-Menge | Sendungsgesamtpreis, keine Division |

Gemeinsame Regeln, die in allen Parsern stecken und weiterhin gelten müssen:

- Land und Lademittel kommen bei Zonentabellen aus der **ausgewählten Matrix**, nicht aus Titeltexten (bestätigt 08.10.2026). Titelmaße und -gewichte überschreiben keine Matrixdaten.
- Die Preisbasis wählt der Nutzer ausdrücklich (FP, VP, PP, GW). Quellpreise bleiben beim Import unverändert. Insbesondere wird VP niemals durch die Menge geteilt. Eine ausdrücklich gewählte alternative Preisanzeige berechnet nur die Vorschau und verändert keine Importdaten.
- WP-Zeilen werden nicht importiert. „ab Menge“/„bis Menge“ ist eine Kennzeichnung je Angebotszeile, keine Tarifeigenschaft.
- Mengen- und Gewichtsstaffeln eindeutig und aufsteigend; „Komplettladung“ und „je weitere 100 kg“ höchstens einmal am Ende.
- Jede Zone braucht eine PLZ-Zuordnung oder eine ausdrückliche Regionsbezeichnung; PLZ und Regionstexte nicht gemischt. Regionstexte erzeugen keine abgeleiteten PLZ-Bereiche.
- Werte außerhalb einer Zonenspalte, doppelte Zonen, Lücken in Zonenspalten → Fehler, kein Teilimport.
- Textzonenimporte laufen in einer Transaktion; jeder Fehler bricht den gesamten Import ab.

**Kernproblem:** Die Fachregeln sind stabil, die Quelllayouts nicht. Die KI soll deshalb nur das *Layout verstehen* (wo stehen Zonen, Staffeln, PLZ, Preise; ist die Tabelle verdreht?). Sie liefert keine Preise „aus dem Kopf“, rechnet nicht und entscheidet keine Fachregel. Jeder gelieferte Wert wird anhand seiner Zellkoordinate gegen die Quelle geprüft.

## 2. Architektur, in die der Prompt eingebettet ist

```
Quelle (Text/CSV/TSV/Markdown, Excel-Blatt als TSV)
  │
  ├─ 1. Bestehende deterministische Parser zuerst (unverändert).
  │     Erfolgreich → bisheriger Weg, keine KI.
  │
  ├─ 2. Nur bei Fehlschlag: PHP zerlegt die Quelle in ein nummeriertes Zellraster
  │     (R1..Rn, C1..Cm, Originaltext je Zelle) → KI-Aufruf mit Prompt (Abschnitt 3).
  │
  ├─ 3. PHP-Gegenprüfung (Abschnitt 4). Jede Abweichung → Abbruch mit Hinweis.
  │
  ├─ 4. Umwandlung in das bestehende validation-Array des passenden Schemas
  │     (zone_numbers, rows, metadata.plz_rows / zone_labels …).
  │
  └─ 5. Bestehende Vorschau → Nutzerbestätigung → bestehende Storage-Klassen.
        Kein Speichern ohne Vorschau.
```

Die KI liefert damit ausschließlich eine **Zuordnung von Quellzellen zu Bedeutungen**. Was in die Datenbank kommt, stammt immer aus der Quellzelle und wird von PHP geparst.

## 3. Der Prompt

### 3.1 Systeminstruktionen (`instructions`)

Pflegbar über die KI-Einstellungen (analog `OfferLoadingImportAiService::editableInstructions()`, neue Erkennung z. B. `freight_matrix`).

```text
Erkenne die Frachtmatrix in den gelieferten Tabellenzellen. Ordne Zonen, ihre PLZ bzw. Ziele, Mengen- oder Gewichtsstaffeln und sämtliche Preise einander zu. Die Anordnung darf unterschiedlich sein: Zonen oben, Zonen links oder getrennte Zonenblöcke. Verwende die tatsächlichen Zellpositionen; ordne die Quelle nicht um.

Fachliche Regeln:
- Mehrere PLZ-Zeilen unter einer Zone gehören gemeinsam zu dieser Zone. Zweistellige Zahlen und Bereiche im Zonen-Kopfbereich sind PLZ-Präfixe, auch ohne das Wort „PLZ“. Leere Zellen enthalten keine weitere Zuordnung.
- Colligrößen und Gewichtsangaben links neben den PLZ im Kopf einer Palettenmatrix sind Zusatzinformationen (notes: dimension). Ignoriere sie beim Import. Echte GewichtsSTAFFELN an den Preiszeilen bzw. Preisspalten bleiben erhalten.
- Die Collibezeichnung ist frei: Pal, EUP, EWP, Box, Kiste, ldm oder andere Namen sind keine Importbedingung. Entscheidend sind die Zahl und ein ausdrücklich davor stehendes „ab“ oder „bis“. Ganze Mengen verwenden pallet_quantity mit quantity, quantity_from oder quantity_up_to. Dezimale Mengen verwenden den vorhandenen technischen Typ loading_meter / loading_meter; auch hier bleibt ein vorhandenes „ab“ oder „bis“ in der Quellbeschriftung. Keine Mengenart aus dem Namen des Collis ableiten.
- „kg“ an der Staffelachse (vor oder hinter der Zahl oder im Achsenkopf) kennzeichnet Gewichtsstaffeln: weight_up_to_shipment mit weight_up_to und Gewicht in weight_to_kg; bei PP parcel_weight. „Je weitere 100 kg“ ist die letzte Zusatzstaffel additional_per_100kg. Ein zusätzlich genanntes Colligewicht neben den PLZ ist dagegen keine Staffel.
- Länderzeilen bei Paketpreisen verwenden parcel_countries / countries_as_rows, freie Zielzeilen destination_quantity / destinations_as_rows. Gewicht je einzelner Palette verwendet pallet_weight_unit. Genau eine Preiszeile ohne Mengenangabe verwendet single_unit_price. Explizite Komplettladungsstaffeln können pallet_tier_up_to verwenden.
- selected_price_basis ist die ausdrückliche Auswahl des Nutzers: FP je Lademittel, VP je Sendung, PP je Paket, GW je Gewichtsstaffel. Fehlt eine ausdrückliche Preisbedeutung in der Quelle, verwende source_price_meaning unclear und fahre fort. Leite sie nicht aus dem Preisverlauf ab. Melde nur einen ausdrücklich belegten Widerspruch.
- Übernimm Preise unverändert. Dezimalkomma ist zulässig; value ist dieselbe Zahl als JSON-Zahl. Leere Preise, Striche und „auf Anfrage“ sind eigene Zustände. Fehlende Währung ist null. Eine letzte Zusatzstaffel „je weitere 100 kg“ heißt additional_per_100kg; die normalen Preise bleiben absolute. „Rückholer“ bei Länder-Pakettabellen ist eine zusätzliche Staffel collection_weight_up_to in derselben Spalte unter ihrem Rückholer-Kopf.
- Übernimm vorhandene Zonennummern. Fehlen sie, nummeriere die Zonen in Quellreihenfolge (zone_number_source sequence). Jede Preiszelle gehört zu genau einer Zone und einer Staffel. Erfasse jede Kombination einschließlich leerer Preiszellen. table_range umfasst auch die zugehörigen Kopf- und PLZ-Zeilen.

Nutze das vorgegebene Antwortschema. Gib status ok zurück, wenn die Zuordnung aus Quelle und ausgewählter Preisbasis eindeutig ist. Nicht erfinden oder ergänzen. Nur bei einem konkreten ungelösten Widerspruch oder fehlenden notwendigen Werten status abort mit genauer Stelle und Grund. Ein ungewohntes Layout, Zusatzinformationen oder eine nicht ausgeschriebene Preisbasis sind für sich kein Abbruchgrund.
```

### 3.2 Benutzernachricht (`input`)

PHP erzeugt sie; die KI erhält keine freie Datei, sondern das Zellraster:

```json
{
  "selected_price_basis": "FP",
  "selected_matrix": { "country_code": "DE", "load_unit": "Europalette" },
  "grid": [
    { "r": 1, "c": 1, "t": "Paletten Tarif DE ab Wien" },
    { "r": 3, "c": 1, "t": "PLZ" },
    { "r": 3, "c": 2, "t": "1 EUP" },
    { "r": 3, "c": 3, "t": "2 EUP" },
    { "r": 4, "c": 1, "t": "80-85" },
    { "r": 4, "c": 2, "t": "45,34" },
    { "r": 4, "c": 3, "t": "78,10" }
  ]
}
```

Grenzen wie im bestehenden Dienst: höchstens 2 500 Zeilen / 1 MB Quelle, höchstens 100 Zonen und 100 Staffeln. Größere Quellen vorab abweisen, nicht kürzen.

### 3.3 Antwortschema (`text.format`, `strict: true`)

Alle Eigenschaften sind Pflicht (Vorgabe des strikten Modus); fehlende Werte als `null`.

```json
{
  "type": "object",
  "additionalProperties": false,
  "required": ["status", "abort_reasons", "orientation", "matrix_type",
               "source_price_meaning", "price_unit", "currency", "table_range",
               "zones", "tiers", "prices", "unassigned_numeric_cells", "notes"],
  "properties": {
    "status": { "type": "string", "enum": ["ok", "abort"] },
    "abort_reasons": { "type": "array", "items": { "type": "string" } },
    "orientation": { "type": ["string", "null"],
      "enum": ["zones_as_columns", "zones_as_rows", "zone_blocks",
               "countries_as_rows", "destinations_as_rows", null] },
    "matrix_type": { "type": ["string", "null"],
      "enum": ["pallet_quantity", "pallet_tier_up_to", "loading_meter",
               "weight_up_to_shipment", "pallet_weight_unit", "parcel_weight",
               "parcel_countries", "single_unit_price", "destination_quantity", null] },
    "source_price_meaning": { "type": "string",
      "enum": ["per_unit", "per_shipment", "per_package", "per_100kg", "unclear"] },
    "price_unit": { "type": "string", "enum": ["absolute", "per_100kg"] },
    "currency": { "type": ["string", "null"] },
    "table_range": {
      "type": "object", "additionalProperties": false,
      "required": ["first_row", "last_row", "first_col", "last_col"],
      "properties": {
        "first_row": { "type": "integer" }, "last_row": { "type": "integer" },
        "first_col": { "type": "integer" }, "last_col": { "type": "integer" }
      }
    },
    "zones": { "type": "array", "items": {
      "type": "object", "additionalProperties": false,
      "required": ["zone_number", "zone_number_source", "header_cell",
                   "geography", "geo_cells", "special"],
      "properties": {
        "zone_number": { "type": "integer" },
        "zone_number_source": { "type": "string", "enum": ["source", "sequence"] },
        "header_cell": { "$ref": "#/$defs/cell" },
        "geography": { "type": "string",
          "enum": ["postal", "region", "country", "destination", "none"] },
        "geo_cells": { "type": "array", "items": { "$ref": "#/$defs/cell" } },
        "special": { "type": ["string", "null"], "enum": ["collection", "island_surcharge", null] }
      }
    } },
    "tiers": { "type": "array", "items": {
      "type": "object", "additionalProperties": false,
      "required": ["tier_index", "kind", "label_cell", "quantity",
                   "weight_from_kg", "weight_to_kg", "loading_meter"],
      "properties": {
        "tier_index": { "type": "integer" },
        "kind": { "type": "string",
          "enum": ["quantity", "quantity_from", "quantity_up_to", "full_load",
                   "loading_meter", "weight_up_to", "weight_range",
                   "additional_per_100kg", "single"] },
        "label_cell": { "anyOf": [{ "$ref": "#/$defs/cell" }, { "type": "null" }] },
        "quantity": { "type": ["integer", "null"] },
        "weight_from_kg": { "type": ["number", "null"] },
        "weight_to_kg": { "type": ["number", "null"] },
        "loading_meter": { "type": ["number", "null"] }
      }
    } },
    "prices": { "type": "array", "items": {
      "type": "object", "additionalProperties": false,
      "required": ["tier_index", "zone_number", "cell", "state", "value", "ambiguous_number"],
      "properties": {
        "tier_index": { "type": "integer" },
        "zone_number": { "type": "integer" },
        "cell": { "anyOf": [{ "$ref": "#/$defs/cell" }, { "type": "null" }] },
        "state": { "type": "string", "enum": ["price", "empty", "dash", "on_request", "other"] },
        "value": { "type": ["number", "null"] },
        "ambiguous_number": { "type": "boolean" }
      }
    } },
    "unassigned_numeric_cells": { "type": "array", "items": {
      "type": "object", "additionalProperties": false,
      "required": ["cell", "reason"],
      "properties": { "cell": { "$ref": "#/$defs/cell" }, "reason": { "type": "string" } }
    } },
    "notes": { "type": "array", "items": {
      "type": "object", "additionalProperties": false,
      "required": ["kind", "cell", "text"],
      "properties": {
        "kind": { "type": "string",
          "enum": ["title", "surcharge", "footnote", "validity", "dimension", "ignored"] },
        "cell": { "anyOf": [{ "$ref": "#/$defs/cell" }, { "type": "null" }] },
        "text": { "type": "string" }
      }
    } }
  },
  "$defs": {
    "cell": {
      "type": "object", "additionalProperties": false,
      "required": ["r", "c", "t"],
      "properties": { "r": { "type": "integer" }, "c": { "type": "integer" }, "t": { "type": "string" } }
    }
  }
}
```

Jede Zellreferenz enthält den Text `t`, den die KI dort gelesen hat. Dadurch erkennt PHP sofort, ob die KI eine Zelle verwechselt.

### 3.4 Beispiel: verdrehte Tabelle

Quelle (Zonen als Zeilen, Mengen als Spalten):

```
Zone | PLZ        | 1 Pal. | 2 Pal. | 3 Pal.
1    | 80-85      | 45,34  | 78,10  | 105,00
2    | 70-73, 86  | 52,00  | 90,40  | 121,50
```

Erwarteter Kern der Antwort:

```json
{
  "status": "ok", "orientation": "zones_as_rows", "matrix_type": "pallet_quantity",
  "zones": [
    { "zone_number": 1, "zone_number_source": "source", "header_cell": {"r":2,"c":1,"t":"1"},
      "geography": "postal", "geo_cells": [{"r":2,"c":2,"t":"80-85"}], "special": null },
    { "zone_number": 2, "zone_number_source": "source", "header_cell": {"r":3,"c":1,"t":"2"},
      "geography": "postal", "geo_cells": [{"r":3,"c":2,"t":"70-73, 86"}], "special": null }
  ],
  "tiers": [
    { "tier_index": 1, "kind": "quantity", "label_cell": {"r":1,"c":3,"t":"1 Pal."}, "quantity": 1,
      "weight_from_kg": null, "weight_to_kg": null, "loading_meter": null }
  ],
  "prices": [
    { "tier_index": 1, "zone_number": 1, "cell": {"r":2,"c":3,"t":"45,34"},
      "state": "price", "value": 45.34, "ambiguous_number": false }
  ]
}
```

(gekürzt; vollständig enthält die Antwort 3 Staffeln und 6 Preise).

### 3.5 Beispiel: Abbruch

Quelle enthält in Zone 3 „auf Anfrage“ und darunter eine Zeile „Dieselzuschlag 12 %“ ohne Kennzeichnung, ob er in den Preisen enthalten ist. Der Dieselzuschlag ist eine `note` mit `kind: "surcharge"` – kein Abbruch. „auf Anfrage“ ist `state: "on_request"` – kein Abbruch durch die KI; ob ein fehlender Preis zulässig ist, entscheidet PHP (Abschnitt 4).

Abbruch dagegen, wenn z. B. die Spalten mit „Zone 2“ und „Zone 2“ beschriftet sind:

```json
{ "status": "abort",
  "abort_reasons": ["Die Spaltenköpfe in C3 und C4 lauten beide „Zone 2“. Die Preise können keiner eindeutigen Zone zugeordnet werden."],
  "orientation": null, "matrix_type": null, "...": "übrige Felder leer" }
```

## 4. Zwingende PHP-Gegenprüfung

Ohne diese Prüfungen darf der Prompt nicht produktiv eingesetzt werden. Jede Verletzung bricht den Import vollständig ab; nichts wird gespeichert.

1. **Antwortform:** vollständiger Abschluss (`status=completed`), kein `refusal`, JSON gemäß Schema, Listenlängen innerhalb der Grenzen. Wie in `OfferLoadingImportAiService`.
2. **Zellidentität:** Jede gemeldete Zelle `(r, c, t)` existiert im Raster und `t` ist exakt der Originaltext. Abweichung → Abbruch („KI hat Zelle R4C3 falsch gelesen“).
3. **Preise aus der Quelle:** PHP parst jeden Preis selbst aus dem Zelltext mit den bestehenden Regeln (`FreightMatrixParser::parsePrice()` bzw. dem strengen Muster der Spezialparser). Ergebnis muss dem KI-`value` auf den Cent entsprechen. `ambiguous_number=true` → Abbruch. Gespeichert wird **der PHP-Wert**, nie der KI-Wert.
4. **Vollständigkeit:** Für jede Kombination Staffel × Zone genau ein Preis-Eintrag. Jede Preiszelle höchstens einmal verwendet. Jede Zelle mit Ziffern im `table_range` ist entweder Staffel, Zonenkopf, Geografie, Preis oder in `unassigned_numeric_cells` aufgeführt. Ein Rest bleibt → Abbruch.
5. **Geometrie:** Preise liegen im Schnittpunkt der zugehörigen Staffel- und Zonenachse. Bei `zones_as_columns` gleiche Spalte wie der Zonenkopf und gleiche Zeile wie die Staffel; bei `zones_as_rows` umgekehrt; bei `zone_blocks` innerhalb des Blocks der Zone. Damit wird eine falsche Drehung sicher erkannt.
6. **Staffeln:** Zahlen (`quantity`, `weight_*`, `loading_meter`) werden aus `label_cell.t` per PHP neu gelesen und verglichen. Eindeutig und aufsteigend; `full_load` und `additional_per_100kg` höchstens einmal und zuletzt. `quantity_from` → Menge importieren, Warnung „ab-Kennzeichnung je Angebotszeile setzen“.
7. **Zonen:** Nummern eindeutig, ganzzahlig > 0. `zone_number_source="source"` → Nummer muss in `header_cell.t` stehen. `sequence` → Warnung in der Vorschau.
8. **Geografie:** PLZ-Zellen werden ausschließlich mit `ZoneModelService::parsePostalCodeCell()` aus dem Originaltext zerlegt; keine KI-Bereiche. Bereiche zwischen Zonen dürfen sich nicht überschneiden. Kein Mischen von PLZ und Region. Regionstexte wie bisher bereinigt, höchstens 120 Zeichen. Länder über `FreightMatrixCountryParcelParser::countryCode()`; unbekannt → Abbruch.
9. **Preisbasis:** Konflikt zwischen `selected_price_basis` und erkanntem Typ/`source_price_meaning` → Abbruch mit Hinweis, welche Preisbasis passt. Zulässig:

   | `matrix_type` | erlaubte Auswahl | Zielschema | Umrechnung (nur PHP) |
   | --- | --- | --- | --- |
   | `pallet_quantity` | FP, VP | `excel_metadata` | keine; Quellpreis unverändert |
   | `loading_meter` | FP, VP | `loading_measure` | keine; Quellpreis unverändert |
   | `pallet_tier_up_to` | VP | `pallet_tier_text_zones` bzw. PLZ-Variante | keine Division, `FreightMatrixShipmentTierService` |
   | `weight_up_to_shipment` | GW | `freight_weight_zones` / `…_text_zones` | keine |
   | `pallet_weight_unit` | FP | `pallet_weight_text_zones` | keine |
   | `parcel_weight` | PP | `parcel_weight_zones` | keine |
   | `parcel_countries` | PP | `parcel_country_weights` | keine |
   | `single_unit_price` | FP | `single_price_zones` | keine |
   | `destination_quantity` | VP | `ibc_destinations` | keine Division |

   `source_price_meaning="unclear"` ist zulässig, wenn die Auswahl des Nutzers den Typ eindeutig festlegt; die Vorschau zeigt dann einen Hinweis.
10. **Nicht abbildbare Inhalte:** `price_unit="per_100kg"` außerhalb der letzten Zeile „je weitere 100 kg“, `weight_range` mit unterer Grenze bei Typen ohne Von-Gewicht, Mindestfrachten, abweichende Währung → Abbruch: „Diese Tabellenform wird derzeit nicht unterstützt.“ Keine stille Umrechnung.
11. **Fehlende Preise:** `empty`, `dash`, `on_request` werden nur übernommen, wo der Zielparser es heute erlaubt (Paket-Ländertabelle „–“). Sonst Abbruch mit Zellangabe.
12. **Zweitprüfung durch bestehenden Parser:** Das Ergebnis wird in die kanonische Tabellenform des Zielschemas geschrieben (z. B. TSV „AT | Zone 1 …“ mit PLZ-Zeilen) und durch den **bestehenden** Parser validiert. Nur wenn dieser fehlerfrei durchläuft, geht es in die Vorschau. So bleiben alle bisherigen Fachregeln die letzte Instanz.

## 5. Hinweis bei Abbruch

Einheitlicher Text in der bestehenden Fehlerdarstellung der Importseite:

> **Die Frachtmatrix konnte nicht sicher erkannt werden. Es wurden keine Daten importiert.**
> Gründe:
> – *(je Grund eine Zeile, mit Zeile/Spalte der Quelle, z. B. „Zeile 4, Spalte 3: „1.250“ ist als Betrag nicht eindeutig (1,25 oder 1250).“)*
> Bitte die Tabelle anpassen oder manuell erfassen.

KI-Gründe und PHP-Prüfgründe werden zusammengeführt; Gründe der PHP-Prüfung haben Vorrang. Kein Teilimport, keine automatische Wiederholung mit gelockerten Regeln.

## 6. Sicherheit und NIS2 im betroffenen Umfang

- Tarifdaten verlassen das System zum KI-Anbieter. Bestehenden Weg verwenden: `AiSettingsService` (verschlüsselter Schlüssel), `store=false`, `AiRequestLogService`. Keine personenbezogenen Daten im Raster erforderlich; Ansprechpartner-/Kopfzeilen der Quelle können dennoch enthalten sein → in der Umsetzung entscheiden, ob Zeilen oberhalb des Tabellenkopfs vor dem Versand entfernt werden.
- Prompt-Injection über Zelltexte: Zelltexte sind Daten. Wirkung ist begrenzt, weil die KI nur Koordinaten liefert und PHP jeden Wert gegen die Quelle prüft (Abschnitt 4).
- Zugriff, CSRF, Mandantenbezug der Matrix, Sysadmin-Regel und Audit bleiben wie im bestehenden Importweg. Keine NIS2-Konformitätsbehauptung; betriebliche Einordnung gemäß `_manual/07-sicherheit-und-notfall.md`.

## 7. Offene Punkte vor einer Umsetzung

| Punkt | Entscheidung nötig | Abschlusskriterium |
| --- | --- | --- |
| Eingabeformate | Nur Text/CSV/TSV/Markdown wie heute, oder auch `.xlsx` (je Blatt in Raster) bzw. PDF/Bild? PDF/Bild ohne Zellkoordinaten erlaubt keine sichere Gegenprüfung nach Abschnitt 4. | Nutzerentscheidung dokumentiert |
| Auslöser | KI nur als Rückfall, wenn die bestehenden Parser scheitern (empfohlen), oder als eigener Button „Mit KI erkennen“? | Nutzerentscheidung |
| Preise je 100 kg, Mindestfracht, Von-Bis-Gewichte | Heute nicht speicherbar → Abbruch. Soll das Speicherformat erweitert werden? | eigener Auftrag |
| Modell | Bestehende Modellwahl der KI-Einstellungen verwenden; Testsatz aus den vorhandenen Vorlagen (`_manual/matrix-*-vorlage.txt` und bisher gemeldete Beispiele) muss vollständig und ohne Fehlimport bestehen. | Regressionstest mit allen Varianten, inklusive absichtlich fehlerhafter Quellen |
| Umsetzung | Neuer Service unter `app/Services/` (Rasterbildung, Aufruf, Gegenprüfung), Einbindung in bestehenden Controller ohne Monolith-Erweiterung, Einstellungen in KI-Einstellungen, Handbuch und CHANGELOG. | separates Arbeitspaket |

## Folgeentscheidungen 14.10.2026: flexible Zuordnung

Mehrzeilige PLZ-Präfixe unter Zonenköpfen sind auch ohne PLZ-Beschriftung zulässig. Colligrößen/Gewicht links daneben oberhalb der Palettenstaffeln sind auf ausdrücklichen Nutzerauftrag zu vernachlässigen. „Euro Pal.“ ist eine Mengenangabe; ohne „bis“ keine Obergrenze. Fehlt eine ausdrückliche Preisbedeutung, bleibt die ausgewählte FP-/VP-Basis maßgeblich. Der technische Prompt ergänzt diese Regeln sowie eine begrenzte Korrektur widersprüchlicher Zuordnungen. GPT-5.4 mini ist für diese Anwendung ausdrücklich freigegeben; die Modellwahl bleibt je Anwendung in den Einstellungen wartbar. [Implementierung und Nachweise](../_manual/frachtmatrix-ki-flexibel.md).


## Vereinfachung nach Erkennungsfehlern (14.10.2026)

Der oben stehende Standardprompt ersetzt den widersprüchlichen ersten Prüfvertrag. Fachliche Zuordnung bleibt wartbar; Bildabschrift und technische Zellreferenzen sind getrennte Aufgaben. Weitere Betriebs- und Prüfdetails stehen in `_manual/frachtmatrix-ki-zuordnung.md`. Eigene gespeicherte Prompts bleiben unverändert.
