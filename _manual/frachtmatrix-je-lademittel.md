# Frachtmatrix: Checkbox „je Lademittel“ für Sendungspreis-Tabellen

Stand 10.11.2026: lokal geprüft, im Projektordner bereitgestellt. Nicht durch den Agenten hochgeladen, produktiv nicht abgenommen.

## Auftrag und Nutzerentscheidungen 10.11.2026

Gebraucht wird eine Checkbox, die in einer Tabelle mit Sendungspreisen die Zeilen markiert, deren Preis je Lademittel gilt. Beispiel: Preise für 1 bis 10 Pal. als Sendungspreis, danach „ab 11 Pal.“ als Preis je Lademittel. Das Lademittel wird wie im Angebot definiert eingesetzt.

| Punkt | Entscheidung |
|---|---|
| Ort | Matrix-Editor im Angebot („Kundenspezifische Matrix bearbeiten“), dritte Checkbox „je Lademittel“ nach „Ab“ und „Bis“ |
| Wirkung | **Nur Darstellung.** Preise, Mengen, Staffeln und Berechnung bleiben unverändert. |
| Darstellung | In der Zeilenbezeichnung, z. B. „ab 11 EUP je EUP“, im Editor und im PDF |
| Sichtbarkeit | **Geändert 10.11.2026:** immer wie Ab/Bis, bei jeder Mengenzeile jeder Matrix (nicht bei Gewicht, Lademetern, Komplettladung, WP). Anlass: Angebot 658 (Tarifmatrix 51) hat keine gespeicherte Importbasis, deshalb fehlte die Checkbox nach der ursprünglichen Regel „nur Importbasis VP oder bereits markiert“. |
| Import | Beim Import mit Sendungspreisen werden „ab N“-Zeilen zugelassen (bisher abgelehnt) und automatisch markiert, der Preis bleibt unverändert. Palettenpreise, Paketpreise und die Gewichtsmatrix bleiben wie bisher. |

## Umsetzung

- `OfferFreightRowLabelService`: `isPerUnit()`, `withoutPerUnit()`, `withPerUnit()` und `unitOf()`.
  - Der Zusatz „je <Lademittel der Menge>“ entsteht nur bei Mengenzeilen, nicht bei Gewicht, Lademetern, Komplettladung oder WP.
  - `display()` und `withPrefix()` behalten den Zusatz, deshalb bleibt er auch bei Ab/Bis, Katalogänderung und Umnummerieren erhalten.
  - `save()` verarbeitet `offer_row_per_unit[<Zeile>]`. Ältere offene Formulare ohne das Feld behalten den gespeicherten Zusatz, ungültige Werte ändern nichts.
- `OfferFreightLoadingUnits::rowLabel()` setzt das Lademittel des Angebots auch im Zusatz ein: „ab 11 Pal. je Pal.“ wird zu „ab 11 EUP je EUP“.
- `FreightMatrixShipmentTierService::definition()` liest die Bezeichnung ohne Zusatz. Damit ändern sich Staffeln, „bis“-Pauschalen und Angebotsberechnung nicht.
- Import: `FreightMatrixPalletTierParser` und `FreightMatrixLayoutImport` lassen „ab …“ bei VP zu. Die Bezeichnung erhält „je …“, der Info-Text lautet „Preis je Lademittel ab der angegebenen Menge“. Der Preis wird nicht umgerechnet. PP und GW mit „ab“ bleiben abgelehnt, die Meldung nennt jetzt beide zulässigen Preisbasen.
- Ansicht `app/Views/offers/freight-row-label.php`: Checkbox im gleichen Muster `wc-check` wie Ab/Bis, mit verstecktem Abwahlwert. `offer-freight-row-label.js` zeigt die Bezeichnung live, unabhängig von Ab/Bis. Das Skript wird in `freight.php` wie bisher per Inhalts-Hash versioniert.
- `OfferFreightSaveService` gibt das Feld an `save()` weiter. Der Angebotsstand (Snapshot) muss dabei wie bei „Bis“ vollständig gespeichert werden. `OfferFreightTextService` nimmt das Feld in den Entwurf bei Fehlern auf.
- Keine Migration. Gespeichert wird in der vorhandenen Zeilenbezeichnung (`offer_freight_tariff_lines.from_text`, beim Import zusätzlich `freight_tariff_price_rows.row_label`). Das Wenzel- und das Mandanten-PDF lesen diese Bezeichnung bereits.

## Prüfungen

- `tests/offer_freight_per_unit_label_test.php` prüft:
  - Hilfsfunktionen, Lademittel-Einsetzung und unveränderte Staffeln/Bindungen
  - Import VP/FP/PP, auch über die gemeinsame Prüfung
  - Speichern, Abwählen, ältere Formulare, ungültige Werte, „bis“ mit Zusatz
  - PDF-Ausgabe
  - unveränderte Preise, Mengen, Katalog und andere Bausteine
  - Umnummerieren und Sichtbarkeit (VP, FP, ohne Basis, markiert, Gewicht, Komplett)
- `tests/offer_freight_per_unit_browser_test.cjs` (Chromium, echte `freight.php`, 1440 und 390 px) prüft:
  - Sichtbarkeit bei VP/FP und Vorbelegung „ab 11 EUP je EUP“
  - Live-Vorschau zusammen mit Ab/Bis und gesendete Werte
  - Rücksprung im Seitenkopf, kein Seitenüberlauf, keine JavaScript-Fehler

  Die Zeilenzelle ist auf Desktop und Mobil gleich breit und gleich hoch wie vorher. Das waagrechte Scrollen der Matrix auf Mobil gab es schon vorher.
- `tests/freight_matrix_ibc_tiers_test.php` erwartete bisher die Ablehnung von „ab 6 IBC“ bei VP. Er prüft jetzt die neue Entscheidung („ab 6 IBC je IBC“, Preis 26,62 unverändert).
- Testhilfe `tests/support/offer_freight_until_quantity_page.php`: Der fehlende Wert `$hasHeaderLogo=false` für den aktuellen Seitenkopf wurde ergänzt. Das ist kein Laufzeitcode.
- Regression:
  - 121 Fracht-Tests grün, darunter der unveränderte `offer_freight_row_label_test.php` und `freight_matrix_import_reference_test.php` (145 von 145).
  - 21 rot, im Ausgangsstand genauso (fehlende Migrationen im Testaufbau bzw. Testinstanzen).
  - `composer check` grün.
- Nachweise: `_manual/nachweise/frachtmatrix-je-lademittel-20261110/` (Editor Desktop und Mobil).

**Grenzen:**
- Kein Test im Zielsystem.
- Im PDF wurde der erzeugte HTML-Text geprüft, eine gerenderte PDF-Datei wurde nicht visuell verglichen.
- Bei mehreren Lademitteln im Angebot lautet der Zusatz wie die Menge, z. B. „ab 11 EUP, IBC je EUP, IBC“.

## Nachtrag 10.11.2026: „PLZ“ und kleiner Zusatz im PDF

- **„PLZs“ → „PLZ“** (Nutzerentscheidung: alle PDFs und Webansicht):
  - Kopfzelle der PLZ-Zeile im Matrixbaustein (`app/Views/offers/freight/matrix-pdf.php`), für alle PDF-Vorlagen, Wenzel und Mandanten
  - einfacher PDF-Weg (`OfferPdfService`), dessen interne Kennung `SimplePdf` jetzt „PLZ“ und weiter „PLZs“ akzeptiert
  - Webvorschau „Stammmatrix anzeigen“ (`freight.php`)
- **„je Pal.“ kleiner, ohne Umbruch** (Nutzerentscheidungen: alle PDF-Vorlagen, klein, normal, grau, Editor unverändert):
  - Im PDF steht die Bezeichnung fett, der Zusatz in 84 % der Zeilenschrift (bei 10 pt = 8,4 pt wie die Legende), nicht fett und im Grau der PLZ-Zeile (`#555`).
  - Zeilen mit Zusatz brechen nicht um, auch wenn die Lademittel-Legende sonst Umbrüche in der ersten Spalte erlaubt.
  - Die Größe ist relativ, weil der Baustein die Matrixschrift bei vielen Zonen verkleinert. Feste 8,4 pt wären dort nicht kleiner gewesen (bei 9 Zonen festgestellt).
  - Der einfache PDF-Ersatzweg ohne mPDF kann keine gemischten Größen in einer Zelle und zeigt den Zusatz weiter als normalen Text.
- Prüfung: `tests/offer_freight_per_unit_pdf_test.php` im echten mPDF-Ablauf mit 6 und 9 Zonen und aktiver Legende. Über die Wortpositionen geprüft: eine Zeile, kleinere Schrift, kein Überlappen mit dem ersten Preis, Kopfzelle „PLZ“. Bilder: `_manual/nachweise/frachtmatrix-je-lademittel-20261110/je-lademittel-6-1.png`, `-9-1.png`.
- Angepasste Tests: `offer_freight_pdf_flush_left_test.php` („PLZ“ statt „PLZs“), `tenant_offer_pdf_matrix_presentation_test.php` (Kopfzelle „PLZ“; schon im Ausgangsstand rot: „Page/font settings differ“), `offer_freight_per_unit_label_test.php` (PDF-Auszeichnung).
- Regression: 159 PDF-/Fracht-Tests grün, 71 rot wie im Ausgangsstand.
- Sicherung: `../WeConnect-Sicherungen/20261110-frachtmatrix-plz-je-klein/`.

## Upload, Abhängigkeiten, Rückweg

- Laufzeitdateien:
  - `app/Services/OfferFreightRowLabelService.php`
  - `app/Services/FreightMatrixShipmentTierService.php`
  - `app/Services/OfferFreightLoadingUnits.php`
  - `app/Services/OfferFreightSaveService.php`
  - `app/Services/OfferFreightTextService.php`
  - `app/Services/FreightMatrixPalletTierParser.php`
  - `app/Services/FreightMatrixLayoutImport.php`
  - `app/Views/offers/freight-row-label.php`
  - `public/assets/admin/offer-freight-row-label.js`
- `FreightMatrixPalletTierParser.php` und `FreightMatrixLayoutImport.php` bauen auf dem Paket „frachtmatrix-mengen-lademittel“ auf (Server 14:19:50 UTC), `OfferFreightSaveService.php` auf „frachtmatrix-regel-erkennung“ (Server 14:40:48 UTC).
- Sicherung: `../WeConnect-Sicherungen/20261110-frachtmatrix-je-lademittel/`. Rückweg: gesicherte Dateien bereitstellen. Gespeicherte Bezeichnungen mit „je …“ bleiben dann als Text sichtbar, es gibt keine Datenbankrücksicherung.
- NIS2 im betroffenen Umfang:
  - Keine neue Route und kein neuer Schreibweg. Das Feld läuft durch den bestehenden Matrix-Speicherweg mit Berechtigung, CSRF, Mandantenbezug und Transaktion.
  - Die Eingabe wird nur als `0`/`1` angenommen, die Ausgabe ist escaped.

## Nach dem Upload prüfen

1. In einem Testangebot eine Sendungspreis-Tabelle mit „ab 11 Pal.“ importieren (Preisbasis Sendungspreise).
2. Im Editor muss „ab 11 EUP je EUP“ mit gesetzter Checkbox stehen.
3. Abwählen, speichern, PDF prüfen. Kein operatives Angebot verwenden.
