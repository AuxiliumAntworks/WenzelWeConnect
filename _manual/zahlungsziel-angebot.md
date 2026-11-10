# Zahlungsziel im Angebot übersteuern (10.11.2026)

Nutzerauftrag 10.11.2026: „Zahlungsziele im Angebot übersteuern können“ (Anlass: WeCombi-Angebot id=917).

## Entscheidungen (Nutzer, 10.11.2026)

- **Umfang:** Netto-Zahlungsziel, Skontostaffel und Fakturenlauf sind je Angebot abweichend festlegbar. Es gelten dieselben Eingaben und Prüfregeln wie beim Unternehmen.
- **Platzierung (Designfreigabe):** neuer Abschnitt „Zahlungsbedingungen“ im Angebotsformular direkt unter „Ladungssicherung“. Die Auswahl lautet „Unternehmensstandard übernehmen / Abweichend für dieses Angebot“. Die Felder erscheinen nur bei „Abweichend“. Daneben steht der aktuell gespeicherte Unternehmensstandard als Hinweis.
- **PDF-Text:** Bei Übersteuerung steht „Zahlungsbedingungen: …“ statt „Kundenspezifische Zahlungsbedingungen: …“. Ohne Übersteuerung bleibt alles unverändert.
- **Kopie/Version:** Eine neue Version übernimmt die Übersteuerung, eine Kopie nicht.

## Verhalten

- Die Übersteuerung gilt nur für das eine Angebot. Kundenstamm und andere Angebote bleiben unverändert.
- Leere Felder bei „Abweichend“ verhalten sich wie leere Felder beim Unternehmen: Ohne Zahlungsziel und ohne Skonto greift das Standard-Zahlungsziel des Mandanten, ohne Fakturenlauf der Standard-Fakturenlauf des Mandanten.
- Wirkt in allen bestehenden Ausgabewegen: Variablen `{offer.customer_payment_terms}`, `{offer.payment_terms_content}`, `{customer.payment_terms}`, `{customer.invoice_cycle}`, im Absatz der Offert-/Übernahmebedingungen und in den Zahlungsbedingungen der Jahresofferten-Einleitung. Das gilt für den Wenzel-Pfad und für den erfassten Mandanten-PDF-Stand (`TenantOfferPdfPaymentTerms`).
- Bereits erzeugte PDFs und erfasste PDF-Stände bleiben unverändert. Die Übersteuerung wirkt erst ab der nächsten Erzeugung.
- Wechsel zurück auf „Unternehmensstandard übernehmen“ leert die Angebotswerte.
- Rechte: unverändert die bestehende Bearbeitungsberechtigung des Angebotsformulars (`offers.edit` und Mandantenzugriff). Gesperrte Angebote (Versand, Freigabe) sind wie bisher nicht bearbeitbar.
- Fehler: Die Meldung erscheint am Abschnitt und oben. Die betroffenen Felder werden rot markiert und fokussiert, die Eingaben bleiben erhalten.

## Technik

- Migration `495_offer_payment_terms_override.sql`: vier neue Spalten in `offers` (`payment_override_mode` Standard `customer`, `payment_override_net_days`, `payment_override_invoice_cycle`, `payment_override_tiers_json`). Die Migration ist additiv und wiederholbar und lief lokal auf der produktiven `offers`-Struktur als `ALGORITHM=INSTANT`, also mit kurzer Sperrzeit. Bestandsdaten bleiben unverändert.
- Vor der Migration ist der Code wirkungslos (Schemaprüfung über `DatabaseSchema`). Der Konflikt-Fingerprint offener Formulare ignoriert die neuen Spalten im Standardzustand. Deshalb lösen weder Upload noch Migration einen „inzwischen geändert“-Konflikt bei geöffneten Formularen aus.
- Gemeinsamer Weg: `OfferPaymentTermsService` (`overrideFromPost`, `overrideFromRow`, `snapshot`, `formatSnapshot`), `OfferFormSaveService`, `OfferCloneService`, Teilansicht `app/Views/offers/payment-terms-field.php` (nutzt `customer-payment-terms.js` der Unternehmensmaske).
- Performance: keine zusätzliche Abfrage in der PDF-Ausgabe, denn die Spalten werden in der bestehenden Angebotsabfrage mitgelesen. Das Formular macht eine zusätzliche Abfrage für den Standardhinweis (bestehender Resolver).

## Prüfungen (lokal)

- `php tests/offer_payment_terms_override_test.php`: Prüfregeln, Vorrang, PDF-Text, Variablen, Mandanten-Vorbelegung, Isolation, Fingerprint
- `php tests/offer_payment_terms_override_clone_test.php`: Version übernimmt, Kopie nicht
- `php tests/offer_payment_terms_override_mariadb_test.php`: Migration zweifach und INSTANT auf produktiver Struktur, native Prepares, Bestandsdaten, Fingerprint
- `node tests/offer_payment_terms_field_browser_test.js` (1440 px und 390 px): Umschalten, deaktivierte verborgene Felder, Skonto hinzufügen/entfernen, Browserprüfung, gesendete Werte, Fluchten, Fehlerkennzeichnung, keine horizontale Überlänge. Screenshots unter `_manual/nachweise/zahlungsziel-angebot-20261110/`.
- Erfasster Mandanten-PDF-Stand: lokal mit einer Kopie des Aufbaus aus `tenant_offer_pdf_settings_parity_test.php` geprüft (PDF-Text, Variablen, Gleichheit mit dem Live-Resolver). Der Originaltest ist bereits im unveränderten Stand rot (Seiten-/Schrifteinstellungen, Zeile 62). Diese Abweichung ist unabhängig von diesem Paket.
- Regressionen wie Baseline: Zahlungs-, Formular-, Kopier-, Einleitungs- und Vorlagentests grün. Im unveränderten Stand ebenso rot sind `tenant_offer_pdf_payment_terms_test`, `offer_creation_template_catalog_mariadb_test` und `monolith_growth_guard_test` (`styles.php`).

## Nicht geprüft / offen

- Die Browserprüfung erfolgte am isolierten Abschnitt mit den echten Stylesheets, nicht in der vollständigen Formularseite im Zielsystem. Nach dem Upload ist eine Sichtprüfung von `/system/offers/edit?id=917` (Desktop und Mobil) nötig, ebenso eine PDF-Vorschau mit gesetzter Übersteuerung.
- `php tools/migrate.php migrate --dry-run` nicht lokal ausgeführt (benötigt die produktive `.env`). Die Migration wurde über `MigrationRunner::splitStatements` auf der isolierten MariaDB doppelt ausgeführt.

## Upload

Siehe `zahlungsziel-angebot-upload.json`. Reihenfolge: zuerst die app-Dateien, dann Migration 495, dann `php tools/migrate.php migrate --dry-run` und `migrate`. Sicherung: `/Users/wernermoritz/WeConnect-Sicherungen/zahlungsziel-angebot-20261110/` (README mit Rücksicherung).
