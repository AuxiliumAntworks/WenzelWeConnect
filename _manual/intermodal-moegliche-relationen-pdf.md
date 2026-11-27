# Intermodal-Baustein: „Mögliche Relationen im PDF“

Nutzerauftrag 25.11.2026: Im Baustein „Intermodale Zustellung“ wird angehakt, ob die möglichen Relationen aus dem
Katalog (Einstellungen → Intermodal-Umschlagplätze → Relationen, siehe `intermodal-terminal-relationen.md`) im PDF
ausgegeben werden.

## Entscheidungen (Nutzerantworten 25.11.2026)

- Alle Mandanten, alle PDF-Vorlagen (gemeinsamer Renderer für Wenzel- und Mandanten-PDF).
- Alle aktiven Katalog-Relationen in Katalog-Sortierung, keine Auswahl je Angebot.
- Abbild beim Speichern des Bausteins: Katalogänderungen wirken erst nach erneutem Speichern; historische PDFs ändern sich nicht.
- PDF: am Ende des Bausteins, Überschrift „Mögliche Relationen“, Tabelle Relation (⇄ … vice versa / →) | Abfahrten |
  Laufzeit; leere Spalten entfallen; Hinweis (Editor.js, Variablen werden aufgelöst) als Zeile darunter.
- Editor: Section „Mögliche Relationen“ nach „Komplettladung-Daten“ mit Haken „Mögliche Relationen im PDF ausgeben“,
  Vorschau des aktuellen Katalogs und Übernahmezeitpunkt.
- Vorbelegung: neue (noch nie gespeicherte) Bausteine an; gespeicherte Bausteine ohne Wert aus.

## Umsetzung

- Gespeichert in `data_json.intermodal`: `catalog_relations_pdf` (Haken), `catalog_relations` (Abbild),
  `catalog_relations_saved_at`. Keine Migration. Duplizieren/Versionieren übernimmt die Werte wie alle Baustein-Daten.
- `IntermodalTerminalRelationCatalog::snapshot()`, `IntermodalQuickEntryService::formData()/save()`,
  `IntermodalRelationPdfRenderer::catalogRelations()` (auch Textfassung), Section in `app/Views/intermodal/form.php`,
  Vorschau-Daten aus `OfferController::blockEdit()` über `IntermodalRenderer::formHtml()`.
- Ohne Migration 540 (Katalogtabelle fehlt) bleibt das Abbild leer, Speichern funktioniert.

## Prüfungen

Siehe Manifest `intermodal-moegliche-relationen-pdf-upload.json`; Nachweise unter
`_manual/nachweise/intermodal-moegliche-relationen-pdf-20261125/`. Mandanten-PDF-Pfad nicht separat im Browser
erzeugt (synthetische DB nur mit Wenzel); er nutzt denselben Renderer, `tenant_offer_pdf_intermodal_test` grün.

## Optimierung 25.11.2026 (Migration 541)

- PDF-Tabelle „Mögliche Relationen“ und Textfassung ohne führendes „Terminal“ (nur dort; gespeicherte Namen,
  Relationsköpfe, Editor-Vorschau und Einstellungen unverändert).
- „Abfahrten“ in den Einstellungen als Editor.js mit Angebotstext-Variablen (Nutzerentscheidung); Zeilenumbrüche
  erscheinen in Einstellungstabelle und PDF, in der Editor-Vorschau als „ / “. Bestehende einzeilige Texte bleiben,
  bis sie neu eingegeben werden. Migration 541: Spalte `departures` TEXT.
- Laufzeit rechtsbündig (Kopf und Werte).
- Manifest `intermodal-relationen-pdf-optimierung-upload.json`, Sicherung `../WeConnect-Sicherungen/20261125-intermodal-relationen-pdf-optimierung/`.

## „v.v.“ mit Legende (25.11.2026)

- In der Tabelle „Mögliche Relationen“ und deren Textfassung steht „v.v.“ statt „vice versa“; darunter die Legende
  „v.v. ... vice versa“, nur wenn mindestens eine Relation vice versa ist. Relationsköpfe unverändert.
- Manifest `intermodal-relationen-vv-legende-upload.json`, Sicherung `../WeConnect-Sicherungen/20261125-intermodal-relationen-vv-legende/`.

## „v.v.“ als eigene Spalte (25.11.2026)

- Tabelle: Relation | v.v. | Abfahrten | Laufzeit; „v.v.“ nicht mehr hinter dem Ziel. Spalte und Legende nur, wenn
  vorkommend; ⇄ bleibt. Textfassung unverändert. Manifest `intermodal-relationen-vv-spalte-upload.json`.
- Hinweis: Das Angebot zeigt den Katalogstand vom letzten Speichern des Bausteins (Abbild); nach Katalogänderungen
  Baustein erneut speichern.

## Offen

- Migration 541 online ausführen (Dateien der Optimierung sind seit 09:27 UTC online, Spalte noch varchar(190), lesend geprüft 25.11.2026); v.v.-Paket hochladen, Abfahrten der Relationen 2 und 5 neu eingeben, Angebot 917 erneut speichern und prüfen. Hinweis: Online stehen alle Laufzeiten als „A auf C“ im Katalog.
