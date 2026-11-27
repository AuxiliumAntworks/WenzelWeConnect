# Leistungsbeschreibung mit Variablen der Abholadresse (25.11.2026)

## Auftrag

Zusatzleistung 14 „Waren-Rücksendungen“ (`/system/settings/services?type_category=additional_service&edit=14`):
Die Beschreibung soll aus dem Baustein „Destinationen“ die Daten des Absenders verwenden:
„Ab Werk Österreich bis frei Haus “ + PLZ + „ “ + Ort + „, “ + Land.

## Entscheidungen (Nutzer, 25.11.2026)

| Frage | Entscheidung |
| --- | --- |
| Absender | Abholadresse des Bausteins „Destinationen“ |
| Umsetzung | Variablen im Beschreibungstext der Leistung (kein Sonderfall im Code für ID 14) |
| Zeitpunkt | Live bei der PDF-Ausgabe; gespeicherte Beschreibungen behalten die Variablen, archivierte PDFs bleiben unverändert |
| Mandanten | Alle Mandanten (Wenzel-PDF und Mandanten-PDF) |
| Zuordnung | Destinationen derselben Leistungsgruppe; fehlen sie dort und hat das Angebot genau einen Destinationen-Baustein, gilt dieser |
| Mehrere Destinationen in der Gruppe | Erster in Dokumentreihenfolge |
| Fehlender Wert | Fehlt ein verwendeter Wert (keine passende Destination, PLZ oder Ort leer), entfällt im PDF die Beschreibung dieser Leistung; Titel und Preis bleiben |

## Variablen

| Variable | Inhalt |
| --- | --- |
| `{pickup.zip}` | PLZ der Abholadresse |
| `{pickup.city}` | Ort der Abholadresse |
| `{pickup.country}` | Land der Abholadresse, ausgeschrieben (z. B. „Österreich“) |

Auch in der Schreibweise mit doppelten Klammern (`{{pickup.zip}}`) erkannt. Die Variablen wirken in Beschreibungen
aller Leistungen (Zusatzleistungen, Zuschläge, Laufzeiten), nicht nur bei Leistung 14.

Text für Leistung 14:

```
Ab Werk Österreich bis frei Haus {pickup.zip} {pickup.city}, {pickup.country}
```

## Technik

- `App\Services\OfferServiceDestinationVariables`: Erkennung, Zuordnung der Destination, Ersetzung (Text und Editor.js, Werte HTML-sicher).
- Wenzel-PDF (inkl. Textfallback): `OfferPdfPresentationService::prepareRows()` löst die Variablen nach dem Aufbau der Leistungsliste auf; Ländername über `CountryDisplayService::name()`.
- Mandanten-PDF: `TenantOfferPdfDocument::compose()` löst sie aus dem erfassten, signierten Stand auf (Gruppenzuordnung und Ländernamen des Stands, keine Live-Abfragen).
- Keine Datenbankänderung, keine Migration, keine Oberflächenänderung.

## Wichtige Reihenfolge

Erst die Dateien hochladen, **danach** den Text in Leistung 14 eintragen. Ohne die neuen Dateien würden im Wenzel-PDF die
rohen Variablen erscheinen und das Mandanten-PDF mit „PDF-Platzhalter noch nicht angeschlossen“ abbrechen.

## Bestand

- Angebote, deren Zusatzleistungen bereits als angebotsspezifische Kopie gespeichert sind, behalten ihre gespeicherte Beschreibung
  (für Leistung 14 bisher leer). Der neue Text wirkt dort erst, wenn die Leistung neu übernommen oder die Beschreibung im Angebot angepasst wird.
- Beschreibungen ohne `{pickup.…}` werden nicht verändert.

## Prüfungen (lokal, isolierte Arbeitskopie)

- `tests/offer_service_destination_variables_test.php`: grün (Ersetzung, Leerregel, Editor.js, Gruppenzuordnung, echte Pipeline `prepareRows` → `bodyHtml`, Textfallback).
- `tests/tenant_offer_pdf_service_destination_variables_test.php`: grün (erfasster Stand, Leerregel, mehrere/fehlende Destinationen, Bestand, 0 Live-Abfragen).
- Gegenprobe gegen den Ausgangsstand: Wenzel-PDF zeigt rohe Variablen, Mandanten-PDF bricht ab – beides durch die Änderung behoben.
- 79 PDF-/Leistungs-Tests (Mandanten-PDF, `prepareRows`-Nutzer, Intermodal-Zuschläge, Leistungsrenderer): identische Ergebnisse mit und ohne Änderung; die 27 roten Tests sind auch im unveränderten Projektordner rot (bekannte Basislinie).
- `tools/check-class-imports.php`: grün. `php -l`: grün.
- Echtes mPDF-PDF erzeugt und angesehen: `_manual/nachweise/leistung-abholadresse-variablen-20261125/wenzel-pdf-zusatzleistungen.png`.

Nicht geprüft: produktives PDF nach Upload (Abnahme offen).

## Sicherung

`../WeConnect-Sicherungen/20261125-leistung-abholadresse-variablen/` (2 Dateien, Serverstand per Hash = lokal = HEAD, SHA256SUMS, LIESMICH.md mit Rücksicherung).

## Folgepaket: Beschreibung mit Editor.js (25.11.2026)

Manifest `leistungsbeschreibung-editorjs-upload.json`. Das erste Paket ist laut Hashabgleich hochgeladen (Server-mtime 25.11.2026 09:49), produktiv aber nicht abgenommen.

Entscheidungen (Nutzer, 25.11.2026):
- Feld „Beschreibung“ in Einstellungen → Leistungen mit Editor.js und Variablenauswahl.
- Auch im Angebot: Feld „Beschreibender Text“ je Leistung (Zusatzleistungen, Zuschläge, Leistungen) mit Editor.js, auch für neu hinzugefügte und aus dem Katalog übernommene Zeilen. Sonst erschiene dort der Editor-Inhalt als JSON-Text.
- Variablenauswahl: alle Angebotstext-Variablen plus Abholadresse. Technisch ausgenommen sind `{pdf_pagebreak}` und die beiden Unterschriftsgrafik-Variablen, weil sie in einer Tabellenzelle nicht wirken. Die Liste steht einmal am Leistungscontainer, nicht in jeder Zeile.

Technik:
- `OfferServiceDestinationVariables::editorItems()` (Variablenliste, einmal je Request).
- `OfferServiceOptionsService::descriptionNormalize()`: Ein leerer Editor ergibt wie bisher eine leere Beschreibung. Das gilt für den Einstellungs- und den Angebotsspeicherweg; leere neue Zeilen werden weiterhin verworfen.
- Wenzel-PDF: Angebotstext-Variablen werden jetzt in allen Leistungsbeschreibungen ersetzt (`OfferAdditionalTransitService::resolvePdfDescriptions`), aber nur bei tatsächlich enthaltener Variable. Ein Editor-JSON allein löst keine Ersetzung aus; die Ersetzung nutzt den Render-Cache.
- Mandanten-PDF: unverändert über den bestehenden Mandanten-Textrenderer. Grenze wie bei Mandanten-Freitexten: `{offer.valid_until_revocable}`, `{offer.customer_payment_terms}`, `{mandant_signatur_innendienst}` und `{mandant_signatur_aussendienst}` sind dort nicht angeschlossen. Ihre Verwendung bricht die Mandanten-PDF-Erzeugung ab.
- Bestehende Klartexte werden beim nächsten Speichern im Editor zu einem Absatz. Die PDF-Darstellung ist pixelgleich geprüft.

Nicht umgestellt (Bestand, nicht beauftragt): „Staffel-Datenbasis“ bleibt ein strukturiertes Textfeld ohne Editor.

Prüfungen: siehe Manifest. Screenshots: `_manual/nachweise/leistung-abholadresse-variablen-20261125/settings-*.png`, `offer-*.png`.
Sicherung: `../WeConnect-Sicherungen/20261125-leistungsbeschreibung-editorjs/`.
