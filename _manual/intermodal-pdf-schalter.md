# Intermodal: „Fixplatz im PDF“ und „Merkmale im PDF“ (10.11.2026)

## Auftrag und Entscheidungen (Nutzer, 10.11.2026)

- **Fixplatz im PDF**: Checkbox je Relation, auf allen Geräten rechts in der Titelzeile „Preise“ (der Spaltenkopf der
  Preistabelle ist mobil ausgeblendet). Standard ein. Aus: Im PDF entfallen die Spalte „Fixplatz“ und die Tabelle
  „Fixplätze je Werktag“; „ohne/mit Fixplatz“ entfällt auch in der Textfassung und in den Bezeichnungen der
  Zuschläge „je Relation berechnen“. Erfasste Fixplätze bleiben gespeichert.
- ~~Ausschalten nur ohne Preis „mit Fixplatz“~~ – **aufgehoben (Nutzerentscheidung 10.11.2026, Nachtrag)**: „mit Fixplatz“
  bleibt bei ausgeschaltetem Schalter wählbar, ohne Feldfehler und ohne Serverprüfung. Unterscheiden sich zwei Preise nur durch
  den Fixplatz, stehen sie im PDF gleich beschriftet untereinander (bewusst keine Sperre). Uploadliste `intermodal-fixplatz-frei-upload.json`,
  Sicherung `/Users/wernermoritz/WeConnect-Sicherungen/20261110-intermodal-fixplatz-frei/`.
- **Merkmale im PDF**: Checkbox je Relation in eigener Zeile unter ADR/B2C/Aviso/Lademitteltausch. Aus: Die ganze Zeile
  „Merkmale“ entfällt im PDF (ADR inkl. ADR-Text, Aviso, Lademitteltausch, bei Direkt auch B2B/B2C), ebenso „ADR: …“ in
  der Textfassung. Der ADR-Zuschlag in der Preistabelle bleibt.
- Vorbelegung Merkmale: Direkt ein, Neutral aus. Das gilt für neue Relationen und für gespeicherte Relationen
  ohne Einstellung (Bestand). **Bestehende Neutral-Angebote drucken nach dem Upload keine Merkmalszeile mehr.**
  Beim Umschalten auf Neutral im Formular werden die Schalter aller Relationen ausgeschaltet; sie lassen sich wieder einschalten.
- Gilt für alle PDF-Vorlagen (gemeinsamer Renderer, Wenzel- und Mandantenweg).

## Technik

- Gespeichert im Bausteinzustand der Relation (`data_json`): `pdf_fixed_slot` ('1'/'0'; fehlt = '1') und
  `pdf_features` ('1'/'0'; fehlt = nach Variante). Keine Migration.
- Vor dem Upload geöffnete Formulare senden die Felder nicht: Fixplatz bleibt ein, Merkmale folgen der Variante.
- Dateien: `IntermodalRelationData` (`showsFixedSlot`, `showsFeatures`, Prüfung, `priceLabel(..., $withFixedSlot)`),
  `IntermodalRelationPdfRenderer`, `IntermodalServiceSurcharge`, `intermodal/relation.php`, `intermodal/form.php`,
  `intermodal-relations.js` (Feldfehler, Vorbelegung bei Variantenwechsel/neuer Relation). Die Asset-Version kommt aus dem Inhalts-Hash.
- Randfall ohne Textspalte (kein Lademittel/Gewicht/Zustand, Fixplatz aus): nur Preisspalte, keine Division durch null.

## Prüfungen (lokal, isolierte Arbeitskopie, synthetische Daten)

- `tests/intermodal_pdf_fixed_slot_test.php` (neu), `tests/intermodal_pdf_toggles_browser_test.js` (neu: Desktop 1440 / Mobil 390,
  Lage der Schalter, 44-px-Klickfläche, Variantenwechsel, neue Relation, Feldfehler/Fokus/Korrektur, Speichern).
- Unverändert grün: alle `tests/intermodal_*_test.php` und `tenant_offer_pdf_intermodal_test.php`, alle Intermodal-Browsertests,
  `composer check`. `monolith_growth_guard_test.php` ist wie im Basisstand rot (`app/Views/offers/pdf/styles.php`, nicht betroffen).
- Echtes Mandanten-PDF (`TenantOfferPdfRenderer`, simpleTables) visuell: `nachweise/intermodal-pdf-schalter-20261110/`.

## Offen

- Umschalten Neutral → Direkt schaltet „Merkmale im PDF“ nicht automatisch wieder ein (nicht festgelegt).
- Upload durch den Nutzer und produktive PDF-Abnahme stehen aus.

Sicherung: `/Users/wernermoritz/WeConnect-Sicherungen/20261110-intermodal-pdf-schalter/` (Serverstand per Hash = Projektstand).
