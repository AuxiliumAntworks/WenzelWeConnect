# Datenbankstruktur

Stand: 2026-06-30 09:33:15

Quelle: Remote-Datenbank aus `.env` (`DB_*_REMOTE`).
Zugangsdaten werden in dieser Dokumentation bewusst nicht ausgegeben.

## Ueberblick

- Datenbank: `wenzel_db`
- Tabellen: 129
- Spalten: 1790
- Index-Spalteneintraege: 601
- Fremdschluessel-Spalteneintraege: 56

## Tabellenuebersicht

| Tabelle | Engine | Collation | Zeilen ca. | Daten | Indexe | Kommentar |
| --- | --- | --- | ---: | ---: | ---: | --- |
| `audit_logs` | InnoDB | utf8mb4_unicode_ci | 1.716.644 | 187.75 MB | 156.45 MB |  |
| `branding_assets` | InnoDB | utf8mb4_unicode_ci | 9 | 0.02 MB | 0.02 MB |  |
| `change_logs` | InnoDB | utf8mb4_unicode_ci | 208.701 | 2639.00 MB | 35.12 MB |  |
| `company_import_files` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.05 MB |  |
| `company_import_rows` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.09 MB |  |
| `customers` | InnoDB | utf8mb4_unicode_ci | 223 | 0.08 MB | 0.14 MB |  |
| `customer_addresses` | InnoDB | utf8mb4_unicode_ci | 39 | 0.02 MB | 0.06 MB |  |
| `customer_contacts` | InnoDB | utf8mb4_unicode_ci | 106 | 0.05 MB | 0.05 MB |  |
| `customer_external_ids` | InnoDB | utf8mb4_unicode_ci | 139 | 0.02 MB | 0.06 MB |  |
| `customer_portal_users` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.06 MB |  |
| `customer_request_access_tokens` | InnoDB | utf8mb4_unicode_ci | 3 | 0.02 MB | 0.05 MB |  |
| `customer_routes` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.08 MB |  |
| `customer_system_numbers` | InnoDB | utf8mb4_unicode_ci | 27 | 0.02 MB | 0.05 MB |  |
| `customer_vat_checks` | InnoDB | utf8mb4_general_ci | 767 | 1.52 MB | 0.08 MB |  |
| `dashboard_fuel_price_cache` | InnoDB | utf8mb4_unicode_ci | 4 | 0.02 MB | 0.02 MB |  |
| `design_settings` | InnoDB | utf8mb4_unicode_ci | 29 | 0.02 MB | 0.02 MB |  |
| `external_systems` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.02 MB |  |
| `freight_countries` | InnoDB | utf8mb4_unicode_ci | 193 | 0.02 MB | 0.02 MB |  |
| `freight_country_regions` | InnoDB | utf8mb4_unicode_ci | 1.125 | 0.09 MB | 0.11 MB |  |
| `freight_country_zones` | InnoDB | utf8mb4_unicode_ci | 14 | 0.02 MB | 0.05 MB |  |
| `freight_country_zone_plz_ranges` | InnoDB | utf8mb4_unicode_ci | 22 | 0.02 MB | 0.05 MB |  |
| `freight_pallet_types` | InnoDB | utf8mb4_unicode_ci | 6 | 0.02 MB | 0.02 MB |  |
| `freight_tariff_deleted_zones` | InnoDB | utf8mb4_unicode_ci | 8 | 0.02 MB | 0.05 MB |  |
| `freight_tariff_prices` | InnoDB | utf8mb4_unicode_ci | 253 | 0.02 MB | 0.05 MB |  |
| `freight_tariff_price_rows` | InnoDB | utf8mb4_unicode_ci | 61 | 0.02 MB | 0.02 MB |  |
| `freight_tariff_sets` | InnoDB | utf8mb4_unicode_ci | 7 | 0.02 MB | 0.05 MB |  |
| `freight_tariff_zones` | InnoDB | utf8mb4_unicode_ci | 30 | 0.02 MB | 0.03 MB |  |
| `freight_tariff_zone_plz_ranges` | InnoDB | utf8mb4_unicode_ci | 2.343 | 0.17 MB | 0.11 MB |  |
| `freight_weight_classes` | InnoDB | utf8mb4_unicode_ci | 4 | 0.02 MB | 0.02 MB |  |
| `freight_zone_import_definitions` | InnoDB | utf8mb4_unicode_ci | 3 | 0.02 MB | 0.03 MB |  |
| `freight_zone_models` | InnoDB | utf8mb4_unicode_ci | 8 | 0.02 MB | 0.03 MB |  |
| `freight_zone_model_imports` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.03 MB |  |
| `freight_zone_model_plz_ranges` | InnoDB | utf8mb4_unicode_ci | 153 | 0.02 MB | 0.03 MB |  |
| `freight_zone_model_zones` | InnoDB | utf8mb4_unicode_ci | 41 | 0.02 MB | 0.03 MB |  |
| `global_text_variables` | InnoDB | utf8mb4_unicode_ci | 3 | 0.02 MB | 0.05 MB |  |
| `leads` | InnoDB | utf8mb4_unicode_ci | 64 | 0.08 MB | 0.12 MB |  |
| `lead_attendees` | InnoDB | utf8mb4_unicode_ci | 9 | 0.02 MB | 0.05 MB |  |
| `lead_calendar_subscriptions` | InnoDB | utf8mb4_unicode_ci | 3 | 0.02 MB | 0.03 MB |  |
| `lead_calendar_sync_runs` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.02 MB |  |
| `lead_calendar_sync_states` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.02 MB |  |
| `lead_documents` | InnoDB | utf8mb4_unicode_ci | 3 | 0.02 MB | 0.02 MB |  |
| `lead_email_imports` | InnoDB | utf8mb4_unicode_ci | 5 | 0.30 MB | 0.05 MB |  |
| `lead_entries` | InnoDB | utf8mb4_unicode_ci | 48 | 0.02 MB | 0.03 MB |  |
| `lead_entry_comments` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.05 MB |  |
| `lead_follow_up_outlook_events` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.06 MB |  |
| `lead_mail_log` | InnoDB | utf8mb4_unicode_ci | 20 | 0.05 MB | 0.02 MB |  |
| `lead_outlook_inbox` | InnoDB | utf8mb4_unicode_ci | 15 | 0.02 MB | 0.05 MB |  |
| `lead_statuses` | InnoDB | utf8mb4_unicode_ci | 6 | 0.02 MB | 0.02 MB |  |
| `lead_types` | InnoDB | utf8mb4_unicode_ci | 6 | 0.02 MB | 0.02 MB |  |
| `monthly_vat_check_rows` | InnoDB | utf8mb4_unicode_ci | 491 | 1.52 MB | 0.08 MB |  |
| `monthly_vat_check_runs` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.03 MB |  |
| `offers` | InnoDB | utf8mb4_unicode_ci | 43 | 0.05 MB | 0.19 MB |  |
| `offer_approval_log` | InnoDB | utf8mb4_unicode_ci | 48 | 0.02 MB | 0.03 MB |  |
| `offer_blocks` | InnoDB | utf8mb4_unicode_ci | 44 | 0.09 MB | 0.08 MB |  |
| `offer_block_categories` | InnoDB | utf8mb4_unicode_ci | 12 | 0.02 MB | 0.02 MB |  |
| `offer_block_groups` | InnoDB | utf8mb4_unicode_ci | 19 | 0.02 MB | 0.02 MB |  |
| `offer_block_instances` | InnoDB | utf8mb4_unicode_ci | 839 | 3.52 MB | 0.08 MB |  |
| `offer_block_sectors` | InnoDB | utf8mb4_unicode_ci | 6 | 0.02 MB | 0.00 MB |  |
| `offer_block_sector_map` | InnoDB | utf8mb4_unicode_ci | 51 | 0.02 MB | 0.05 MB |  |
| `offer_block_template_items` | InnoDB | utf8mb4_unicode_ci | 52 | 0.02 MB | 0.05 MB |  |
| `offer_block_template_sets` | InnoDB | utf8mb4_unicode_ci | 4 | 0.02 MB | 0.05 MB |  |
| `offer_contact_assignments` | InnoDB | utf8mb4_unicode_ci | 60 | 0.02 MB | 0.03 MB |  |
| `offer_customer_actions` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.03 MB |  |
| `offer_documents` | InnoDB | utf8mb4_unicode_ci | 8 | 0.03 MB | 0.03 MB |  |
| `offer_freight_matrices` | InnoDB | utf8mb4_unicode_ci | 7 | 0.02 MB | 0.05 MB |  |
| `offer_freight_matrix_cells` | InnoDB | utf8mb4_unicode_ci | 356 | 0.06 MB | 0.06 MB |  |
| `offer_freight_matrix_rows` | InnoDB | utf8mb4_unicode_ci | 79 | 0.02 MB | 0.03 MB |  |
| `offer_freight_price_adjustments` | InnoDB | utf8mb4_unicode_ci | 0 | 0.03 MB | 0.03 MB |  |
| `offer_freight_tariff_lines` | InnoDB | utf8mb4_unicode_ci | 803 | 0.22 MB | 0.08 MB |  |
| `offer_fuel_surcharge_table` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.03 MB |  |
| `offer_intermodal_geocode_cache` | InnoDB | utf8mb4_unicode_ci | 3 | 0.02 MB | 0.00 MB |  |
| `offer_intermodal_place_search_cache` | InnoDB | utf8mb4_unicode_ci | 3 | 0.02 MB | 0.00 MB |  |
| `offer_intermodal_terminals` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.05 MB |  |
| `offer_items` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.03 MB |  |
| `offer_locations` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.02 MB |  |
| `offer_mail_log` | InnoDB | utf8mb4_unicode_ci | 356 | 0.23 MB | 0.03 MB |  |
| `offer_notes` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.05 MB |  |
| `offer_rejection_reasons` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.02 MB |  |
| `offer_sections` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.02 MB |  |
| `offer_service_options` | InnoDB | utf8mb4_unicode_ci | 21 | 0.02 MB | 0.03 MB |  |
| `offer_settings` | InnoDB | utf8mb4_unicode_ci | 166 | 0.06 MB | 0.02 MB |  |
| `offer_statuses` | InnoDB | utf8mb4_unicode_ci | 12 | 0.02 MB | 0.02 MB |  |
| `offer_structure_rules` | InnoDB | utf8mb4_general_ci | 22 | 0.02 MB | 0.02 MB |  |
| `offer_surcharge_types` | InnoDB | utf8mb4_unicode_ci | 10 | 0.02 MB | 0.02 MB |  |
| `offer_svs_insurance_scale` | InnoDB | utf8mb4_unicode_ci | 3 | 0.02 MB | 0.00 MB |  |
| `offer_templates` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.03 MB |  |
| `offer_text_templates` | InnoDB | utf8mb4_unicode_ci | 4 | 0.02 MB | 0.05 MB |  |
| `permissions` | InnoDB | utf8mb4_unicode_ci | 29 | 0.02 MB | 0.02 MB |  |
| `price_adjustment_runs` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.03 MB |  |
| `price_adjustment_run_items` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.02 MB |  |
| `public_lead_requests` | InnoDB | utf8mb4_unicode_ci | 1 | 0.03 MB | 0.09 MB |  |
| `public_lead_request_files` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.03 MB |  |
| `revenue_facts` | InnoDB | utf8mb4_unicode_ci | 45.081 | 41.58 MB | 29.56 MB |  |
| `revenue_import_errors` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.02 MB |  |
| `revenue_import_files` | InnoDB | utf8mb4_unicode_ci | 3 | 0.02 MB | 0.05 MB |  |
| `revenue_import_profiles` | InnoDB | utf8mb4_unicode_ci | 3 | 0.02 MB | 0.03 MB |  |
| `roles` | InnoDB | utf8mb4_unicode_ci | 5 | 0.02 MB | 0.02 MB |  |
| `role_permissions` | InnoDB | utf8mb4_unicode_ci | 77 | 0.02 MB | 0.00 MB |  |
| `route_distance_cache` | InnoDB | utf8mb4_unicode_ci | 4 | 0.02 MB | 0.02 MB |  |
| `route_distance_geocode_cache` | InnoDB | utf8mb4_unicode_ci | 6 | 0.02 MB | 0.02 MB |  |
| `shippingnet_company_import_files` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.03 MB |  |
| `shippingnet_company_import_rows` | InnoDB | utf8mb4_unicode_ci | 358 | 0.22 MB | 0.05 MB |  |
| `shippingnet_orgunit_state` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.09 MB |  |
| `spot_price_requests` | InnoDB | utf8mb4_unicode_ci | 6 | 0.03 MB | 0.08 MB |  |
| `spot_price_request_dispatchers` | InnoDB | utf8mb4_unicode_ci | 12 | 0.02 MB | 0.03 MB |  |
| `system_snapshots` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.05 MB |  |
| `tenders` | InnoDB | utf8mb4_unicode_ci | 1 | 0.02 MB | 0.06 MB |  |
| `tender_activity_log` | InnoDB | utf8mb4_unicode_ci | 14 | 0.02 MB | 0.02 MB |  |
| `tender_documents` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.02 MB |  |
| `tender_general_reminders` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.03 MB |  |
| `tender_mail_log` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.03 MB |  |
| `tender_price_requests` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.05 MB |  |
| `tender_price_request_documents` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.02 MB |  |
| `tender_price_request_messages` | InnoDB | utf8mb4_unicode_ci | 1 | 0.02 MB | 0.03 MB |  |
| `tender_price_request_message_attachments` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.05 MB |  |
| `tender_reminders` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.02 MB |  |
| `trusted_networks` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.02 MB |  |
| `users` | InnoDB | utf8mb4_unicode_ci | 11 | 0.03 MB | 0.06 MB |  |
| `user_invitation_tokens` | InnoDB | utf8mb4_unicode_ci | 5 | 0.02 MB | 0.05 MB |  |
| `user_m365_calendar_connections` | InnoDB | utf8mb4_unicode_ci | 3 | 0.05 MB | 0.02 MB |  |
| `user_m365_connections` | InnoDB | utf8mb4_unicode_ci | 2 | 0.02 MB | 0.03 MB |  |
| `user_m365_mailboxes` | InnoDB | utf8mb4_unicode_ci | 4 | 0.03 MB | 0.03 MB |  |
| `user_m365_mail_preferences` | InnoDB | utf8mb4_unicode_ci | 2 | 0.03 MB | 0.00 MB |  |
| `user_preferences` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.02 MB |  |
| `user_roles` | InnoDB | utf8mb4_unicode_ci | 19 | 0.02 MB | 0.00 MB |  |
| `user_webauthn_credentials` | InnoDB | utf8mb4_unicode_ci | 0 | 0.02 MB | 0.05 MB |  |
| `wenzel_contacts` | InnoDB | utf8mb4_unicode_ci | 13 | 0.02 MB | 0.02 MB |  |
| `wenzel_contact_areas` | InnoDB | utf8mb4_unicode_ci | 8 | 0.02 MB | 0.02 MB |  |
| `wenzel_contact_departments` | InnoDB | utf8mb4_unicode_ci | 6 | 0.02 MB | 0.00 MB |  |
| `wenzel_contact_roles` | InnoDB | utf8mb4_unicode_ci | 8 | 0.02 MB | 0.02 MB |  |

## Tabellen im Detail

### `audit_logs`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `user_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `event_type` | `varchar(100)` | NO |  | MUL |  |  |
| `entity_type` | `varchar(100)` | YES | `NULL` | MUL |  |  |
| `entity_id` | `varchar(100)` | YES | `NULL` |  |  |  |
| `ip_address` | `varchar(45)` | YES | `NULL` |  |  |  |
| `user_agent` | `text` | YES | `NULL` |  |  |  |
| `old_data` | `longtext` | YES | `NULL` |  |  |  |
| `new_data` | `longtext` | YES | `NULL` |  |  |  |
| `message` | `text` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  | MUL |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_audit_created` | nein | BTREE | `created_at` |
| `idx_audit_entity` | nein | BTREE | `entity_type`, `entity_id` |
| `idx_audit_event` | nein | BTREE | `event_type` |
| `idx_audit_user` | nein | BTREE | `user_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `branding_assets`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `asset_key` | `varchar(100)` | NO |  | UNI |  |  |
| `asset_type` | `enum('logo','icon','bullet','background','letterhead','style_element')` | NO |  |  |  |  |
| `name` | `varchar(150)` | NO |  |  |  |  |
| `file_path` | `varchar(255)` | NO |  |  |  |  |
| `mime_type` | `varchar(100)` | YES | `NULL` |  |  |  |
| `is_svg` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `asset_key` | ja | BTREE | `asset_key` |
| `PRIMARY` | ja | BTREE | `id` |

### `change_logs`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `user_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `event_type` | `varchar(120)` | NO | `'change.updated'` |  |  |  |
| `entity_type` | `varchar(120)` | YES | `NULL` | MUL |  |  |
| `entity_id` | `varchar(190)` | YES | `NULL` |  |  |  |
| `table_name` | `varchar(120)` | YES | `NULL` | MUL |  |  |
| `record_id` | `varchar(190)` | YES | `NULL` |  |  |  |
| `url` | `varchar(500)` | YES | `NULL` |  |  |  |
| `method` | `varchar(12)` | YES | `NULL` |  |  |  |
| `ip_address` | `varchar(64)` | YES | `NULL` |  |  |  |
| `user_agent` | `varchar(500)` | YES | `NULL` |  |  |  |
| `before_data` | `longtext` | YES | `NULL` |  |  |  |
| `after_data` | `longtext` | YES | `NULL` |  |  |  |
| `changed_fields` | `longtext` | YES | `NULL` |  |  |  |
| `meta_data` | `longtext` | YES | `NULL` |  |  |  |
| `reverted_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `reverted_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  | MUL |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_change_logs_created` | nein | BTREE | `created_at` |
| `idx_change_logs_entity` | nein | BTREE | `entity_type`, `entity_id` |
| `idx_change_logs_table_record` | nein | BTREE | `table_name`, `record_id` |
| `idx_change_logs_user_created` | nein | BTREE | `user_id`, `created_at` |
| `PRIMARY` | ja | BTREE | `id` |

### `company_import_files`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `source` | `varchar(30)` | NO | `'shippingnet'` | MUL |  |  |
| `original_filename` | `varchar(255)` | NO |  |  |  |  |
| `stored_path` | `varchar(700)` | YES | `NULL` |  |  |  |
| `archive_path` | `varchar(700)` | YES | `NULL` |  |  |  |
| `file_size` | `bigint(20) unsigned` | NO | `0` |  |  |  |
| `sha256` | `char(64)` | NO |  | UNI |  |  |
| `status` | `varchar(40)` | NO | `'queued'` | MUL |  |  |
| `header_json` | `longtext` | YES | `NULL` |  |  |  |
| `total_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `eligible_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `created_customers` | `int(10) unsigned` | NO | `0` |  |  |  |
| `updated_customers` | `int(10) unsigned` | NO | `0` |  |  |  |
| `unchanged_customers` | `int(10) unsigned` | NO | `0` |  |  |  |
| `created_addresses` | `int(10) unsigned` | NO | `0` |  |  |  |
| `updated_addresses` | `int(10) unsigned` | NO | `0` |  |  |  |
| `unchanged_addresses` | `int(10) unsigned` | NO | `0` |  |  |  |
| `created_mappings` | `int(10) unsigned` | NO | `0` |  |  |  |
| `updated_mappings` | `int(10) unsigned` | NO | `0` |  |  |  |
| `unchanged_mappings` | `int(10) unsigned` | NO | `0` |  |  |  |
| `skipped_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `warning_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `error_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `uid_valid_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `uid_invalid_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `uid_unverified_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `error_reference` | `varchar(100)` | YES | `NULL` |  |  |  |
| `error_message` | `text` | YES | `NULL` |  |  |  |
| `started_at` | `datetime` | YES | `NULL` |  |  |  |
| `finished_at` | `datetime` | YES | `NULL` |  |  |  |
| `imported_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_company_import_source` | nein | BTREE | `source`, `created_at` |
| `idx_company_import_status` | nein | BTREE | `status`, `created_at` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_company_import_sha256` | ja | BTREE | `sha256` |

### `company_import_rows`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `import_file_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `source_row_number` | `int(10) unsigned` | NO |  |  |  |  |
| `source_orgunit_id` | `varchar(100)` | YES | `NULL` | MUL |  |  |
| `source_customer_number` | `varchar(100)` | YES | `NULL` |  |  |  |
| `source_name` | `varchar(255)` | YES | `NULL` |  |  |  |
| `uid_number` | `varchar(64)` | YES | `NULL` | MUL |  |  |
| `uid_status` | `varchar(30)` | NO | `'not_checked'` |  |  |  |
| `customer_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `customer_address_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `result_status` | `varchar(30)` | NO |  |  |  |  |
| `action_code` | `varchar(100)` | YES | `NULL` |  |  |  |
| `message` | `text` | YES | `NULL` |  |  |  |
| `source_modified_at` | `datetime` | YES | `NULL` |  |  |  |
| `row_json` | `longtext` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `fk_company_import_rows_address` | nein | BTREE | `customer_address_id` |
| `idx_company_import_rows_customer` | nein | BTREE | `customer_id` |
| `idx_company_import_rows_file` | nein | BTREE | `import_file_id`, `source_row_number` |
| `idx_company_import_rows_orgunit` | nein | BTREE | `source_orgunit_id` |
| `idx_company_import_rows_status` | nein | BTREE | `import_file_id`, `result_status` |
| `idx_company_import_rows_uid` | nein | BTREE | `uid_number` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_company_import_rows_address` | `customer_address_id` | `customer_addresses`.`id` | RESTRICT | SET NULL |
| `fk_company_import_rows_customer` | `customer_id` | `customers`.`id` | RESTRICT | SET NULL |
| `fk_company_import_rows_file` | `import_file_id` | `company_import_files`.`id` | RESTRICT | CASCADE |

### `customers`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `main_customer_number` | `varchar(50)` | NO |  | UNI |  |  |
| `external_customer_id` | `varchar(100)` | YES | `NULL` | MUL |  |  |
| `customer_type` | `enum('customer','prospect','partner','other')` | NO | `'customer'` |  |  |  |
| `status` | `enum('active','inactive','blocked','archived')` | NO | `'active'` | MUL |  |  |
| `name` | `varchar(255)` | NO |  | MUL |  |  |
| `legal_name` | `varchar(255)` | YES | `NULL` |  |  |  |
| `uid_number` | `varchar(50)` | YES | `NULL` |  |  |  |
| `street` | `varchar(255)` | YES | `NULL` |  |  |  |
| `zip` | `varchar(20)` | YES | `NULL` |  |  |  |
| `city` | `varchar(150)` | YES | `NULL` | MUL |  |  |
| `country_code` | `char(2)` | NO | `'AT'` |  |  |  |
| `region_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `email` | `varchar(255)` | YES | `NULL` |  |  |  |
| `phone` | `varchar(80)` | YES | `NULL` |  |  |  |
| `website` | `varchar(255)` | YES | `NULL` |  |  |  |
| `payment_terms_days` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `language_code` | `char(2)` | NO | `'de'` |  |  |  |
| `responsible_user_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `internal_note` | `text` | YES | `NULL` |  |  |  |
| `default_processor_contact_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `default_sales_contact_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `customer_logo_path` | `varchar(255)` | YES | `NULL` |  |  |  |
| `source` | `enum('manual','external','import')` | NO | `'manual'` |  |  |  |
| `sync_status` | `enum('none','synced','changed_local','changed_external','conflict')` | NO | `'none'` |  |  |  |
| `sync_conflict_json` | `longtext` | YES | `NULL` |  |  |  |
| `last_synced_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |
| `parent_customer_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_customers_default_processor_contact` | nein | BTREE | `default_processor_contact_id` |
| `idx_customers_default_sales_contact` | nein | BTREE | `default_sales_contact_id` |
| `idx_customers_parent_customer` | nein | BTREE | `parent_customer_id` |
| `idx_customers_region_id` | nein | BTREE | `region_id` |
| `idx_customer_city` | nein | BTREE | `city` |
| `idx_customer_name` | nein | BTREE | `name` |
| `idx_customer_status` | nein | BTREE | `status` |
| `idx_external_customer_id` | nein | BTREE | `external_customer_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_main_customer_number` | ja | BTREE | `main_customer_number` |

### `customer_addresses`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `customer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `address_type` | `enum('main','project','billing','shipping','loading','delivery','warehouse','branch','other')` | NO | `'main'` | MUL |  |  |
| `label` | `varchar(150)` | YES | `NULL` |  |  |  |
| `name` | `varchar(255)` | YES | `NULL` |  |  |  |
| `street` | `varchar(255)` | YES | `NULL` |  |  |  |
| `zip` | `varchar(20)` | YES | `NULL` |  |  |  |
| `city` | `varchar(150)` | YES | `NULL` |  |  |  |
| `country_code` | `char(2)` | NO | `'AT'` | MUL |  |  |
| `region_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `is_default` | `tinyint(1)` | NO | `0` |  |  |  |
| `note` | `text` | YES | `NULL` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_address_customer` | nein | BTREE | `customer_id` |
| `idx_address_location` | nein | BTREE | `country_code`, `zip`, `city` |
| `idx_address_type` | nein | BTREE | `address_type` |
| `idx_customer_addresses_region_id` | nein | BTREE | `region_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `customer_contacts`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `customer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `salutation` | `enum('frau','herr','divers','firma','')` | NO | `''` |  |  |  |
| `title` | `varchar(50)` | YES | `NULL` |  |  |  |
| `first_name` | `varchar(100)` | YES | `NULL` |  |  |  |
| `last_name` | `varchar(100)` | YES | `NULL` | MUL |  |  |
| `position` | `varchar(150)` | YES | `NULL` |  |  |  |
| `department` | `varchar(150)` | YES | `NULL` |  |  |  |
| `email` | `varchar(255)` | YES | `NULL` | MUL |  |  |
| `phone` | `varchar(80)` | YES | `NULL` |  |  |  |
| `mobile` | `varchar(80)` | YES | `NULL` |  |  |  |
| `is_primary` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_offer_contact` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_invoice_contact` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_operations_contact` | `tinyint(1)` | NO | `0` |  |  |  |
| `note` | `text` | YES | `NULL` |  |  |  |
| `status` | `enum('active','inactive','archived')` | NO | `'active'` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_contact_customer` | nein | BTREE | `customer_id` |
| `idx_contact_email` | nein | BTREE | `email` |
| `idx_contact_name` | nein | BTREE | `last_name`, `first_name` |
| `PRIMARY` | ja | BTREE | `id` |

### `customer_external_ids`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `source` | `varchar(30)` | NO |  | MUL |  |  |
| `external_address_id` | `varchar(190)` | YES | `NULL` |  |  |  |
| `customer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `customer_address_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `source_customer_number` | `varchar(100)` | YES | `NULL` |  |  |  |
| `source_customer_name` | `varchar(255)` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `valid_from` | `date` | YES | `NULL` |  |  |  |
| `valid_until` | `date` | YES | `NULL` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `fk_customer_external_address` | nein | BTREE | `customer_address_id` |
| `idx_customer_external_customer` | nein | BTREE | `customer_id`, `customer_address_id` |
| `idx_customer_external_source_address` | nein | BTREE | `source`, `external_address_id` |
| `idx_customer_external_source_customer` | nein | BTREE | `source`, `source_customer_number` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_customer_external_address` | `customer_address_id` | `customer_addresses`.`id` | RESTRICT | SET NULL |
| `fk_customer_external_customer` | `customer_id` | `customers`.`id` | RESTRICT | CASCADE |

### `customer_portal_users`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `customer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `customer_contact_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `email` | `varchar(190)` | NO |  | UNI |  |  |
| `name` | `varchar(180)` | YES | `NULL` |  |  |  |
| `password_hash` | `varchar(255)` | YES | `NULL` |  |  |  |
| `invite_token` | `varchar(96)` | YES | `NULL` | MUL |  |  |
| `status` | `enum('invited','active','disabled')` | NO | `'invited'` |  |  |  |
| `last_login_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_customer_portal_users_contact` | nein | BTREE | `customer_contact_id` |
| `idx_customer_portal_users_customer` | nein | BTREE | `customer_id` |
| `idx_customer_portal_users_invite` | nein | BTREE | `invite_token` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_customer_portal_users_email` | ja | BTREE | `email` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_customer_portal_users_contact` | `customer_contact_id` | `customer_contacts`.`id` | RESTRICT | SET NULL |
| `fk_customer_portal_users_customer` | `customer_id` | `customers`.`id` | RESTRICT | CASCADE |

### `customer_request_access_tokens`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `customer_id` | `int(10) unsigned` | NO |  | UNI |  |  |
| `token_hash` | `char(64)` | NO |  | UNI |  |  |
| `token_cipher` | `text` | NO |  |  |  |  |
| `token_prefix` | `varchar(20)` | NO |  |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `expires_at` | `datetime` | YES | `NULL` |  |  |  |
| `last_used_at` | `datetime` | YES | `NULL` |  |  |  |
| `use_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_customer_request_access_active` | nein | BTREE | `is_active`, `expires_at` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_customer_request_access_customer` | ja | BTREE | `customer_id` |
| `uq_customer_request_access_hash` | ja | BTREE | `token_hash` |

### `customer_routes`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `customer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `route_name` | `varchar(255)` | NO |  |  |  |  |
| `sender_customer_address_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `recipient_customer_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `recipient_customer_address_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `sender_company` | `varchar(255)` | YES | `NULL` |  |  |  |
| `sender_address_label` | `varchar(180)` | YES | `NULL` |  |  |  |
| `sender_street` | `varchar(255)` | NO |  |  |  |  |
| `sender_zip` | `varchar(30)` | NO |  |  |  |  |
| `sender_city` | `varchar(180)` | NO |  |  |  |  |
| `sender_country_code` | `char(2)` | NO |  |  |  |  |
| `sender_latitude` | `decimal(10,7)` | NO |  |  |  |  |
| `sender_longitude` | `decimal(10,7)` | NO |  |  |  |  |
| `recipient_company` | `varchar(255)` | YES | `NULL` |  |  |  |
| `recipient_address_label` | `varchar(180)` | YES | `NULL` |  |  |  |
| `recipient_street` | `varchar(255)` | NO |  |  |  |  |
| `recipient_zip` | `varchar(30)` | NO |  |  |  |  |
| `recipient_city` | `varchar(180)` | NO |  |  |  |  |
| `recipient_country_code` | `char(2)` | NO |  |  |  |  |
| `recipient_latitude` | `decimal(10,7)` | NO |  |  |  |  |
| `recipient_longitude` | `decimal(10,7)` | NO |  |  |  |  |
| `distance_m` | `int(10) unsigned` | NO |  |  |  |  |
| `duration_s` | `int(10) unsigned` | NO | `0` |  |  |  |
| `route_provider` | `varchar(100)` | NO |  |  |  |  |
| `route_cache_key` | `char(64)` | NO |  | MUL |  |  |
| `sender_precision_code` | `varchar(30)` | NO | `'address'` |  |  |  |
| `recipient_precision_code` | `varchar(30)` | NO | `'address'` |  |  |  |
| `calculated_at` | `datetime` | NO |  |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_customer_routes_cache` | nein | BTREE | `route_cache_key` |
| `idx_customer_routes_customer` | nein | BTREE | `customer_id`, `updated_at`, `id` |
| `idx_customer_routes_recipient_address` | nein | BTREE | `recipient_customer_address_id` |
| `idx_customer_routes_recipient_customer` | nein | BTREE | `recipient_customer_id` |
| `idx_customer_routes_sender_address` | nein | BTREE | `sender_customer_address_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `customer_system_numbers`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `customer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `system_code` | `varchar(20)` | NO |  | MUL |  |  |
| `customer_number` | `varchar(80)` | NO |  |  |  |  |
| `is_primary` | `tinyint(1)` | NO | `0` |  |  |  |
| `valid_from` | `date` | YES | `NULL` |  |  |  |
| `valid_until` | `date` | YES | `NULL` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_customer_id` | nein | BTREE | `customer_id` |
| `idx_system_number` | nein | BTREE | `system_code`, `customer_number` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_customer_system` | ja | BTREE | `customer_id`, `system_code` |

### `customer_vat_checks`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `customer_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `uid_input` | `varchar(64)` | NO |  |  |  |  |
| `uid_checked` | `varchar(64)` | YES | `NULL` |  |  |  |
| `country_code` | `char(2)` | YES | `NULL` |  |  |  |
| `vat_number` | `varchar(40)` | YES | `NULL` |  |  |  |
| `is_valid` | `tinyint(1)` | NO | `0` |  |  |  |
| `check_ok` | `tinyint(1)` | NO | `0` |  |  |  |
| `message` | `varchar(255)` | YES | `NULL` |  |  |  |
| `vies_name` | `varchar(255)` | YES | `NULL` |  |  |  |
| `vies_address` | `text` | YES | `NULL` |  |  |  |
| `request_date` | `varchar(32)` | YES | `NULL` |  |  |  |
| `name_match_score` | `int(11)` | YES | `NULL` |  |  |  |
| `address_match_score` | `int(11)` | YES | `NULL` |  |  |  |
| `name_match_status` | `varchar(24)` | YES | `NULL` |  |  |  |
| `address_match_status` | `varchar(24)` | YES | `NULL` |  |  |  |
| `comparison_status` | `varchar(24)` | YES | `NULL` |  |  |  |
| `comparison_summary` | `varchar(500)` | YES | `NULL` |  |  |  |
| `system_name` | `varchar(255)` | YES | `NULL` |  |  |  |
| `system_address` | `text` | YES | `NULL` |  |  |  |
| `checked_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `checked_at` | `datetime` | NO |  | MUL |  |  |
| `raw_json` | `mediumtext` | YES | `NULL` |  |  |  |
| `check_source` | `varchar(40)` | YES | `NULL` | MUL |  |  |
| `source_import_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_customer_vat_checks_checked_at` | nein | BTREE | `checked_at` |
| `idx_customer_vat_checks_customer` | nein | BTREE | `customer_id` |
| `idx_customer_vat_checks_import` | nein | BTREE | `check_source`, `source_import_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `dashboard_fuel_price_cache`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `cache_key` | `varchar(80)` | NO |  | PRI |  |  |
| `source_url` | `varchar(500)` | NO |  |  |  |  |
| `fetched_at` | `datetime` | YES | `NULL` | MUL |  |  |
| `status` | `varchar(20)` | NO | `'ok'` |  |  |  |
| `error_message` | `text` | YES | `NULL` |  |  |  |
| `payload_json` | `longtext` | NO |  |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |
| `updated_at` | `datetime` | NO | `current_timestamp()` |  | on update current_timestamp() |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_dashboard_fuel_price_fetched_at` | nein | BTREE | `fetched_at` |
| `PRIMARY` | ja | BTREE | `cache_key` |

### `design_settings`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `setting_key` | `varchar(100)` | NO |  | UNI |  |  |
| `setting_value` | `text` | YES | `NULL` |  |  |  |
| `setting_type` | `enum('color','font','text','number','file','json')` | NO | `'text'` |  |  |  |
| `label` | `varchar(150)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `id` |
| `setting_key` | ja | BTREE | `setting_key` |

### `external_systems`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `code` | `varchar(20)` | NO |  | UNI |  |  |
| `name` | `varchar(100)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `PRIMARY` | ja | BTREE | `id` |

### `freight_countries`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `country_code` | `char(2)` | NO |  | UNI |  |  |
| `name` | `varchar(180)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `is_eu` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `country_code` | ja | BTREE | `country_code` |
| `PRIMARY` | ja | BTREE | `id` |

### `freight_country_regions`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `country_code` | `char(2)` | NO |  | MUL |  |  |
| `region_code` | `varchar(20)` | NO |  |  |  |  |
| `name` | `varchar(190)` | NO |  |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `sort_order` | `int(11)` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |
| `updated_at` | `datetime` | NO | `current_timestamp()` |  | on update current_timestamp() |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_country_region_name` | nein | BTREE | `country_code`, `is_active`, `sort_order`, `name` |
| `PRIMARY` | ja | BTREE | `id` |
| `uniq_country_region_code` | ja | BTREE | `country_code`, `region_code` |

### `freight_country_zones`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `country_code` | `char(2)` | NO |  | MUL |  |  |
| `zone_number` | `int(10) unsigned` | NO |  |  |  |  |
| `zone_name` | `varchar(120)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |
| `updated_at` | `datetime` | NO | `current_timestamp()` |  | on update current_timestamp() |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_freight_country_zones_country` | nein | BTREE | `country_code` |
| `idx_freight_country_zones_sort` | nein | BTREE | `country_code`, `sort_order`, `zone_number` |
| `PRIMARY` | ja | BTREE | `id` |
| `uniq_country_zone_number` | ja | BTREE | `country_code`, `zone_number` |

### `freight_country_zone_plz_ranges`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `country_zone_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `country_code` | `char(2)` | NO |  | MUL |  |  |
| `plz_from` | `varchar(20)` | NO |  |  |  |  |
| `plz_to` | `varchar(20)` | NO |  |  |  |  |
| `label` | `varchar(120)` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |
| `updated_at` | `datetime` | NO | `current_timestamp()` |  | on update current_timestamp() |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_country_zone_plz_country` | nein | BTREE | `country_code`, `plz_from`, `plz_to` |
| `idx_country_zone_plz_zone` | nein | BTREE | `country_zone_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uniq_country_zone_plz` | ja | BTREE | `country_zone_id`, `country_code`, `plz_from`, `plz_to` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_country_zone_plz_zone` | `country_zone_id` | `freight_country_zones`.`id` | RESTRICT | CASCADE |

### `freight_pallet_types`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `code` | `varchar(80)` | NO |  | UNI |  |  |
| `name` | `varchar(180)` | NO |  |  |  |  |
| `length_cm` | `decimal(8,2)` | YES | `NULL` |  |  |  |
| `width_cm` | `decimal(8,2)` | YES | `NULL` |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `PRIMARY` | ja | BTREE | `id` |

### `freight_tariff_deleted_zones`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `tariff_set_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `zone_number` | `int(10) unsigned` | NO |  |  |  |  |
| `zone_model_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `country_code` | `char(2)` | YES | `NULL` | MUL |  |  |
| `deleted_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `deleted_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_freight_deleted_zone_country` | nein | BTREE | `country_code`, `zone_number` |
| `idx_freight_deleted_zone_model` | nein | BTREE | `zone_model_id`, `zone_number` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_freight_deleted_zone` | ja | BTREE | `tariff_set_id`, `zone_number` |

### `freight_tariff_prices`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `tariff_set_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `price_row_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `zone_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `net_price` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `currency` | `char(3)` | NO | `'EUR'` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `fk_tariff_prices_zone` | nein | BTREE | `zone_id` |
| `idx_tariff_prices_set` | nein | BTREE | `tariff_set_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_tariff_price` | ja | BTREE | `price_row_id`, `zone_id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_tariff_prices_row` | `price_row_id` | `freight_tariff_price_rows`.`id` | RESTRICT | CASCADE |
| `fk_tariff_prices_set` | `tariff_set_id` | `freight_tariff_sets`.`id` | RESTRICT | CASCADE |
| `fk_tariff_prices_zone` | `zone_id` | `freight_tariff_zones`.`id` | RESTRICT | CASCADE |

### `freight_tariff_price_rows`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `tariff_set_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `pallet_count` | `int(10) unsigned` | NO |  |  |  |  |
| `row_label` | `varchar(120)` | NO |  |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_tariff_pallet_row` | ja | BTREE | `tariff_set_id`, `pallet_count` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_freight_tariff_price_rows_set` | `tariff_set_id` | `freight_tariff_sets`.`id` | RESTRICT | CASCADE |

### `freight_tariff_sets`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `name` | `varchar(180)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `tariff_basis` | `enum('PAL','LDM','KG','custom')` | NO | `'PAL'` |  |  |  |
| `pallet_type_code` | `varchar(80)` | YES | `NULL` |  |  |  |
| `pallet_type_name` | `varchar(180)` | YES | `NULL` |  |  |  |
| `pallet_length_cm` | `decimal(8,2)` | YES | `NULL` |  |  |  |
| `pallet_width_cm` | `decimal(8,2)` | YES | `NULL` |  |  |  |
| `pallet_height_cm` | `decimal(8,2)` | YES | `NULL` |  |  |  |
| `loading_equipment_code` | `varchar(80)` | YES | `NULL` |  |  |  |
| `loading_equipment_name` | `varchar(180)` | YES | `NULL` |  |  |  |
| `country_code` | `char(2)` | NO | `'AT'` |  |  |  |
| `zone_model_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `country_scope` | `varchar(120)` | YES | `NULL` |  |  |  |
| `matrix_key` | `varchar(220)` | YES | `NULL` |  |  |  |
| `max_weight_kg` | `decimal(10,2)` | YES | `NULL` |  |  |  |
| `max_weight_from_kg` | `decimal(10,2)` | YES | `NULL` |  |  |  |
| `max_weight_to_kg` | `decimal(10,2)` | YES | `NULL` |  |  |  |
| `valid_from` | `date` | YES | `NULL` |  |  |  |
| `valid_to` | `date` | YES | `NULL` |  |  |  |
| `currency` | `char(3)` | NO | `'EUR'` |  |  |  |
| `is_default` | `tinyint(1)` | NO | `0` | MUL |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_freight_tariff_sets_active` | nein | BTREE | `is_active` |
| `idx_freight_tariff_sets_default` | nein | BTREE | `is_default` |
| `idx_freight_tariff_sets_zone_model` | nein | BTREE | `zone_model_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `freight_tariff_zones`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `tariff_set_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `zone_number` | `int(10) unsigned` | NO |  |  |  |  |
| `zone_name` | `varchar(120)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_freight_tariff_zones_set` | nein | BTREE | `tariff_set_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_tariff_zone` | ja | BTREE | `tariff_set_id`, `zone_number` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_freight_tariff_zones_set` | `tariff_set_id` | `freight_tariff_sets`.`id` | RESTRICT | CASCADE |

### `freight_tariff_zone_plz_ranges`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `zone_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `country_code` | `char(2)` | NO | `'AT'` | MUL |  |  |
| `plz_from` | `varchar(12)` | NO |  |  |  |  |
| `plz_to` | `varchar(12)` | NO |  |  |  |  |
| `label` | `varchar(120)` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_zone_plz_range` | nein | BTREE | `country_code`, `plz_from`, `plz_to` |
| `idx_zone_plz_zone` | nein | BTREE | `zone_id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_zone_plz_zone` | `zone_id` | `freight_tariff_zones`.`id` | RESTRICT | CASCADE |

### `freight_weight_classes`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `code` | `varchar(80)` | NO |  | UNI |  |  |
| `name` | `varchar(180)` | NO |  |  |  |  |
| `weight_from_kg` | `decimal(10,2)` | NO | `0.00` |  |  |  |
| `weight_to_kg` | `decimal(10,2)` | YES | `NULL` |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `PRIMARY` | ja | BTREE | `id` |

### `freight_zone_import_definitions`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `name` | `varchar(190)` | NO |  |  |  |  |
| `source_format` | `enum('auto','ranges','postal_zone','zone_columns')` | NO | `'auto'` |  |  |  |
| `country_mode` | `enum('auto','fixed')` | NO | `'auto'` |  |  |  |
| `fixed_country_code` | `char(2)` | YES | `NULL` | MUL |  |  |
| `postal_length` | `tinyint(3) unsigned` | NO | `0` |  |  |  |
| `postal_pattern` | `enum('auto','digits','NN-NNN')` | NO | `'auto'` |  |  |  |
| `sort_order` | `int(11)` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `created_by` | `int(11)` | YES | `NULL` |  |  |  |
| `updated_by` | `int(11)` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_zone_import_definitions_active` | nein | BTREE | `is_active`, `sort_order`, `name` |
| `idx_zone_import_definitions_country` | nein | BTREE | `fixed_country_code` |
| `PRIMARY` | ja | BTREE | `id` |

### `freight_zone_models`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `country_code` | `char(2)` | NO |  | MUL |  |  |
| `name` | `varchar(180)` | NO |  |  |  |  |
| `sender_location_label` | `varchar(180)` | YES | `NULL` |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_freight_zone_models_country` | nein | BTREE | `country_code`, `is_active` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_freight_zone_model_country_name` | ja | BTREE | `country_code`, `name` |

### `freight_zone_model_imports`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `zone_model_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `import_definition_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `import_mode` | `enum('new','merge','replace')` | NO | `'new'` |  |  |  |
| `source_data` | `longtext` | NO |  |  |  |  |
| `normalized_data` | `longtext` | YES | `NULL` |  |  |  |
| `row_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `warning_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `error_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `imported_by` | `int(11)` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_zone_model_imports_definition` | nein | BTREE | `import_definition_id` |
| `idx_zone_model_imports_model` | nein | BTREE | `zone_model_id`, `created_at` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_zone_model_imports_definition` | `import_definition_id` | `freight_zone_import_definitions`.`id` | RESTRICT | SET NULL |
| `fk_zone_model_imports_model` | `zone_model_id` | `freight_zone_models`.`id` | RESTRICT | CASCADE |

### `freight_zone_model_plz_ranges`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `zone_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `plz_from` | `varchar(20)` | NO |  |  |  |  |
| `plz_to` | `varchar(20)` | NO |  |  |  |  |
| `label` | `varchar(180)` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_fzmmr_zone` | nein | BTREE | `zone_id`, `sort_order`, `plz_from`, `plz_to` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_fzmmr_zone_range` | ja | BTREE | `zone_id`, `plz_from`, `plz_to` |

### `freight_zone_model_zones`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `zone_model_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `zone_number` | `int(10) unsigned` | NO |  |  |  |  |
| `zone_name` | `varchar(180)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_fzmmz_model` | nein | BTREE | `zone_model_id`, `sort_order`, `zone_number` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_fzmmz_model_number` | ja | BTREE | `zone_model_id`, `zone_number` |

### `global_text_variables`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `variable_key` | `varchar(120)` | NO |  | UNI |  |  |
| `label` | `varchar(180)` | NO |  |  |  |  |
| `variable_value` | `text` | YES | `NULL` |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` | MUL |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |
| `updated_at` | `datetime` | NO | `current_timestamp()` |  | on update current_timestamp() |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_global_text_variables_active` | nein | BTREE | `is_active` |
| `idx_global_text_variables_sort` | nein | BTREE | `sort_order` |
| `PRIMARY` | ja | BTREE | `id` |
| `variable_key` | ja | BTREE | `variable_key` |

### `leads`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `customer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `customer_contact_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `offer_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `responsible_user_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `lead_type_code` | `varchar(40)` | NO |  | MUL |  |  |
| `status_code` | `varchar(40)` | NO | `'open'` | MUL |  |  |
| `subject` | `varchar(255)` | NO |  |  |  |  |
| `location` | `varchar(255)` | YES | `NULL` |  |  |  |
| `is_teams_meeting` | `tinyint(1)` | NO | `0` |  |  |  |
| `teams_join_url` | `text` | YES | `NULL` |  |  |  |
| `teams_online_meeting_id` | `varchar(255)` | YES | `NULL` |  |  |  |
| `description` | `longtext` | YES | `NULL` |  |  |  |
| `result_text` | `longtext` | YES | `NULL` |  |  |  |
| `start_at` | `datetime` | YES | `NULL` |  |  |  |
| `end_at` | `datetime` | YES | `NULL` |  |  |  |
| `follow_up_at` | `datetime` | YES | `NULL` |  |  |  |
| `completed_at` | `datetime` | YES | `NULL` |  |  |  |
| `source` | `varchar(40)` | NO | `'manual'` | MUL |  |  |
| `source_reference` | `varchar(190)` | YES | `NULL` |  |  |  |
| `metadata_json` | `longtext` | YES | `NULL` |  |  |  |
| `parent_lead_id` | `bigint(20) unsigned` | YES | `NULL` | MUL |  |  |
| `source_entry_id` | `bigint(20) unsigned` | YES | `NULL` | MUL |  |  |
| `outlook_calendar_id` | `varchar(255)` | YES | `NULL` |  |  |  |
| `outlook_event_id` | `varchar(255)` | YES | `NULL` |  |  |  |
| `outlook_sync_status` | `varchar(30)` | NO | `'not_synced'` |  |  |  |
| `outlook_last_synced_at` | `datetime` | YES | `NULL` |  |  |  |
| `outlook_event_modified_at` | `datetime` | YES | `NULL` |  |  |  |
| `outlook_last_pulled_at` | `datetime` | YES | `NULL` |  |  |  |
| `outlook_change_source` | `varchar(30)` | YES | `NULL` |  |  |  |
| `outlook_sync_error` | `text` | YES | `NULL` |  |  |  |
| `outlook_conflict_data` | `mediumtext` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |
| `deleted_at` | `datetime` | YES | `NULL` |  |  |  |
| `deleted_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `delete_reason` | `varchar(255)` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `fk_leads_source_entry` | nein | BTREE | `source_entry_id` |
| `idx_leads_customer` | nein | BTREE | `customer_id`, `created_at` |
| `idx_leads_offer` | nein | BTREE | `offer_id` |
| `idx_leads_parent` | nein | BTREE | `parent_lead_id`, `source_entry_id` |
| `idx_leads_status` | nein | BTREE | `status_code` |
| `idx_leads_type` | nein | BTREE | `lead_type_code` |
| `idx_leads_user` | nein | BTREE | `responsible_user_id`, `status_code`, `follow_up_at` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_leads_source_reference` | ja | BTREE | `source`, `source_reference` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_leads_parent_lead` | `parent_lead_id` | `leads`.`id` | RESTRICT | SET NULL |
| `fk_leads_source_entry` | `source_entry_id` | `lead_entries`.`id` | RESTRICT | SET NULL |

### `lead_attendees`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `lead_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `attendee_type` | `varchar(30)` | NO | `'external'` | MUL |  |  |
| `reference_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `display_name` | `varchar(190)` | YES | `NULL` |  |  |  |
| `email` | `varchar(190)` | NO |  |  |  |  |
| `response_status` | `varchar(30)` | YES | `NULL` |  |  |  |
| `source` | `varchar(30)` | NO | `'wenzel'` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_lead_attendee_lead` | nein | BTREE | `lead_id` |
| `idx_lead_attendee_reference` | nein | BTREE | `attendee_type`, `reference_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_lead_attendee_email` | ja | BTREE | `lead_id`, `email` |

### `lead_calendar_subscriptions`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `user_id` | `bigint(20) unsigned` | NO |  | UNI |  |  |
| `subscription_id` | `varchar(255)` | YES | `NULL` | MUL |  |  |
| `calendar_id` | `varchar(255)` | NO |  |  |  |  |
| `client_state` | `varchar(255)` | NO |  |  |  |  |
| `expiration_at` | `datetime` | YES | `NULL` |  |  |  |
| `status` | `varchar(30)` | NO | `'pending'` |  |  |  |
| `last_notification_at` | `datetime` | YES | `NULL` |  |  |  |
| `last_renewed_at` | `datetime` | YES | `NULL` |  |  |  |
| `last_error` | `text` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_lead_calendar_subscription_id` | nein | BTREE | `subscription_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_lead_calendar_subscription_user` | ja | BTREE | `user_id` |

### `lead_calendar_sync_runs`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `user_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `run_type` | `varchar(30)` | NO |  |  |  |  |
| `status` | `varchar(30)` | NO |  |  |  |  |
| `processed_count` | `int(11)` | NO | `0` |  |  |  |
| `updated_count` | `int(11)` | NO | `0` |  |  |  |
| `conflict_count` | `int(11)` | NO | `0` |  |  |  |
| `deleted_count` | `int(11)` | NO | `0` |  |  |  |
| `failed_count` | `int(11)` | NO | `0` |  |  |  |
| `message` | `text` | YES | `NULL` |  |  |  |
| `started_at` | `datetime` | NO |  | MUL |  |  |
| `finished_at` | `datetime` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_lead_calendar_runs_started` | nein | BTREE | `started_at` |
| `PRIMARY` | ja | BTREE | `id` |

### `lead_calendar_sync_states`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `user_id` | `bigint(20) unsigned` | NO |  | UNI |  |  |
| `calendar_id` | `varchar(255)` | NO |  |  |  |  |
| `delta_link` | `mediumtext` | YES | `NULL` |  |  |  |
| `window_start` | `datetime` | YES | `NULL` |  |  |  |
| `window_end` | `datetime` | YES | `NULL` |  |  |  |
| `last_delta_at` | `datetime` | YES | `NULL` |  |  |  |
| `last_full_at` | `datetime` | YES | `NULL` |  |  |  |
| `last_status` | `varchar(30)` | YES | `NULL` |  |  |  |
| `last_error` | `text` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_lead_calendar_sync_state_user` | ja | BTREE | `user_id` |

### `lead_documents`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `lead_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `uploaded_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `original_name` | `varchar(255)` | NO |  |  |  |  |
| `stored_name` | `varchar(255)` | NO |  |  |  |  |
| `mime_type` | `varchar(150)` | NO |  |  |  |  |
| `file_size` | `bigint(20) unsigned` | NO | `0` |  |  |  |
| `storage_path` | `varchar(500)` | NO |  |  |  |  |
| `source_type` | `varchar(60)` | YES | `NULL` |  |  |  |
| `source_email_import_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `source_meta_json` | `longtext` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_lead_documents_lead` | nein | BTREE | `lead_id`, `created_at`, `id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_lead_documents_lead` | `lead_id` | `leads`.`id` | RESTRICT | CASCADE |

### `lead_email_imports`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `lead_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `user_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `source_connection_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `source_mailbox_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `source_folder_id` | `varchar(255)` | YES | `NULL` |  |  |  |
| `source_mailbox_address` | `varchar(190)` | YES | `NULL` |  |  |  |
| `graph_message_id` | `varchar(255)` | NO |  |  |  |  |
| `internet_message_id` | `varchar(500)` | YES | `NULL` |  |  |  |
| `conversation_id` | `varchar(255)` | YES | `NULL` |  |  |  |
| `mail_subject` | `varchar(500)` | YES | `NULL` |  |  |  |
| `mail_from` | `varchar(500)` | YES | `NULL` |  |  |  |
| `mail_to` | `longtext` | YES | `NULL` |  |  |  |
| `mail_cc` | `longtext` | YES | `NULL` |  |  |  |
| `mail_date` | `datetime` | YES | `NULL` |  |  |  |
| `body_preview` | `text` | YES | `NULL` |  |  |  |
| `body_html` | `longtext` | YES | `NULL` |  |  |  |
| `body_text` | `longtext` | YES | `NULL` |  |  |  |
| `attachment_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `imported_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_lead_email_imports_lead` | nein | BTREE | `lead_id`, `imported_at`, `id` |
| `idx_lead_email_imports_user` | nein | BTREE | `user_id`, `imported_at` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_lead_email_imports_lead_graph` | ja | BTREE | `lead_id`, `graph_message_id` |

### `lead_entries`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `lead_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `user_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `entry_text` | `longtext` | NO |  |  |  |  |
| `result_code` | `varchar(40)` | YES | `NULL` |  |  |  |
| `follow_up_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_lead_entries_lead` | nein | BTREE | `lead_id`, `created_at`, `id` |
| `idx_lead_entries_user` | nein | BTREE | `user_id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_lead_entries_lead` | `lead_id` | `leads`.`id` | RESTRICT | CASCADE |

### `lead_entry_comments`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `lead_entry_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `lead_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `user_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `comment_text` | `longtext` | NO |  |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_lead_entry_comments_entry` | nein | BTREE | `lead_entry_id`, `created_at`, `id` |
| `idx_lead_entry_comments_lead` | nein | BTREE | `lead_id`, `created_at`, `id` |
| `idx_lead_entry_comments_user` | nein | BTREE | `user_id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_lead_entry_comments_entry` | `lead_entry_id` | `lead_entries`.`id` | RESTRICT | CASCADE |
| `fk_lead_entry_comments_lead` | `lead_id` | `leads`.`id` | RESTRICT | CASCADE |

### `lead_follow_up_outlook_events`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `lead_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `source_type` | `varchar(20)` | NO |  | MUL |  |  |
| `source_id` | `bigint(20) unsigned` | NO |  |  |  |  |
| `responsible_user_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `follow_up_at` | `datetime` | NO |  |  |  |  |
| `calendar_id` | `varchar(255)` | YES | `NULL` | MUL |  |  |
| `outlook_event_id` | `varchar(255)` | YES | `NULL` |  |  |  |
| `outlook_event_modified_at` | `datetime` | YES | `NULL` |  |  |  |
| `sync_status` | `varchar(30)` | NO | `'not_synced'` |  |  |  |
| `sync_error` | `text` | YES | `NULL` |  |  |  |
| `last_synced_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_lead_follow_up_lead` | nein | BTREE | `lead_id` |
| `idx_lead_follow_up_outlook` | nein | BTREE | `calendar_id`, `outlook_event_id` |
| `idx_lead_follow_up_user` | nein | BTREE | `responsible_user_id`, `follow_up_at` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_lead_follow_up_source` | ja | BTREE | `source_type`, `source_id` |

### `lead_mail_log`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `lead_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `sent_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `to_email` | `text` | NO |  |  |  |  |
| `cc_email` | `text` | YES | `NULL` |  |  |  |
| `bcc_email` | `text` | YES | `NULL` |  |  |  |
| `subject` | `varchar(255)` | NO |  |  |  |  |
| `body` | `longtext` | YES | `NULL` |  |  |  |
| `attachment_names` | `longtext` | YES | `NULL` |  |  |  |
| `status` | `varchar(30)` | NO |  |  |  |  |
| `error_message` | `text` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `sender_connection_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `sender_mailbox_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `from_email` | `varchar(190)` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_lead_mail_log_lead` | nein | BTREE | `lead_id`, `created_at`, `id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_lead_mail_log_lead` | `lead_id` | `leads`.`id` | RESTRICT | CASCADE |

### `lead_outlook_inbox`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `user_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `calendar_id` | `varchar(255)` | NO |  |  |  |  |
| `outlook_event_id` | `varchar(255)` | NO |  |  |  |  |
| `subject` | `varchar(255)` | NO |  |  |  |  |
| `body_preview` | `text` | YES | `NULL` |  |  |  |
| `start_at` | `datetime` | YES | `NULL` |  |  |  |
| `end_at` | `datetime` | YES | `NULL` |  |  |  |
| `outlook_modified_at` | `datetime` | YES | `NULL` |  |  |  |
| `status` | `varchar(30)` | NO | `'pending'` | MUL |  |  |
| `converted_lead_id` | `bigint(20) unsigned` | YES | `NULL` | MUL |  |  |
| `ignored_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_lead_outlook_inbox_converted` | nein | BTREE | `converted_lead_id` |
| `idx_lead_outlook_inbox_status` | nein | BTREE | `status`, `start_at` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_lead_outlook_inbox_event` | ja | BTREE | `user_id`, `calendar_id`, `outlook_event_id` |

### `lead_statuses`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `code` | `varchar(40)` | NO |  | UNI |  |  |
| `name` | `varchar(100)` | NO |  |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_closed` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `PRIMARY` | ja | BTREE | `id` |

### `lead_types`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `code` | `varchar(40)` | NO |  | UNI |  |  |
| `name` | `varchar(100)` | NO |  |  |  |  |
| `icon` | `varchar(60)` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `PRIMARY` | ja | BTREE | `id` |

### `monthly_vat_check_rows`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `run_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `customer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `customer_number` | `varchar(80)` | YES | `NULL` |  |  |  |
| `customer_name` | `varchar(255)` | NO |  |  |  |  |
| `customer_status` | `varchar(30)` | YES | `NULL` |  |  |  |
| `uid_input` | `varchar(64)` | NO |  |  |  |  |
| `uid_checked` | `varchar(64)` | YES | `NULL` |  |  |  |
| `check_status` | `varchar(30)` | NO |  |  |  |  |
| `is_valid` | `tinyint(1)` | NO | `0` |  |  |  |
| `check_ok` | `tinyint(1)` | NO | `0` |  |  |  |
| `comparison_status` | `varchar(24)` | YES | `NULL` |  |  |  |
| `name_match_score` | `int(11)` | YES | `NULL` |  |  |  |
| `address_match_score` | `int(11)` | YES | `NULL` |  |  |  |
| `name_match_status` | `varchar(24)` | YES | `NULL` |  |  |  |
| `address_match_status` | `varchar(24)` | YES | `NULL` |  |  |  |
| `system_name` | `varchar(255)` | YES | `NULL` |  |  |  |
| `system_address` | `text` | YES | `NULL` |  |  |  |
| `vies_name` | `varchar(255)` | YES | `NULL` |  |  |  |
| `vies_address` | `text` | YES | `NULL` |  |  |  |
| `message` | `varchar(500)` | YES | `NULL` |  |  |  |
| `checked_at` | `datetime` | NO |  |  |  |  |
| `raw_json` | `mediumtext` | YES | `NULL` |  |  |  |
| `address_correction_status` | `varchar(24)` | YES | `NULL` |  |  |  |
| `address_correction_type` | `varchar(24)` | YES | `NULL` |  |  |  |
| `address_correction_address_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `address_corrected_at` | `datetime` | YES | `NULL` |  |  |  |
| `address_corrected_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `address_correction_snapshot` | `mediumtext` | YES | `NULL` |  |  |  |
| `address_correction_error` | `text` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_monthly_vat_rows_comparison` | nein | BTREE | `run_id`, `comparison_status` |
| `idx_monthly_vat_rows_correction` | nein | BTREE | `run_id`, `address_correction_status`, `address_correction_type` |
| `idx_monthly_vat_rows_customer` | nein | BTREE | `customer_id` |
| `idx_monthly_vat_rows_run_status` | nein | BTREE | `run_id`, `check_status` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_monthly_vat_run_customer` | ja | BTREE | `run_id`, `customer_id` |

### `monthly_vat_check_runs`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `run_month` | `char(7)` | NO |  | MUL |  |  |
| `trigger_source` | `varchar(20)` | NO | `'cron'` |  |  |  |
| `status` | `varchar(40)` | NO | `'running'` |  |  |  |
| `total_customers` | `int(10) unsigned` | NO | `0` |  |  |  |
| `checked_customers` | `int(10) unsigned` | NO | `0` |  |  |  |
| `valid_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `invalid_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `unavailable_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `not_supported_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `warning_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `critical_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `limited_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `error_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `started_at` | `datetime` | NO |  | MUL |  |  |
| `finished_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `report_mail_status` | `varchar(30)` | NO | `'pending'` |  |  |  |
| `report_mail_recipients` | `text` | YES | `NULL` |  |  |  |
| `report_mail_sent_at` | `datetime` | YES | `NULL` |  |  |  |
| `report_mail_error` | `text` | YES | `NULL` |  |  |  |
| `error_message` | `text` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_monthly_vat_runs_month` | nein | BTREE | `run_month`, `status` |
| `idx_monthly_vat_runs_started` | nein | BTREE | `started_at` |
| `PRIMARY` | ja | BTREE | `id` |

### `offers`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_number` | `varchar(60)` | NO |  | UNI |  |  |
| `version_root_id` | `bigint(20) unsigned` | YES | `NULL` | MUL |  |  |
| `version_number` | `int(10) unsigned` | NO | `1` |  |  |  |
| `source_offer_id` | `bigint(20) unsigned` | YES | `NULL` | MUL |  |  |
| `customer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `customer_contact_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `template_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `title` | `varchar(220)` | NO |  |  |  |  |
| `project_name` | `varchar(220)` | YES | `NULL` |  |  |  |
| `status` | `enum('draft','calculation','review','approval_pending','sent','accepted','rejected','expired','cancelled','archived')` | NO | `'draft'` | MUL |  |  |
| `rejection_reason_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `rejection_reason_label` | `varchar(190)` | YES | `NULL` |  |  |  |
| `rejection_note` | `text` | YES | `NULL` |  |  |  |
| `approval_status` | `varchar(40)` | NO | `'not_requested'` |  |  |  |
| `approval_responsible_contact_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `approval_requested_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `approval_requested_at` | `datetime` | YES | `NULL` |  |  |  |
| `approval_decided_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `approval_decided_at` | `datetime` | YES | `NULL` |  |  |  |
| `approval_note` | `text` | YES | `NULL` |  |  |  |
| `offer_date` | `date` | YES | `NULL` | MUL |  |  |
| `valid_until` | `date` | YES | `NULL` |  |  |  |
| `customer_reminder_days` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `customer_reminder_due_at` | `datetime` | YES | `NULL` | MUL |  |  |
| `customer_reminder_sent_at` | `datetime` | YES | `NULL` |  |  |  |
| `customer_reminder_last_error` | `text` | YES | `NULL` |  |  |  |
| `sales_reminder_days` | `int(10) unsigned` | NO | `0` |  |  |  |
| `currency` | `char(3)` | NO | `'EUR'` |  |  |  |
| `net_total` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `tax_total` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `gross_total` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `margin_total` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `internal_note` | `text` | YES | `NULL` |  |  |  |
| `customer_note` | `text` | YES | `NULL` |  |  |  |
| `public_access_token` | `varchar(96)` | YES | `NULL` | UNI |  |  |
| `public_access_enabled` | `tinyint(1)` | NO | `1` |  |  |  |
| `public_access_created_at` | `datetime` | YES | `NULL` |  |  |  |
| `customer_response_status` | `varchar(40)` | YES | `NULL` | MUL |  |  |
| `customer_response_reason` | `text` | YES | `NULL` |  |  |  |
| `customer_response_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `sent_at` | `datetime` | YES | `NULL` |  |  |  |
| `delivered_at` | `datetime` | YES | `NULL` | MUL |  |  |
| `accepted_at` | `datetime` | YES | `NULL` |  |  |  |
| `rejected_at` | `datetime` | YES | `NULL` |  |  |  |
| `rejected_by` | `int(11)` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |
| `hidden_at` | `datetime` | YES | `NULL` | MUL |  |  |
| `hidden_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `hidden_reason` | `varchar(255)` | YES | `NULL` |  |  |  |
| `restored_at` | `datetime` | YES | `NULL` |  |  |  |
| `restored_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `sent_edit_unlocked_at` | `datetime` | YES | `NULL` |  |  |  |
| `sent_edit_unlocked_by` | `int(11)` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offers_customer` | nein | BTREE | `customer_id` |
| `idx_offers_customer_contact` | nein | BTREE | `customer_contact_id` |
| `idx_offers_customer_reminder_due` | nein | BTREE | `customer_reminder_due_at`, `customer_reminder_sent_at` |
| `idx_offers_customer_response` | nein | BTREE | `customer_response_status`, `customer_response_at` |
| `idx_offers_delivered_at` | nein | BTREE | `delivered_at` |
| `idx_offers_hidden_at` | nein | BTREE | `hidden_at` |
| `idx_offers_offer_date` | nein | BTREE | `offer_date` |
| `idx_offers_public_access_token` | ja | BTREE | `public_access_token` |
| `idx_offers_source_offer` | nein | BTREE | `source_offer_id` |
| `idx_offers_status` | nein | BTREE | `status` |
| `idx_offers_version_family` | nein | BTREE | `version_root_id`, `version_number` |
| `offer_number` | ja | BTREE | `offer_number` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offers_customer` | `customer_id` | `customers`.`id` | RESTRICT | RESTRICT |

### `offer_approval_log`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `action` | `varchar(60)` | NO |  | MUL |  |  |
| `responsible_contact_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `user_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `note` | `text` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_approval_log_action` | nein | BTREE | `action` |
| `idx_offer_approval_log_offer` | nein | BTREE | `offer_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_blocks`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `category_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `code` | `varchar(100)` | NO |  | UNI |  |  |
| `name` | `varchar(180)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `block_type` | `enum('cover','intro_text','freight_table','route','surcharge','contact','terms','note','qr_link','validity','custom')` | NO | `'custom'` |  |  |  |
| `group_code` | `varchar(80)` | YES | `NULL` |  |  |  |
| `structure_area_key` | `varchar(80)` | YES | `NULL` |  |  |  |
| `sector_code` | `varchar(40)` | YES | `NULL` | MUL |  |  |
| `default_display_number` | `varchar(40)` | YES | `NULL` |  |  |  |
| `default_page_break_before` | `tinyint(1)` | NO | `0` |  |  |  |
| `default_page_break_after` | `tinyint(1)` | NO | `0` |  |  |  |
| `default_title` | `varchar(220)` | YES | `NULL` |  |  |  |
| `default_content` | `mediumtext` | YES | `NULL` |  |  |  |
| `default_text_align` | `enum('left','justify','center','right')` | NO | `'left'` |  |  |  |
| `default_data_json` | `longtext` | YES | `NULL` |  |  |  |
| `config_json` | `longtext` | YES | `NULL` |  |  |  |
| `is_required` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_repeatable` | `tinyint(1)` | NO | `1` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |
| `deleted_at` | `datetime` | YES | `NULL` | MUL |  |  |
| `deleted_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `idx_offer_blocks_active` | nein | BTREE | `is_active` |
| `idx_offer_blocks_category` | nein | BTREE | `category_id` |
| `idx_offer_blocks_deleted_at` | nein | BTREE | `deleted_at` |
| `idx_offer_blocks_sector` | nein | BTREE | `sector_code` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_blocks_category` | `category_id` | `offer_block_categories`.`id` | RESTRICT | RESTRICT |

### `offer_block_categories`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `code` | `varchar(80)` | NO |  | UNI |  |  |
| `name` | `varchar(150)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `icon` | `varchar(80)` | YES | `NULL` |  |  |  |
| `color` | `varchar(20)` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `is_required_offer` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_required_pdf` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_validation_relevant` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_block_groups`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `code` | `varchar(80)` | NO |  | UNI |  |  |
| `name` | `varchar(160)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `icon` | `varchar(80)` | YES | `NULL` |  |  |  |
| `color` | `varchar(20)` | YES | `NULL` |  |  |  |
| `default_number_prefix` | `varchar(20)` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `is_required_offer` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_required_pdf` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_validation_relevant` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_block_instances`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `block_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `block_code` | `varchar(100)` | NO |  |  |  |  |
| `group_code` | `varchar(80)` | YES | `NULL` |  |  |  |
| `structure_area` | `varchar(80)` | YES | `NULL` |  |  |  |
| `structure_parent_id` | `int(11)` | YES | `NULL` |  |  |  |
| `sector_code` | `varchar(40)` | YES | `NULL` | MUL |  |  |
| `display_number` | `varchar(40)` | YES | `NULL` |  |  |  |
| `document_sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `structure_manual_order` | `int(11)` | YES | `NULL` |  |  |  |
| `title` | `varchar(220)` | YES | `NULL` |  |  |  |
| `content` | `mediumtext` | YES | `NULL` |  |  |  |
| `data_json` | `longtext` | YES | `NULL` |  |  |  |
| `page_hint` | `varchar(80)` | YES | `NULL` |  |  |  |
| `page_break_before` | `tinyint(1)` | NO | `0` |  |  |  |
| `page_break_after` | `tinyint(1)` | NO | `0` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_enabled` | `tinyint(1)` | NO | `1` |  |  |  |
| `edit_status` | `enum('open','complete','skipped')` | NO | `'open'` |  |  |  |
| `required_hint` | `text` | YES | `NULL` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_block_instances_block` | nein | BTREE | `block_id` |
| `idx_offer_block_instances_offer` | nein | BTREE | `offer_id` |
| `idx_offer_block_instances_sector` | nein | BTREE | `sector_code` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_block_instances_block` | `block_id` | `offer_blocks`.`id` | RESTRICT | SET NULL |
| `fk_offer_block_instances_offer` | `offer_id` | `offers`.`id` | RESTRICT | CASCADE |

### `offer_block_sectors`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `code` | `varchar(40)` | NO |  | PRI |  |  |
| `name` | `varchar(80)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | YES | `NULL` |  |  |  |
| `updated_at` | `datetime` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `code` |

### `offer_block_sector_map`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `block_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `sector_code` | `varchar(40)` | NO |  | MUL |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | YES | `NULL` |  |  |  |
| `updated_at` | `datetime` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_block_sector_map_block` | nein | BTREE | `block_id` |
| `idx_offer_block_sector_map_sector` | nein | BTREE | `sector_code` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_offer_block_sector_map` | ja | BTREE | `block_id`, `sector_code` |

### `offer_block_template_items`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `template_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `block_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `sort_order` | `int(11)` | NO | `100` |  |  |  |
| `created_at` | `datetime` | YES | `NULL` |  |  |  |
| `updated_at` | `datetime` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_block_template_items_block` | nein | BTREE | `block_id` |
| `idx_offer_block_template_items_template` | nein | BTREE | `template_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_offer_block_template_item` | ja | BTREE | `template_id`, `block_id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_block_template_items_block` | `block_id` | `offer_blocks`.`id` | RESTRICT | CASCADE |
| `fk_offer_block_template_items_template` | `template_id` | `offer_block_template_sets`.`id` | RESTRICT | CASCADE |

### `offer_block_template_sets`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `name` | `varchar(190)` | NO |  |  |  |  |
| `code` | `varchar(190)` | NO |  | UNI |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `sort_order` | `int(11)` | NO | `100` | MUL |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | YES | `NULL` |  |  |  |
| `updated_at` | `datetime` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_block_template_sets_active` | nein | BTREE | `is_active` |
| `idx_offer_block_template_sets_sort` | nein | BTREE | `sort_order` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_offer_block_template_sets_code` | ja | BTREE | `code` |

### `offer_contact_assignments`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `contact_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `assignment_role` | `enum('processor','sales','contact','signature')` | NO | `'contact'` |  |  |  |
| `show_on_offer` | `tinyint(1)` | NO | `1` |  |  |  |
| `show_on_pdf` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `fk_offer_contact_assignments_contact` | nein | BTREE | `contact_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_offer_contact_role` | ja | BTREE | `offer_id`, `contact_id`, `assignment_role` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_contact_assignments_contact` | `contact_id` | `wenzel_contacts`.`id` | RESTRICT | RESTRICT |
| `fk_offer_contact_assignments_offer` | `offer_id` | `offers`.`id` | RESTRICT | CASCADE |

### `offer_customer_actions`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `action_type` | `enum('accepted','rejected','change_requested')` | NO |  | MUL |  |  |
| `reason` | `text` | YES | `NULL` |  |  |  |
| `customer_name` | `varchar(180)` | YES | `NULL` |  |  |  |
| `customer_email` | `varchar(190)` | YES | `NULL` |  |  |  |
| `ip_address` | `varchar(80)` | YES | `NULL` |  |  |  |
| `user_agent` | `varchar(500)` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_customer_actions_offer` | nein | BTREE | `offer_id` |
| `idx_offer_customer_actions_type` | nein | BTREE | `action_type` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_customer_actions_offer` | `offer_id` | `offers`.`id` | RESTRICT | CASCADE |

### `offer_documents`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `document_type` | `enum('pdf','attachment','calculation','export')` | NO | `'pdf'` |  |  |  |
| `archive_event` | `varchar(30)` | YES | `NULL` |  |  |  |
| `offer_status_snapshot` | `varchar(40)` | YES | `NULL` |  |  |  |
| `file_name` | `varchar(255)` | NO |  |  |  |  |
| `file_path` | `varchar(255)` | NO |  |  |  |  |
| `mime_type` | `varchar(120)` | YES | `NULL` |  |  |  |
| `file_size` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `sha256` | `char(64)` | YES | `NULL` |  |  |  |
| `archived_at` | `datetime` | YES | `NULL` |  |  |  |
| `is_immutable` | `tinyint(1)` | NO | `0` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_documents_archive` | nein | BTREE | `offer_id`, `archive_event`, `archived_at` |
| `idx_offer_documents_offer` | nein | BTREE | `offer_id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_documents_offer` | `offer_id` | `offers`.`id` | RESTRICT | CASCADE |

### `offer_freight_matrices`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(11)` | NO |  | PRI | auto_increment |  |
| `tenant_id` | `int(11)` | YES | `NULL` |  |  |  |
| `offer_id` | `int(11)` | NO |  | MUL |  |  |
| `block_instance_id` | `int(11)` | YES | `NULL` |  |  |  |
| `source_tariff_set_id` | `int(11)` | YES | `NULL` | MUL |  |  |
| `zone_model_id` | `int(11)` | YES | `NULL` | MUL |  |  |
| `name` | `varchar(255)` | NO |  |  |  |  |
| `origin_label` | `varchar(255)` | YES | `NULL` |  |  |  |
| `destination_label` | `varchar(255)` | YES | `NULL` |  |  |  |
| `freight_type` | `varchar(80)` | YES | `NULL` |  |  |  |
| `load_unit_code` | `varchar(80)` | YES | `NULL` |  |  |  |
| `load_unit_name` | `varchar(255)` | YES | `NULL` |  |  |  |
| `weight_from_kg` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `weight_to_kg` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `height_cm` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `stackable` | `varchar(20)` | YES | `NULL` |  |  |  |
| `price_basis` | `varchar(80)` | YES | `NULL` |  |  |  |
| `currency` | `varchar(10)` | NO | `'EUR'` |  |  |  |
| `valid_from` | `date` | YES | `NULL` |  |  |  |
| `valid_to` | `date` | YES | `NULL` |  |  |  |
| `status` | `varchar(40)` | NO | `'offer_specific'` |  |  |  |
| `is_customized` | `tinyint(1)` | NO | `0` |  |  |  |
| `created_by` | `int(11)` | YES | `NULL` |  |  |  |
| `updated_by` | `int(11)` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |
| `updated_at` | `datetime` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_freight_matrices_offer` | nein | BTREE | `offer_id`, `block_instance_id` |
| `idx_offer_freight_matrices_source` | nein | BTREE | `source_tariff_set_id` |
| `idx_offer_freight_matrices_zone_model` | nein | BTREE | `zone_model_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_freight_matrix_cells`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(11)` | NO |  | PRI | auto_increment |  |
| `offer_matrix_id` | `int(11)` | NO |  | MUL |  |  |
| `offer_matrix_row_id` | `int(11)` | NO |  | MUL |  |  |
| `source_zone_id` | `int(11)` | YES | `NULL` |  |  |  |
| `source_offer_line_id` | `int(11)` | YES | `NULL` | MUL |  |  |
| `zone_no` | `int(11)` | NO |  | MUL |  |  |
| `zone_label` | `varchar(120)` | YES | `NULL` |  |  |  |
| `price` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `currency` | `varchar(10)` | NO | `'EUR'` |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |
| `updated_at` | `datetime` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_freight_matrix_cells_line` | nein | BTREE | `source_offer_line_id` |
| `idx_offer_freight_matrix_cells_matrix` | nein | BTREE | `offer_matrix_id` |
| `idx_offer_freight_matrix_cells_row` | nein | BTREE | `offer_matrix_row_id` |
| `idx_offer_freight_matrix_cells_zone` | nein | BTREE | `zone_no`, `source_zone_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_freight_matrix_rows`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(11)` | NO |  | PRI | auto_increment |  |
| `offer_matrix_id` | `int(11)` | NO |  | MUL |  |  |
| `source_price_row_id` | `int(11)` | YES | `NULL` | MUL |  |  |
| `row_label` | `varchar(255)` | NO |  |  |  |  |
| `pallet_count` | `int(11)` | YES | `NULL` |  |  |  |
| `quantity_from` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `quantity_to` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `sort_order` | `int(11)` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |
| `updated_at` | `datetime` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_freight_matrix_rows_matrix` | nein | BTREE | `offer_matrix_id` |
| `idx_offer_freight_matrix_rows_source` | nein | BTREE | `source_price_row_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_freight_price_adjustments`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(11)` | NO |  | PRI | auto_increment |  |
| `offer_matrix_id` | `int(11)` | YES | `NULL` | MUL |  |  |
| `offer_id` | `int(11)` | NO |  | MUL |  |  |
| `block_instance_id` | `int(11)` | YES | `NULL` |  |  |  |
| `tariff_set_id` | `int(11)` | YES | `NULL` |  |  |  |
| `adjustment_type` | `varchar(40)` | NO | `'zone_percent'` |  |  |  |
| `percent_value` | `decimal(10,4)` | YES | `NULL` |  |  |  |
| `amount_value` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `zone_ids` | `text` | YES | `NULL` |  |  |  |
| `zone_numbers` | `text` | YES | `NULL` |  |  |  |
| `note` | `text` | YES | `NULL` |  |  |  |
| `created_by` | `int(11)` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_freight_adjustments_matrix` | nein | BTREE | `offer_matrix_id` |
| `idx_offer_freight_adjustments_offer` | nein | BTREE | `offer_id`, `block_instance_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_freight_tariff_lines`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `block_instance_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `tariff_set_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `zone_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `price_row_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `pallet_count` | `int(10) unsigned` | NO | `1` |  |  |  |
| `route_label` | `varchar(220)` | YES | `NULL` |  |  |  |
| `from_text` | `varchar(220)` | YES | `NULL` |  |  |  |
| `to_text` | `varchar(220)` | YES | `NULL` |  |  |  |
| `net_price` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `quantity` | `decimal(12,3)` | NO | `1.000` |  |  |  |
| `net_total` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `note` | `text` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `fk_offer_freight_lines_row` | nein | BTREE | `price_row_id` |
| `fk_offer_freight_lines_set` | nein | BTREE | `tariff_set_id` |
| `fk_offer_freight_lines_zone` | nein | BTREE | `zone_id` |
| `idx_offer_freight_tariff_lines_block` | nein | BTREE | `block_instance_id` |
| `idx_offer_freight_tariff_lines_offer` | nein | BTREE | `offer_id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_freight_lines_block` | `block_instance_id` | `offer_block_instances`.`id` | RESTRICT | SET NULL |
| `fk_offer_freight_lines_offer` | `offer_id` | `offers`.`id` | RESTRICT | CASCADE |
| `fk_offer_freight_lines_row` | `price_row_id` | `freight_tariff_price_rows`.`id` | RESTRICT | SET NULL |
| `fk_offer_freight_lines_set` | `tariff_set_id` | `freight_tariff_sets`.`id` | RESTRICT | SET NULL |
| `fk_offer_freight_lines_zone` | `zone_id` | `freight_tariff_zones`.`id` | RESTRICT | SET NULL |

### `offer_fuel_surcharge_table`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `valid_from` | `date` | NO |  | MUL |  |  |
| `valid_to` | `date` | YES | `NULL` |  |  |  |
| `diesel_price_from` | `decimal(10,4)` | YES | `NULL` |  |  |  |
| `diesel_price_to` | `decimal(10,4)` | YES | `NULL` |  |  |  |
| `surcharge_percent` | `decimal(7,4)` | NO |  |  |  |  |
| `source_url` | `varchar(500)` | YES | `NULL` |  |  |  |
| `adjustment_timing` | `varchar(220)` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_fuel_surcharge_active` | nein | BTREE | `is_active` |
| `idx_fuel_surcharge_valid` | nein | BTREE | `valid_from`, `valid_to` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_intermodal_geocode_cache`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `cache_key` | `char(40)` | NO |  | PRI |  |  |
| `query_text` | `varchar(500)` | NO |  |  |  |  |
| `country_codes` | `varchar(40)` | YES | `NULL` |  |  |  |
| `latitude` | `decimal(10,7)` | YES | `NULL` |  |  |  |
| `longitude` | `decimal(10,7)` | YES | `NULL` |  |  |  |
| `display_name` | `varchar(500)` | YES | `NULL` |  |  |  |
| `raw_json` | `longtext` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `cache_key` |

### `offer_intermodal_place_search_cache`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `cache_key` | `char(40)` | NO |  | PRI |  |  |
| `query_text` | `varchar(500)` | NO |  |  |  |  |
| `country_codes` | `varchar(40)` | YES | `NULL` |  |  |  |
| `raw_json` | `longtext` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `cache_key` |

### `offer_intermodal_terminals`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `code` | `varchar(80)` | YES | `NULL` | UNI |  |  |
| `name` | `varchar(190)` | NO |  |  |  |  |
| `direction` | `varchar(40)` | NO | `'both'` | MUL |  |  |
| `street` | `varchar(190)` | YES | `NULL` |  |  |  |
| `zip` | `varchar(30)` | YES | `NULL` |  |  |  |
| `city` | `varchar(120)` | YES | `NULL` |  |  |  |
| `country_code` | `varchar(5)` | YES | `NULL` |  |  |  |
| `latitude` | `decimal(10,7)` | YES | `NULL` |  |  |  |
| `longitude` | `decimal(10,7)` | YES | `NULL` |  |  |  |
| `notes` | `text` | YES | `NULL` |  |  |  |
| `sort_order` | `int(11)` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `created_at` | `datetime` | YES | `NULL` |  |  |  |
| `updated_at` | `datetime` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `idx_intermodal_terminals_active` | nein | BTREE | `is_active`, `sort_order` |
| `idx_intermodal_terminals_direction` | nein | BTREE | `direction` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_items`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `section_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `item_type` | `enum('position','text','subtotal','optional')` | NO | `'position'` |  |  |  |
| `title` | `varchar(240)` | NO |  |  |  |  |
| `description` | `mediumtext` | YES | `NULL` |  |  |  |
| `quantity` | `decimal(12,3)` | NO | `1.000` |  |  |  |
| `unit` | `varchar(40)` | YES | `NULL` |  |  |  |
| `unit_cost` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `unit_price` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `discount_percent` | `decimal(5,2)` | NO | `0.00` |  |  |  |
| `tax_rate` | `decimal(5,2)` | NO | `20.00` |  |  |  |
| `net_total` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `gross_total` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_optional` | `tinyint(1)` | NO | `0` |  |  |  |
| `calculation_json` | `longtext` | YES | `NULL` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_items_offer` | nein | BTREE | `offer_id` |
| `idx_offer_items_section` | nein | BTREE | `section_id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_items_offer` | `offer_id` | `offers`.`id` | RESTRICT | CASCADE |
| `fk_offer_items_section` | `section_id` | `offer_sections`.`id` | RESTRICT | SET NULL |

### `offer_locations`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `location_role` | `enum('pickup','delivery','both')` | NO | `'delivery'` |  |  |  |
| `name` | `varchar(180)` | YES | `NULL` |  |  |  |
| `street` | `varchar(180)` | YES | `NULL` |  |  |  |
| `zip` | `varchar(20)` | YES | `NULL` |  |  |  |
| `city` | `varchar(120)` | YES | `NULL` |  |  |  |
| `country_code` | `char(2)` | NO | `'AT'` |  |  |  |
| `contact_name` | `varchar(160)` | YES | `NULL` |  |  |  |
| `time_window` | `varchar(120)` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_locations_offer` | nein | BTREE | `offer_id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_locations_offer` | `offer_id` | `offers`.`id` | RESTRICT | CASCADE |

### `offer_mail_log`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `sent_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `to_email` | `varchar(255)` | NO |  |  |  |  |
| `cc_email` | `varchar(500)` | YES | `NULL` |  |  |  |
| `bcc_email` | `varchar(500)` | YES | `NULL` |  |  |  |
| `reply_to_email` | `varchar(255)` | YES | `NULL` |  |  |  |
| `subject` | `varchar(255)` | NO |  |  |  |  |
| `body` | `text` | YES | `NULL` |  |  |  |
| `attachment_filename` | `varchar(255)` | YES | `NULL` |  |  |  |
| `status` | `enum('sent','failed')` | NO | `'sent'` |  |  |  |
| `error_message` | `text` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  | MUL |  |  |
| `sender_connection_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `sender_mailbox_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `from_email` | `varchar(190)` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_mail_log_created` | nein | BTREE | `created_at` |
| `idx_offer_mail_log_offer` | nein | BTREE | `offer_id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_mail_log_offer` | `offer_id` | `offers`.`id` | RESTRICT | CASCADE |

### `offer_notes`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `user_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `note_text` | `longtext` | NO |  |  |  |  |
| `created_at` | `datetime` | NO |  | MUL |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_notes_created` | nein | BTREE | `created_at` |
| `idx_offer_notes_offer` | nein | BTREE | `offer_id` |
| `idx_offer_notes_user` | nein | BTREE | `user_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_rejection_reasons`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `label` | `varchar(190)` | NO |  |  |  |  |
| `sort_order` | `int(11)` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_rejection_reasons_active_sort` | nein | BTREE | `is_active`, `sort_order` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_sections`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `title` | `varchar(220)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_sections_offer` | nein | BTREE | `offer_id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_sections_offer` | `offer_id` | `offers`.`id` | RESTRICT | CASCADE |

### `offer_service_options`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `title` | `varchar(180)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `transit_time` | `varchar(120)` | YES | `NULL` |  |  |  |
| `price_mode` | `enum('absolute','percent','percent_freight','man_15','man_30','man_hour','on_request')` | NO | `'absolute'` |  |  |  |
| `price_value` | `decimal(12,4)` | YES | `NULL` |  |  |  |
| `minimum_value` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `linked_service_option_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `price_note` | `varchar(255)` | YES | `NULL` |  |  |  |
| `scale_json` | `longtext` | YES | `NULL` |  |  |  |
| `countries_json` | `longtext` | YES | `NULL` |  |  |  |
| `sector_codes_json` | `text` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_service_options_active_sort` | nein | BTREE | `is_active`, `sort_order`, `title` |
| `idx_offer_service_options_linked_service` | nein | BTREE | `linked_service_option_id` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_settings`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `setting_key` | `varchar(100)` | NO |  | UNI |  |  |
| `setting_value` | `longtext` | YES | `NULL` |  |  |  |
| `setting_type` | `varchar(50)` | NO | `'text'` |  |  |  |
| `label` | `varchar(150)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `id` |
| `setting_key` | ja | BTREE | `setting_key` |

### `offer_statuses`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `status_key` | `varchar(80)` | NO |  | UNI |  |  |
| `label` | `varchar(160)` | NO |  |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `is_final` | `tinyint(1)` | NO | `0` |  |  |  |
| `reminder_customer_enabled` | `tinyint(1)` | NO | `0` |  |  |  |
| `reminder_sales_enabled` | `tinyint(1)` | NO | `0` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `id` |
| `status_key` | ja | BTREE | `status_key` |

### `offer_structure_rules`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `area_key` | `varchar(80)` | NO |  | UNI |  |  |
| `label` | `varchar(180)` | NO |  |  |  |  |
| `parent_key` | `varchar(80)` | YES | `NULL` |  |  |  |
| `sort_order` | `int(11)` | NO | `100` |  |  |  |
| `numbering_enabled` | `tinyint(1)` | NO | `1` |  |  |  |
| `is_superblock` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `area_key` | ja | BTREE | `area_key` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_surcharge_types`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `code` | `varchar(80)` | NO |  | UNI |  |  |
| `name` | `varchar(180)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `calculation_type` | `enum('fixed','percent','table','text')` | NO | `'text'` |  |  |  |
| `default_value` | `decimal(12,4)` | YES | `NULL` |  |  |  |
| `unit` | `varchar(60)` | YES | `NULL` |  |  |  |
| `is_central` | `tinyint(1)` | NO | `1` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_svs_insurance_scale`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `goods_value_from` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `goods_value_to` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `price_per_shipment` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `currency` | `char(3)` | NO | `'EUR'` |  |  |  |
| `label` | `varchar(180)` | NO |  |  |  |  |
| `note` | `text` | YES | `NULL` |  |  |  |
| `requires_request` | `tinyint(1)` | NO | `0` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_templates`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `name` | `varchar(180)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `template_type` | `enum('standard','project','framework','service')` | NO | `'standard'` | MUL |  |  |
| `intro_text` | `mediumtext` | YES | `NULL` |  |  |  |
| `footer_text` | `mediumtext` | YES | `NULL` |  |  |  |
| `terms_text` | `mediumtext` | YES | `NULL` |  |  |  |
| `is_default` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_templates_active` | nein | BTREE | `is_active` |
| `idx_offer_templates_type` | nein | BTREE | `template_type` |
| `PRIMARY` | ja | BTREE | `id` |

### `offer_text_templates`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `block_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `title` | `varchar(180)` | NO |  |  |  |  |
| `freight_type` | `varchar(40)` | NO | `'general'` | MUL |  |  |
| `content` | `mediumtext` | NO |  |  |  |  |
| `text_align` | `enum('left','justify','center','right')` | NO | `'left'` |  |  |  |
| `is_default` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |
| `updated_at` | `datetime` | NO | `current_timestamp()` |  | on update current_timestamp() |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_offer_text_templates_active` | nein | BTREE | `is_active` |
| `idx_offer_text_templates_block` | nein | BTREE | `block_id` |
| `idx_offer_text_templates_freight` | nein | BTREE | `freight_type` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_offer_text_templates_block` | `block_id` | `offer_blocks`.`id` | RESTRICT | SET NULL |

### `permissions`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `code` | `varchar(120)` | NO |  | UNI |  |  |
| `name` | `varchar(150)` | NO |  |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `category` | `varchar(80)` | NO |  |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `PRIMARY` | ja | BTREE | `id` |

### `price_adjustment_runs`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `title` | `varchar(180)` | NO |  |  |  |  |
| `adjustment_percent` | `decimal(8,3)` | NO | `0.000` |  |  |  |
| `scope` | `enum('all','matrix','blocks','offers','svs')` | NO | `'all'` |  |  |  |
| `country_code` | `char(2)` | YES | `NULL` | MUL |  |  |
| `tariff_set_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `apply_to_matrices` | `tinyint(1)` | NO | `1` |  |  |  |
| `apply_to_block_defaults` | `tinyint(1)` | NO | `1` |  |  |  |
| `apply_to_offer_blocks` | `tinyint(1)` | NO | `0` |  |  |  |
| `apply_to_offer_freight_lines` | `tinyint(1)` | NO | `0` |  |  |  |
| `apply_to_svs` | `tinyint(1)` | NO | `1` |  |  |  |
| `round_to_decimals` | `tinyint(3) unsigned` | NO | `2` |  |  |  |
| `note` | `text` | YES | `NULL` |  |  |  |
| `affected_matrices` | `int(10) unsigned` | NO | `0` |  |  |  |
| `affected_matrix_prices` | `int(10) unsigned` | NO | `0` |  |  |  |
| `affected_block_defaults` | `int(10) unsigned` | NO | `0` |  |  |  |
| `affected_offer_blocks` | `int(10) unsigned` | NO | `0` |  |  |  |
| `affected_offer_freight_lines` | `int(10) unsigned` | NO | `0` |  |  |  |
| `affected_svs_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  | MUL |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_price_adjustment_runs_country` | nein | BTREE | `country_code` |
| `idx_price_adjustment_runs_created` | nein | BTREE | `created_at` |
| `PRIMARY` | ja | BTREE | `id` |

### `price_adjustment_run_items`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `run_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `item_type` | `varchar(80)` | NO |  |  |  |  |
| `item_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `old_value` | `decimal(14,4)` | YES | `NULL` |  |  |  |
| `new_value` | `decimal(14,4)` | YES | `NULL` |  |  |  |
| `description` | `varchar(255)` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_price_adjustment_run_items_run` | nein | BTREE | `run_id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_price_adjustment_run_items_run` | `run_id` | `price_adjustment_runs`.`id` | RESTRICT | CASCADE |

### `public_lead_requests`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `token` | `varchar(80)` | NO |  | UNI |  |  |
| `lead_id` | `bigint(20) unsigned` | YES | `NULL` | MUL |  |  |
| `customer_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `customer_contact_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `company_name` | `varchar(255)` | NO |  |  |  |  |
| `contact_name` | `varchar(255)` | NO |  |  |  |  |
| `email` | `varchar(255)` | NO |  | MUL |  |  |
| `phone` | `varchar(120)` | NO |  |  |  |  |
| `street` | `varchar(255)` | YES | `NULL` |  |  |  |
| `zip` | `varchar(30)` | YES | `NULL` |  |  |  |
| `city` | `varchar(120)` | YES | `NULL` |  |  |  |
| `country_code` | `varchar(5)` | YES | `NULL` |  |  |  |
| `uid_number` | `varchar(60)` | YES | `NULL` |  |  |  |
| `service_type` | `varchar(80)` | NO |  |  |  |  |
| `pickup_company` | `varchar(255)` | YES | `NULL` |  |  |  |
| `pickup_street` | `varchar(255)` | YES | `NULL` |  |  |  |
| `pickup_zip` | `varchar(30)` | NO |  |  |  |  |
| `pickup_city` | `varchar(120)` | NO |  |  |  |  |
| `pickup_country` | `varchar(5)` | NO |  |  |  |  |
| `pickup_equipment` | `varchar(80)` | YES | `NULL` |  |  |  |
| `pickup_date` | `date` | YES | `NULL` |  |  |  |
| `pickup_time_window` | `varchar(120)` | YES | `NULL` |  |  |  |
| `delivery_company` | `varchar(255)` | YES | `NULL` |  |  |  |
| `delivery_street` | `varchar(255)` | YES | `NULL` |  |  |  |
| `delivery_zip` | `varchar(30)` | NO |  |  |  |  |
| `delivery_city` | `varchar(120)` | NO |  |  |  |  |
| `delivery_country` | `varchar(5)` | NO |  |  |  |  |
| `delivery_equipment` | `varchar(80)` | YES | `NULL` |  |  |  |
| `delivery_date` | `date` | YES | `NULL` |  |  |  |
| `delivery_time_window` | `varchar(120)` | YES | `NULL` |  |  |  |
| `package_count` | `int(10) unsigned` | NO | `1` |  |  |  |
| `package_type` | `varchar(80)` | NO |  |  |  |  |
| `weight_kg` | `decimal(12,2)` | NO | `0.00` |  |  |  |
| `stackable` | `varchar(20)` | NO | `'unknown'` |  |  |  |
| `dangerous_goods` | `tinyint(1)` | NO | `0` |  |  |  |
| `length_cm` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `width_cm` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `height_cm` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `loading_meter` | `decimal(12,3)` | YES | `NULL` |  |  |  |
| `volume_m3` | `decimal(12,3)` | YES | `NULL` |  |  |  |
| `goods_value` | `decimal(12,2)` | YES | `NULL` |  |  |  |
| `goods_description` | `text` | YES | `NULL` |  |  |  |
| `frequency` | `varchar(80)` | YES | `NULL` |  |  |  |
| `target_price` | `varchar(120)` | YES | `NULL` |  |  |  |
| `current_forwarder` | `varchar(255)` | YES | `NULL` |  |  |  |
| `notes` | `longtext` | YES | `NULL` |  |  |  |
| `privacy_accepted` | `tinyint(1)` | NO | `0` |  |  |  |
| `phone_contact_requested` | `tinyint(1)` | NO | `0` |  |  |  |
| `remote_ip` | `varchar(64)` | YES | `NULL` |  |  |  |
| `user_agent` | `varchar(255)` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  | MUL |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_public_lead_requests_contact` | nein | BTREE | `customer_contact_id` |
| `idx_public_lead_requests_created` | nein | BTREE | `created_at` |
| `idx_public_lead_requests_customer` | nein | BTREE | `customer_id` |
| `idx_public_lead_requests_email` | nein | BTREE | `email` |
| `idx_public_lead_requests_lead` | nein | BTREE | `lead_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `token` | ja | BTREE | `token` |

### `public_lead_request_files`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `request_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `lead_id` | `bigint(20) unsigned` | YES | `NULL` | MUL |  |  |
| `original_name` | `varchar(255)` | NO |  |  |  |  |
| `stored_name` | `varchar(255)` | NO |  |  |  |  |
| `mime_type` | `varchar(150)` | NO |  |  |  |  |
| `file_size` | `bigint(20) unsigned` | NO | `0` |  |  |  |
| `storage_path` | `varchar(500)` | NO |  |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_public_lead_request_files_lead` | nein | BTREE | `lead_id` |
| `idx_public_lead_request_files_request` | nein | BTREE | `request_id`, `created_at`, `id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_public_request_files_request` | `request_id` | `public_lead_requests`.`id` | RESTRICT | CASCADE |

### `revenue_facts`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `source` | `varchar(30)` | NO |  | MUL |  |  |
| `external_revenue_id` | `varchar(500)` | NO |  |  |  |  |
| `external_address_id` | `varchar(190)` | NO |  |  |  |  |
| `source_customer_number` | `varchar(100)` | YES | `NULL` |  |  |  |
| `source_customer_name` | `varchar(255)` | YES | `NULL` |  |  |  |
| `source_team` | `varchar(190)` | YES | `NULL` | MUL |  |  |
| `source_dispatcher` | `varchar(190)` | YES | `NULL` | MUL |  |  |
| `period_month` | `date` | NO |  | MUL |  |  |
| `service_date` | `date` | YES | `NULL` | MUL |  |  |
| `calendar_week` | `tinyint(3) unsigned` | YES | `NULL` | MUL |  |  |
| `currency_code` | `char(3)` | NO | `'EUR'` |  |  |  |
| `revenue` | `decimal(18,4)` | NO | `0.0000` |  |  |  |
| `costs` | `decimal(18,4)` | NO | `0.0000` |  |  |  |
| `contribution_margin` | `decimal(18,4)` | NO | `0.0000` |  |  |  |
| `contribution_margin_percent_imported` | `decimal(12,6)` | YES | `NULL` |  |  |  |
| `contribution_margin_calculated` | `decimal(18,4)` | NO | `0.0000` |  |  |  |
| `customer_external_id` | `bigint(20) unsigned` | YES | `NULL` | MUL |  |  |
| `customer_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `customer_address_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `import_file_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `source_updated_at` | `datetime` | YES | `NULL` |  |  |  |
| `row_hash` | `char(64)` | NO |  |  |  |  |
| `quality_flags_json` | `longtext` | YES | `NULL` |  |  |  |
| `raw_json` | `longtext` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `fk_revenue_fact_external` | nein | BTREE | `customer_external_id` |
| `idx_revenue_fact_address` | nein | BTREE | `customer_address_id`, `period_month` |
| `idx_revenue_fact_calendar_week` | nein | BTREE | `calendar_week`, `period_month` |
| `idx_revenue_fact_customer` | nein | BTREE | `customer_id`, `period_month` |
| `idx_revenue_fact_dispatcher` | nein | BTREE | `source_dispatcher`, `period_month` |
| `idx_revenue_fact_external_address` | nein | BTREE | `source`, `external_address_id` |
| `idx_revenue_fact_import` | nein | BTREE | `import_file_id` |
| `idx_revenue_fact_period` | nein | BTREE | `period_month`, `source` |
| `idx_revenue_fact_service_date` | nein | BTREE | `service_date`, `source` |
| `idx_revenue_fact_team` | nein | BTREE | `source_team`, `period_month` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_revenue_fact_source_id` | ja | BTREE | `source`, `external_revenue_id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_revenue_fact_address` | `customer_address_id` | `customer_addresses`.`id` | RESTRICT | SET NULL |
| `fk_revenue_fact_customer` | `customer_id` | `customers`.`id` | RESTRICT | SET NULL |
| `fk_revenue_fact_external` | `customer_external_id` | `customer_external_ids`.`id` | RESTRICT | SET NULL |
| `fk_revenue_fact_import` | `import_file_id` | `revenue_import_files`.`id` | RESTRICT | RESTRICT |

### `revenue_import_errors`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `import_file_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `source_row_number` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `error_code` | `varchar(80)` | NO |  |  |  |  |
| `error_message` | `text` | NO |  |  |  |  |
| `row_json` | `longtext` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_revenue_import_error_file` | nein | BTREE | `import_file_id`, `source_row_number` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_revenue_import_error_file` | `import_file_id` | `revenue_import_files`.`id` | RESTRICT | CASCADE |

### `revenue_import_files`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `profile_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `profile_version` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `detected_source` | `varchar(30)` | YES | `NULL` |  |  |  |
| `original_filename` | `varchar(255)` | NO |  |  |  |  |
| `stored_path` | `varchar(700)` | YES | `NULL` |  |  |  |
| `archive_path` | `varchar(700)` | YES | `NULL` |  |  |  |
| `file_size` | `bigint(20) unsigned` | NO | `0` |  |  |  |
| `sha256` | `char(64)` | NO |  | UNI |  |  |
| `status` | `varchar(40)` | NO | `'queued'` | MUL |  |  |
| `header_json` | `longtext` | YES | `NULL` |  |  |  |
| `total_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `inserted_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `updated_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `unchanged_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `unmatched_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `warning_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `error_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `error_reference` | `varchar(80)` | YES | `NULL` |  |  |  |
| `error_message` | `text` | YES | `NULL` |  |  |  |
| `started_at` | `datetime` | YES | `NULL` |  |  |  |
| `finished_at` | `datetime` | YES | `NULL` |  |  |  |
| `imported_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_revenue_import_profile` | nein | BTREE | `profile_id`, `created_at` |
| `idx_revenue_import_status` | nein | BTREE | `status`, `created_at` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_revenue_import_sha256` | ja | BTREE | `sha256` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_revenue_import_profile` | `profile_id` | `revenue_import_profiles`.`id` | RESTRICT | SET NULL |

### `revenue_import_profiles`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `name` | `varchar(190)` | NO |  | MUL |  |  |
| `source_mode` | `varchar(30)` | NO | `'column'` |  |  |  |
| `fixed_source` | `varchar(30)` | YES | `NULL` |  |  |  |
| `version_no` | `int(10) unsigned` | NO | `1` |  |  |  |
| `filename_pattern` | `varchar(255)` | YES | `NULL` |  |  |  |
| `delimiter_char` | `varchar(10)` | YES | `NULL` |  |  |  |
| `enclosure_char` | `varchar(10)` | NO | `'"'` |  |  |  |
| `escape_char` | `varchar(10)` | NO | `'\\'` |  |  |  |
| `encoding_name` | `varchar(40)` | NO | `'auto'` |  |  |  |
| `has_header` | `tinyint(1)` | NO | `1` |  |  |  |
| `parser_mode` | `varchar(30)` | NO | `'header'` |  |  |  |
| `tail_field_count` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `tail_headers_json` | `longtext` | YES | `NULL` |  |  |  |
| `mapping_json` | `longtext` | NO |  |  |  |  |
| `required_fields_json` | `longtext` | YES | `NULL` |  |  |  |
| `detection_json` | `longtext` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_revenue_profile_active` | nein | BTREE | `is_active`, `source_mode` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_revenue_profile_name_version` | ja | BTREE | `name`, `version_no` |

### `roles`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `name` | `varchar(100)` | NO |  |  |  |  |
| `code` | `varchar(80)` | NO |  | UNI |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `is_system` | `tinyint(1)` | NO | `0` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `code` | ja | BTREE | `code` |
| `PRIMARY` | ja | BTREE | `id` |

### `role_permissions`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `role_id` | `int(10) unsigned` | NO |  | PRI |  |  |
| `permission_id` | `int(10) unsigned` | NO |  | PRI |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `role_id`, `permission_id` |

### `route_distance_cache`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `cache_key` | `char(64)` | NO |  | PRI |  |  |
| `sender_latitude` | `decimal(10,7)` | NO |  |  |  |  |
| `sender_longitude` | `decimal(10,7)` | NO |  |  |  |  |
| `recipient_latitude` | `decimal(10,7)` | NO |  |  |  |  |
| `recipient_longitude` | `decimal(10,7)` | NO |  |  |  |  |
| `distance_m` | `int(10) unsigned` | NO |  |  |  |  |
| `duration_s` | `int(10) unsigned` | NO | `0` |  |  |  |
| `provider` | `varchar(100)` | NO |  |  |  |  |
| `raw_json` | `longtext` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  | MUL |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_route_distance_updated` | nein | BTREE | `updated_at` |
| `PRIMARY` | ja | BTREE | `cache_key` |

### `route_distance_geocode_cache`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `cache_key` | `char(64)` | NO |  | PRI |  |  |
| `query_text` | `varchar(700)` | NO |  |  |  |  |
| `country_code` | `char(2)` | YES | `NULL` |  |  |  |
| `latitude` | `decimal(10,7)` | YES | `NULL` |  |  |  |
| `longitude` | `decimal(10,7)` | YES | `NULL` |  |  |  |
| `display_name` | `varchar(700)` | YES | `NULL` |  |  |  |
| `precision_code` | `varchar(30)` | NO | `'address'` |  |  |  |
| `raw_json` | `longtext` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  | MUL |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_route_geocode_updated` | nein | BTREE | `updated_at` |
| `PRIMARY` | ja | BTREE | `cache_key` |

### `shippingnet_company_import_files`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `original_filename` | `varchar(255)` | NO |  |  |  |  |
| `stored_path` | `varchar(700)` | YES | `NULL` |  |  |  |
| `archive_path` | `varchar(700)` | YES | `NULL` |  |  |  |
| `sha256` | `char(64)` | NO |  | MUL |  |  |
| `file_size` | `bigint(20) unsigned` | NO | `0` |  |  |  |
| `status` | `varchar(40)` | NO | `'processing'` | MUL |  |  |
| `header_json` | `longtext` | YES | `NULL` |  |  |  |
| `total_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `eligible_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `unique_uid_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `companies_created` | `int(10) unsigned` | NO | `0` |  |  |  |
| `companies_updated` | `int(10) unsigned` | NO | `0` |  |  |  |
| `companies_existing` | `int(10) unsigned` | NO | `0` |  |  |  |
| `project_addresses_created` | `int(10) unsigned` | NO | `0` |  |  |  |
| `mappings_created` | `int(10) unsigned` | NO | `0` |  |  |  |
| `mappings_updated` | `int(10) unsigned` | NO | `0` |  |  |  |
| `skipped_no_uid` | `int(10) unsigned` | NO | `0` |  |  |  |
| `skipped_not_customer` | `int(10) unsigned` | NO | `0` |  |  |  |
| `skipped_inactive` | `int(10) unsigned` | NO | `0` |  |  |  |
| `invalid_uid_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `vies_unavailable_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `warning_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `error_rows` | `int(10) unsigned` | NO | `0` |  |  |  |
| `error_reference` | `varchar(80)` | YES | `NULL` |  |  |  |
| `error_message` | `text` | YES | `NULL` |  |  |  |
| `report_mail_status` | `varchar(30)` | NO | `'not_configured'` |  |  |  |
| `report_mail_recipients` | `text` | YES | `NULL` |  |  |  |
| `report_mail_sent_at` | `datetime` | YES | `NULL` |  |  |  |
| `report_mail_error` | `text` | YES | `NULL` |  |  |  |
| `started_at` | `datetime` | YES | `NULL` |  |  |  |
| `finished_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_sn_company_import_sha` | nein | BTREE | `sha256` |
| `idx_sn_company_import_status` | nein | BTREE | `status`, `created_at` |
| `PRIMARY` | ja | BTREE | `id` |

### `shippingnet_company_import_rows`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `import_file_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `source_row_number` | `int(10) unsigned` | NO |  |  |  |  |
| `orgunit_id` | `varchar(100)` | YES | `NULL` |  |  |  |
| `business_partner_number` | `varchar(100)` | YES | `NULL` |  |  |  |
| `uid_input` | `varchar(64)` | YES | `NULL` |  |  |  |
| `uid_normalized` | `varchar(64)` | YES | `NULL` | MUL |  |  |
| `source_name` | `varchar(500)` | YES | `NULL` |  |  |  |
| `action_code` | `varchar(80)` | NO |  |  |  |  |
| `row_status` | `varchar(30)` | NO |  |  |  |  |
| `vies_status` | `varchar(40)` | YES | `NULL` |  |  |  |
| `vies_message` | `varchar(500)` | YES | `NULL` |  |  |  |
| `customer_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `customer_address_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `message` | `varchar(1000)` | YES | `NULL` |  |  |  |
| `source_json` | `longtext` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_sn_company_import_rows_customer` | nein | BTREE | `customer_id`, `customer_address_id` |
| `idx_sn_company_import_rows_file` | nein | BTREE | `import_file_id`, `source_row_number` |
| `idx_sn_company_import_rows_uid` | nein | BTREE | `uid_normalized` |
| `PRIMARY` | ja | BTREE | `id` |

### `shippingnet_orgunit_state`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `external_orgunit_id` | `varchar(100)` | NO |  | UNI |  |  |
| `business_partner_number` | `varchar(100)` | NO |  | MUL |  |  |
| `uid_normalized` | `varchar(64)` | NO |  | MUL |  |  |
| `customer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `customer_address_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `source_hash` | `char(64)` | NO |  |  |  |  |
| `source_modified_at` | `datetime` | YES | `NULL` |  |  |  |
| `source_snapshot_json` | `longtext` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `last_import_file_id` | `bigint(20) unsigned` | YES | `NULL` | MUL |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `fk_shippingnet_orgunit_address` | nein | BTREE | `customer_address_id` |
| `fk_shippingnet_orgunit_import` | nein | BTREE | `last_import_file_id` |
| `idx_shippingnet_orgunit_bp` | nein | BTREE | `business_partner_number` |
| `idx_shippingnet_orgunit_customer` | nein | BTREE | `customer_id`, `customer_address_id` |
| `idx_shippingnet_orgunit_uid` | nein | BTREE | `uid_normalized` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_shippingnet_orgunit_id` | ja | BTREE | `external_orgunit_id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_shippingnet_orgunit_address` | `customer_address_id` | `customer_addresses`.`id` | RESTRICT | SET NULL |
| `fk_shippingnet_orgunit_customer` | `customer_id` | `customers`.`id` | RESTRICT | CASCADE |
| `fk_shippingnet_orgunit_import` | `last_import_file_id` | `company_import_files`.`id` | RESTRICT | SET NULL |

### `spot_price_requests`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `offer_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `block_instance_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `customer_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `customer_contact_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `request_type` | `varchar(20)` | NO | `'ltl'` |  |  |  |
| `status_code` | `varchar(40)` | NO | `'submitted'` | MUL |  |  |
| `source_code` | `varchar(30)` | NO | `'quick'` |  |  |  |
| `title` | `varchar(255)` | NO | `''` |  |  |  |
| `data_json` | `longtext` | YES | `NULL` |  |  |  |
| `dispatcher_note` | `text` | YES | `NULL` |  |  |  |
| `dispatcher_price` | `varchar(120)` | YES | `NULL` |  |  |  |
| `locked_by` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `locked_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `responded_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `responded_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |
| `updated_at` | `datetime` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_spot_price_block` | nein | BTREE | `block_instance_id` |
| `idx_spot_price_customer` | nein | BTREE | `customer_id` |
| `idx_spot_price_lock` | nein | BTREE | `locked_by`, `locked_at` |
| `idx_spot_price_offer` | nein | BTREE | `offer_id` |
| `idx_spot_price_status` | nein | BTREE | `status_code` |
| `PRIMARY` | ja | BTREE | `id` |

### `spot_price_request_dispatchers`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `request_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `user_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `mail_status` | `varchar(30)` | NO | `'pending'` |  |  |  |
| `mail_error` | `text` | YES | `NULL` |  |  |  |
| `sent_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO | `current_timestamp()` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_spot_dispatcher_user` | nein | BTREE | `user_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_spot_request_dispatcher` | ja | BTREE | `request_id`, `user_id` |

### `system_snapshots`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `user_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `snapshot_token` | `varchar(80)` | NO |  | UNI |  |  |
| `storage_path` | `varchar(500)` | NO |  |  |  |  |
| `note` | `varchar(500)` | YES | `NULL` |  |  |  |
| `table_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `row_count` | `bigint(20) unsigned` | NO | `0` |  |  |  |
| `created_at` | `datetime` | NO |  | MUL |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_system_snapshots_created` | nein | BTREE | `created_at` |
| `idx_system_snapshots_user` | nein | BTREE | `user_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_system_snapshots_token` | ja | BTREE | `snapshot_token` |

### `tenders`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `customer_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `customer_contact_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `title` | `varchar(255)` | NO |  |  |  |  |
| `tender_link` | `text` | YES | `NULL` |  |  |  |
| `status_code` | `varchar(40)` | NO | `'draft'` | MUL |  |  |
| `priority_code` | `varchar(30)` | NO | `'normal'` |  |  |  |
| `submission_deadline` | `datetime` | YES | `NULL` |  |  |  |
| `reminder_days_before` | `int(10) unsigned` | NO | `3` |  |  |  |
| `owner_user_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `processor_contact_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `sales_contact_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `description` | `mediumtext` | YES | `NULL` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  | MUL |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_tenders_created` | nein | BTREE | `created_at` |
| `idx_tenders_customer` | nein | BTREE | `customer_id` |
| `idx_tenders_owner` | nein | BTREE | `owner_user_id` |
| `idx_tenders_status_deadline` | nein | BTREE | `status_code`, `submission_deadline` |
| `PRIMARY` | ja | BTREE | `id` |

### `tender_activity_log`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `tender_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `actor_user_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `event_type` | `varchar(80)` | NO |  |  |  |  |
| `message` | `text` | YES | `NULL` |  |  |  |
| `metadata_json` | `longtext` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_tender_activity_tender` | nein | BTREE | `tender_id`, `created_at`, `id` |
| `PRIMARY` | ja | BTREE | `id` |

### `tender_documents`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `tender_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `document_group` | `varchar(30)` | NO | `'original'` |  |  |  |
| `original_name` | `varchar(255)` | NO |  |  |  |  |
| `storage_path` | `varchar(500)` | NO |  |  |  |  |
| `mime_type` | `varchar(120)` | YES | `NULL` |  |  |  |
| `size_bytes` | `bigint(20) unsigned` | NO | `0` |  |  |  |
| `version_no` | `int(10) unsigned` | NO | `1` |  |  |  |
| `note` | `text` | YES | `NULL` |  |  |  |
| `uploaded_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_tender_documents_tender` | nein | BTREE | `tender_id`, `document_group`, `created_at` |
| `PRIMARY` | ja | BTREE | `id` |

### `tender_general_reminders`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `tender_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `reminder_kind` | `varchar(40)` | NO | `'deadline_before'` |  |  |  |
| `title` | `varchar(190)` | NO | `''` |  |  |  |
| `offset_value` | `int(10) unsigned` | NO | `3` |  |  |  |
| `offset_unit` | `varchar(20)` | NO | `'days'` |  |  |  |
| `recipient_mode` | `varchar(40)` | NO | `'owner'` |  |  |  |
| `status_code` | `varchar(30)` | NO | `'active'` | MUL |  |  |
| `last_sent_at` | `datetime` | YES | `NULL` |  |  |  |
| `sent_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `updated_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_tender_general_reminders_due` | nein | BTREE | `status_code`, `last_sent_at` |
| `idx_tender_general_reminders_tender` | nein | BTREE | `tender_id`, `status_code`, `reminder_kind` |
| `PRIMARY` | ja | BTREE | `id` |

### `tender_mail_log`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `tender_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `request_id` | `bigint(20) unsigned` | YES | `NULL` | MUL |  |  |
| `sent_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `to_email` | `text` | NO |  |  |  |  |
| `subject` | `varchar(255)` | NO |  |  |  |  |
| `body` | `longtext` | YES | `NULL` |  |  |  |
| `status` | `varchar(30)` | NO |  |  |  |  |
| `error_message` | `text` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_tender_mail_log_request` | nein | BTREE | `request_id`, `created_at`, `id` |
| `idx_tender_mail_log_tender` | nein | BTREE | `tender_id`, `created_at`, `id` |
| `PRIMARY` | ja | BTREE | `id` |

### `tender_price_requests`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `tender_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `request_type` | `varchar(50)` | NO | `'price_request'` |  |  |  |
| `reference_text` | `varchar(190)` | NO |  |  |  |  |
| `assigned_contact_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `assigned_user_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `status_code` | `varchar(40)` | NO | `'open'` |  |  |  |
| `internal_due_at` | `datetime` | YES | `NULL` |  |  |  |
| `description` | `mediumtext` | YES | `NULL` |  |  |  |
| `access_token` | `varchar(96)` | NO |  | UNI |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `accepted_message_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `accepted_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `accepted_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_tender_price_requests_contact` | nein | BTREE | `assigned_contact_id` |
| `idx_tender_price_requests_tender` | nein | BTREE | `tender_id`, `status_code`, `internal_due_at` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_tender_request_token` | ja | BTREE | `access_token` |

### `tender_price_request_documents`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `request_id` | `bigint(20) unsigned` | NO |  | PRI |  |  |
| `document_id` | `bigint(20) unsigned` | NO |  | PRI |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_tender_request_docs_document` | nein | BTREE | `document_id` |
| `PRIMARY` | ja | BTREE | `request_id`, `document_id` |

### `tender_price_request_messages`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `request_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `sender_user_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `sender_contact_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `sender_name` | `varchar(190)` | YES | `NULL` |  |  |  |
| `sender_email` | `varchar(190)` | YES | `NULL` |  |  |  |
| `message_text` | `mediumtext` | NO |  |  |  |  |
| `is_result` | `tinyint(1)` | NO | `0` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_tender_messages_request` | nein | BTREE | `request_id`, `created_at`, `id` |
| `idx_tender_messages_result` | nein | BTREE | `request_id`, `is_result` |
| `PRIMARY` | ja | BTREE | `id` |

### `tender_price_request_message_attachments`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `message_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `request_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `tender_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `original_name` | `varchar(255)` | NO |  |  |  |  |
| `storage_path` | `varchar(500)` | NO |  |  |  |  |
| `mime_type` | `varchar(120)` | YES | `NULL` |  |  |  |
| `size_bytes` | `bigint(20) unsigned` | NO | `0` |  |  |  |
| `uploaded_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_tender_msg_attach_message` | nein | BTREE | `message_id`, `created_at`, `id` |
| `idx_tender_msg_attach_request` | nein | BTREE | `request_id`, `created_at`, `id` |
| `idx_tender_msg_attach_tender` | nein | BTREE | `tender_id`, `created_at`, `id` |
| `PRIMARY` | ja | BTREE | `id` |

### `tender_reminders`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `tender_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `reminder_type` | `varchar(40)` | NO | `'deadline'` |  |  |  |
| `sent_to` | `varchar(255)` | YES | `NULL` |  |  |  |
| `status` | `varchar(30)` | NO | `'planned'` |  |  |  |
| `error_message` | `text` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `rule_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `title` | `varchar(190)` | YES | `NULL` |  |  |  |
| `scheduled_for` | `datetime` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_tender_reminders_tender` | nein | BTREE | `tender_id`, `reminder_type`, `created_at` |
| `PRIMARY` | ja | BTREE | `id` |

### `trusted_networks`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `name` | `varchar(150)` | NO |  |  |  |  |
| `ip_address` | `varchar(45)` | YES | `NULL` |  |  |  |
| `cidr_range` | `varchar(50)` | YES | `NULL` |  |  |  |
| `location_name` | `varchar(150)` | YES | `NULL` |  |  |  |
| `description` | `text` | YES | `NULL` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` | MUL |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_trusted_networks_active` | nein | BTREE | `is_active` |
| `PRIMARY` | ja | BTREE | `id` |

### `users`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `username` | `varchar(100)` | NO |  | UNI |  |  |
| `email` | `varchar(190)` | NO |  | UNI |  |  |
| `reply_to_email` | `varchar(190)` | YES | `NULL` |  |  |  |
| `send_as_email` | `varchar(190)` | YES | `NULL` |  |  |  |
| `send_as_name` | `varchar(190)` | YES | `NULL` |  |  |  |
| `m365_email` | `varchar(190)` | YES | `NULL` | MUL |  |  |
| `m365_display_name` | `varchar(190)` | YES | `NULL` |  |  |  |
| `name` | `varchar(190)` | NO |  |  |  |  |
| `signature_text` | `text` | YES | `NULL` |  |  |  |
| `wenzel_contact_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `password_hash` | `varchar(255)` | NO |  |  |  |  |
| `status` | `enum('invited','active','locked','disabled')` | NO | `'invited'` |  |  |  |
| `two_factor_enabled` | `tinyint(1)` | NO | `0` |  |  |  |
| `two_factor_secret_encrypted` | `text` | YES | `NULL` |  |  |  |
| `two_factor_confirmed_at` | `datetime` | YES | `NULL` |  |  |  |
| `recovery_codes_json` | `longtext` | YES | `NULL` |  |  |  |
| `force_password_change` | `tinyint(1)` | NO | `0` |  |  |  |
| `force_two_factor_setup` | `tinyint(1)` | NO | `1` |  |  |  |
| `failed_login_count` | `int(10) unsigned` | NO | `0` |  |  |  |
| `locked_until` | `datetime` | YES | `NULL` |  |  |  |
| `last_login_at` | `datetime` | YES | `NULL` |  |  |  |
| `m365_last_login_at` | `datetime` | YES | `NULL` |  |  |  |
| `last_login_ip` | `varchar(45)` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_users_m365_email` | nein | BTREE | `m365_email` |
| `idx_users_wenzel_contact_id` | nein | BTREE | `wenzel_contact_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_users_email` | ja | BTREE | `email` |
| `uq_users_username` | ja | BTREE | `username` |

### `user_invitation_tokens`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `user_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `token_hash` | `char(64)` | NO |  | UNI |  |  |
| `created_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `expires_at` | `datetime` | NO |  | MUL |  |  |
| `used_at` | `datetime` | YES | `NULL` |  |  |  |
| `sent_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_user_invitation_tokens_expires` | nein | BTREE | `expires_at` |
| `idx_user_invitation_tokens_user` | nein | BTREE | `user_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_user_invitation_tokens_hash` | ja | BTREE | `token_hash` |

### `user_m365_calendar_connections`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `user_id` | `bigint(20) unsigned` | NO |  | UNI |  |  |
| `microsoft_email` | `varchar(190)` | YES | `NULL` |  |  |  |
| `access_token` | `mediumtext` | YES | `NULL` |  |  |  |
| `refresh_token` | `mediumtext` | YES | `NULL` |  |  |  |
| `token_expires_at` | `int(10) unsigned` | NO | `0` |  |  |  |
| `calendar_id` | `varchar(255)` | YES | `NULL` |  |  |  |
| `calendar_name` | `varchar(190)` | NO | `'Wenzel Offer'` |  |  |  |
| `appointment_calendar_id` | `varchar(255)` | YES | `NULL` |  |  |  |
| `appointment_calendar_name` | `varchar(190)` | NO | `'Wenzel WeConnect'` |  |  |  |
| `lead_calendar_id` | `varchar(255)` | YES | `NULL` |  |  |  |
| `lead_calendar_name` | `varchar(190)` | NO | `'Wenzel WeLead'` |  |  |  |
| `connection_status` | `varchar(30)` | NO | `'connected'` |  |  |  |
| `last_error` | `text` | YES | `NULL` |  |  |  |
| `connected_at` | `datetime` | YES | `NULL` |  |  |  |
| `last_synced_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_user_m365_calendar_user` | ja | BTREE | `user_id` |

### `user_m365_connections`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `user_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `tenant_id` | `varchar(100)` | NO | `''` |  |  |  |
| `microsoft_user_id` | `varchar(190)` | NO |  |  |  |  |
| `microsoft_email` | `varchar(190)` | NO |  |  |  |  |
| `display_name` | `varchar(190)` | YES | `NULL` |  |  |  |
| `access_token_cipher` | `mediumtext` | YES | `NULL` |  |  |  |
| `refresh_token_cipher` | `mediumtext` | YES | `NULL` |  |  |  |
| `token_expires_at` | `int(10) unsigned` | NO | `0` |  |  |  |
| `granted_scopes` | `text` | YES | `NULL` |  |  |  |
| `connection_status` | `varchar(30)` | NO | `'connected'` |  |  |  |
| `is_default_mail` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_default_calendar` | `tinyint(1)` | NO | `0` |  |  |  |
| `last_error` | `text` | YES | `NULL` |  |  |  |
| `connected_at` | `datetime` | YES | `NULL` |  |  |  |
| `last_used_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_user_m365_connections_user` | nein | BTREE | `user_id`, `connection_status`, `is_default_mail`, `is_default_calendar` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_user_m365_connection_identity` | ja | BTREE | `user_id`, `tenant_id`, `microsoft_user_id` |

### `user_m365_mailboxes`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `bigint(20) unsigned` | NO |  | PRI | auto_increment |  |
| `connection_id` | `bigint(20) unsigned` | NO |  | MUL |  |  |
| `mailbox_address` | `varchar(190)` | NO |  |  |  |  |
| `display_name` | `varchar(190)` | YES | `NULL` |  |  |  |
| `mailbox_type` | `varchar(30)` | NO | `'personal'` |  |  |  |
| `can_read` | `tinyint(1)` | NO | `1` |  |  |  |
| `can_read_attachments` | `tinyint(1)` | NO | `1` |  |  |  |
| `can_mark_read` | `tinyint(1)` | NO | `0` |  |  |  |
| `can_send` | `tinyint(1)` | NO | `0` |  |  |  |
| `send_mode` | `varchar(30)` | NO | `'own'` |  |  |  |
| `is_default_sender` | `tinyint(1)` | NO | `0` |  |  |  |
| `reply_to_address` | `varchar(190)` | YES | `NULL` |  |  |  |
| `last_send_at` | `datetime` | YES | `NULL` |  |  |  |
| `last_send_error` | `text` | YES | `NULL` |  |  |  |
| `is_enabled` | `tinyint(1)` | NO | `1` |  |  |  |
| `verification_status` | `varchar(30)` | NO | `'pending'` |  |  |  |
| `verified_at` | `datetime` | YES | `NULL` |  |  |  |
| `last_error` | `text` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_user_m365_mailboxes_connection` | nein | BTREE | `connection_id`, `is_enabled`, `can_read` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_user_m365_mailbox` | ja | BTREE | `connection_id`, `mailbox_address` |

### `user_m365_mail_preferences`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `user_id` | `bigint(20) unsigned` | NO |  | PRI |  |  |
| `default_connection_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `default_mailbox_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `default_folder_id` | `varchar(255)` | YES | `NULL` |  |  |  |
| `default_folder_name` | `varchar(190)` | YES | `NULL` |  |  |  |
| `default_sender_mailbox_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `last_sender_mailbox_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `remember_last_selection` | `tinyint(1)` | NO | `1` |  |  |  |
| `last_connection_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `last_mailbox_id` | `bigint(20) unsigned` | YES | `NULL` |  |  |  |
| `last_folder_id` | `varchar(255)` | YES | `NULL` |  |  |  |
| `last_folder_name` | `varchar(190)` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `user_id` |

### `user_preferences`

Erweiterbare persönliche Anzeige- und Filtereinstellungen. Die fachlichen Definitionen, Datentypen, Standardwerte, Beschriftungen und erforderlichen Berechtigungen werden zentral durch `UserPreferenceService` vorgegeben; gespeichert werden nur benutzerbezogene Abweichungen beziehungsweise Entscheidungen.

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `user_id` | `int(10) unsigned` | NO |  | PRI |  | Benutzerbezug |
| `preference_key` | `varchar(120)` | NO |  | PRI |  | Stabile technische Kennung |
| `preference_value` | `text` | YES | `NULL` |  |  | Normalisierter Einstellungswert |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_user_preferences_key` | nein | BTREE | `preference_key` |
| `PRIMARY` | ja | BTREE | `user_id`, `preference_key` |

### `user_roles`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `user_id` | `int(10) unsigned` | NO |  | PRI |  |  |
| `role_id` | `int(10) unsigned` | NO |  | PRI |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `user_id`, `role_id` |

### `user_webauthn_credentials`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `user_id` | `int(10) unsigned` | NO |  | MUL |  |  |
| `credential_id` | `varbinary(512)` | NO |  | UNI |  |  |
| `public_key` | `text` | NO |  |  |  |  |
| `sign_count` | `bigint(20) unsigned` | YES | `0` |  |  |  |
| `name` | `varchar(150)` | YES | `NULL` |  |  |  |
| `device_type` | `enum('laptop','mobile','tablet','security_key','unknown')` | NO | `'unknown'` |  |  |  |
| `transports` | `longtext` | YES | `NULL` |  |  |  |
| `last_used_at` | `datetime` | YES | `NULL` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |
| `revoked_at` | `datetime` | YES | `NULL` | MUL |  |  |
| `revoked_by` | `int(10) unsigned` | YES | `NULL` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_revoked_at` | nein | BTREE | `revoked_at` |
| `idx_user_webauthn` | nein | BTREE | `user_id` |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_credential_id` | ja | BTREE | `credential_id` |

### `wenzel_contacts`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `department_id` | `int(10) unsigned` | YES | `NULL` | MUL |  |  |
| `area_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `role_id` | `int(10) unsigned` | YES | `NULL` |  |  |  |
| `name` | `varchar(180)` | NO |  |  |  |  |
| `role_title` | `varchar(180)` | YES | `NULL` |  |  |  |
| `function_title` | `varchar(180)` | YES | `NULL` |  |  |  |
| `show_on_pdf_default` | `tinyint(1)` | NO | `1` |  |  |  |
| `email` | `varchar(180)` | YES | `NULL` |  |  |  |
| `phone` | `varchar(80)` | YES | `NULL` |  |  |  |
| `mobile` | `varchar(80)` | YES | `NULL` |  |  |  |
| `signature_text` | `text` | YES | `NULL` |  |  |  |
| `photo_path` | `varchar(500)` | YES | `NULL` |  |  |  |
| `signature_svg_path` | `varchar(500)` | YES | `NULL` |  |  |  |
| `is_sales` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_processor` | `tinyint(1)` | NO | `0` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |
| `signature_height_mm` | `decimal(5,2)` | NO | `8.00` |  |  |  |
| `signature_offset_y_mm` | `decimal(5,2)` | NO | `0.00` |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `idx_wenzel_contacts_department` | nein | BTREE | `department_id` |
| `PRIMARY` | ja | BTREE | `id` |

**Fremdschluessel**

| Constraint | Spalte | Referenz | Update | Delete |
| --- | --- | --- | --- | --- |
| `fk_wenzel_contacts_department` | `department_id` | `wenzel_contact_departments`.`id` | RESTRICT | SET NULL |

### `wenzel_contact_areas`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `name` | `varchar(150)` | NO |  | UNI |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_wenzel_contact_areas_name` | ja | BTREE | `name` |

### `wenzel_contact_departments`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `name` | `varchar(150)` | NO |  |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `id` |

### `wenzel_contact_roles`

| Spalte | Typ | Null | Default | Key | Extra | Kommentar |
| --- | --- | --- | --- | --- | --- | --- |
| `id` | `int(10) unsigned` | NO |  | PRI | auto_increment |  |
| `code` | `varchar(80)` | NO |  | UNI |  |  |
| `name` | `varchar(150)` | NO |  |  |  |  |
| `sort_order` | `int(10) unsigned` | NO | `100` |  |  |  |
| `is_active` | `tinyint(1)` | NO | `1` |  |  |  |
| `created_at` | `datetime` | NO |  |  |  |  |
| `updated_at` | `datetime` | NO |  |  |  |  |

**Indexe**

| Name | Eindeutig | Typ | Spalten |
| --- | --- | --- | --- |
| `PRIMARY` | ja | BTREE | `id` |
| `uq_wenzel_contact_roles_code` | ja | BTREE | `code` |

### KI-Auswertung am Angebot (Migration 359)

`offers.ai_assistant_note` (LONGTEXT NULL) enthält die getrennte Klartext-Auswertung der Kundenanfrage einschließlich Quellenmail und Vorlagenhinweis. `internal_note` behält seine bisherige operative Bedeutung. Die Migration ergänzt nur die Spalte; vorhandene Notizen werden weder umgezogen noch geleert. Ein ausgelassenes KI-Feld in älteren Formularen verändert den gespeicherten Wert nicht.
### Mandanteneigene Microsoft-Mailverbindung

`tenant_mail_m365_connections` enthält genau einen optionalen Microsoft-Graph-Verbindungsdatensatz je Mandant. `client_secret_encrypted`, `access_token_encrypted` und `refresh_token_encrypted` sind mit `TENANT_MAIL_KEY` beziehungsweise `APP_KEY` und zusätzlichem Kontext aus Mandanten-ID und Geheimnistyp verschlüsselt. `connected_email`, `granted_scopes`, Ablaufzeit und Revisions-/Zeitfelder enthalten ausschließlich Statuswerte. Die Tabelle besitzt nur einen restriktiven Fremdschlüssel zu `app_tenants`; globale Mailwerte werden nicht referenziert oder kopiert.
