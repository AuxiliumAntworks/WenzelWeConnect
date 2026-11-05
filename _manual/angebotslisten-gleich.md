# Angebotslisten inhaltlich gleich (04.11.2026)

## Auftrag

Nutzerauftrag 04.11.2026: Im Kunden-Tab „Angebote & Ausschreibungen“ (z. B. `/system/customers/show?id=213#customer-tab-offers`) auch die Disponenten darstellen. Global: Die Angebotsliste `/system/offers` und die Liste im Unternehmensbereich sind inhaltlich gleich, nur der Kundenname entfällt im Unternehmensbereich. Änderungen an einer Liste werden mit der anderen abgestimmt (Regel in `AGENTS.md`, „Globale Gleichheit der Angebotslisten“).

## Entscheidungen des Nutzers (04.11.2026)

- Gemeinsamer Tabellenbaustein für beide Listen, und zwar für den Wenzel- und den Mandantenpfad. Die Filterleiste und die Begrenzung auf 100 Einträge im Kunden-Tab bleiben unverändert.
- Spalte „Anbietende Firma“, Versionskennzeichnung und Papierkorb-Button gibt es in keiner der beiden Listen. Damit gelten die früheren Festlegungen der zentralen Liste.
- Mobil: Das Kartenlayout wird zentral angepasst. In schmalen Karten (Innenbreite ≤ 300 px) stehen „Vom“ und „Bis“ untereinander.

## Umsetzung

- `app/Views/offers/list-table.php` (neu): gemeinsame Tabelle mit Mobilkarte, aus `offers/index.php` herausgelöst. `showCustomer=false` blendet den Kundennamen aus.
- `app/Services/OfferListRowService.php` (neu): gemeinsame Zeilenaufbereitung mit Kundenbetreuer/Disponent (eine Abfrage), Freigabe-/Downloadstatus und Umsatzpotenzial nach Recht.
- `app/Views/offers/list-table-assets.php` (neu): bindet `mobile-entity-lists.css` auf der Kundenseite ein, die Version kommt aus dem Dateiinhalt.
- `offers/index.php`, `customers/show.php`, `customers/tenant-offers.php`: verwenden jetzt den Baustein.
- `CustomerDetailSections.php` und `TenantCustomerOffers.php`: laden dieselben Zeilendaten wie die zentrale Liste (Kundennummer, Inhaber, Tagespreis-Disponent).
- `mobile-entity-lists.css`: Container-Abfrage `wc-offer-card`.

Sichtbare Änderungen im Kunden-Tab: neue Spalten KB und D, „Projekt / Angebot“ statt der getrennten Spalten Titel/Projekt, Aktionen wie in der zentralen Liste (Öffnen, PDF, Bearbeiten, im Mandantenmodus nur Öffnen) und Mobilkarten. Entfallen sind „Anbietende Firma“, die Versionskennzeichnung und der Papierkorb-Button. Die zentrale Liste rendert bis auf die zusätzlichen Zeilenattribute `data-status`/`data-company` byteidentisch zum bisherigen Stand.

## Prüfungen (lokal)

- Byte-Vergleich der alten und neuen Tabellenlogik der zentralen Liste: identisch für Wenzel/Mandant, mit/ohne Umsatzpotenzial, Freigabefilter und leere Liste.
- Neu: `tests/offer_lists_shared_table_test.php`. Angepasst: `offer_list_contacts_test`, `offer_index_company_column_test`, `offer_owner_initials_test`, `mobile_offer_customer_lists_test`.
- Grün: `tenant_customer_offers_mariadb_test`, `tenant_offer_scope_mariadb_test`, `offer_companies_test`, `customer_tenders_panel_test`, Klassenimport- und PHP-Richtlinienprüfung.
- Unverändert rot wie in der Baseline: `mobile_offer_customer_lists_test` (`date('d.m.y'`), `monolith_growth_guard_test` (PDF-Styles). Nicht lauffähig ohne lokale DB-Verbindung: `router_declarative_permissions_test`, `tenant_route_policy_test` (Routen unverändert).
- Browser (lokale Webkopie, synthetische KB-/Disponentenzuordnungen, danach entfernt): Wenzel- und Mandantenpfad bei 1440 px und 390 px. Spaltenköpfe gleich, Disponenten und KB sichtbar, kein Kundenname im Kunden-Tab, Livesuche/Leermeldung funktionieren, keine horizontale Überbreite. Mobile Datumsüberlappung gemessen und behoben (390/360/320 px). Nachweise in `_manual/nachweise/angebotslisten-gleich-20261104/`.

## Upload

Reihenfolge und Hashes: `_manual/angebotslisten-gleich-upload.json`. Keine Migration, keine `.env`-Änderung. Sicherung: `../WeConnect-Sicherungen/20261104-angebotslisten-gleich/`.

## Offen

- Produktive Sichtprüfung nach dem Upload (Kunde 213, Desktop/Mobil, normales Neuladen; die CSS-Version wechselt über den Inhalts-Hash).
- Bereits vorher vorhanden, nicht Teil dieses Auftrags: Das Badge „Livesuche“ beim Firmenfilter des Kunden-Tabs bricht mobil um („Livesuch e“). Mit und ohne neues Stylesheet gemessen identisch.
- Die Sortierung bleibt je Liste wie bisher: zentrale Liste nach Anlagedatum, Kunden-Tab nach letzter Änderung bzw. im Mandantenmodus nach ID.
