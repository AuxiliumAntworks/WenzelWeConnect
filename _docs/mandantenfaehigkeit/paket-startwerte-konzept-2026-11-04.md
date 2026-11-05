# Paket „Startwerte neuer Mandanten“ – Konzept (04.11.2026)

Grundlage: Nutzerentscheidungen C13/C14 (`paket-c-angebote-konzept-2026-11-03.md`). Reihenfolge: Startwerte vor C-II (Nutzerentscheidung 04.11.2026, `wenzel-umstellung-bestandsaufnahme-2026-11-04.md`).

## Ziel

Ein neuer Mandant startet mit einer einmaligen, eigenen Kopie der Wenzel-Grunddaten und -Einstellungen und pflegt sie danach unabhängig. Einstellungen und Grundeinstellungen sind mandantengetrennt; was heute global ist, bleibt global (C14.1).

## Bestand (lesend, 04.11.2026)

- `TenantSetupTemplates` (Migration 347): versionierte Einrichtungsvorlagen mit Kundenstandards, Design und Menü, angewendet in der Anlagetransaktion eines neuen Mandanten; überschreibt nie einen bestehenden Mandanten.
- Angebotsvorlagen `offer_templates` (Texte Einleitung/Fuß/Bedingungen plus PDF-Layoutwerte je Vorlage) und Textvorlagen `offer_text_templates` (an gemeinsame Bausteine gebunden): mandanteneigene Ressourcen über `tenant_offer_resources` (`template`, `text_template`). Briefpapier je Vorlage in `offer_template_letterheads` (nicht kopieren, C14.2).
- PDF-Einstellungen: für Wenzel global in `offer_settings` (`TenantOfferPdfSettings`, ausdrücklich „never inherited by another tenant“), für weitere Mandanten im Mandantendesign (`tenant_design_profiles`). Global Mind hat live ein Designprofil.
- Lagerlogistik: `tenant_warehouse_catalogs` je Mandant; Wenzel hat live einen Katalog (inkl. Lagerstandorte).
- Leistungen, Laufzeiten, Bausteine, Bausteinvorlagen, Strukturregeln, Zonenmodelle: gemeinsam (keine Kopie, C14.3/C14.5). Tarifsätze: keine Kopie, nur lesend per Freigabe (C14.6).
- KV-Einleitung: für Wenzel noch nicht mandantenbezogen gespeichert (`TenantCooperationIntroSettings` wirft für Wenzel eine Ausnahme).

## Entscheidungen (Nutzer, 04.11.2026)

- **S1 – Auslöser:** Neue Mandanten erhalten die Kopie automatisch bei der Anlage. Für bestehende Mandanten (Global Mind, WeCombi) gibt es auf „Mandantenfreigaben“ die Aktion „Startwerte von Wenzel übernehmen“ (Sysadmin, Begründung, Protokoll). Vorhandene eigene Einträge werden nie überschrieben, nur Fehlendes ergänzt.
- **S2 – Texte mit Wenzel-Nennung:** unverändert kopieren; die Übernahme zeigt eine Prüfliste aller kopierten Texte mit Wenzel-Nennung zur Anpassung durch den Mandanten. Keine automatische Textersetzung.
- **S3 – Lagerlogistik:** Modularten, Einheiten, Lagerarten und Leistungen kopieren; Wenzels eigene und externe Lagerstandorte nicht.
- **S4 – PDF-Design:** Wenzels PDF-Werte (Ränder, Schriften, Fußzeilenvorlage, Linien, Matrixabstände; ohne Logo/Briefpapier) nur dort ergänzen, wo im Mandantendesign noch kein Wert gesetzt ist.

- **S5 – Weitere Bereiche:** Mailvorlagen (Betreff/Text der Angebots-, Freigabe-, Erinnerungs- und Hinweismails; ohne Absender/Postfächer) und die KV-Einleitung werden ebenfalls kopiert. Voraussetzung für die KV-Einleitung: Wenzels Einleitung wird dabei erstmals mandantenbezogen gespeichert. Wenzel-Nennungen kommen auf die Prüfliste (S2).

- **S6 – Verhältnis zum Grundwert (Design, Mailvorlagen):** Beide Bereiche vererben heute einen gemeinsamen, neutralen „Grundwert“ (`tenant_design_profiles` scope 0, `tenant_mail_templates` tenant 0), solange der Mandant keinen eigenen Wert hat; Wenzel liest bisher die globalen `offer_settings`. Entscheidung: Wenzels Werte werden als eigene Werte des Mandanten gespeichert, nur bei Feldern ohne eigenen Mandantenwert. Der Grundwert bleibt unverändert und gilt nur noch für Felder, die Wenzel nicht gesetzt hat.

## Live-Stand der Speicher (lesend, `prod-probe20`, 04.11.2026)

| Bereich | Live | Quelle der Startwerte |
| --- | --- | --- |
| Mailvorlagen | Bindung aktiv (Bestandsmandant Wenzel); Grundwert 77 Werte, Wenzel 77 eigene; Global Mind/WeCombi ohne eigene (erben Grundwert) | Wenzels eigener Satz; Empfänger-/Absenderadressen ausgenommen |
| Designparameter | Grundwert 193, Wenzel 192 (Import erfolgt), Global Mind 39 eigene (Revision 10), WeCombi 22; `TENANT_DESIGN_PARAMETERS` nicht gesetzt | Wenzels Parameterprofil ohne Medien (Logos, Briefpapier) |
| KV-Einleitung | für keinen Mandanten gespeichert | zuerst Wenzels globalen Text bei Wenzel ablegen (S5) |
| Lagerlogistik | nur Wenzel (inkl. Standorte und externe Standorte) | ohne `locations_json`/`external_locations_json` (S3) |
| Angebotsvorlagen | 3 (Wenzel), 1 Briefpapierzuordnung, keine Wenzel-Nennung | Kopie ohne Briefpapier |
| Textvorlagen | 6 (Wenzel), 1 mit Wenzel-Nennung | Kopie; Prüfliste (S2) |

- **S7 – Oberfläche (Nutzerfreigabe 04.11.2026):** Auf „Mandantenfreigaben“ bei weiteren Mandanten (nicht bei Wenzel) ein neuer Abschnitt „Startwerte von Wenzel“ zwischen „Grundausstattung“ und „Fachbereiche“ im vorhandenen Muster (`wc-section`, `wc-table--responsive`, zentrale Badges): Tabelle Bestandteil/Stand, sekundäre Aktion „Startwerte übernehmen“, Bestätigung über den bestehenden Bestätigungsabschnitt mit Pflichtbegründung und Protokoll. Darunter die Prüfliste „Bitte prüfen: Texte mit „Wenzel““ (Bereich, Eintrag, Aktion „Bearbeiten“), live aus den eigenen Texten des Mandanten ermittelt; sie verschwindet, sobald kein Text mehr „Wenzel“ nennt. Nach der Übernahme zeigen die Mandanteneinstellungen für kopierte Felder „Eigene Werte“ (Designregel „Grundwerte und Vererbung“).

- **S8 – Feldlisten (Nutzerentscheidung 04.11.2026):**
  - **Designparameter:** nur die Gruppe Angebots-PDF (29 Felder): `pdf_line_01/02_color/_width_mm`, `pdf_margin_*_mm`, `pdf_font_family`, `pdf_font_size_base/_heading/_footer/_description/_offer_terms`, `pdf_engine`, `pdf_footer_enabled`, `pdf_footer_left_template`, `pdf_footer_accent_color`, `pdf_footer_dark_color`, `pdf_list_icon_size_mm`, `pdf_terms_list_icon_size_mm`, `pdf_freight_matrix_row_padding_mm`, `pdf_freight_matrix_large_row_padding_mm`, `pdf_freight_matrix_row_spacing_tiers`, `pdf_customer_logo_max_width_mm/_height_mm`, `pdf_destination_pickup_icon`, `pdf_destination_delivery_icon`, `pdf_toc_enabled`. Nicht: Kundendokumente, Oberfläche, Kundenportal-Fuß, alle Medien (`asset:*`). Abgeleitet aus C14.2 (Briefpapier): `pdf_use_letterhead` wird nicht kopiert.
  - **Mailvorlagen:** alle 81 Katalogfelder außer den 3 internen Empfängeradressen `public_request_request_internal_to`, `public_request_order_internal_to`, `public_request_document_order_internal_to` (bereits heute von der Vererbung ausgenommen).
  - **Lagerlogistik:** `services_json`, `module_types_text`, `unit_options_text`, `storage_types_text`; `locations_json` und `external_locations_json` leer (`[]`).
  - **Angebotsvorlagen:** alle Felder von `offer_templates` außer Briefpapierzuordnung (`offer_template_letterheads`); neue Ressource im Eigentum des Mandanten.
  - **Textvorlagen:** alle Felder von `offer_text_templates`; neue Ressource im Eigentum des Mandanten.
  - **KV-Einleitung:** Text aus Wenzels globalem Wert `cooperation_intro_template`; zuerst bei Wenzel mandantenbezogen ablegen, dann kopieren.
  - **Quelle für Design und Mail:** Wenzels eigene Profile (`tenant_design_parameter_profiles` tenant 1, `tenant_mail_templates` tenant 1).

- **S9 – Jahres- und Tagespreisofferte (Nutzerentscheidung 04.11.2026):** Beide sind systemweit einmalige PDF-Vorlagen (eindeutiger Schlüssel `pdf_layout_key` annual/daily, `uq_offer_pdf_layout_key`, Migration 414; `OfferCreationTemplateCatalog` setzt genau zwei voraus). Sie werden weiteren Mandanten freigegeben (gemeinsame Nutzung), nicht kopiert; „Standardangebot“ wird kopiert. Briefpapier je Vorlage bleibt mandantenbezogen (`offer_template_letterheads.tenant_id`), Wenzels Briefpapier erscheint also nicht beim Mandanten. Ein echtes Kopieren beider Vorlagen wäre ein eigenes Paket (Umbau der Eindeutigkeit, Anlagekatalog, PDF-Logik, Tagespreis-Mail).

## Umsetzung (04.11.2026, Arbeitskopie `wc-startwerte`)

- Neu: `App\Tenancy\TenantStartValues` (Zustand, Übernahme, Anlagekopie, Prüfliste), Migration `482_tenant_start_values.sql` (Zuordnungstabelle `tenant_start_value_copies`, Protokollwerte Bereich `startvalues`, Aktion `start` – die Spalte `action` hat 10 Zeichen).
- Geändert: `TenantAreaReleases::load` (Zustand Startwerte), `TenantAreaReleaseController` (Bestätigung/Übernahme), `app/Views/tenancy/area-releases.php` (Abschnitt, Bestätigungstext, Protokollbezeichnung), `TenantRegistry::save` (Kopie in der Anlagetransaktion), `TenantCooperationIntroSettings` (Übernahme innerhalb der Transaktion).
- Abgeleitet: Fehlt Migration 482 (Zeitfenster zwischen Upload und Migration), blockiert das die Mandantenanlage nicht; das Anlageprotokoll vermerkt „Startwerte übersprungen“, die Übernahme wird über „Mandantenfreigaben“ nachgeholt.
- Gefunden und behoben: Einfüge-IDs unter `AuditedPDO` über `lastInsertIdForTable()` (sonst ID der Protokollzeile).

## Stand

- Regressionsvergleich 861/861 gleich wie Ausgangsstand; Ablauftest und Anlagetest grün. Im Projektordner bereitgestellt (04.11.2026), nicht hochgeladen. Uploadliste `_manual/startwerte-mandanten-upload.json`.

## Befund und Entscheidung 05.11.2026

- Nach der Übernahme für Global Mind erschienen dessen Vorlagenkopien bei Wenzel doppelt: Wenzels bisheriger Weg las `offer_text_templates`/`offer_templates` ohne Mandantenfilter. Kopien nach Nutzerfreigabe entfernt (Sicherung `WeConnect-Sicherungen/20261104-startwerte/`).
- **S10 (Nutzerentscheidung 05.11.2026):** Eigene Kopien von Angebotsvorlagen und Textvorlagen folgen mit C-II zusammen mit ihrer mandantenbezogenen Pflege (`TenantStartValues::OWN_TEMPLATE_COPIES = false`). Bis dahin nur Freigabe Jahres-/Tagespreisofferte. Wenzels Weg blendet Vorlagen anderer Mandanten aus (`LegacyOfferResourceFilter`).
- Offen für C-II: mandantenbezogene Pflege der Mustertexte und Angebotsvorlagen; automatische Einleitung im Mandantenmodus aus den eigenen Textvorlagen; danach Schalter einschalten und Übernahme nachholen.
