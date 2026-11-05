# Konzept: Erweiterung Baustein „Intermodale Zustellung“ und neuer Baustein „Stornogebühren Intermodal“

Stand: 05.11.2026 – Entwurf, noch nicht umgesetzt. Ausgangslage lesend im Code und auf Produktion
(SELECT) geprüft; Referenz: Angebot 702, Baustein 12348 (leer, angelegt 05.11.2026).

## Ausgangslage (geprüft)

- Baustein `intermodal.delivery` (offer_blocks.id 55), Editor `intermodal_route`, Formular über
  `IntermodalQuickEntryService` / `SpotPriceRequestRenderer::ftlFormHtml`; produktiv 29 Instanzen.
- Je Relation (1–50): Anzahl, Trailer (Freitext), Beladung, Beschreibung, **ein** Positionspreis,
  Häkchen ADR/B2C/Aviso/Lademitteltausch, Start-/Zielterminal (Pflicht), Absender-/Empfängerstopps.
- „Regellaufzeit“ ist Freitext; Bahnverbindungen haben kein Laufzeitfeld.
- Kein Treibstoffzuschlag im Baustein; `surcharge.fuel` ist eigener Baustein, `service_group_kinds`
  leer → bereits in der Leistungsgruppe Intermodal verwendbar.
- Laufzeiten-Baustein `surcharge.transit_time` (Editor `service_options`) liest Einträge vom Typ
  `transit_time` aus dem zentralen Leistungskatalog, gefiltert nach Empfängerland und Frachtart.
- Standard-Editor für Textareas: Editor.js. „|“-Tabellen: `OfferBlockTextParser` (Feld „Tabellen-Zeilen“).
- Lademittelkatalog `freight_pallet_types`, Kategorie `rail_intermodal` vorhanden; produktiv ist
  nur „Sonderformat“ (CUSTOM) dieser Kategorie zugeordnet.
- Kein Stornogebühren-Baustein vorhanden.

## Nutzerentscheidungen 05.11.2026

1. Bestehenden Baustein „Intermodale Zustellung“ erweitern (kein neuer Baustein).
2. Variante **Direkt / Neutral** gilt für den ganzen Baustein. Neutral = Terminal zu Terminal, Vor- und
   Nachlauf entfallen komplett. Direkt = heutiger Stand.
3. ADR je Relation: Text + Zuschlag in % (vom Relationspreis) oder € (je Lademittel), Nutzereingabe.
   Feld „Trailer“ wird durch „Lademittel“ ersetzt.
4. Laufzeiten über den bestehenden Baustein „Laufzeiten“ – Intermodal-Laufzeiten je Land pflegen.
5. Preise je Relation als Preistabelle: mit/ohne Fixplatz × beladen/unbeladen/k. A.; mehrere Preise
   in einem Angebot. „Vice versa“ als Checkbox je Relation, im PDF dargestellt.
6. Fixplatz: Tabelle je Relation, Plätze je Werktag, Import/Export = Hin-/Rückrichtung der Relation.
7. Enthaltene Leistungen: gepflegter Katalog (Anzahl + Text), Standardvorbelegung, je Relation
   hinzufügen/entfernen, eigene Werte direkt im Angebot.
8. Ladungssicherung und Besonderheiten: Standard-Editor (Editor.js) je Relation.
9. Treibstoffkostenzuschlag: bestehender Baustein `surcharge.fuel` bleibt und wird in der Gruppe
   Intermodal mitverwendet (keine Änderung am Intermodal-Baustein).
10. Neuer Baustein „Stornogebühren Intermodal“: Editor.js-Freitext + Tabelle mit „|“ als
    Spaltentrenner, nur der Leistungsgruppe Intermodal zugeordnet.
11. Kein Musteroffert; PDF wird gemeinsam entwickelt. Betrifft nur Angebote mit Intermodal-Bausteinen,
    gleich ob Tages- oder Jahresofferte.

## Entwurf Datenstruktur (je Baustein `data_json.intermodal`)

```
variant: "direct" | "neutral"            // fehlt = direct (Bestand)
ftl_relations[]:
  from_terminal_id, to_terminal_id, vice_versa (bool)
  sender_stops[], recipient_stops[]       // nur bei direct
  quantity, load_equipment_code (+ load_equipment_label Snapshot), loading_type, description
  trailer                                 // Altwert, nur lesend/anzeigend erhalten
  prices[]: { fixed_slot: bool, load_state: "loaded"|"empty"|"na", price }
  price                                   // Altwert = prices[0] {fixed_slot:false, load_state:"na"}
  adr: { enabled, text, surcharge_value, surcharge_unit: "percent"|"eur_per_unit" }
  fixed_slots: { mon..fri: { export: n, import: n } }
  included_services[]: { source_id|null, quantity, text }
  load_securing (Editor.js-JSON), special_notes (Editor.js-JSON)
  b2c, aviso, pallet_exchange             // unverändert
```

Bestandsschutz: Alte Instanzen ohne neue Felder werden beim Lesen auf die neue Struktur abgebildet,
ohne gespeicherte Daten umzuschreiben. Gespeicherte PDFs bleiben unverändert.

## Nutzerentscheidungen 05.11.2026 (zweite Runde)

1. Lademittel aus dem Lademittelkatalog (`freight_pallet_types`), nur Einträge mit Kategorie
   `rail_intermodal` („Intermodal“). Die Einträge pflegt der Nutzer im Katalog (Daten, kein Code).
2. Preistabelle je Relation als Zeilen „Fixplatz mit/ohne | beladen/unbeladen/k. A. | Preis“; bei
   Intermodal entfallen Anzahl × Preis = Gesamtpreis, nur Einzelpreise.
3. ADR-Zuschlag in %: mit Rechenlogik (auf Basis des jeweiligen Relationspreises).
4. Fixplatz-Tabelle Mo–Fr, nur wenn die Relation mindestens einen Preis „mit Fixplatz“ hat.
5. Vice versa: Darstellung gemäß Vorschlag (genaue Variante siehe offene Punkte).
6. Katalog „Enthaltene Leistungen“: ein gemeinsamer Katalog (Intermodal bietet nur WeCombi an);
   bei geänderter Logik später anpassen.
7. Laufzeit je Land: maßgeblich ist das Land des Zielterminals.
8. Karte generell nicht verwenden.
9. Stornogebühren: Standardvorbelegung in den Bausteineinstellungen.

Geprüft: Im aktuellen Erfassungsmodus (`entry_mode=ftl_terminals`) besteht die PDF-Ausgabe aus dem
gemeinsamen Tagespreis-Renderer `OfferFreightSpotRenderer` plus `IntermodalTransportDiagramRenderer`
(Transportdiagramm); eine Karte erscheint nur bei Altinstanzen ohne diesen Modus. Die neue
Preis-/Relationsdarstellung wird deshalb intermodal-spezifisch gebaut, damit Tagespreis-Bausteine
unverändert bleiben.

## Nutzerentscheidungen 05.11.2026 (dritte Runde)

- Vice versa: Darstellung „A ⇄ B“.
- ADR: Anzeige im PDF wählbar je Relation – (b) Zuschlagsbetrag je Preisvariante oder (c) Endpreis
  inkl. ADR; gilt für alle Preisvarianten der Relation. Rechenlogik bei %; bei „€ je Lademittel“
  wird der Betrag addiert bzw. ausgewiesen.
- Karte **und** Transportdiagramm entfallen generell, auch bei bestehenden Angeboten bei neuer
  PDF-Erzeugung. Bereits versendete/archivierte PDFs bleiben unverändert.
- Freitextfeld „Regellaufzeit“ je Relation bleibt. Keine eigene Laufzeit für die Rückrichtung.
- Formular- und PDF-Entwurf (Chat 05.11.2026) ausdrücklich freigegeben.

## Nutzerentscheidungen 05.11.2026 (vierte Runde)

- Korrektur: Der Baustein hatte bisher **kein** Eingabefeld „Regellaufzeit“ (geprüft: Formular und alle
  29 Produktivinstanzen ohne Wert). Entscheidung: **beides** – Laufzeiten-Baustein je Zielland und
  zusätzlich Freitext „Regellaufzeit“ je Relation für Abweichungen.
- Laufzeiten-Baustein in der Gruppe Intermodal: Laufzeiten **aller Zielländer** der Relationen (Land
  des Zielterminals), jeweils mit Länderbezeichnung. Dafür neue Kategorie „Intermodal“ im
  Laufzeiten-Katalog (`offer_service_categories`; heute nur ftl, ltl, piece_goods, tl, warehouse).

## Arbeitspakete

1. Relationen: Variante, Lademittel, Preistabelle, vice versa, ADR, Fixplätze, enthaltene Leistungen
   (inkl. Katalog), Ladungssicherung, Besonderheiten, Regellaufzeit; PDF ohne Karte/Diagramm.
2. Baustein „Stornogebühren Intermodal“ (Migration, Vorbelegung in den Bausteineinstellungen).
3. Intermodal-Laufzeiten je Zielland im Baustein „Laufzeiten“.

## Stand der Arbeitspakete (05.11.2026)

- Paket 1 und 2: lokal geprüft, im Projektordner bereitgestellt, nicht hochgeladen
  (`_manual/intermodal-relationen.md`, `_manual/intermodal-relationen-upload.json`).
  Bezeichnungen „Komplettladung-Relation“, „Komplettladung-Daten“ und „Komplettladung-Relation hinzufügen“
  aus dem Bestand beibehalten (nicht Teil der Freigabe).
- Paket 3: offen. Befund: Der Laufzeiten-Baustein filtert heute nach genau einem Empfängerland und zeigt eine
  ausgewählte Laufzeit plus optionale weitere; für die Leistungsgruppe Intermodal wird die Frachtart nicht
  erkannt (`freightTypeOptions` ohne „intermodal“) und kein Zielland ermittelt.

## Offene Punkte

- keine fachlichen für Paket 1/2.
