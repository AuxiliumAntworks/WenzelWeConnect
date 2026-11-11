# Intermodal-Baustein: Gewicht je Preis (10.11.2026)

Nutzerauftrag 10.11.2026: Zusätzlich zu Fixplatz, Zustand und Preis € ein Gewicht (Freitext) je Preiszeile.
Reihenfolge Gewicht, Fixplatz, Zustand, Preis €. Ohne erfasstes Gewicht wird die Spalte nicht gedruckt.
Entscheidungen: `_docs/intermodal-baustein-erweiterung-konzept.md`, Abschnitt „Nutzerentscheidungen 10.11.2026: Gewicht je Preis“.

## Verhalten

- **Editor (Relation → Preise):** neue erste Spalte „Gewicht“ (Freitext, max. 60 Zeichen, Platzhalter „z. B. bis 24 t“).
  Bestehendes Tabellenmuster, mobil wie bisher untereinander. „Preis hinzufügen“ setzt den Fokus in das erste Feld (Gewicht).
- **Speichern:** `prices[].weight` im Baustein-JSON; leere Preiszeilen werden wie bisher verworfen. Eindeutig je Relation ist
  Gewicht × Fixplatz × Zustand (Gewicht ohne Groß-/Kleinschreibung). Meldung: „Jede Kombination aus Gewicht, Fixplatz und Zustand
  darf nur einmal vorkommen.“
- **PDF (alle Vorlagen, Wenzel- und Mandantenweg):** Preistabelle mit getrennten Spalten
  „Gewicht | Fixplatz | Zustand | Preis“; „Gewicht“ entfällt je Relation, wenn keine Preiszeile ein Gewicht hat
  („Fixplatz | Zustand | Preis“). „Anzahl × Lademittel“ steht als Detailzeile „Lademittel“. ADR: „inkl. ADR-Zuschlag …“ unter dem
  Betrag, „zzgl. ADR-Zuschlag …“ als Folgezeile über die Textspalten. Kopflinie (HR-Zeile) und rechtsbündige Preisspalte bleiben.
- **Zustand nur „k. A.“ (Nachtrag 10.11.2026):** Stehen alle Preiszeilen einer Relation auf „k. A.“, entfällt im PDF die Spalte
  „Zustand“ (z. B. „Gewicht | Fixplatz | Preis“ oder „Fixplatz | Preis“). Editor, Zuschlagsbezeichnung und Textfallback unverändert.
  Uploadliste `_manual/intermodal-zustand-ka-upload.json` (`IntermodalRelationData.php`, dann `IntermodalRelationPdfRenderer.php`),
  Sicherung `/Users/wernermoritz/WeConnect-Sicherungen/intermodal-zustand-ka-20261110/`. Bestandsrelationen mit einzelnem Altpreis
  (immer „k. A.“) zeigen damit „Fixplatz | Preis“.
- **Ladeeinheit (Nachtrag 10.11.2026):** „Anzahl × Lademittel“ steht im PDF als erste Spalte „Ladeeinheit“ der Preistabelle
  vor „Gewicht“, in jeder Preiszeile; die Detailzeile „Lademittel“ entfällt. Ohne Lademittel und Anzahl (Altbestand) keine Spalte.
  Editor und Daten unverändert. Uploadliste `_manual/intermodal-ladeeinheit-upload.json` (nur `IntermodalRelationPdfRenderer.php`),
  Sicherung `/Users/wernermoritz/WeConnect-Sicherungen/intermodal-ladeeinheit-20261110/`.
- **Überschrift Preisspalte (Nachtrag 10.11.2026):** „Preis je LE“ statt „Preis“. Uploadliste `_manual/intermodal-preis-je-le-upload.json`,
  Sicherung `/Users/wernermoritz/WeConnect-Sicherungen/intermodal-preis-je-le-20261110/`.
- **Zuschläge „je Relation berechnen“ und Textfallback:** Bezeichnung „Gewicht · Fixplatz · Zustand“, ohne Gewicht unverändert.

## Bestandsdaten

Keine Migration. Bestehende Relationen haben kein Gewicht und zeigen im Editor ein leeres Feld. Wird ein PDF neu erzeugt,
erscheint die Preistabelle auch ohne Gewicht im neuen Spaltenaufbau (Fixplatz | Zustand | Preis, Zeile „Lademittel“);
bereits erzeugte/versendete PDFs und Archive bleiben unverändert. Vor dem Upload geöffnete Formulare senden kein Gewicht
und bleiben speicherbar.

## Upload (durch den Nutzer)

Uploadliste: `_manual/intermodal-gewicht-upload.json`. Reihenfolge:
1. `app/Services/IntermodalRelationData.php` (zuerst: die Views nutzen `RelationData::MAX_WEIGHT`)
2. `app/Views/IntermodalRelationPdfRenderer.php`
3. `app/Views/intermodal/price-row.php`
4. `app/Views/intermodal/relation.php`

Keine Migration, keine `.env`-Änderung, keine CSS/JS-Änderung. Tests unter `tests/` werden nicht hochgeladen.

Sicherung (Serverstand per Hash = Ausgangsstand bestätigt): `/Users/wernermoritz/WeConnect-Sicherungen/intermodal-gewicht-20261110/`
mit `SHA256SUMS` und `README.md` (Rücksicherung: Views zuerst, `IntermodalRelationData.php` zuletzt).

## Prüfungen (lokal, isolierte Arbeitskopie)

- PHP: `intermodal_relation_extension_test` (u. a. Gewicht speichern/begrenzen, Eindeutigkeit, Spalten mit/ohne Gewicht,
  ADR-Zellen, Textfallback, Formular), `intermodal_service_surcharge_test` (Bezeichnung mit Gewicht),
  `intermodal_relation_page_break_test`, `tenant_offer_pdf_intermodal_test` sowie alle weiteren `intermodal_*_test.php`: grün.
  `intermodal_transport_diagram_test` (fehlende Schriftdatei in der Arbeitskopie) und `monolith_growth_guard_test`
  (`styles.php`) sind im unveränderten Ausgangsstand identisch rot.
- Browser (Playwright, echte Assets): Bearbeitung inkl. Reihenfolge/Fluchtung der Preisfelder, Speichern im Rundlauf,
  Duplizieren (Gewicht wird mitkopiert), Bestandsformular, Seitenumbruch, Zuschläge: grün; Desktop 1440/1000 und Mobil 390 ohne Überlauf.
- PDF visuell über den echten Mandanten-PDF-Weg (`TenantOfferPdfRenderer`, simpleTables), vorher/nachher, mit/ohne Gewicht,
  langes Gewicht, ADR „zzgl.“ und „inkl.“. Nachweise: `_manual/nachweise/intermodal-gewicht-20261110/`.

## Stand

Paket „Gewicht“: laut Hashabgleich seit 10.11.2026 09:38:28 UTC auf dem Server (nicht durch den Agenten hochgeladen).
Nachtrag „Zustand nur k. A.“: laut Hashabgleich seit 09:45:18 UTC auf dem Server (nicht durch den Agenten hochgeladen).
Nachtrag „Ladeeinheit“: laut Hashabgleich seit 10:15:21 UTC auf dem Server (nicht durch den Agenten hochgeladen).
Nachtrag „Preis je LE“: lokal geprüft und bereitgestellt, nicht hochgeladen. Produktive Abnahme
(Editor und PDF eines Intermodal-Angebots nach Upload) offen.
