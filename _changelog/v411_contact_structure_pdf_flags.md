# v411 Ansprechpartner-Struktur und PDF-Ausgabe

## Neu
- Ansprechpartner-Stammdaten um wartbare Struktur erweitert:
  - Abteilung/Bereich: Stückgut, Schiene, Straße, Seefracht, Intermodal
  - Rolle: Innendienst, Außendienst, Bereichsleitung, Geschäftsführung
  - Funktion als Freitextfeld
- Neue Wartungstabellen für Bereiche und Rollen inklusive Admin-Erfassung auf der Ansprechpartnerseite.
- PDF-Ausgabe je Ansprechpartner mit Grundeinstellung `standardmäßig im PDF andrucken`.
- Angebotsbearbeitung: Ansprechpartner können je Angebot über Checkbox `im PDF andrucken` ein-/ausgeblendet werden.

## Technisch
- Neue Migration `094_wenzel_contact_structure_pdf_flags.sql`.
- Neue Tabellen `wenzel_contact_areas` und `wenzel_contact_roles`.
- Neue Felder in `wenzel_contacts`: `area_id`, `role_id`, `function_title`, `show_on_pdf_default`.
- Neues Feld in `offer_contact_assignments`: `show_on_pdf`.
- PDF-/Signaturausgabe berücksichtigt die Angebots-Checkbox über `show_on_pdf`.
- Bestehende `is_processor`-/`is_sales`-Logik bleibt aus Kompatibilitätsgründen erhalten.
