# Angebotslisten: PDF-Icon links vom Status (12.11.2026)

Nutzerauftrag 12.11.2026: „Icon PDF links vom Status“. Nutzerentscheidung auf Rückfrage: beide Angebotslisten (`/system/offers` und Unternehmensbereich, gemeinsamer Baustein `app/Views/offers/list-table.php`), nur Desktop; PDF-Icon **verschieben** (nicht doppelt).

## Umsetzung

- Spalte „Status / Aktion“ (Desktop ab 761 px): Die PDF-Schaltfläche steht links neben dem Status-Badge, vertikal mittig. Die Aktionszeile darunter enthält nur noch Freigabe (falls vorhanden), Öffnen und Bearbeiten.
- Linkziel, Zielfenster, Tooltip/`aria-label` und Schaltflächenstil der PDF-Aktion unverändert. Mandantenpfad unverändert (dort gibt es weiterhin keine PDF-Aktion in der Liste).
- Mobil unverändert: Die Aktionszelle ist in der mobilen Karte ausgeblendet; das PDF-Icon bleibt neben der Überschrift.
- CSS: `.w-offer-list-status-row` in `public/assets/admin/mobile-entity-lists.css` (Version über Dateistand).

## Prüfung (lokal)

- Grün: `offer_list_compact_browser_test` (angepasst: Aktionszeile 2/3 Schaltflächen, PDF links vom Status und über der Aktionszeile bei 1440/1024/768 px, Mobil ohne Aktionszelle), `offer_list_row_link_browser_test` (angepasst: PDF nicht in der Aktionszeile, öffnet Popup ohne Zeilennavigation), `offer_download_tooltip_browser_test`, `offer_lists_shared_table_test`, `offer_index_company_column_test`, `offer_list_contacts_test`, `offer_owner_initials_test`, `offer_validity_revocation_test`.
- Rot, im Ausgangsstand (isolierte Kopie) ebenso rot: `mobile_offer_customer_lists_test` (`date('d.m.y'`), `offer_list_filters_browser_test` (Papierkorb), `offer_pane_browser_test` (zwei Actionbars).
- Screenshots: `_manual/nachweise/angebotsliste-pdf-links-status-20261112/` (ohne/mit Freigabe-Badge).
- Nicht durchgeführt: Prüfung im Zielsystem nach Upload.

## Upload

`angebotsliste-pdf-links-status-upload.json` (2 Dateien, keine Migration). Sicherung: `../WeConnect-Sicherungen/20261112-angebotsliste-pdf-links-status/`.
