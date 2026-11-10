# Intermodal-PDF: Linie unter den Tabellenköpfen (10.11.2026)

**Auftrag:** Horizontale Linie unter „Preisvariante“ bis „Preis“ und unter „Fixplätze je Werktag“ bis „Fr“.

**Befund:** Die Linie existierte bereits (`border-bottom` 0,35 mm, `#e9edf2`), war im PDF aber praktisch unsichtbar.

**Änderung:** Farbe der Kopflinie auf Mittelgrau `#c3cad3` (Konstante `TH` in `app/Views/IntermodalRelationPdfRenderer.php`). Gilt für alle PDF-Vorlagen mit Intermodal-Baustein (Wenzel und Mandanten). Die Linien unter den Datenzeilen bleiben unverändert.

**Prüfung (lokal):** `tests/intermodal_relation_extension_test.php`, `tests/tenant_offer_pdf_intermodal_test.php`, `tests/intermodal_service_surcharge_test.php` grün; mPDF-Render mit synthetischer Relation: `nachweise/intermodal-pdf-kopflinie-20261110/intermodal-block-pdf-nachher.png`.

**Upload:** nur `app/Views/IntermodalRelationPdfRenderer.php`, keine Migration. Danach ein Intermodal-Angebots-PDF öffnen und die Linien sichtprüfen.

**Rückweg:** Sicherung `/Users/wernermoritz/WeConnect-Sicherungen/intermodal-pdf-kopflinie-20261110/` zurückkopieren und hochladen.

**Status:** lokal geprüft, im Projektordner bereitgestellt, nicht hochgeladen, nicht produktiv abgenommen.
