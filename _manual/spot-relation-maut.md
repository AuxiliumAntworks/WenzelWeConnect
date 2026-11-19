# Tagespreis-Baustein: Mautkosten je Relation

Nutzerauftrag 11.11.2026 („Um Mautkosten ergänzen“, je Relation). Status: Nachtrag 3 lokal geprüft und bereitgestellt, nicht hochgeladen. Nachtrag 2 lag am 11.11.2026 12:56:57 UTC hashgleich auf dem Server. Nachtrag 1 lag am 11.11.2026 12:45:24 UTC hashgleich auf dem Server. Erstes Paket lag am 11.11.2026 12:30:37 UTC hashgleich auf dem Server (Upload oder automatische Synchronisierung). Nachtrag „Maut extra ausweisen“ lokal geprüft und bereitgestellt, nicht hochgeladen. Keines von beiden ist produktiv abgenommen.

## Nutzerentscheidungen (11.11.2026)

- Gilt für Relationen „Stückgut / Teilladung“ und „Komplettladung“.
- Fixer EUR-Betrag je Relation. Er wird eingerechnet in den Gesamtpreis der Relation, den Gesamtpreis der Transportart und den Betrag einer Gesamtleistung (Preispaket).
- Teilladung: drittes Feld „Mautkosten (EUR)“ in der Box „Preiseingabe“ neben „Gesamtpreis der Relation“. Der Hinweistext steht darunter, damit die Spalten mit der Box „Gewichtseingabe“ fluchten.
- Komplettladung: Feld „Mautkosten (EUR)“ nach den Frachtpositionen, über „Weitere Frachtposition hinzufügen“, unter der Spalte „Positionspreis“.
- Bei „Preiseingabe: Gesamtpreis der Relation“ ist der eingegebene Betrag die Fracht ohne Maut. Die Maut kommt dazu, die Verteilung auf die Lademittel bleibt ohne Maut.
- Die PDF-Zeile „Mautkosten“ gilt in allen PDF-Vorlagen. Sie erscheint nur, wenn ein Betrag > 0 erfasst ist und die Preisspalte der Transportart im PDF sichtbar ist. Sonst zählt die Maut nur in die Summen. Ohne Maut bleibt das PDF unverändert.
- Relationen in einer Gesamtleistung haben keine eigene Mautzeile, die Maut steckt im Paketbetrag.

## Umsetzung

- Speicherung: `relation_toll` in jeder Zeile der Relation in `spot_rows` (Bausteindaten-JSON). Gezählt wird je Relation einmal (`OfferFreightSpotService::relationToll`, `relationTotalWithToll`, `SpotPricePackageService`). Der Schlüssel wird nur geschrieben, wenn ein gültiger Betrag > 0 erfasst ist. Bestehende Bausteindaten bleiben deshalb byte-gleich normalisiert, damit Freigabe- und Validierungsstände unverändert bleiben. Leere, ungültige, nicht positive Eingaben und Eingaben über 40 Zeichen ergeben keine Maut.
- PDF/Klartext: `OfferFreightSpotRenderer` (Wenzel- und Mandantenweg gemeinsam). Die Zeile „Mautkosten“ steht unter den Positionen, vor den Leistungsmerkmalen, mit rechtsbündigem Betrag in der Preisspalte.
- Editor: `app/Views/offers/block-edit.php` (Server-Markup und JS-Vorlage für neue Teilladungs-Relationen) und `app/Views/offers/spot/ftl-relation.php`. Der Kopf „Preis der Relation“ bei Komplettladung enthält die Maut (`offer-relation-collapse.js`, Version auf `?v=9` erhöht, weil die Datei nicht über Layout geladen wird).
- Keine Migration, keine neue Route, keine Rechteänderung.
- Nicht enthalten (nicht beauftragt): Übernahme der Maut in eine aus dem Angebot erzeugte Tagespreis-Preisanfrage (`OfferBlockPriceRequestService`).

## Nachtrag 11.11.2026: „Maut extra ausweisen“

Nutzerauftrag „Mautkosten optional, extra ausweisen“. Entscheidungen:
- Checkbox „Maut extra ausweisen“ je Relation, Standard aus. Sie steht direkt unter dem Mautfeld (Teilladung: in der Box „Preiseingabe“ unter „Mautkosten (EUR)“; Komplettladung: unter dem Mautfeld nach den Frachtpositionen). Darunter steht der Hinweis „Eigene Zeile ‚zzgl. Mautkosten‘ im PDF, nicht im Gesamtpreis enthalten.“
- Aus: Verhalten wie oben. Die Maut ist in allen Summen enthalten, die Zeile „Mautkosten“ erscheint nur bei sichtbarer Preisspalte.
- An: Die Zeile „zzgl. Mautkosten“ erscheint immer, auch ohne Preisspalte und in Gesamtleistungen. Die Maut ist in keiner Summe enthalten: nicht in der Relation, der Transportart, dem Paket und dem Editor-Kopf „Preis der Relation“.
- Speicherung: `relation_toll_extra = '1'`, nur bei gesetztem Mautbetrag (sonst fehlt der Schlüssel). `offer-relation-collapse.js` wird mit `?v=10` geladen.

## Nachtrag 2 11.11.2026: Maut unter dem Preis, „Preis“ statt „Gesamtpreis“

Nutzerauftrag „Maut unter Gesamtpreis im PDF darstellen; wenn Maut extra nicht ‚Gesamtpreis‘ sondern ‚Preis‘“. Entscheidungen:
- Nur die extra ausgewiesene Zeile „zzgl. Mautkosten“ steht direkt unter „Preis der Relation“. Ist diese Zeile im PDF ausgeschaltet (oder bei Komplettladung), steht sie am Ende der Relation nach den Leistungsmerkmalen. Die eingerechnete Zeile „Mautkosten“ bleibt über der Summe.
- Bei „Maut extra ausweisen“ heißt die Relationssumme „Preis der Relation“ statt „Gesamtpreis der Relation“. Der Transportart-Kopf „Gesamtpreis“ wird zu „Preis“ (auch „Preis Komplettladung“, „Preis Stückgut / Teilladung“ im Klartext), sobald mindestens eine Relation dieser Transportart außerhalb einer Gesamtleistung die Maut extra ausweist. Ohne extra Maut bleibt „Gesamtpreis“.
- Gilt in allen PDF-Vorlagen sowie im Wenzel- und Mandantenweg. Betroffen sind nur `OfferFreightSpotRenderer.php` und `offers/spot/ltl-total.php` (Summenblock bei „Preis bis x“); Editor und Daten bleiben unverändert.
- Nachweise: `pdf-maut-unter-preis.png`, `pdf-maut-unter-preis-bis-x.png`.

## Nachtrag 3 11.11.2026: extra Maut unter dem Transportart-Preis

Anlass: Im produktiven PDF stand „zzgl. Mautkosten“ (28,80 EUR) über dem Transportart-„Preis“ (491,20 EUR). Entscheidungen:
- Extra ausgewiesene Maut steht immer als eine Zeile „zzgl. Mautkosten“ mit der Summe aller extra ausgewiesenen Beträge dieser Transportart direkt unter dem Transportart-Preis. Das gilt auch bei eingeschaltetem „Gesamtpreis der Relation“, Nachtrag 2 ist für diesen Fall damit ersetzt.
- Wird der Transportart-Preis nicht angezeigt (Schalter aus oder keine Preise), und bei Relationen in einer Gesamtleistung, bleibt die Zeile am Ende der jeweiligen Relation (unter „Preis der Relation“, sonst nach den Leistungsmerkmalen).
- Beschriftungen „Preis der Relation“/„Preis“ und die eingerechnete Maut sind unverändert. Nur `OfferFreightSpotRenderer.php` ist geändert.
- Nachweise: `pdf-sammelzeile-ohne-relationspreis.png`, `pdf-sammelzeile-mit-relationspreis.png`.

## Prüfungen (lokal, isolierte Arbeitskopie)

- `php tests/offer_freight_spot_relation_toll_test.php`: Speichern (Teil-/Komplettladung, Gesamtpreis-Modus), Editor-Gruppen, Relations-, Kategorie- und Paketsummen, Sichtbarkeit nach Preisspalte, PDF und Klartext, Bestandsdaten ohne neuen Schlüssel, ungültige Eingaben.
- `node tests/offer_spot_relation_toll_browser_test.js` (1280 px und 390 px Touch): Feldposition und Fluchtung, Bearbeitbarkeit in beiden Preismodi, neue und duplizierte Relationen mit korrekter Nummerierung, Kopfpreis Komplettladung, POST, erneutes Laden, keine JS-Fehler.
- PDF mit der produktiven mPDF-Konfiguration (`simpleTables`, `packTableData=false`) gerendert und visuell geprüft: `nachweise/spot-relation-maut-20261111/pdf-teil-komplettladung.png`. Editor-Screenshots: `ltl-1280.png`, `ltl-390.png`, `ftl-1280.png`, `ftl-390.png`. Nachtrag: `pdf-maut-extra.png`, `ltl-extra-1280.png`, `ltl-extra-390.png`, `ltl-preisbox-390.png`, `ftl-extra-1280.png`, `ftl-extra-390.png`. Tests prüfen zusätzlich Standard aus, Speichern/Laden, Duplizieren, neue Relationen, Summen ohne „extra“-Maut, Zeile ohne Preisspalte und in Paketen sowie den Editor-Kopfpreis.
- Regressionen grün: 21 Spot-/Tagespreis-PHP-Tests, 10 Spot-Browsertests. Im unveränderten Ausgangsstand schon vorher rot, mit identischer Meldung: `offer_block_width_browser_test.js`, `offer_ftl_add_position_browser_test.js`, `offer_relation_collapse_browser_test.js` (erwartet noch „FTL | Relation 1“), `offer_spot_type_choice_dom_test.cjs` (jsdom fehlt), `monolith_growth_guard_test.php` (matrix-pdf.php).
- `tools/design-system-audit.php --strict` für `ftl-relation.php` bestanden.

## Upload und Rückweg

Uploadliste mit SHA-256: `spot-relation-maut-upload.json` (6 Dateien inkl. Nachtrag, keine Migration). Sicherungen: `../WeConnect-Sicherungen/20261111-spot-relation-maut/` (vor der Mautfunktion) und `../WeConnect-Sicherungen/20261111-spot-relation-maut-extra/` (erstes Paket, Serverstand vor dem Nachtrag). Nach einem Rückweg werden erfasste Mautbeträge nicht mehr angezeigt und beim nächsten Speichern des Bausteins verworfen.

Offen: Upload bzw. Prüfung des Serverstands, produktive Sichtprüfung von Editor und PDF.
