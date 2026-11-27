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
  prices[]: { weight (Freitext, ab 10.11.2026), fixed_slot: bool, load_state: "loaded"|"empty"|"na", price }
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

## Nutzerentscheidungen 05.11.2026 (fünfte Runde): Intermodal-Zuschläge im Leistungskatalog

Anlass: Im Leistungskatalog (Einstellungen → Leistungen) fehlen Zuschläge für die Intermodale Zustellung –
ADR-Zuschlag in % oder € je Lademittel, Infrastrukturbeitrag in € oder % des Frachtpreises.

1. Pflege im Leistungskatalog: neue Frachtart „Intermodal“; Einträge vom Typ „Zuschläge“ erscheinen im
   Baustein „Zusatzleistungen“ der Leistungsgruppe Intermodal (PDF: Zuschlagstabelle).
2. Der ADR-Zuschlag je Relation im Intermodal-Baustein (Paket 1) bleibt unverändert.
3. Einheit (% oder €) und Wert je Angebot wählbar (angebotsspezifische Kopie im Baustein Zusatzleistungen);
   der Katalog liefert den Standard.
4. Je Zuschlag im Angebot einstellbar: „nur ausweisen“ oder „je Relation berechnen“; der Katalogeintrag
   liefert die Vorgabe.
5. Berechnete Beträge erscheinen in der Zuschlagstabelle des Bausteins Zusatzleistungen (je Relation und
   Preisvariante); die Relationspreistabelle bleibt unverändert.
6. Basis: jeweils der reine Relationspreis je Preisvariante, Zuschläge nicht aufeinander; € je Lademittel
   wird je Preisvariante ausgewiesen.
7. ADR: Die Relation hat Vorrang – ist ADR in der Relation angehakt, rechnet nur der ADR-Zuschlag der Relation;
   der Katalog-ADR-Zuschlag wird nur als Satz ausgewiesen (kein doppelter ADR-Betrag).
8. Infrastrukturbeitrag mit „je Relation berechnen“: für alle Relationen des Angebots.

## Nutzerentscheidungen 05.11.2026 (sechste Runde): Akkordeon und kompakte Bearbeitung

- Relation als `wc-accordion`, Kopf „Relation N“ + Kurzinfo (Terminalpaar · Lademittel · Preisanzahl).
- Startzustand: gespeicherte Relationen eingeklappt, neue aufgeklappt; Fehler öffnen die betroffene Relation.
- „Relation entfernen“ unten im Inhalt, keine Aktion im Kopf.
- Kompaktere Zeilen (nur „Felder in eine Zeile“ gewählt; nicht gewählt: Texte zweispaltig, kleinere Abstände, kleine Tabelleneingaben).
- Vor-/Nachlauf nur im Intermodal-Baustein verdichten (Absender/Empfänger nebeneinander); Spot-Anfrage unverändert.
- Umsetzung: `_manual/intermodal-relationen-akkordeon.md`.

## Nutzerentscheidungen 10.11.2026: Gewicht je Preis

- Neues Feld „Gewicht“ (Freitext) je Preiszeile, Reihenfolge im Editor: Gewicht | Fixplatz | Zustand | Preis €.
- PDF-Preistabelle mit getrennten Spalten Gewicht | Fixplatz | Zustand | Preis (statt „Preisvariante | Preis“);
  „Gewicht“ wird je Relation nur gedruckt, wenn mindestens ein Preis der Relation ein Gewicht hat.
- „Anzahl × Lademittel“ steht im PDF als eigene Detailzeile „Lademittel“ (nicht mehr in der Preiszeile).
- ADR: „inkl. ADR-Zuschlag …“ klein unter dem Betrag; Folgezeile „zzgl. ADR-Zuschlag …“ über die Textspalten.
- Überschrift der Preisspalte im PDF: „Preis je LE“ (Nachtrag 10.11.2026; zuvor „Preis“).
- Eindeutigkeit je Relation: Gewicht × Fixplatz × Zustand (Gewicht ohne Groß-/Kleinschreibung verglichen).
- Zuschläge „je Relation berechnen“: Gewicht in der Bezeichnung, wenn erfasst.
- Gilt für alle PDF-Vorlagen.
- Nachtrag: Stehen alle Preise einer Relation auf „k. A.“, wird die PDF-Spalte „Zustand“ nicht gedruckt.
- Nachtrag: „Anzahl × Lademittel“ als erste PDF-Spalte „Ladeeinheit“ vor „Gewicht“ (jede Zeile); ersetzt die Detailzeile „Lademittel“. Nur PDF.
- Umsetzung: `_manual/intermodal-gewicht.md`.

## PDF-Schalter je Relation (Nutzerentscheidungen 10.11.2026)

- „Fixplatz im PDF“: Checkbox je Relation in der Titelzeile „Preise“ (alle Geräte), Standard ein. Aus: Spalte „Fixplatz“ und „Fixplätze je Werktag“ entfallen im PDF, „ohne/mit Fixplatz“ auch in Textfassung und Zuschlagsbezeichnungen. Ausschalten nur ohne Preis „mit Fixplatz“ (Speichern wird verhindert).
- „Merkmale im PDF“: ein Schalter je Relation in eigener Zeile unter den Merkmal-Checkboxen. Aus: ganze Zeile „Merkmale“ (inkl. B2B/B2C) im PDF und „ADR: …“ in der Textfassung entfallen, der ADR-Zuschlag bleibt.
- Vorbelegung Merkmale: Direkt ein, Neutral aus. Das gilt für neue Relationen, beim Wechsel auf Neutral und für gespeicherte Neutral-Relationen ohne Einstellung.
- Offen: Verhalten beim Wechsel Neutral → Direkt (derzeit keine automatische Änderung).
- Umsetzung: `_manual/intermodal-pdf-schalter.md`.

## Nutzerentscheidungen 26.11.2026: Lademitteltausch je Preis und Direkt-PDF ohne Terminals

- Alle Mandanten, alle PDF-Vorlagen.
- Neue Spalte „Lademitteltausch“ in der Preiszeile nach „Zustand“: Auswahl „k. A.“ (Standard, auch für alle Bestandspreise), „mit Lademitteltausch“, „ohne Lademitteltausch“. Eindeutigkeit Gewicht × Fixplatz × Zustand × Lademitteltausch.
- Sichtbarer Begriff „Lademitteltausch“. Das Merkmal-Häkchen „Lademitteltausch“ je Relation bleibt unabhängig und unverändert (PDF-Merkmal weiter „Palettentausch“/„kein Palettentausch“).
- PDF: eigene Spalte „Lademitteltausch“ nach „Zustand“ mit den vollen Texten. Sie entfällt, wenn alle Preise der Relation „k. A.“ haben oder „Lademitteltausch im PDF“ aus ist.
- Schalter „Lademitteltausch im PDF“ je Relation neben „Fixplatz im PDF“ in der Titelzeile „Preise“, Standard ein (auch Bestand). Aus: Spalte und Bezeichnungsteil entfallen, die Werte bleiben gespeichert.
- Preisbezeichnung (Textfassung, Zuschläge „je Relation berechnen“): „· mit/ohne Lademitteltausch“ wird angehängt, nicht bei „k. A.“ oder ausgeschaltetem Schalter.
- Editor Desktop ab 1001 px: feste Spaltenbreiten (Fixplatz 19 %, Zustand 13 %, Lademitteltausch 27 %, Preis 14 %, Aktion 8rem, Gewicht Rest). Mobil stehen beide Schalter untereinander unter dem Titel.
- Direkt-PDF: Der Relationskopf zeigt keine Terminals mehr (nur „Relation NN“ und gegebenenfalls die Beladungsart). Bei vice versa steht zwischen „Abgang / Abholung“ und „Ziel / Zustellung“ ⇄ mit „vice versa“, sonst →. Zuschlagszeilen, Textfassung und „Mögliche Relationen“ bleiben unverändert, Neutral ebenso.
- Umsetzung: `_manual/intermodal-lademitteltausch.md`.
- „Mögliche Relationen im PDF“ (26.11.2026): Vorbelegung neuer Bausteine Direkt aus, Neutral an. Variantenwechsel im Editor schaltet um, von Hand änderbar. Manifest `_manual/intermodal-moegliche-relationen-direkt-upload.json`.
- Adressen Abgang/Ziel (26.11.2026, überall über `SpotPriceRequestService::stopLabel`): „Name, Straße, PLZ Ort, Land“. Manifest `_manual/adressformat-abgang-ziel-upload.json`.

## Nutzerentscheidungen 26.11.2026: PDF-Ausgabe „Tabelle“

- Alle Mandanten. Auswahl „Ausgabe im PDF“ (Detail je Relation / Tabelle) in der Section „Angebotsvariante“, nur bei Direkt sichtbar. Standard ist Detail für Bestand und neue Bausteine. Bei Neutral bleibt der Wert gespeichert, gedruckt wird Detail.
- Neue optionale Felder je Relation (ganze Zahlen) in eigener Zeile unter Lademittel: Paletten pro Sendung, Packungen pro Sendung, Geplante Sendungen. Im PDF erscheinen sie nur in der Tabelle.
- Tabelle: Land (ISO-Kürzel, ausdrückliche Ausnahme von der globalen Länderanzeige) | Kunde | PLZ | Ort aus der Zustelladresse | v.v. (nur wenn vorkommend, mit Legende) | Paletten pro Sendung | Packungen pro Sendung | Fahrzeug (nur Lademittel) | Gewicht (Nachtrag 26.11.2026: direkt nach Fahrzeug) | Geplante Sendungen | Laufzeit | Fixplatz | Zustand | Lademitteltausch (nur wenn genutzt, Zellen kurz „mit“/„ohne“/„k. A.“) | Preis je LE.
- Leere Spalten entfallen. Eine Zeile je Zustelladresse und Preis. ADR wie in der Detailansicht.
- Beschreibung, Merkmale, Leistungen, Ladungssicherung, Besonderheiten, Fixplätze und Abholung entfallen. „Mögliche Relationen“ und Zuschläge bleiben eigenständig, die Textfassung bleibt unverändert.
- Vom Agenten festgelegt (gemeldet): v.v. nach Ort; Seitenumbruch je Relation ohne Wirkung in der Tabelle; automatische Spaltenbreiten.
- Nachtrag 26.11.2026: In der Tabelle Überschrift „LMT“ statt „Lademitteltausch“, Legende „LMT ... Lademitteltausch“ klein unter der Tabelle (mit v.v. in einer Zeile). Detailansicht unverändert.
- Nachtrag 26.11.2026 (Runden 6–8): Empfänger (Freitext Name/PLZ/Ort/Land) und Mengen je Preiszeile als zweite Zeile im Editor; Relationsfelder entfallen (Vorbelegung aus gespeicherten Werten); eine Tabellenzeile je Preis, ohne Empfänger erste Zustelladresse; Eindeutigkeit inkl. Empfänger; Spalte „Empfänger“; Zeile „ABSENDER“ mit allen Abholadressen.
- Umsetzung: `_manual/intermodal-pdf-tabelle.md`.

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
- Intermodal-Zuschläge (fünfte Runde): lokal geprüft, Code bereits auf dem Server, Migration 486 offen (`_manual/intermodal-zuschlaege.md`). Die Frachtart „Intermodal“ der Leistungsgruppe ist damit auch für Paket 3 vorhanden.
- Paket 3: offen. Befund: Der Laufzeiten-Baustein filtert heute nach genau einem Empfängerland und zeigt eine
  ausgewählte Laufzeit plus optionale weitere; für die Leistungsgruppe Intermodal wird die Frachtart nicht
  erkannt (`freightTypeOptions` ohne „intermodal“) und kein Zielland ermittelt.

## Offene Punkte

- keine fachlichen für Paket 1/2.
