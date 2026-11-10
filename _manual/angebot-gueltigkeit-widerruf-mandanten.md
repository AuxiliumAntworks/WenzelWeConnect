# „bis auf Widerruf“ im Mandanten-Angebotspfad (09.11.2026)

Nutzerauftrag 09.11.2026: Im Mandanten WeCombi fehlt die Checkbox „Gültig bis auf Widerruf“ – von Wenzel übernehmen.

## Befund

- Die Checkbox war im Paket vom 06.11.2026 (`angebot-gueltigkeit-widerruf.md`) bewusst nur im bisherigen Wenzel-Angebotsweg aktiv (`$tenantId===null` in `OfferFormDataService` und `OfferFormSaveService`).
- Produktiv (lesend, 09.11.2026): WeCombi GmbH ist in den Firmendaten bereits freigeschaltet (anbieten = ja, Vorbelegung = ja, Text „und bis auf Widerruf“). Ursache des Fehlens ist ausschließlich die Code-Sperre.

## Änderung

- `OfferFormDataService`: `validityRevocationEnabled` ohne Mandantenbedingung (nur noch Schemaprüfung).
- `OfferFormSaveService`: Formularwert auch im Mandantenpfad über `OfferValidityRevocation::postedValue()` (gleiche Regel: nur freigeschaltetes anbietendes Unternehmen kann neu setzen; gespeicherter Vorbehalt bleibt bei Abschaltung entfernbar).
- Formular, PDF (nur Jahresofferte), Listen, Ansicht, Kopie und Variablen nutzen bereits dieselben Bausteine; keine Änderung an Design, Layout oder Migration.

## Prüfungen

- Lokal grün: `offer_validity_revocation_test` (inkl. neuer Verdrahtungsprüfung), `offer_form_save_service_test`, `offer_form_data_service_test`, `offer_clone_service_test`, `offer_creation_template_form_test`.
- Nicht durchgeführt: Browserprüfung der Mandanten-Angebotsmaske (Desktop/Mobil) in der isolierten Webkopie. Das Markup ist unverändert dasselbe wie im geprüften Wenzel-Weg; die Abnahme im Mandantenpfad steht aus.

## Upload

Liste: `angebot-gueltigkeit-widerruf-mandanten-upload.json` (2 Dateien, keine Migration). Serverfassungen waren hashgleich mit dem lokalen Ausgangsstand; Sicherung: `../WeConnect-Sicherungen/20261109-wecombi-gueltigkeit-widerruf/`.

Abnahme: WeCombi-Angebot (neu → Haken vorbelegt; bestehend → Haken setzen), speichern, neu laden, PDF Jahresofferte prüfen.

## Nachtrag 09.11.2026: Zeile fehlte im Mandanten-PDF

- Rückmeldung des Nutzers nach Upload: Checkbox vorhanden, Zeile fehlt im PDF. Lesend belegt: Angebot 917 (WEC26-00001, Mandant 3, WeCombi GmbH) trägt `valid_until_revocable=1`, Vorlage 6 = Jahresofferte (`annual`).
- Ursache: Mandantenangebote werden über den eigenen PDF-Weg aus einem erfassten Stand erzeugt (`TenantOfferPdfPreparation` → `TenantOfferPdfCover`). Dort wurde die Widerrufszeile nicht übergeben, und die Firmeneinstellung (Bezeichnung/Text) war nicht im erfassten Firmenstand.
- Korrektur: `TenantOfferPdfParties` erfasst zusätzlich die vier `validity_revocable_*`-Spalten des anbietenden Unternehmens (nur vorhandene Spalten); `OfferValidityRevocation::pdfRowFromStand()` bildet daraus dieselbe Zeile wie im Wenzel-PDF (nur Jahresofferte, ohne Livezugriff); `TenantOfferPdfCover` übergibt sie an die gemeinsame Deckblatt-View (Deckblatt und Einleitung wie im Wenzel-PDF).
- Test: `php tests/tenant_offer_validity_revocation_pdf_test.php` (Jahresofferte mit/ohne Kennzeichen, Standard-/eigene Bezeichnung, älterer Stand ohne Firmeneinstellung, fremde Firma, Tagespreisofferte, Vorlage ohne Layoutschlüssel, keine Livezugriffe, echtes PDF mit `pdftotext`: Zeile „Gültigkeit: und bis auf Widerruf“ direkt unter „Gültig bis“). Bestandstests grün: `offer_validity_revocation`, `annual_intro_contacts_pdf`, `annual_offer_cover_sections_pdf`, `annual_intro_payment_pdf`, `annual_intro_revision_pdf`, `annual_offer_customer_logo_gap_pdf`, `tenant_offer_pdf_intro_parity`. Rot wie im unveränderten Ausgangsstand: `daily_cover_company_pdf`, `daily_offer_company_section_pdf`, `offer_company_signature`.
- Upload: 3 Dateien (`upload_files_pdf` im Manifest), keine Migration. Sicherung: `../WeConnect-Sicherungen/20261109-wecombi-gueltigkeit-widerruf-pdf/`.
- Abnahme: Angebot 917 → „PDF generieren“ → Zeile unter „Gültig bis“ prüfen. Bereits erzeugte PDFs bleiben unverändert.
