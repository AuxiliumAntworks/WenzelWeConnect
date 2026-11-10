# Angebotsformular: feste Firmenzuteilung (09.11.2026)

## Anlass und Entscheidungen
Seit Entscheidung E1 (`wecombi-tarife-firma.md`) gehört jedes anbietende Unternehmen fest einem Mandanten. Produktiv
(lesend geprüft 09.11.2026) ist im Wenzel-Weg nur „Wenzel Logistics GmbH“ aktiv (WeCombi GmbH → WeCombi, WeCo GmbH
inaktiv). Der Schritt „1 · Anbietendes Unternehmen wählen“ ist damit hinfällig.

Nutzerentscheidungen 09.11.2026:
- Abschnitt ganz entfernen, „Angebotsempfänger“ wird Schritt 1.
- Hat ein Mandant mehrere aktive anbietende Unternehmen, bleibt die bisherige Auswahl (generisch für N Mandanten).

## Verhalten
- `OfferFormDataService`: Ein neues Angebot übernimmt das einzige zulässige Unternehmen (nach dem Mandantenfilter,
  also im Wenzel- und im Mandantenweg).
- `offers/form.php`: Ist genau ein Unternehmen zulässig und am Angebot gesetzt, wird es als verstecktes Feld
  `offer_company_id` übertragen. Kein sichtbarer Abschnitt; Empfängerschritt „1 · Angebotsempfänger“. Im Wenzel-Weg
  wird die Nummernvorschau serverseitig aus dem Firmenpräfix gesetzt (bisher übernahm das das Auswahlskript).
- Unverändert: Auswahl bei mehreren Unternehmen, bei bestehenden Angeboten mit abweichender oder inaktiver Firma (die
  inaktive Firma wird wie bisher zusätzlich gelistet), serverseitige Firmenprüfung beim Speichern, Nummernreservierung,
  „bis auf Widerruf“ (aus der Firma des Angebots).
- Keine Migration, keine Datenänderung, keine Einstellung.

## Nachweis
Lokal in der isolierten Webkopie mit synthetischer Datenbank geprüft (Screenshots unter
`nachweise/angebot-feste-firma-20261109/`): eine aktive Firma → kein Abschnitt, verstecktes Feld im Formular,
Vorschau `AN26-00001`; zwei aktive Firmen → bisherige Auswahl und „2 · Angebotsempfänger“. Desktop 1440 px und Mobil
390 px, Rücksprung unverändert im Seitenkopf. Tests: siehe `angebot-feste-firma-upload.json`.

Grenzen: Speichern/Neuladen im Browser nicht durchgeführt (synthetische Datenbank ohne Grundbausteine).
`tenant_offer_paket_c_browser_test.js` angepasst, aber nicht ausgeführt. Produktive Sichtprüfung nach Upload offen.

Sicherung: `../WeConnect-Sicherungen/20261109-angebot-feste-firma/` (Serverstand vor der Änderung, SHA-256-Manifest,
Rücksicherungsanleitung).
