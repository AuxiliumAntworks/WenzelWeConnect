# Weitere Laufzeiten: Staffel-Datenbasis je Laufzeit bearbeiten

Stand: 12.11.2026. Nutzerauftrag: Laufzeiten mit mehreren Angaben (z. B. „Zone 1 · Regellaufzeit 1-3 Werktage · ohne Zeitfensterbuchung“ und „Zone 2 – 6 · Regellaufzeit 3-5 Werktage · ohne Zeitfensterbuchung“) im vorhandenen Staffelbereich darstellen, auch unter „Weitere Laufzeiten“.

## Entscheidungen (12.11.2026)

- Umsetzung über die vorhandene Staffel-Datenbasis. Keine neue Laufzeitart, keine PDF-Layoutänderung.
- Jede weitere Laufzeit erhält im Angebot denselben Staffel-Editor wie die enthaltene Leistung. Gespeichert wird je Angebot, die zentrale Leistung bleibt unverändert.
- Der Editor steht im Akkordeon der jeweiligen weiteren Laufzeit unter „Beschreibender Text“, also an letzter Stelle.

## Verhalten

- Felder je Staffelzeile: Bezeichnung, Laufzeit, Aufpreis/Hinweis, Hinweis. Mit „Staffelzeile hinzufügen“ und „Staffelzeile entfernen“ wie bei der enthaltenen Leistung. Leere Zeilen werden nicht gespeichert.
- Vorbelegung: die Staffel aus der zentralen Leistung bzw. der bereits im Angebot gespeicherte Stand (`additional_transit_options[].scale_rows`).
- Speichern über die vorhandenen Baustein-Speicheraktionen. Feldnamen `additional_transit_scale_rows[<Leistungs-ID>]` und Marker `additional_transit_scale_present[<Leistungs-ID>]`. Ältere offene Formulare ohne Marker behalten die gespeicherte Staffel. Werden alle Zeilen entfernt, bleibt die Staffel leer und wird nicht aus dem Katalog neu befüllt.
- PDF: unverändert. Die vorhandene Ausgabe zeigte die Staffel einer weiteren Laufzeit bereits im Dreispaltenraster unter der Tabellenzeile; Wenzel- und Mandantenweg.
- Enthaltene Leistung: Editor-Ausgabe byte-gleich zum bisherigen Stand (im Test geprüft).

## Technik

- `app/Views/offers/service-options/transit-scale.php`: gemeinsame Vorlage, neuer optionaler Schalter `scaleAdditional` (eigene Feldnamen und IDs, immer aktiv, eigener Hinweistext).
- `app/Views/offers/service-options/additional-transit.php`: Editor je weiterer Laufzeit, Skript `transit-scale-editor.js` mit Inhalts-Hash.
- `public/assets/admin/transit-scale-editor.js`: Hinzufügen/Entfernen als gemeinsame Funktion, zusätzlich für Container `[data-transit-scale-editor]`.
- `app/Services/OfferAdditionalTransitService.php`: Übernahme der Staffel in `fromPost`, Prüfung ungültiger Strukturen, Bereinigung über `OfferTransitScaleService::rows()`.
- Keine Migration, keine Route, keine Rechteänderung, keine CSS-Änderung, keine neue Textarea.

## Nachweise

- `tests/offer_additional_transit_scale_test.php` (neu): Editorfelder, unveränderter Editor der enthaltenen Leistung (Vergleich gegen Ausgangsvorlage über `TRANSIT_SCALE_BASE_VIEWS`), echter Speicherweg `OfferBlockEditSaveService` mit SQLite, erneutes Laden, alte Formulare, leere Staffel, ungültige Eingaben, unveränderter Katalog, PDF-HTML Wenzel und Mandantenprüfung `TenantOfferPdfServiceScales`.
- Regressionen (30 Tests zu Laufzeiten, Zusatzleistungen, Zuschlägen, Baustein-Editor und Mandanten-PDF) in Arbeitskopie und unveränderter Ausgangskopie: dieselben 8 Tests sind bereits im Ausgangsstand rot, mit identischer Meldung. Keine neuen Fehler.
- Browser (Playwright, synthetische Daten, Desktop 1440 px und Mobil 390 px): Hinzufügen setzt Fokus, Entfernen meldet Status, Formulardaten korrekt je Laufzeit, Entfernen einer ganzen weiteren Laufzeit unverändert, kein horizontaler Überlauf, keine JS-Fehler. Screenshots und mPDF-Seite: `_manual/nachweise/weitere-laufzeiten-staffel-20261112/`.
- Nicht geprüft: Darstellung im vollständigen Admin-Layout mit echtem Angebot; produktive Abnahme.

## Bereitstellung

Upload-Umfang und SHA-256: `weitere-laufzeiten-staffel-upload.json`. Sicherung des Ausgangsstands (hashgleich mit Server): `../WeConnect-Sicherungen/20261112-weitere-laufzeiten-staffel/`. Rückweg: die vier gesicherten Dateien zurückspielen; im Angebot gespeicherte Staffelzeilen bleiben erhalten und werden weiter im PDF ausgegeben.
