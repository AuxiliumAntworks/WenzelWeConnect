# Einleitung ohne angehängten Zahlungsabsatz (10.11.2026)

## Befund (WEC26-00002, id 926, lesend geprüft)
- Auf dem Einleitungsblatt der Jahresofferte standen die Zahlungsbedingungen zweimal:
  - rechts oben aus der Vorlageneinstellung `payment_terms_position = right` (gewollt),
  - zusätzlich als Absatz „Kundenspezifische Zahlungsbedingungen: …“ unter der Unterschrift.
- Ursache des zweiten Absatzes: `OfferValidationService::isDailyTermsBlock()` durchsucht auch `data_json`. Die Einleitung enthält dort den Kooperations-Mustertext (`cooperation_intro_template`, Wort „Rahmenbedingungen“) und die Standardfelder `spot_*`. Dadurch galt sie als „Tagespreis-Bedingungsbaustein“, und `OfferPaymentTermsService::contentWithCustomerPaymentTerms()` hängte den Zahlungsabsatz an.
- Betroffen: 808 von 1.011 Einleitungsbausteinen (806 Wenzel, 2 WeCombi).

## Entscheidung und Umsetzung
- Nutzerentscheidung 10.11.2026: Variante 1, gilt für alle PDF-Vorlagen und Mandanten.
- `OfferPaymentTermsService::isOfferTermsBlock()` liefert für Einleitungsbausteine (`OfferPdfDocumentService::isIntroBlock`) immer `false`. Damit gibt es keinen angehängten Zahlungsabsatz und keine Bedingungs-Typografie in der Einleitung.
- Zurückgestellt ist der zweite Teil von Variante 1 („Zusatzdaten nicht mehr durchsuchen“) in `isDailyTermsBlock()`. Gemessen auf allen 12.778 Produktivbausteinen hätte er die Angebotsprüfung verändert:
  - 30 Wenzel-Tagespreisangebote erhielten neu „Tagespreisbedingungen fehlen“ (rot).
  - Die Pflichtbausteinprüfung der Einleitungen würde neu greifen.
  - Das erfordert eine gesonderte Entscheidung.

## Nachweis (lokal)
- Wirkung auf allen 12.778 Produktivbausteinen (lesend geladen, Auswertung außerhalb des Projektordners, Daten danach gelöscht):
  - Geändert sind ausschließlich 808 `intro.signature`, die nicht mehr als Bedingungsbaustein gelten.
  - Angebotsprüfung (`isDailyTermsBlock`) und Einstufung als reines Tagespreisangebot (`countsAgainstPureDailyPrice`) sind bei allen Bausteinen unverändert.
- Mandanten-PDF vorher/nachher: Einziger Unterschied ist der entfernte Absatz in der Einleitung. CSS, Fußzeile und der Zahlungsabsatz im Bedingungsbaustein sind identisch.
- `php tests/offer_intro_payment_paragraph_test.php`: Der Test schlägt am alten Stand fehl und besteht am neuen. Intro-, Jahresofferte-, Zahlungs- und Prüfungstests verhalten sich wie die Baseline.

## Offen
- PDF-Sichtprüfung nach dem Upload an WEC26-00002 und an einem Wenzel-Angebot.
