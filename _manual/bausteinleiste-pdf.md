# Bausteinleiste: PDF-Icon (12.11.2026)

## Auftrag und Entscheidungen
- Nutzerauftrag: „Vorne ein Icon zum Öffnen des Angebots als PDF“ in der Baustein-Speicherleiste.
- Entscheidungen 12.11.2026:
  - Klick = erst speichern (wie „Baustein speichern“, man bleibt im Baustein), danach das gespeicherte Angebot als PDF in einem eigenen Tab öffnen.
  - In beiden Leisten: Bausteinbearbeitung (`/system/offers/block-edit/`) und Frachtkosten (`/system/offers/freight`).
  - Farbe: neutral hell mit Rahmen, dunkles Icon (`file-pdf`).
  - Handy (bis 700 px): Das Icon steht rechts neben der Status-Auswahl, weil sieben 44-px-Icons nicht in eine Zeile passen. Ab 701 px steht es vorne in der Iconleiste.

## Umsetzung
- `App\Views\OfferSaveDockPdfAction`: gemeinsamer Button für beide Leisten. Er nutzt dieselben Speicherattribute wie der bestehende Speichern-Button (`save_action=save` bzw. `matrix_submit_action=save_offer_matrix`) und lädt das Skript mit einem Inhalts-Hash als Version.
- `public/assets/admin/offer-save-dock-pdf.js`: Nach bestandener Formularprüfung öffnet das Skript im Nutzerklick den Tab `wc-offer-pdf-<ID>` (derselbe Name wie bei „PDF öffnen“ auf der Angebotsseite). Danach speichert das Formular wie gewohnt. Erst nach erfolgreichem Speichern (Rückleitung mit `saved` bzw. `customer_matrix_saved`) lädt die Seite `/system/offers/pdf?id=<ID>` in diesen Tab. Blockiert der Browser das, erscheint in der Leiste der Hinweis mit dem Link „PDF öffnen“. Bei abgebrochenem Absenden, normalem Speichern oder neuem Laden der Seite öffnet sich kein PDF.
- Sichtbarkeit: `App\Tenancy\OfferPdfOpenVisibility`, gleiche Regel wie der PDF-Aufruf. Im Wenzel-Weg ist das Icon sichtbar, so wie „PDF öffnen“ auf der Angebotsseite. Im Mandantenbetrieb erscheint es nur mit dem Objektrecht `pdf.open` (`TenantOfferAccess`), nicht im Ansichtswechsel. Bei unerwarteten Fehlern wird das Icon ausgeblendet und der Fehler protokolliert; die Seite selbst lädt weiter.
- Styles in `admin-pro.css` (dort liegen die übrigen Farben der Leiste). Bestehende Aktionen, Reihenfolge, Speicherlogik und Server-Rückleitungen bleiben unverändert. Keine Migration.

## Prüfung (lokal, isolierte Arbeitskopie)
- `tests/offer_save_dock_pdf_test.php`: ohne Recht keine Änderung; mit Recht steht das Icon vorne, speichert wie der Speichern-Button, nutzt den benannten Tab, trägt die Speichermarkierung und eine versionierte Asset-URL. Die Mobilvariante neben dem Status ist identisch. Gilt für beide Leisten.
- `tests/offer_save_dock_pdf_browser_test.js` (Chromium): Klick, Speichern und danach PDF im benannten Tab, für Bausteinbearbeitung, Frachtkosten und Handy. Kein PDF bei neuem Laden, normalem Speichern oder abgebrochenem Absenden. Darstellung bei 1440, 1024, 800, 768, 701, 700, 390, 360 und 320 px: genau ein sichtbares PDF-Icon, mindestens 44 px, innerhalb der Leiste, kein Querscroll.
- `tests/offer_pdf_open_visibility_test.php`: Wenzel-Weg sichtbar, ungültige ID verborgen, Mandantenpfad ohne Kontext verborgen.
- Regression mit gleichem Ergebnis wie im Ausgangsstand: `offer_block_header_back_test`, `offer_freight_save_dock_view_test`, `offer_freight_save_dock_test` und `offer_freight_texts_view_test` sind grün. Bereits im Ausgangsstand rot sind `monolith_growth_guard_test` (matrix-pdf.php), `router_declarative_permissions_test` (DB), `offer_block_design_browser_test` und `offer_block_width_browser_test`. Die beiden Browser-Tests erwarten noch 5 statt der seit 12.10. vorhandenen 6 Aktionen. `composer check` ist grün.
- Screenshots: `_manual/nachweise/bausteinleiste-pdf-20261112/`.

## Offen
- Der Mandantenpfad mit erteiltem Recht `pdf.open` ist nur über die gemeinsame Prüfung abgedeckt, nicht separat auf MariaDB getestet.
- Bestehender, nicht geänderter Befund: Auf sehr schmalen Handys (unter ca. 344 px) ragen die bisherigen sechs Icons der Leiste links leicht über den Rand.
- Upload durch den Nutzer und produktive Sichtprüfung. Hinweis: Ein Klick auf das Icon speichert den Baustein.

## Korrektur 12.11.2026 (nach Upload)
- Rückmeldung: „Speichern ja, PDF öffnen nein“ und „Position noch falsch“.
- Ursache PDF: `editorjs-init.js` (global im Layout) hält jedes Absenden an, sichert die Texteditoren und sendet das Formular danach nativ ab, ohne neues submit-Ereignis. Das Skript wertete das angehaltene Absenden als abgebrochen und merkte kein PDF vor. Die Testseite hatte kein Editor-Skript. Korrektur: Die Vormerkung erfolgt jetzt in der Capture-Phase vor allen Formular-Handlern. Jedes andere Absenden verwirft eine offene Vormerkung, damit ein abgebrochener PDF-Klick nicht beim späteren normalen Speichern ein PDF öffnet.
- Position (Nutzerentscheidung): Das Icon steht ganz links in der Leiste vor „Bearbeitungsstatus“, auf dem Handy rechts neben der Status-Auswahl. Es gibt nur noch ein Icon; die Iconleiste rechts ist wieder unverändert. Ausnahme: Frachtleiste ohne Baustein (kein Statusfeld), dort steht es vorne in der Iconleiste.
- Prüfung: Der Browser-Test bildet jetzt den Absendeweg des Editor-Skripts nach. Mit der bisherigen Skriptfassung schlägt er fehl (Fehler nachgestellt), mit der korrigierten ist er grün. Position bei 1440 bis 701 px links direkt vor dem Status, bei 700 bis 320 px neben der Auswahl, kein Querscroll. View- und Regressionstests sind grün. Upload: `bausteinleiste-pdf-korrektur-upload.json`.
