# Angebotsgültigkeit „bis auf Widerruf“ (06.11.2026)

Nutzerauftrag 06.11.2026 (Angebotsmaske `/system/offers/edit`): Checkbox „bis auf Widerruf“ zur Gültigkeit ergänzen.

## Festlegungen des Nutzers

- Zusätzlich zum Datum: „Gültig bis“ bleibt maßgeblich. „bis auf Widerruf“ ist ein Widerrufsvorbehalt **innerhalb** der Gültigkeit (z. B. bei veränderter Marktsituation). Die Angebotsprüfung bleibt unverändert (Datum weiterhin erforderlich).
- PDF: eigene Zeile unter „Gültig bis“, **nur Jahresofferte** (Vorlage mit PDF-Layoutschlüssel `annual`). Tagespreisofferte und Vorlagen ohne Layoutschlüssel (z. B. „Standardangebot“) unverändert.
- Listen und Angebotsansicht: kleiner Zusatz am Gültig-bis-Datum. Kundenportal: nicht Teil des Auftrags, unverändert.
- Variable: `{offer.valid_until}` unverändert; neu `{offer.valid_until_revocable}` (Text des Vorbehalts oder leer).
- Einstellung je **anbietendem Unternehmen** in den Firmendaten (`/system/settings/tenant-company-contact`, Karte je Unternehmen): „Checkbox im Angebot anbieten“, „Bei neuen Angeboten vorbelegen“, „Bezeichnung im PDF“ (Vorgabe „Gültigkeit“), „Text im PDF“ (Vorgabe „bis auf Widerruf“). Standard: aus.

## Umsetzung

| Bereich | Datei |
| --- | --- |
| Logik (Freischaltung, Texte, PDF-Zeile, Listentexte ohne N+1, Formularwert) | `app/Services/OfferValidityRevocation.php` |
| Migration (additiv, wiederholbar) | `_database/migrations/489_offer_validity_revocable.sql` |
| Einstellung speichern (Transaktion, Mandanten-/Unternehmensprüfung, Audit) | `app/Tenancy/TenantCompanyContacts.php`, `app/Http/Controller/TenantCompanyContactController.php`, `app/Views/settings/company-contact.php` |
| Formular, Speichern, Kopieren | `app/Views/offers/form.php`, `app/Services/OfferFormDataService.php`, `OfferFormSaveService.php`, `OfferCreationTemplatePostback.php`, `OfferCloneService.php` |
| PDF (mPDF und nativer Ersatzweg; Deckblatt, Einleitung inline/gruppiert/mit Zahlungsbedingungen) | `OfferPdfGenerationService.php`, `app/Views/OfferPdfDocumentRenderer.php`, `app/Views/offers/pdf/cover.php`, `introduction*.php`, `OfferPdfIntroduction.php`, `OfferPdfIntroContacts.php`, `OfferPdfIntroPayment.php`, `OfferPdfService.php` |
| Variablen | `OfferTextVariableService.php`, `OfferMailVariableMap.php`, `EditorVariableCatalogService.php` |
| Listen/Ansicht | `OfferListRowService.php` (beide Angebotslisten), `app/Views/offers/list-table.php`, `public/assets/admin/mobile-entity-lists.css`, `OfferShowDataService.php`, `app/Views/offers/show.php` |

Verhalten:
- Checkbox nur im bisherigen Wenzel-Angebotsweg (nicht im Mandanten-Angebotspfad; **seit 09.11.2026 auch im Mandantenpfad**, siehe `angebot-gueltigkeit-widerruf-mandanten.md`) und nur, wenn die Migration vorhanden ist. Sichtbar, wenn das gewählte Unternehmen freigeschaltet ist oder das Angebot den Vorbehalt bereits trägt (ein gespeicherter Vorbehalt bleibt auch nach Abschalten erhalten und kann entfernt werden). Serverseitig kann ein nicht freigeschaltetes Unternehmen den Vorbehalt nicht neu setzen.
- Vorbelegung nur bei neuen Angeboten; bestehende Angebote werden nicht verändert. Andere Speicherwege (z. B. Mail-Angebotsentwurf) ändern den Wert nicht (Formularmarker).
- Kopie/Version übernimmt den Vorbehalt wie die übrigen Angebotsinhalte.
- Einstellung gilt je anbietendem Unternehmen in allen Mandanten; Änderung nur durch Berechtigte der zentralen Mandantenpflege (bestehende Prüfung `TenantRegistry::authorize`, im Schreibvorgang mit Sperre), atomar mit bestehendem Firmendaten-Audit. Alte, vor dem Deployment geöffnete Formulare ohne die neuen Felder ändern die Einstellung nicht.
- Der PDF-Text wird beim Erzeugen aus der aktuellen Unternehmenseinstellung gelesen; bereits archivierte/versendete PDFs bleiben unverändert.
- Performance: Listen laden die Texte mit einer Abfrage nur für gekennzeichnete Angebote; ohne Kennzeichen keine Zusatzabfrage. Schemaprüfung über `DatabaseSchema`.

## Prüfungen (lokal)

- `php tests/offer_validity_revocation_test.php` – Service, Einstellungsvalidierung, Verdrahtung, echte PDF-Ausgabe (mPDF + `pdftotext`): Jahresofferte mit/ohne Kennzeichen, eigener Text, Tagespreisofferte ohne Zeile, Einleitung inline/gruppiert.
- `php tests/offer_validity_revocation_mariadb_test.php` – Migration 489 zweifach auf isolierter MariaDB 10.11, Speichern, Audit, Rollback bei Auditfehler, fremdes Unternehmen, alte Formulare, Rechte (gesperrt/ohne Recht).
- Bestandstests grün: `tenant_company_contacts_mariadb_test`, `offer_lists_shared_table_test`, `offer_form_save_service_test`, `offer_form_data_service_test`, `offer_clone_service_test`, `offer_text_variable_service_test`, `editor_variable_catalog_test`, `offer_intro_layout_pdf_test`, `annual_intro_*`, `offer_intro_native_test`, `offer_show_new_structure_test`, `offer_creation_template_form_test`, `database_schema_request_cache_test`.
- Bekannt rot in der Baseline (auch ohne diese Änderung geprüft bzw. Ursache außerhalb): u. a. `monolith_growth_guard_test` (styles.php/cover.php, Intermodal-Baustein), `global_variables_tenant_catalog_test`, `mail_company_variables_test`, `user_phone_variables_test`, `offer_company_signature_test`, `offer_additional_transit_pdf_test`, `offer_service_pdf_minimum_test`, `offer_service_complete_values_test`, Parität-Tests „Page/font settings“, DB-gebundene Router-Tests.
- Browser (isolierte Webkopie, Wenzel-Weg, 1440/390 px): Einstellung speichern/neu laden, Formular (Checkbox, fluchtende Eingabekanten Desktop, kein Überlauf), Speichern/Neuladen, Firmenwechsel, neue Angebote mit Vorbelegung, Liste und Ansicht mit Zusatz. Nachweise: `_manual/nachweise/angebot-gueltigkeit-widerruf-20261106/`.
- Gemeinsame Muster: `wc-check` (Checkbox), vorhandene Feld-/Kartenstruktur der Firmendaten, `<small>`-Zusatz der Faktenkacheln, gemeinsame Angebotstabelle `list-table.php`.

## Produktivstand (rein lesend geprüft, 06.11.2026 ca. 10:20 Uhr)

- Alle Paketdateien außer `app/Views/offers/form.php` lagen bereits **hashgleich** auf dem Server (Server-mtime 10:05–10:14 Uhr). Sie wurden **nicht vom Agenten** hochgeladen; im selben Zeitraum wurden auch fremde Dateien (z. B. `app/Http/routes.php`) übertragen. Herkunft der Übertragung ungeklärt.
- Die Spalten aus Migration 489 waren produktiv bereits vorhanden (alle Unternehmen aus, kein Angebot gekennzeichnet); ein Eintrag in `schema_migrations` fehlt. Wer sie angelegt hat, ist ungeklärt.
- Server-`form.php` ist ein Zwischenstand: Das Inline-Skript steht vor dem Feld und wirkt dadurch nicht (Ein-/Ausblenden und Vorbelegung beim Firmenwechsel im Browser). Serverseitige Darstellung und Speicherprüfung sind davon nicht betroffen. Korrigierte Fassung im Uploadumfang.
- Produktive Fehlerprotokolle (`storage/`) sind für das Lesewerkzeug gesperrt und wurden nicht geprüft.

## Upload und Aktivierung

1. `app/Views/offers/form.php` hochladen (Liste: `angebot-gueltigkeit-widerruf-upload.json`). Sicherung der Serverfassung: `../WeConnect-Sicherungen/20261106-angebot-gueltigkeit-widerruf/`.
2. Migration 489: produktiv bereits vorhanden; ein erneuter Lauf ist wiederholbar und ändert nichts.
3. Aktivieren: Einstellungen → Firmendaten → Mandant (z. B. WeCombi) → Karte des anbietenden Unternehmens → „Checkbox im Angebot anbieten“ (optional Vorbelegung/Text) → „Firmendaten speichern“.
4. Abnahme: Angebot des Unternehmens öffnen, Haken setzen, speichern, PDF (Jahresofferte) prüfen.

Hinweis: Angebot 894 (Beispiel aus dem Auftrag) gehört zu Wenzel Logistics GmbH, nicht zu WeCombi; WeCombi hatte bei Prüfung keine Angebote. Die Checkbox erscheint dort erst, wenn sie für Wenzel Logistics GmbH eingeschaltet wird.
