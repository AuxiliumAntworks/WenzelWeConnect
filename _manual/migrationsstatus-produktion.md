# Migrationsstatus Produktion – Ist-Prüfung 18.11.2026

Nutzerauftrag 18.11.2026: lesend prüfen, ob alle Migrationen unter `_database/migrations/` produktiv durchgeführt wurden, und das Ergebnis festhalten.

Geprüft wurde ausschließlich lesend: das Produktivschema über `information_schema` und gezielte SELECT-Abfragen auf Daten. Dafür wurde das Prüfwerkzeug `prod-read.py` verwendet. In Produktion wurde nichts geändert und keine Migration ausgeführt.

## Warum nicht über `tools/migrate.php status`

Das produktive Register `schema_migrations` enthält nur **16 Einträge**: 001, 002, 102, 129, 355, 386–392, 394–396 und `tender_workflow_01_schema.sql`. Es ist deshalb **kein Nachweis** des Migrationsstands. `tools/migrate.php status/migrate` bricht in Produktion ab, weil `tender_workflow_01_schema.sql` nicht im Repository liegt. Produktiv Migrationen weiterhin **einzeln** ausführen und nicht `migrate` verwenden.

## Methode

1. **Schemawirkung:** Alle 525 Dateien (Stand der Prüfung; inzwischen 512 und 513 hinzugekommen) wurden der Reihe nach in einer frischen, isolierten lokalen MariaDB 10.11 nachgespielt (`tools/local-test/mariadb.sh`, Socket, keine `.env`).
   - Je Migration wurde festgehalten, welche Tabellen, Spalten (Typ, NULL), Indizes, Fremdschlüssel (Regeln) und CHECK-Klauseln sie erzeugt oder ändert.
   - Gewertet wurde nur, was bis zum Endstand bestehen bleibt. Das wurde mit dem Produktivschema verglichen: 432 Tabellen, 4.726 Spalten, 1.330 Indizes, 376 Fremdschlüssel und die CHECK-Klauseln.
2. **Lokale Fehlerfälle:** 40 Migrationen liefen in der leeren Testdatenbank auf Fehler, meist weil Tabellen fehlen, die zur Laufzeit angelegt werden. Ihre Schemaanteile wurden einzeln direkt in Produktion geprüft.
3. **Datenwirkung:** Bei INSERT…VALUES wurde automatisch per `setting_key`/`code` geprüft: 167 Schlüssel aus 67 Migrationen.
   - UPDATE, DELETE und INSERT…SELECT aus 127 Migrationen wurden einzeln mit Vorher-/Nachher-Abfragen geprüft.
   - Werte, die später über die Oberfläche oder durch spätere Migrationen überschrieben wurden, sind als „nicht eindeutig“ geführt.

Nachweise: `_manual/nachweise/migrationsstatus-20261118/`
- `migrationsstatus.csv`: Status und Beleg je Datei
- `schemaabgleich.txt`: Schemaabweichungen
- Prüfskripte (`replay.php`, `compare.py`, `ins.php`, `datacheck.py`)

## Ergebnis

| Status | Anzahl |
|---|---|
| Angewendet (Wirkung in Produktion belegt) | 475 |
| Nicht eindeutig (Endstand passt oder wurde später überschrieben, Lauf nicht unterscheidbar) | 30 |
| Struktur teilweise (Index/FK fehlt) | 7 |
| Struktur fehlt | 5 |
| Daten teilweise | 4 |
| Daten nicht angewendet | 3 |
| Neu, noch nicht ausgeführt | 1 (511) |

**Nicht alle Migrationen sind vollständig durchgeführt.** Die Abweichungen:

### Schema fehlt (Code verwendet die Spalten, prüft aber vorher per `DatabaseSchema::hasColumn` → Funktion fällt still weg)

| Migration | Fehlend in Produktion | Folge laut Code |
|---|---|---|
| 064_sales_reminder_external_sales | `offers.sales_reminder_due_at`, `sales_reminder_sent_at`, `sales_reminder_last_error`, Index `idx_offers_sales_reminder_due` | `OfferReminderScheduleService` plant keine Kundenbetreuer-Erinnerung. `sales_reminder_days` existiert, aber als `NOT NULL DEFAULT 0` statt NULL. |
| 085_offer_downloaded_at | `offers.downloaded_at` + Index | `OfferPublicDownloadService` speichert keinen Downloadzeitpunkt. |
| 289_newsletter_feedback_customer | `newsletter_deliveries.customer_id`, `customer_linked_at`, `customer_linked_by`, Index, FK | Newsletter-Rückmeldungen lassen sich keinem Kunden zuordnen (`feedbackCustomerSchemaReady`). |
| 303_offer_shippingnet_order_number | `offers.shippingnet_order_number` + Index | Shippingnet-Auftragsnummer wird nicht gespeichert (`OfferOperationalDataService`). |
| 032_wenzel_contact_signature_height | `wenzel_contacts.signature_height_px` | Signaturhöhe greift auf Standard zurück (`isset`-Prüfung). |

### Schema teilweise

| Migration | Abweichung |
|---|---|
| 384_tenant_newsletter_policy | Tabellen aus Zeile 1–50 vorhanden. Der ALTER-Teil ab Zeile 51 fehlt: `tenant_id`-Spalten und Indizes der Newsletter-Tabellen, `dispatch_*` in `newsletter_campaigns`, `activated_by/at` in `tenant_newsletter_binding`, `tenant_owner` sowie `uq_tenant_name`. Die alten Unique-Indizes `uq_newsletter_*_name` bestehen weiter. Der Code (`TenantNewsletterSchema`, `NewsletterTenantScope`) verwendet diese Spalten. |
| 094_wenzel_contact_structure_pdf_flags | Indizes `idx_wenzel_contacts_area`, `idx_wenzel_contacts_role` fehlen (Spalten vorhanden) |
| 135_intermodal_geocode_cache | Index `idx_intermodal_geocode_updated` fehlt |
| 141_lead_soft_delete | Index `idx_leads_deleted_at` fehlt |
| 240_wenzel_contacts_soft_delete | Index `idx_wenzel_contacts_deleted_at` fehlt |
| 241_improvement_suggestion_replies | Beide Fremdschlüssel (`…_sender`, `…_suggestion`) fehlen |
| 259_tender_notes | Index `idx_tender_notes_updater` fehlt |

Bei 094, 135, 240, 241 und 259 legt die Migration die Tabelle mit `CREATE TABLE IF NOT EXISTS` an bzw. ergänzt sie. Ungeklärt ist, ob die Tabellen vorher schon zur Laufzeit angelegt worden waren; dann wären diese Teile übersprungen worden.

### Daten teilweise / nicht angewendet

| Migration | Befund |
|---|---|
| 257_offer_sales_sent_notification_title | **Nicht angewendet.** `offer_sales_sent_notice_subject` = „Angebot versendet: {offer.number} · {customer.name}“, ohne `{offer.title}`. Der Text wurde am 03.10.2026 als Editor-JSON gespeichert, die Body-Anweisung greift daher heute nicht mehr. |
| 046_kal018_settings_center_numbering | **Nicht angewendet** (UPDATE). Die Beschreibung von `offer_number_year` hat noch den Stand aus 006. Rein beschreibender Text. |
| 057_destination_slim_layout | **Nicht angewendet** (Instanzteil). 40 Instanzen von `route.destinations` enthalten weiterhin `has_ramp`/`has_forklift`/`needs_tail_lift`. Kein Code schreibt diese Schlüssel. |
| 071_contact_placeholder_block | **Teilweise.** Gruppe `contact` fehlt in `offer_block_groups`. Keine Migration löscht sie; ob sie über die Oberfläche gelöscht wurde, ist ungeklärt. |
| 204 / 205 payment_terms | **Teilweise.** Instanzen 1869, 1878 und 1880 (angelegt 15.07.2026) stehen noch im Vorher-Zustand. Ohne Wirkung, weil Baustein und Instanzen seit 226/227 deaktiviert sind. |
| 283_newsletter_excel_list_management | **Teilweise.** Spalten vorhanden. Die Fremdschlüssel `fk_newsletter_delivery_recipient` (CASCADE) und `fk_newsletter_campaign_list` (RESTRICT) stehen nicht auf `ON DELETE SET NULL`. Dieser Teil (DROP + ADD derselben FK in einem ALTER) scheiterte auch lokal auf MariaDB 10.11 mit errno 121. |
| 017_offer_letterhead_pdf | Einstellung `offer_letterhead_asset_key` fehlt. Kein Code verwendet sie. |

### Nicht eindeutig (30)

011, 016, 022, 029, 031, 042, 051, 054, 067, 073, 074, 075, 079, 090, 093, 105, 106, 107, 110_booking_contact_editorial_design, 115, 116, 138, 170, 201, 212, 214, 301, 315, 401_repair_ftl_price_list_block_type, 485.

Grund: Die Werte wurden später über die Oberfläche, durch die App oder durch spätere Migrationen geändert, oder die WHERE-Bedingung trifft heute keine Zeile. Belege je Datei stehen in `migrationsstatus.csv`.

Konkrete Restbefunde in dieser Gruppe:
- **201:** Kunde 5690 hat noch `country_code='A'`.
- **138:** 10 Benutzer lassen sich per E-Mail einem Kontakt zuordnen, sind aber ohne `wenzel_contact_id`.
- **401/484:** `block_type=''` bei den Bausteinen 61 und 66. Beim Speichern im Katalog leitet `OfferBlockCategoryService::deriveType()` die Werte `freight`/`content` ab. Diese stehen nicht im ENUM von `offer_blocks.block_type`. Eigener Befund, nicht weiter geprüft.

### Weitere Feststellungen

- **Neu und noch nicht ausgeführt:** 511_budget_help_document (Tabellen `budget_help_documents` und `budget_help_images` fehlen). Das entspricht dem Bereitstellungsstand.
- **Im Changelog als „nicht ausgeführt“ geführt, tatsächlich wirksam:** 507 (0 verwaiste Matrixzellen) und 510 (Test-Budgetplan 1 gelöscht, `budget_plans` leer). Die Changelog-Einträge wurden korrigiert.
- **Doppelte Nummern** (mehrere Dateien je Nummer): 019, 064, 094, 095, 096, 097, 098, 099, 110, 181, 386, 401, 414, 423, 491.
- In den Migrationen werden keine Trigger, Views, Prozeduren oder Events angelegt.

## Offene Entscheidungen

Stand 18.11.2026: Punkte 3 und 4 (außer 257) sowie 032 sind mit Migration 513 bereitgestellt ([migrationsnachholung-513.md](migrationsnachholung-513.md)). Die Punkte 1 (außer 032) und 2 bleiben bewusst ausgeschlossen, weil sie Funktionen aktivieren. 257 entfällt (Nutzerentscheidung 18.11.2026: Mandanten pflegen den Mailtext selbst).


Behebung nur nach Auftrag, als **neue** Migration (ausgeführte Dateien nicht ändern) und mit Sicherung der betroffenen Datensätze:
1. Fehlende Spalten aus 064, 085, 289, 303 und 032 nachziehen. Damit würden stillgelegte Funktionen erstmals aktiv: Erinnerungsplanung, Downloadzeitpunkt, Kundenzuordnung von Newsletter-Rückmeldungen, Shippingnet-Nummer. Die fachliche Wirkung ist vorher zu klären.
2. 384 ALTER-Teil: betrifft die Mandantentrennung der Newsletter-Daten. Klären, ob er aktiviert werden soll.
3. Fehlende Indizes und Fremdschlüssel (094, 135, 141, 240, 241, 259) sowie die FK-Regeln aus 283.
4. Datenreste 257, 046, 057, 201 (Kunde 5690).
5. Registerbereinigung `schema_migrations`, damit `tools/migrate.php status` wieder aussagekräftig ist.
