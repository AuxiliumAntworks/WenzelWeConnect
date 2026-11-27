# Zusatztext Zahlungsbedingungen je Angebot überschreibbar (25.11.2026)

Status: lokal geprüft, im Projektordner bereitgestellt, **nicht hochgeladen**, nicht produktiv abgenommen.
Baut auf `zahlungstext-kontaktperson.md` (Migration 547/548, hochgeladen und ausgeführt, Ist-Prüfung 25.11.2026) auf.

## Auftrag und Entscheidungen (Nutzer 25.11.2026)

- Der Mandanten-Zusatztext (Zeile unter „Fakturenlauf“ in der Einleitung der Jahresofferte) ist im Angebot überschreibbar.
- Eigene Auswahl im Abschnitt „Zahlungsbedingungen“ des Angebotsformulars: „Zusatztext: Mandantenstandard übernehmen /
  Abweichend für dieses Angebot“, daneben der Mandantenstandard (oder „kein Zusatztext“). Unabhängig von der Vorgabe für
  Zahlungsziel/Fakturenlauf/Skonto. Bei „Abweichend“ einzeiliges Textfeld (max. 255 Zeichen); leer = keine Zusatzzeile.
- Neue Version übernimmt die Übersteuerung, Kopie (Duplizieren) nicht – wie die Zahlungsübersteuerung (10.11.2026).
- Alle Mandanten (gemeinsamer Code, kein Mandantenzweig). Wirkung im PDF nur bei Jahresofferten mit „Rechts neben Gültigkeit“.

## Technik

- Migration 549: `offers.payment_note_mode` ('tenant'|'custom', Standard 'tenant') und `offers.payment_note_text` (NULL = keine Zeile).
  INSTANT-fähig, keine Datenänderung. Unveränderte Standardwerte gehen nicht in den Angebots-Fingerabdruck ein
  (`OfferCreationTemplateCatalog::snapshotOffer`), offene Formulare und Freigaben bleiben gültig.
- `App\Services\OfferPaymentNoteOverride` (Prüfung, Auflösung); Speichern in `OfferFormSaveService` (Wenzel- und Mandantenweg),
  Rückanzeige `OfferCreationTemplatePostback`, Version `OfferCloneService`, Formulardaten `OfferFormDataService`,
  Formular `app/Views/offers/payment-terms-field.php`.
- PDF: Mandantenpfad erfasst den wirksamen Text im PDF-Stand (`TenantOfferPdfPaymentTerms`, selbe Abfrage), Wenzel-Pfad liest
  ihn beim Erzeugen (`TenantCustomerDefaults::introPaymentNoteForOffer`, weiterhin eine Abfrage). Bestehende Stände unverändert.
- Fehler am Zusatztext: Feld rot (`aria-invalid`), fokussiert, Meldung direkt unter dem Feld, Eingaben bleiben erhalten.

## Prüfungen (lokal, Arbeitskopie)

- Neu: `tests/offer_payment_note_override_mariadb_test.php` (MariaDB 10.11, Laufzeit über `WC_TEST_MARIADB_RUNTIME`: Migration
  INSTANT + zweifach, Bestandsdaten, Fingerabdruck, Validierung, Speichern, leerer Text, Rücksetzen, wirksamer Text),
  `tests/offer_payment_note_override_clone_test.php` (Version ja, Kopie nein),
  `tests/offer_payment_note_field_browser_test.js` (Desktop 1440/Mobil 390: Ausrichtung, Ein-/Ausblenden, gesendete Felder,
  Unabhängigkeit, langer Text, Fehlerdarstellung, Mandant ohne Text, keine JS-Fehler, kein horizontales Scrollen).
- Erweitert: `tests/annual_intro_payment_pdf_test.php` (Erfassung Mandanten-/Angebotstext, leere Übersteuerung, eingefrorener Stand);
  `tests/support/offer_payment_terms_field_page.php` (Zusatztext-Fälle, Autoloader).
- Vorher/Nachher: 33 betroffene PHP-Tests identisch (29 grün; rot bereits im Ausgangsstand: `tenant_offer_pdf_payment_terms_test`,
  `offer_multiple_dispatchers_test`, `legacy_offer_resource_filter_web_test`, `monolith_growth_guard_test`);
  `offer_payment_terms_field_browser_test.js`, `offer_payment_terms_override_mariadb_test.php`, `tenant_intro_payment_note_mariadb_test.php` grün.
- Nicht geprüft: ausgelieferte Seite im Zielsystem, Speichern über die echte Webanwendung (nur Service-/Testseitenebene).

## Upload / Aktivierung

Siehe `zusatztext-angebot-upload.json`: zuerst Migration 549 **einzeln** ausführen (Dateiinhalt, nicht `migrate.php migrate`),
dann die neun Dateien hochladen. Vor der Migration bleibt das Feld ausgeblendet. Sicherung:
`../WeConnect-Sicherungen/20261125-zusatztext-angebot/` (acht Dateien hashgleich Server).
