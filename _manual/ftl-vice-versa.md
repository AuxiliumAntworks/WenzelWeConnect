# Tagespreis-Baustein: „vice versa“ je Komplettladungs-Relation (11.11.2026)

Nutzerauftrag 11.11.2026: „FTL Checkbox ‚Vize Versa‘ einbauen und Relation im PDF kennzeichnen“.

## Entscheidungen (Nutzer, 11.11.2026)
- Bezeichnung „vice versa“; Checkbox in der Optionszeile nach ADR, B2C, Aviso, Lademitteltausch. Standard: aus.
- PDF: Im Relationskopf wird der grüne Pfeil zu ↔, darunter klein „vice versa“. Gilt für alle PDF-Vorlagen (gemeinsamer Renderer).
- Editor: Relationstitel zeigt „A ↔ B“ statt „A → B“.
- Textfassung des Bausteins bleibt unverändert. Reine Kennzeichnung, keine Preisänderung.

## Technik
- Feld `vice_versa` je FTL-Zeile (`OfferFreightSpotService::rowsFromPost`), `normalizeRows` behält es nur bei Komplettladung und gesetztem Haken; Bestandsdaten bekommen keinen neuen Schlüssel. Prüfung `relationViceVersa()`.
- PDF: `OfferFreightSpotRenderer::html` (Relationskopf); abweichender vice-versa-Zustand bei sonst gleicher Folge-Relation erzeugt einen eigenen Kopf.
- Editor: `offers/spot/ftl-relation.php`, Titel in `offer-relation-collapse.js` (Asset-Version automatisch).
- Keine Migration. Alter Code ignoriert gespeicherte Werte (Rückweg unkritisch).

## Prüfungen (lokal, isolierte Arbeitskopie)
- `tests/offer_freight_spot_vice_versa_test.php`: grün (Speichern, Normalisieren, Editor-Checkbox, PDF-Kennzeichnung, Preise unverändert, Textfassung unverändert).
- `tests/offer_spot_vice_versa_browser_test.js` Desktop 1280 / Mobil 390: Position, Titelpfeil, Duplizieren, neue Relation, Speichern und erneutes Laden – grün.
- 25 bestehende Tagespreis-/Spot-Tests unverändert gegenüber dem Ausgangsstand; `monolith_completion_test`/`monolith_growth_guard_test` bereits im Ausgangsstand rot.
- PDF über mPDF (simpleTables) mit Montserrat und Standardschrift gerendert: ↔ vorhanden. Nachweise: `_manual/nachweise/ftl-vice-versa-20261111/`.

## Offen
- Upload/Serverabgleich, produktive Sichtprüfung an einem vom Nutzer gewählten Angebot.
