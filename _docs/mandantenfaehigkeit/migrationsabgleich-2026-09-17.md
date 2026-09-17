# Migrationsabgleich – Offline-Prüfliste

Metadatenstand: 2026-09-17T10:28:17.778Z. Dateien: 342.

**Keine Ausführungs- oder Baseline-Freigabe.** Namensgleichheit beweist weder Definitionen noch Datenänderungen. Fehlende Namen können durch spätere Migrationen erklärt sein. Protokollierte Dateien sind nur über ihre Checksumme bestätigt. Alle Wirkungsprüfungen bleiben offen.

Direkte CREATE TABLE und die erste einfache ADD-COLUMN-Klausel werden als Namensbeobachtung erfasst; weitere ALTER-Klauseln, dynamisches SQL, Defaults, Constraints und DML benötigen Prüfung.

| Datei | Protokoll / SHA-256 | Anweisungen | Namen im Beleg | Offene Prüfarten |
| --- | --- | --- | --- | --- |
| 001_core.sql | Checksumme stimmt | CREATE × 10 | users: vorhanden; roles: vorhanden; permissions: vorhanden; role_permissions: vorhanden; user_roles: vorhanden; audit_logs: vorhanden; trusted_networks: vorhanden; design_settings: vorhanden; branding_assets: vorhanden; user_webauthn_credentials: vorhanden | definition_and_constraints |
| 002_customers.sql | Checksumme stimmt | CREATE × 5 | customers: vorhanden; external_systems: vorhanden; customer_system_numbers: vorhanden; customer_contacts: vorhanden; customer_addresses: vorhanden | definition_and_constraints |
| 003_admin_area.sql | Nicht protokolliert | INSERT × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 004_header_branding.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 005_navbar_logo_size.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 006_offer_tool_preparation.sql | Nicht protokolliert | INSERT × 4, CREATE × 6 | offer_settings: vorhanden; offer_templates: vorhanden; offers: vorhanden; offer_sections: vorhanden; offer_items: vorhanden; offer_documents: vorhanden | statement_not_structurally_checked, data_effect, definition_and_constraints |
| 007_offer_document_blocks.sql | Nicht protokolliert | INSERT × 10, CREATE × 9 | offer_block_categories: vorhanden; offer_blocks: vorhanden; offer_block_instances: vorhanden; offer_locations: vorhanden; offer_surcharge_types: vorhanden; offer_fuel_surcharge_table: vorhanden; wenzel_contact_departments: vorhanden; wenzel_contacts: vorhanden; offer_contact_assignments: vorhanden | statement_not_structurally_checked, data_effect, definition_and_constraints |
| 008_freight_tariff_matrix.sql | Nicht protokolliert | INSERT × 8, CREATE × 6 | freight_tariff_sets: vorhanden; freight_tariff_zones: vorhanden; freight_tariff_zone_plz_ranges: vorhanden; freight_tariff_price_rows: vorhanden; freight_tariff_prices: vorhanden; offer_freight_tariff_lines: vorhanden | statement_not_structurally_checked, data_effect, definition_and_constraints |
| 009_fix_offer_tariff_permissions.sql | Nicht protokolliert | INSERT × 3 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 010_tariff_matrix_dimensions.sql | Nicht protokolliert | ALTER × 1, CREATE × 3, INSERT × 4, UPDATE × 1 | freight_tariff_sets.pallet_type_code: vorhanden; freight_pallet_types: vorhanden; freight_weight_classes: vorhanden; freight_countries: vorhanden | definition_and_remaining_alter_clauses, definition_and_constraints, statement_not_structurally_checked, data_effect |
| 011_matrix_weight_range_fields.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | freight_tariff_sets.max_weight_from_kg: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 012_offer_customer_contact.sql | Nicht protokolliert | ALTER × 1 | offers.customer_contact_id: vorhanden | definition_and_remaining_alter_clauses |
| 013_offer_block_editor.sql | Nicht protokolliert | CREATE × 1, INSERT × 11, ALTER × 3, UPDATE × 15 | offer_block_groups: vorhanden; offer_blocks.group_code: vorhanden; offer_block_instances.group_code: vorhanden; offer_block_instances.edit_status: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect, definition_and_remaining_alter_clauses |
| 014_fix_offer_block_editor.sql | Nicht protokolliert | ALTER × 3, CREATE × 1, INSERT × 11, UPDATE × 15 | offer_block_groups: vorhanden; offer_blocks.group_code: vorhanden; offer_block_instances.group_code: vorhanden | statement_not_structurally_checked, definition_and_constraints, data_effect, definition_and_remaining_alter_clauses |
| 015_svs_insurance_scale.sql | Nicht protokolliert | CREATE × 1, INSERT × 2, UPDATE × 1 | offer_svs_insurance_scale: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 016_repair_block_loading.sql | Nicht protokolliert | ALTER × 3, CREATE × 1, INSERT × 1, UPDATE × 5 | offer_block_groups: vorhanden; offer_blocks.group_code: vorhanden; offer_block_instances.group_code: vorhanden | statement_not_structurally_checked, definition_and_constraints, definition_and_remaining_alter_clauses, data_effect |
| 017_offer_letterhead_pdf.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 018_pdf_margin_settings.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 019_pdf_font_and_letterhead_pdf_engine.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 019_pdf_font_settings.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 020_offer_block_default_values.sql | Nicht protokolliert | ALTER × 1, UPDATE × 11 | offer_blocks.default_data_json: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 021_offer_intro_salutation_signature.sql | Nicht protokolliert | INSERT × 1, UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 022_freight_matrix_dimension_safety.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | freight_tariff_sets.pallet_type_code: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 023_offer_pdf_footer_settings.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 024_pdf_footer_font_size.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 025_offer_block_page_breaks.sql | Nicht protokolliert | ALTER × 2, UPDATE × 2 | offer_blocks.default_page_break_before: vorhanden; offer_block_instances.page_break_before: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 026_pdf_footer_font_size_sync.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 027_custom_offer_block_types.sql | Nicht protokolliert | INSERT × 4 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 028_fuel_surcharge_as_scale_block.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 029_offer_block_groups_admin.sql | Nicht protokolliert | CREATE × 1, ALTER × 1, UPDATE × 2, INSERT × 1 | offer_block_groups: vorhanden; offer_block_groups.default_number_prefix: vorhanden | definition_and_constraints, definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 030_wenzel_contact_images.sql | Nicht protokolliert | ALTER × 1 | wenzel_contacts.photo_path: vorhanden | definition_and_remaining_alter_clauses |
| 031_offer_block_group_assignment_repair.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 032_wenzel_contact_signature_height.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | wenzel_contacts.signature_height_px: nicht vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 033_offer_block_template_sets.sql | Nicht protokolliert | CREATE × 2, INSERT × 2 | offer_block_template_sets: vorhanden; offer_block_template_items: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 034_wenzel_contact_signature_height_mm.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | wenzel_contacts.signature_height_mm: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 035_offer_block_sectors.sql | Nicht protokolliert | CREATE × 3, INSERT × 1, ALTER × 2, UPDATE × 2 | offer_block_sectors: vorhanden; offer_blocks.sector_code: vorhanden; offer_block_instances.sector_code: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect, definition_and_remaining_alter_clauses |
| 036_offer_block_sector_multiselect.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | offer_block_sector_map: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 037_offer_block_destinations.sql | Nicht protokolliert | INSERT × 1, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 038_transit_time_service_options.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 039_pdf_list_icon_size.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 040_price_management_and_offer_mail.sql | Nicht protokolliert | INSERT × 3, CREATE × 3 | price_adjustment_runs: vorhanden; price_adjustment_run_items: vorhanden; offer_mail_log: vorhanden | statement_not_structurally_checked, data_effect, definition_and_constraints |
| 041_central_service_options.sql | Nicht protokolliert | INSERT × 3, CREATE × 1, UPDATE × 1 | offer_service_options: vorhanden | statement_not_structurally_checked, data_effect, definition_and_constraints |
| 042_service_options_on_request.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 043_b2c_service_reference.sql | Nicht protokolliert | ALTER × 1, INSERT × 1, UPDATE × 1 | offer_service_options.linked_service_option_id: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 044_pdf_description_font_size.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 045_admin_block_datatype_svs_scale.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 046_kal018_settings_center_numbering.sql | Nicht protokolliert | INSERT × 1, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 047_text_templates_variables_alignment.sql | Nicht protokolliert | CREATE × 2, ALTER × 1, INSERT × 2 | offer_text_templates: vorhanden; global_text_variables: vorhanden; offer_blocks.default_text_align: vorhanden | definition_and_constraints, definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 049_wenzel_contact_signature_offset_y_mm.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | wenzel_contacts.signature_offset_y_mm: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 050_kal014_017_mail_settings_templates.sql | Nicht protokolliert | INSERT × 3, CREATE × 1 | offer_mail_log: vorhanden | statement_not_structurally_checked, data_effect, definition_and_constraints |
| 051_smtp_mail_transport.sql | Nicht protokolliert | INSERT × 1, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 052_mail_settings_test_tool.sql | Nicht protokolliert | ALTER × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked |
| 053_mail_log_offer_id_nullable_fix.sql | Nicht protokolliert | SET × 2, ALTER × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 054_offer_numbering_defaults_and_repair.sql | Nicht protokolliert | INSERT × 1, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 055_country_based_zones.sql | Nicht protokolliert | CREATE × 2, INSERT × 2 | freight_country_zones: vorhanden; freight_country_zone_plz_ranges: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 056_offer_block_soft_delete.sql | Nicht protokolliert | ALTER × 1, CREATE × 1 | offer_blocks.deleted_at: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked |
| 057_destination_slim_layout.sql | Nicht protokolliert | UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 058_customer_cover_logo.sql | Nicht protokolliert | ALTER × 1 | customers.customer_logo_path: vorhanden | definition_and_remaining_alter_clauses |
| 059_user_wenzel_contact_link.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | users.wenzel_contact_id: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 060_destination_pdf_uikit_icons.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 061_destination_pdf_google_font_icons.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 062_pdf_toc_setting.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 063_destination_icon_uploads.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 064_sales_reminder_external_sales.sql | Nicht protokolliert | ALTER × 1, INSERT × 1 | offers.sales_reminder_days: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 064_wenzel_company_contact_required_block.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 065_wenzel_company_contact_pdf_controls.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 066_freight_zone_model_structure.sql | Nicht protokolliert | CREATE × 2, ALTER × 1, INSERT × 1, UPDATE × 1 | freight_zone_models: vorhanden; freight_tariff_sets.zone_model_id: vorhanden | definition_and_constraints, definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 067_freight_loading_unit_semantics.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 068_freight_zone_model_admin.sql | Nicht protokolliert | CREATE × 2, INSERT × 2 | freight_zone_model_zones: vorhanden; freight_zone_model_plz_ranges: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 069_block_categories_professionalize.sql | Nicht protokolliert | ALTER × 1, UPDATE × 6, INSERT × 1 | offer_block_categories.icon: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 070_merge_block_categories_into_groups.sql | Nicht protokolliert | ALTER × 1, UPDATE × 2 | offer_block_groups.icon: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 071_contact_placeholder_block.sql | Nicht protokolliert | INSERT × 2, UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 072_contact_placeholder_deduplicate.sql | Nicht protokolliert | UPDATE × 4 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 073_contact_persons_placeholder.sql | Nicht protokolliert | INSERT × 2, UPDATE × 3 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 074_contact_company_and_contact_persons_sources.sql | Nicht protokolliert | UPDATE × 6 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 075_contact_persons_placeholder_source_fix.sql | Nicht protokolliert | UPDATE × 5 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 076_customs_block_conditional_required.sql | Nicht protokolliert | ALTER × 1, INSERT × 2, UPDATE × 2 | offer_block_groups.icon: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 077_country_eu_flag_for_customs.sql | Nicht protokolliert | ALTER × 1, UPDATE × 2 | freight_countries.is_eu: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 078_freight_spot_block.sql | Nicht protokolliert | ALTER × 2, INSERT × 3, UPDATE × 2 | offer_blocks.group_code: vorhanden; offer_block_instances.group_code: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 079_customer_numbering.sql | Nicht protokolliert | INSERT × 1, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 080_microsoft_graph_oauth_systemmail.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 081_offer_settings_type_compat.sql | Nicht protokolliert | ALTER × 1, UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 082_microsoft_oauth_user_login.sql | Nicht protokolliert | INSERT × 1, ALTER × 1, CREATE × 1 | users.m365_email: vorhanden | statement_not_structurally_checked, data_effect, definition_and_remaining_alter_clauses |
| 083_login_logo_height_setting.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 084_offer_delivery_sales_reminder_repeat.sql | Nicht protokolliert | ALTER × 1, INSERT × 1 | offers.delivered_at: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 085_offer_downloaded_at.sql | Nicht protokolliert | ALTER × 1 | offers.downloaded_at: nicht vorhanden | definition_and_remaining_alter_clauses |
| 086_customer_offer_portal.sql | Nicht protokolliert | ALTER × 1, CREATE × 4 | offers.public_access_token: vorhanden; offer_customer_actions: vorhanden; customer_portal_users: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, definition_and_constraints |
| 087_customer_portal_action_colors.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 088_project_action_colors.sql | Nicht protokolliert | INSERT × 3 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 089_customer_portal_logo_status_display.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 090_customer_portal_logo_right_header.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 091_customer_portal_footer_settings.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 092_service_options_runtime_scale.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | offer_service_options.transit_time: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 093_offer_save_optional_columns_guard.sql | Nicht protokolliert | SET × 4, PREPARE × 3, EXECUTE × 3, DEALLOCATE × 3, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql, data_effect |
| 094_roles_permissions_system.sql | Nicht protokolliert | INSERT × 2, REPLACE × 5 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 094_wenzel_contact_structure_pdf_flags.sql | Nicht protokolliert | CREATE × 2, INSERT × 2, ALTER × 2, UPDATE × 3 | wenzel_contact_areas: vorhanden; wenzel_contact_roles: vorhanden; wenzel_contacts.area_id: vorhanden; offer_contact_assignments.show_on_pdf: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect, definition_and_remaining_alter_clauses |
| 095_change_logging_rollback.sql | Nicht protokolliert | CREATE × 1, INSERT × 2 | change_logs: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 095_lead_001_004.sql | Nicht protokolliert | CREATE × 3, INSERT × 2 | lead_types: vorhanden; lead_statuses: vorhanden; leads: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 096_change_logging_before_save_refactor.sql | Nicht protokolliert | INSERT × 1, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 096_lead_entries.sql | Nicht protokolliert | CREATE × 1 | lead_entries: vorhanden | definition_and_constraints |
| 097_change_logging_finalize_fix.sql | Nicht protokolliert | SET × 13, PREPARE × 12, EXECUTE × 12, DEALLOCATE × 12 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 097_lead_outlook_calendar_sync.sql | Nicht protokolliert | CREATE × 1, ALTER × 1 | user_m365_calendar_connections: vorhanden; leads.outlook_calendar_id: vorhanden | definition_and_constraints, definition_and_remaining_alter_clauses |
| 098_global_db_audit_layer.sql | Nicht protokolliert | SET × 13, PREPARE × 12, EXECUTE × 12, DEALLOCATE × 12 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 098_lead_documents_reports_mail.sql | Nicht protokolliert | CREATE × 2 | lead_documents: vorhanden; lead_mail_log: vorhanden | definition_and_constraints |
| 099_freight_tariff_deleted_zones_guard.sql | Nicht protokolliert | CREATE × 1 | freight_tariff_deleted_zones: vorhanden | definition_and_constraints |
| 099_main_nav_item_spacing_setting.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 100_logistics_services_overblock.sql | Nicht protokolliert | INSERT × 1, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 101_logistics_services_assignment_ui.sql | Nicht protokolliert | INSERT × 3, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 102_user_invitation_mail.sql | Checksumme stimmt | CREATE × 1, INSERT × 1 | user_invitation_tokens: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 103_customer_sales_reminder_split.sql | Nicht protokolliert | ALTER × 1, INSERT × 1 | offers.customer_reminder_days: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 104_offer_statuses_admin_reminders.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | offer_statuses: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 105_offer_statuses_status_matching_v459.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | offer_statuses: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 106_booking_contact_placeholder.sql | Nicht protokolliert | INSERT × 3, UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 107_contact_group_overblock.sql | Nicht protokolliert | INSERT × 2, UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 110_booking_contact_editorial_design.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 110_freight_matrix_pallet_height_and_basis_description_fix.sql | Nicht protokolliert | ALTER × 1 | freight_tariff_sets.pallet_height_cm: vorhanden | definition_and_remaining_alter_clauses |
| 110_offer_approval_tool.sql | Nicht protokolliert | ALTER × 1, CREATE × 1 | offers.approval_status: vorhanden; offer_approval_log: vorhanden | definition_and_remaining_alter_clauses, definition_and_constraints |
| 110_sent_offer_edit_unlock_until_next_send.sql | Nicht protokolliert | SELECT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked |
| 111_offer_service_minimum_value.sql | Nicht protokolliert | ALTER × 2 | offer_service_options.minimum_value: vorhanden | statement_not_structurally_checked, definition_and_remaining_alter_clauses |
| 112_global_mail_signature_settings.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 113_offer_structure_engine.sql | Nicht protokolliert | ALTER × 3 | offer_block_instances.structure_area: vorhanden; offer_block_instances.structure_parent_id: vorhanden; offer_block_instances.structure_manual_order: vorhanden | definition_and_remaining_alter_clauses |
| 114_offer_structure_rules.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | offer_structure_rules: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 115_offer_structure_contact_last.sql | Nicht protokolliert | UPDATE × 6 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 116_offer_structure_order_maintenance_fix.sql | Nicht protokolliert | UPDATE × 19 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 117_customer_vat_checks.sql | Nicht protokolliert | CREATE × 1 | customer_vat_checks: vorhanden | definition_and_constraints |
| 118_customer_vat_checks_comparison.sql | Nicht protokolliert | ALTER × 1 | customer_vat_checks.name_match_score: vorhanden | definition_and_remaining_alter_clauses |
| 119_freight_zone_clipboard_import.sql | Nicht protokolliert | CREATE × 2, INSERT × 3 | freight_zone_import_definitions: vorhanden; freight_zone_model_imports: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 120_offer_block_structure_mapping.sql | Nicht protokolliert | ALTER × 1, UPDATE × 14 | offer_blocks.structure_area_key: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 121_warehouse_logistics_structure_mapping.sql | Nicht protokolliert | INSERT × 1, UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 122_warehouse_logistics_parent_numbering_fix.sql | Nicht protokolliert | INSERT × 1, UPDATE × 3 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 123_warehouse_logistics_canonical_structure.sql | Nicht protokolliert | START × 1, INSERT × 1, UPDATE × 3, DELETE × 1, COMMIT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 124_warehouse_logistics_offer_parent_fix.sql | Nicht protokolliert | UPDATE × 3, DELETE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 125_lead_appointment_location.sql | Nicht protokolliert | SET × 2, PREPARE × 1, EXECUTE × 1, DEALLOCATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 126_lead_teams_meeting.sql | Nicht protokolliert | ALTER × 1 | leads.is_teams_meeting: vorhanden | definition_and_remaining_alter_clauses |
| 127_lead_entry_results.sql | Nicht protokolliert | ALTER × 1 | lead_entries.result_code: vorhanden | definition_and_remaining_alter_clauses |
| 128_lead_entry_comments.sql | Nicht protokolliert | CREATE × 1 | lead_entry_comments: vorhanden | definition_and_constraints |
| 129_public_lead_requests.sql | Checksumme stimmt | CREATE × 2, INSERT × 1 | public_lead_requests: vorhanden; public_lead_request_files: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 130_offer_service_sectors.sql | Nicht protokolliert | SET × 2, PREPARE × 1, EXECUTE × 1, DEALLOCATE × 1, INSERT × 6, ALTER × 1 | offer_service_options.sector_codes_json: vorhanden | statement_not_structurally_checked, dynamic_or_session_sql, data_effect, definition_and_remaining_alter_clauses |
| 131_offer_service_sectors_code_pk_compat.sql | Nicht protokolliert | CREATE × 1, INSERT × 6, ALTER × 1 | offer_block_sectors: vorhanden; offer_service_options.sector_codes_json: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect, definition_and_remaining_alter_clauses |
| 132_lead_outlook_email_imports.sql | Nicht protokolliert | CREATE × 1, SET × 6, PREPARE × 3, EXECUTE × 3, DEALLOCATE × 3 | lead_email_imports: vorhanden | definition_and_constraints, statement_not_structurally_checked, dynamic_or_session_sql |
| 133_offer_service_price_modes.sql | Nicht protokolliert | ALTER × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked |
| 134_intermodal_route_block.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | offer_intermodal_terminals: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 135_intermodal_geocode_cache.sql | Nicht protokolliert | CREATE × 1 | offer_intermodal_geocode_cache: vorhanden | definition_and_constraints |
| 136_intermodal_leaflet_osrm_nominatim.sql | Nicht protokolliert | CREATE × 2 | offer_intermodal_geocode_cache: vorhanden; offer_intermodal_place_search_cache: vorhanden | definition_and_constraints |
| 137_user_signature_text.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | users.signature_text: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 138_user_signature_backfill_fallback.sql | Nicht protokolliert | ALTER × 2, UPDATE × 3 | users.signature_text: vorhanden; users.wenzel_contact_id: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 139_dashboard_fuel_price_cache.sql | Nicht protokolliert | CREATE × 1 | dashboard_fuel_price_cache: vorhanden | definition_and_constraints |
| 140_admin_header_text_settings.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 141_lead_soft_delete.sql | Nicht protokolliert | SET × 5, PREPARE × 4, EXECUTE × 4, DEALLOCATE × 4 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 142_offer_freight_zone_amount_adjustment.sql | Nicht protokolliert | ALTER × 1 | offer_freight_price_adjustments.amount_value: vorhanden | definition_and_remaining_alter_clauses |
| 143_offer_comment_leads.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 144_customer_default_offer_contacts.sql | Nicht protokolliert | ALTER × 2 | customers.default_processor_contact_id: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked |
| 145_tender_management_phase1.sql | Nicht protokolliert | CREATE × 8 | tenders: vorhanden; tender_documents: vorhanden; tender_price_requests: vorhanden; tender_price_request_documents: vorhanden; tender_price_request_messages: vorhanden; tender_reminders: vorhanden; tender_activity_log: vorhanden; tender_mail_log: vorhanden | definition_and_constraints |
| 146_tender_schema_repair_notes.sql | Nicht protokolliert |  | Keine direkte Namensprüfung | Wirkung bestätigen |
| 147_tender_general_reminders.sql | Nicht protokolliert | CREATE × 1, ALTER × 3 | tender_general_reminders: vorhanden; tender_reminders.rule_id: vorhanden; tender_reminders.title: vorhanden; tender_reminders.scheduled_for: vorhanden | definition_and_constraints, definition_and_remaining_alter_clauses |
| 148_tender_message_attachments.sql | Nicht protokolliert | CREATE × 1 | tender_price_request_message_attachments: vorhanden | definition_and_constraints |
| 149_user_mail_identity_reply_to_send_as.sql | Nicht protokolliert | ALTER × 3 | users.reply_to_email: vorhanden; users.send_as_email: vorhanden; users.send_as_name: vorhanden | definition_and_remaining_alter_clauses |
| 150_offer_notes.sql | Nicht protokolliert | CREATE × 1 | offer_notes: vorhanden | definition_and_constraints |
| 151_spot_price_requests_dispatcher.sql | Nicht protokolliert | CREATE × 2, INSERT × 1 | spot_price_requests: vorhanden; spot_price_request_dispatchers: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 152_spot_quick_requests_offer_takeover.sql | Nicht protokolliert | ALTER × 2, CREATE × 1 | spot_price_requests.customer_id: vorhanden | statement_not_structurally_checked, definition_and_remaining_alter_clauses |
| 153_offer_soft_hide_trash.sql | Nicht protokolliert | ALTER × 1, CREATE × 1 | offers.hidden_at: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked |
| 154_route_distance_tool.sql | Nicht protokolliert | CREATE × 3 | route_distance_geocode_cache: vorhanden; route_distance_cache: vorhanden; customer_routes: vorhanden | definition_and_constraints |
| 155_customer_company_relationships.sql | Nicht protokolliert | ALTER × 2 | customers.parent_customer_id: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked |
| 156_customer_address_branch_type.sql | Nicht protokolliert | ALTER × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked |
| 157_offer_status_waiting_approval.sql | Nicht protokolliert | ALTER × 1, CREATE × 1, INSERT × 1 | offer_statuses: vorhanden | statement_not_structurally_checked, definition_and_constraints, data_effect |
| 158_offer_approval_granted_notification.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 159_global_tab_design.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 160_lead_follow_up_outlook_events.sql | Nicht protokolliert | CREATE × 1 | lead_follow_up_outlook_events: vorhanden | definition_and_constraints |
| 161_customer_request_access_tokens.sql | Nicht protokolliert | CREATE × 3, ALTER × 1 | customer_request_access_tokens: vorhanden; public_lead_requests.customer_id: vorhanden | definition_and_constraints, definition_and_remaining_alter_clauses, statement_not_structurally_checked |
| 162_m365_multi_accounts_mailboxes.sql | Nicht protokolliert | CREATE × 3, ALTER × 19, UPDATE × 1 | user_m365_connections: vorhanden; user_m365_mailboxes: vorhanden; user_m365_mail_preferences: vorhanden; lead_email_imports.source_connection_id: vorhanden; lead_email_imports.source_mailbox_id: vorhanden; lead_email_imports.source_folder_id: vorhanden; lead_email_imports.source_mailbox_address: vorhanden; lead_email_imports.conversation_id: vorhanden; user_m365_mailboxes.can_send: vorhanden; user_m365_mailboxes.send_mode: vorhanden; user_m365_mailboxes.is_default_sender: vorhanden; user_m365_mailboxes.reply_to_address: vorhanden; user_m365_mailboxes.last_send_at: vorhanden; user_m365_mailboxes.last_send_error: vorhanden; user_m365_mail_preferences.default_sender_mailbox_id: vorhanden; user_m365_mail_preferences.last_sender_mailbox_id: vorhanden; offer_mail_log.sender_connection_id: vorhanden; offer_mail_log.sender_mailbox_id: vorhanden; offer_mail_log.from_email: vorhanden; lead_mail_log.sender_connection_id: vorhanden; lead_mail_log.sender_mailbox_id: vorhanden; lead_mail_log.from_email: vorhanden | definition_and_constraints, definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 163_lead_status_waiting_customer.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 164_revenue_import_and_reporting.sql | Nicht protokolliert | CREATE × 5, INSERT × 4 | customer_external_ids: vorhanden; revenue_import_profiles: vorhanden; revenue_import_files: vorhanden; revenue_facts: vorhanden; revenue_import_errors: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 165_revenue_import_schema_repair.sql | Nicht protokolliert | ALTER × 4 | revenue_import_errors.source_row_number: vorhanden; revenue_import_files.error_reference: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked |
| 166_shippingnet_customer_and_address_numbers.sql | Nicht protokolliert | ALTER × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked |
| 167_shippingnet_customer_number_primary.sql | Nicht protokolliert | ALTER × 2, DROP × 1, INSERT × 1, UPDATE × 3 | Keine direkte Namensprüfung | statement_not_structurally_checked, historical_or_destructive_effect, data_effect |
| 168_revenue_chart_colors.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 169_customer_create_shippingnet_schema_hardening.sql | Nicht protokolliert | ALTER × 3 | Keine direkte Namensprüfung | statement_not_structurally_checked |
| 170_translogica_revenue_import_profile.sql | Nicht protokolliert | INSERT × 1, UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 171_shippingnet_company_import.sql | Nicht protokolliert | CREATE × 3, INSERT × 1 | company_import_files: vorhanden; company_import_rows: vorhanden; shippingnet_orgunit_state: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 172_shippingnet_company_import_automation.sql | Nicht protokolliert | CREATE × 2, SET × 8, PREPARE × 7, EXECUTE × 7, DEALLOCATE × 7, INSERT × 2, UPDATE × 1 | shippingnet_company_import_files: vorhanden; shippingnet_company_import_rows: vorhanden | definition_and_constraints, statement_not_structurally_checked, dynamic_or_session_sql, data_effect |
| 173_monthly_vat_check_reports.sql | Nicht protokolliert | SET × 4, PREPARE × 3, EXECUTE × 3, DEALLOCATE × 3, CREATE × 2, INSERT × 1 | monthly_vat_check_runs: vorhanden; monthly_vat_check_rows: vorhanden | statement_not_structurally_checked, dynamic_or_session_sql, definition_and_constraints, data_effect |
| 174_offer_pdf_archives.sql | Nicht protokolliert | SET × 7, PREPARE × 6, EXECUTE × 6, DEALLOCATE × 6 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 175_monthly_vat_address_corrections.sql | Nicht protokolliert | SET × 9, PREPARE × 8, EXECUTE × 8, DEALLOCATE × 8 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 176_country_regions_customer_addresses.sql | Nicht protokolliert | CREATE × 1, INSERT × 6, SET × 2, PREPARE × 2, EXECUTE × 2, DEALLOCATE × 2 | freight_country_regions: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect, dynamic_or_session_sql |
| 177_offer_version_families.sql | Nicht protokolliert | SET × 6, PREPARE × 5, EXECUTE × 5, DEALLOCATE × 5 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 178_offer_rejection_reasons.sql | Nicht protokolliert | CREATE × 1, SET × 6, PREPARE × 5, EXECUTE × 5, DEALLOCATE × 5, INSERT × 3 | offer_rejection_reasons: vorhanden | definition_and_constraints, statement_not_structurally_checked, dynamic_or_session_sql, data_effect |
| 179_lead_followup_appointment_links.sql | Nicht protokolliert | SET × 6, PREPARE × 5, EXECUTE × 5, DEALLOCATE × 5 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 180_lead_general_followup_links.sql | Nicht protokolliert | SET × 4, PREPARE × 3, EXECUTE × 3, DEALLOCATE × 3 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 181_offer_service_categories.sql | Nicht protokolliert | SET × 3, CREATE × 1, INSERT × 1, PREPARE × 2, EXECUTE × 2, DEALLOCATE × 2, UPDATE × 1 | offer_service_categories: vorhanden | statement_not_structurally_checked, dynamic_or_session_sql, definition_and_constraints, data_effect |
| 181_public_request_aviso_type.sql | Nicht protokolliert | SET × 2, PREPARE × 1, EXECUTE × 1, DEALLOCATE × 1, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql, data_effect |
| 182_contact_data_completion.sql | Nicht protokolliert | CREATE × 3, ALTER × 2, INSERT × 1 | contact_data_completion_runs: vorhanden; contact_data_completion_rows: vorhanden; contact_data_completion_mail_log: vorhanden; contact_data_completion_runs.missing_salutation_count: vorhanden; contact_data_completion_rows.missing_salutation: vorhanden | definition_and_constraints, definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 183_cooperation_agreements.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | cooperation_agreements: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 184_lead_statuses_maintainable.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | lead_statuses: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 185_cooperation_intro_template_in_intro_block.sql | Nicht protokolliert | SET × 1, UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql, data_effect |
| 186_cooperation_agreement_unique_offer.sql | Nicht protokolliert | SET × 3, PREPARE × 1, EXECUTE × 1, DEALLOCATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 187_contact_area_responsibilities.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | wenzel_contact_area_roles: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 188_offer_contact_assignment_roles.sql | Nicht protokolliert | ALTER × 3, UPDATE × 1 | offer_contact_assignments.sort_order: vorhanden; offer_contact_assignments.show_on_pdf: vorhanden | statement_not_structurally_checked, definition_and_remaining_alter_clauses, data_effect |
| 189_device_pairing.sql | Nicht protokolliert | ALTER × 2, CREATE × 1 | users.device_pairing_required: vorhanden; device_pairing_invites: vorhanden; user_webauthn_credentials.aaguid: vorhanden | definition_and_remaining_alter_clauses, definition_and_constraints |
| 190_general_mail_template.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 191_user_invitation_template_settings.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 192_system_mail_badge_weconnect.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 193_mail_template_eyebrows.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 194_dashboard_greetings.sql | Nicht protokolliert | CREATE × 1, INSERT × 2 | dashboard_greeting_quotes: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 195_european_holidays.sql | Nicht protokolliert | CREATE × 1 | european_holidays: vorhanden | definition_and_constraints |
| 196_m365_mailbox_graph_id.sql | Nicht protokolliert | ALTER × 1 | user_m365_mailboxes.graph_mailbox_id: vorhanden | definition_and_remaining_alter_clauses |
| 197_address_quality_markers.sql | Nicht protokolliert | SET × 13, PREPARE × 12, EXECUTE × 12, DEALLOCATE × 12 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 198_customer_bmd_debitor_number.sql | Nicht protokolliert | SET × 3, PREPARE × 2, EXECUTE × 2, DEALLOCATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 199_bmd_uid_import_runs.sql | Nicht protokolliert | CREATE × 2 | address0_bmd_uid_import_runs: vorhanden; address0_bmd_uid_import_rows: vorhanden | definition_and_constraints |
| 200_dashboard_greeting_triggers.sql | Nicht protokolliert | ALTER × 2 | dashboard_greeting_quotes.weekday_scope: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked |
| 201_normalize_legacy_country_values.sql | Nicht protokolliert | UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 202_customer_payment_discount_tiers.sql | Nicht protokolliert | CREATE × 1 | customer_payment_discount_tiers: vorhanden | definition_and_constraints |
| 203_customer_payment_defaults.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 204_offer_payment_terms_block.sql | Nicht protokolliert | INSERT × 3, UPDATE × 3 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 205_offer_payment_terms_variables.sql | Nicht protokolliert | UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 206_offer_branch_recipients.sql | Nicht protokolliert | ALTER × 2 | customer_contacts.customer_address_id: vorhanden; offers.customer_address_id: vorhanden | definition_and_remaining_alter_clauses |
| 207_offer_terms_font_size.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 208_offer_terms_list_icon_size.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 209_offer_freight_matrix_row_spacing.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 210_offer_cover_intro_combined_default.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 211_offer_intro_instances_combined.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 212_offer_variable_brace_standard.sql | Nicht protokolliert | UPDATE × 3 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 213_offer_public_pdf_access_log.sql | Nicht protokolliert | ALTER × 1, CREATE × 1 | offer_public_pdf_access_log: vorhanden | statement_not_structurally_checked, definition_and_constraints |
| 214_offer_pdf_sent_status.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 215_improvement_suggestions.sql | Nicht protokolliert | CREATE × 1 | improvement_suggestions: vorhanden | definition_and_constraints |
| 216_sysadmin_role.sql | Nicht protokolliert | INSERT × 1, REPLACE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 217_improvement_suggestion_notifications.sql | Nicht protokolliert | ALTER × 1 | improvement_suggestions.notification_recipients: vorhanden | definition_and_remaining_alter_clauses |
| 218_improvement_suggestion_referrer.sql | Nicht protokolliert | ALTER × 1 | improvement_suggestions.referrer_url: vorhanden | definition_and_remaining_alter_clauses |
| 219_admin_footer_settings.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 220_freight_matrix_weight_tiers.sql | Nicht protokolliert | ALTER × 2, DROP × 1 | freight_tariff_price_rows.weight_from_kg: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, historical_or_destructive_effect |
| 221_improvement_suggestions_schema_repair.sql | Nicht protokolliert | ALTER × 1 | improvement_suggestions.referrer_url: vorhanden | definition_and_remaining_alter_clauses |
| 222_freight_zone_models_parcel_shipping.sql | Nicht protokolliert | ALTER × 1 | freight_zone_models.is_parcel_shipping: vorhanden | definition_and_remaining_alter_clauses |
| 223_improvement_suggestion_submitter_confirmation.sql | Nicht protokolliert | ALTER × 1 | improvement_suggestions.confirmation_recipient: vorhanden | definition_and_remaining_alter_clauses |
| 224_daily_price_offer_auto_reject.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 225_offer_customer_contacts.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | offer_customer_contacts: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 226_payment_terms_after_offer_terms.sql | Nicht protokolliert | UPDATE × 4, DELETE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 227_embed_payment_terms_in_offer_conditions.sql | Nicht protokolliert | UPDATE × 4, DELETE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 228_offer_spot_dispatcher.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | offers.spot_dispatcher_user_id: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 229_browser_test_access.sql | Nicht protokolliert | CREATE × 1 | browser_test_access_tokens: vorhanden | definition_and_constraints |
| 230_help_system.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 231_signature_settings_permission.sql | Nicht protokolliert | INSERT × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 232_dashboard_settings_permission.sql | Nicht protokolliert | INSERT × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 233_remove_external_access_allowed.sql | Nicht protokolliert | SET × 2, PREPARE × 1, EXECUTE × 1, DEALLOCATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 234_mail_settings_permission.sql | Nicht protokolliert | INSERT × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 235_tender_permissions.sql | Nicht protokolliert | INSERT × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 236_fk_offers_customer.sql | Nicht protokolliert | SET × 5, PREPARE × 2, EXECUTE × 2, DEALLOCATE × 2, SELECT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 237_password_login_network_soft_lock.sql | Nicht protokolliert | ALTER × 1 | users.failed_login_network_key: vorhanden | definition_and_remaining_alter_clauses |
| 238_two_factor_account_throttle.sql | Nicht protokolliert | ALTER × 1 | users.two_factor_failed_count: vorhanden | definition_and_remaining_alter_clauses |
| 239_offer_freight_snapshot_backfill.sql | Nicht protokolliert | CREATE × 4, INSERT × 6 | offer_freight_matrices: vorhanden; offer_freight_matrix_rows: vorhanden; offer_freight_matrix_cells: vorhanden; offer_freight_snapshot_migration_issues: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 240_wenzel_contacts_soft_delete.sql | Nicht protokolliert | ALTER × 1 | wenzel_contacts.deleted_at: vorhanden | definition_and_remaining_alter_clauses |
| 241_improvement_suggestion_replies.sql | Nicht protokolliert | CREATE × 1 | improvement_suggestion_replies: vorhanden | definition_and_constraints |
| 242_customer_documents.sql | Nicht protokolliert | CREATE × 7, INSERT × 1 | customer_documents: vorhanden; customer_document_attachments: vorhanden; customer_document_approvals: vorhanden; customer_document_versions: vorhanden; customer_document_pdf_password_history: vorhanden; customer_document_access_log: vorhanden; customer_document_events: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 243_customer_document_date.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | customer_documents.document_date: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 244_customer_document_offer.sql | Nicht protokolliert | ALTER × 1, SET × 3, PREPARE × 1, EXECUTE × 1, DEALLOCATE × 1 | customer_documents.offer_id: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, dynamic_or_session_sql |
| 245_customer_document_approval_mode.sql | Nicht protokolliert | ALTER × 2 | customer_documents.approval_mode: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked |
| 246_customer_document_versions.sql | Nicht protokolliert | CREATE × 1 | customer_document_versions: vorhanden | definition_and_constraints |
| 247_customer_document_pdf_password.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | customer_document_pdf_password_history: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 248_customer_contact_address_book_sync.sql | Nicht protokolliert | CREATE × 1 | customer_contact_address_book_sync: vorhanden | definition_and_constraints |
| 249_customer_contact_birthday.sql | Nicht protokolliert | ALTER × 1 | customer_contacts.birthday: vorhanden | definition_and_remaining_alter_clauses |
| 250_customer_contact_address_book_sync_repair.sql | Nicht protokolliert | ALTER × 1 | customer_contact_address_book_sync.payload_hash: vorhanden | definition_and_remaining_alter_clauses |
| 251_customer_contact_address_book_queue.sql | Nicht protokolliert | CREATE × 1 | customer_contact_address_book_queue: vorhanden | definition_and_constraints |
| 252_offer_service_category_warehouse.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 253_offer_service_type.sql | Nicht protokolliert | SET × 3, PREPARE × 1, EXECUTE × 1, DEALLOCATE × 1, UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql, data_effect |
| 254_customer_address_additions.sql | Nicht protokolliert | ALTER × 1 | customers.name_addition: vorhanden | definition_and_remaining_alter_clauses |
| 255_offer_multi_approval.sql | Nicht protokolliert | ALTER × 1, CREATE × 1, INSERT × 1 | offers.approval_mode: vorhanden; offer_approvals: vorhanden | definition_and_remaining_alter_clauses, definition_and_constraints, statement_not_structurally_checked, data_effect |
| 256_offer_sales_sent_notification.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 257_offer_sales_sent_notification_title.sql | Nicht protokolliert | UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 258_system_cron_key.sql | Nicht protokolliert | INSERT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 259_tender_notes.sql | Nicht protokolliert | CREATE × 2 | tender_notes: vorhanden; tender_note_images: vorhanden | definition_and_constraints |
| 260_offer_logistics_services_repeatable.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 261_load_securing_requirements.sql | Nicht protokolliert | ALTER × 2, CREATE × 1 | customers.load_securing_requirements: vorhanden; offers.load_securing_mode: vorhanden; customer_load_securing_images: vorhanden | definition_and_remaining_alter_clauses, definition_and_constraints |
| 262_lead_customer_address.sql | Nicht protokolliert | ALTER × 1 | leads.customer_address_id: vorhanden | definition_and_remaining_alter_clauses |
| 263_customer_default_delivery_equipment.sql | Nicht protokolliert | ALTER × 2 | customers.default_delivery_equipment: vorhanden; customer_addresses.default_delivery_equipment: vorhanden | definition_and_remaining_alter_clauses |
| 264_customer_order_access.sql | Nicht protokolliert | ALTER × 3 | customer_request_access_tokens.access_type: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked |
| 265_customer_address_default_loading_times.sql | Nicht protokolliert | ALTER × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked |
| 266_public_request_delivery_date_mode.sql | Nicht protokolliert | ALTER × 1 | public_lead_requests.delivery_date_mode: vorhanden | definition_and_remaining_alter_clauses |
| 267_customer_order_access_availability.sql | Nicht protokolliert | ALTER × 1 | customer_request_access_tokens.allowed_service_types: vorhanden | definition_and_remaining_alter_clauses |
| 268_customer_order_access_default_stackable.sql | Nicht protokolliert | ALTER × 1 | customer_request_access_tokens.default_stackable: vorhanden | definition_and_remaining_alter_clauses |
| 269_customer_reconciliation_and_tags.sql | Nicht protokolliert | CREATE × 4, INSERT × 2 | customer_tags: vorhanden; customer_reconciliation_imports: vorhanden; customer_reconciliation_rows: vorhanden; customer_tag_assignments: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 270_customer_reconciliation_multiple_tags.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | customer_reconciliation_import_tags: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 271_customer_reconciliation_queue.sql | Nicht protokolliert | CREATE × 1 | customer_reconciliation_jobs: vorhanden | definition_and_constraints |
| 272_lead_tender_link.sql | Nicht protokolliert | ALTER × 1, SET × 3, PREPARE × 1, EXECUTE × 1, DEALLOCATE × 1 | leads.tender_id: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, dynamic_or_session_sql |
| 273_offer_companies.sql | Nicht protokolliert | CREATE × 1, INSERT × 1, ALTER × 2, UPDATE × 1 | offer_companies: vorhanden; offers.offer_company_id: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect, definition_and_remaining_alter_clauses |
| 274_customer_document_companies.sql | Nicht protokolliert | ALTER × 2, UPDATE × 1 | offer_companies.document_letterhead_path: vorhanden; customer_documents.offer_company_id: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 275_offer_contacts_in_base_data_and_department_order_mail.sql | Nicht protokolliert | ALTER × 1, UPDATE × 2, INSERT × 1 | wenzel_contact_departments.order_mail_contact_id: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 276_newsletter_system.sql | Nicht protokolliert | CREATE × 6, INSERT × 3 | newsletter_recipient_lists: vorhanden; newsletter_recipients: vorhanden; newsletter_campaigns: vorhanden; newsletter_deliveries: vorhanden; newsletter_campaign_attachments: vorhanden; newsletter_suppressions: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 277_newsletter_image_library.sql | Nicht protokolliert | CREATE × 1 | newsletter_images: vorhanden | definition_and_constraints |
| 278_newsletter_signature_block.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1 | newsletter_campaigns.sender_mode: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 279_newsletter_scheduled_delivery.sql | Nicht protokolliert | ALTER × 1 | newsletter_campaigns.scheduled_at: vorhanden | definition_and_remaining_alter_clauses |
| 280_offer_company_signatures.sql | Nicht protokolliert | ALTER × 1 | offer_companies.signature_website_url: vorhanden | definition_and_remaining_alter_clauses |
| 281_offer_company_legal_contact_data.sql | Nicht protokolliert | ALTER × 1 | offer_companies.signature_phone: vorhanden | definition_and_remaining_alter_clauses |
| 282_newsletter_excel_custom_fields.sql | Nicht protokolliert | ALTER × 2 | newsletter_recipients.custom_fields_json: vorhanden; newsletter_deliveries.custom_fields_json: vorhanden | definition_and_remaining_alter_clauses |
| 283_newsletter_excel_list_management.sql | Nicht protokolliert | ALTER × 4, UPDATE × 1 | newsletter_recipient_lists.archived_at: vorhanden; newsletter_deliveries.country_code: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 284_newsletter_queue_cancellation.sql | Nicht protokolliert | ALTER × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked |
| 285_newsletter_queue_status_mail.sql | Nicht protokolliert | ALTER × 1, INSERT × 1 | newsletter_campaigns.completion_notification_claimed_at: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 286_newsletter_attachment_links.sql | Nicht protokolliert | ALTER × 3, UPDATE × 1 | newsletter_campaigns.attachments_as_links: vorhanden; newsletter_campaign_attachments.public_token: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 287_newsletter_campaign_feedback.sql | Nicht protokolliert | ALTER × 1 | newsletter_deliveries.feedback_status: vorhanden | definition_and_remaining_alter_clauses |
| 288_newsletter_campaign_templates.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | newsletter_campaign_templates: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 289_newsletter_feedback_customer.sql | Nicht protokolliert | ALTER × 1 | newsletter_deliveries.customer_id: nicht vorhanden | definition_and_remaining_alter_clauses |
| 290_newsletter_system_recipient_mode.sql | Nicht protokolliert | ALTER × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked |
| 291_newsletter_system_source_links.sql | Nicht protokolliert | ALTER × 1, UPDATE × 2 | newsletter_campaigns.system_customer_id: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 292_newsletter_campaign_cc_bcc.sql | Nicht protokolliert | ALTER × 1 | newsletter_campaigns.cc_recipients: vorhanden | definition_and_remaining_alter_clauses |
| 293_newsletter_campaign_unique_lead.sql | Nicht protokolliert | CREATE × 1, UPDATE × 1, DROP × 1, ALTER × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect, historical_or_destructive_effect |
| 294_newsletter_campaign_soft_delete.sql | Nicht protokolliert | ALTER × 1 | newsletter_campaigns.deleted_at: vorhanden | definition_and_remaining_alter_clauses |
| 295_newsletter_global_attachments.sql | Nicht protokolliert | CREATE × 2 | newsletter_global_attachments: vorhanden; newsletter_campaign_global_attachments: vorhanden | definition_and_constraints |
| 296_customer_address_weekday_loading_windows.sql | Nicht protokolliert | ALTER × 2 | customers.default_loading_schedule_json: vorhanden; customer_addresses.default_loading_schedule_json: vorhanden | definition_and_remaining_alter_clauses |
| 297_newsletter_template_categories.sql | Nicht protokolliert | ALTER × 1, UPDATE × 2 | newsletter_campaign_templates.category: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 298_newsletter_attachment_categories.sql | Nicht protokolliert | CREATE × 1, INSERT × 1, ALTER × 2, UPDATE × 1 | newsletter_attachment_categories: vorhanden; newsletter_global_attachments.category_id: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect, definition_and_remaining_alter_clauses |
| 299_user_preferences.sql | Nicht protokolliert | CREATE × 1 | user_preferences: vorhanden | definition_and_constraints |
| 300_lead_customer_mail_drafts.sql | Nicht protokolliert | ALTER × 1 | lead_mail_log.bcc_email: vorhanden | definition_and_remaining_alter_clauses |
| 301_system_mail_footer_website.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 302_customer_offer_analytics_permission.sql | Nicht protokolliert | INSERT × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 303_offer_shippingnet_order_number.sql | Nicht protokolliert | ALTER × 1 | offers.shippingnet_order_number: nicht vorhanden | definition_and_remaining_alter_clauses |
| 304_offer_sea_freight_block.sql | Nicht protokolliert | INSERT × 4, UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 305_offer_sea_freight_category.sql | Nicht protokolliert | INSERT × 1, UPDATE × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 306_customer_form_price_lists_and_load_items.sql | Nicht protokolliert | CREATE × 4, ALTER × 2 | customer_price_lists: vorhanden; customer_price_list_items: vorhanden; customer_request_access_tokens.delivery_input_mode: vorhanden; public_lead_requests.price_list_id: vorhanden; public_lead_request_services: vorhanden; public_lead_request_load_items: vorhanden | definition_and_constraints, definition_and_remaining_alter_clauses |
| 307_load_equipment_categories.sql | Nicht protokolliert | ALTER × 1, UPDATE × 1, INSERT × 1 | freight_pallet_types.short_label: vorhanden | definition_and_remaining_alter_clauses, statement_not_structurally_checked, data_effect |
| 308_transport_vehicles.sql | Nicht protokolliert | CREATE × 1, INSERT × 2 | transport_vehicles: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 309_transport_securing_profile.sql | Nicht protokolliert | ALTER × 1 | transport_vehicles.body_code: vorhanden | definition_and_remaining_alter_clauses |
| 310_sales_assignment_requests.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | sales_assignment_requests: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
| 311_shippingnet_address_reconciliation.sql | Nicht protokolliert | CREATE × 1, SET × 5, PREPARE × 4, EXECUTE × 4, DEALLOCATE × 4 | shippingnet_address_runs: vorhanden | definition_and_constraints, statement_not_structurally_checked, dynamic_or_session_sql |
| 312_offer_contact_pdf_roles.sql | Nicht protokolliert | SET × 1, PREPARE × 1, EXECUTE × 1, DEALLOCATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 313_offer_booking_fallback_text.sql | Nicht protokolliert | SET × 1, PREPARE × 1, EXECUTE × 1, DEALLOCATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql |
| 314_intermodal_fixed_connections.sql | Nicht protokolliert | CREATE × 2 | offer_intermodal_rail_segments: vorhanden; offer_intermodal_connections: vorhanden | definition_and_constraints |
| 315_intermodal_wiencont_position.sql | Nicht protokolliert | START × 1, UPDATE × 2, COMMIT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 316_intermodal_segment_status.sql | Nicht protokolliert | SET × 1, PREPARE × 1, EXECUTE × 1, DEALLOCATE × 1, UPDATE × 1, ALTER × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, dynamic_or_session_sql, data_effect |
| 317_intermodal_wiencont_current_position.sql | Nicht protokolliert | START × 1, UPDATE × 2, COMMIT × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 318_tender_portals.sql | Nicht protokolliert | CREATE × 1 | tender_portals: vorhanden | definition_and_constraints |
| 319_customer_address_maps.sql | Nicht protokolliert | CREATE × 2 | customer_address_maps: vorhanden; offer_address_maps: vorhanden | definition_and_constraints |
| 320_lead_address_maps.sql | Nicht protokolliert | CREATE × 1 | lead_address_maps: vorhanden | definition_and_constraints |
| 321_lead_sales_potential.sql | Nicht protokolliert | ALTER × 3 | leads.expected_revenue: vorhanden; leads.expected_revenue_period: vorhanden; leads.offer_types_json: vorhanden | definition_and_remaining_alter_clauses |
| 322_improvement_reply_images.sql | Nicht protokolliert | ALTER × 1 | improvement_suggestion_replies.attachments_json: vorhanden | definition_and_remaining_alter_clauses |
| 323_department_area_leaders.sql | Nicht protokolliert | CREATE × 2 | wenzel_department_lead_scopes: vorhanden; wenzel_department_leads: vorhanden | definition_and_constraints |
| 324_department_area_assignment.sql | Nicht protokolliert | CREATE × 1 | wenzel_department_area_assignment: vorhanden | definition_and_constraints |
| 325_tender_analytics_permission.sql | Nicht protokolliert | INSERT × 2 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 326_customer_uid_absence_reason.sql | Nicht protokolliert | ALTER × 1 | customers.uid_absence_reason: vorhanden | definition_and_remaining_alter_clauses |
| 327_lead_report_options.sql | Nicht protokolliert | ALTER × 1 | leads.pdf_page_break_after_attendees: vorhanden | definition_and_remaining_alter_clauses |
| 328_deactivate_unlinked_customers.sql | Nicht protokolliert | UPDATE × 1 | Keine direkte Namensprüfung | statement_not_structurally_checked, data_effect |
| 329_lead_notification_queue.sql | Nicht protokolliert | CREATE × 1 | lead_notification_queue: vorhanden | definition_and_constraints |
| 330_monthly_vat_country_scopes.sql | Nicht protokolliert | ALTER × 1 | monthly_vat_check_runs.plan_key: vorhanden | definition_and_remaining_alter_clauses |
| 331_wenzel_contact_secondary_email.sql | Nicht protokolliert | ALTER × 1 | wenzel_contacts.email_secondary: vorhanden | definition_and_remaining_alter_clauses |
| 332_tender_categories.sql | Nicht protokolliert | ALTER × 1 | tenders.category_code: vorhanden | definition_and_remaining_alter_clauses |
| 333_tender_category_catalog.sql | Nicht protokolliert | CREATE × 1, INSERT × 1 | tender_categories: vorhanden | definition_and_constraints, statement_not_structurally_checked, data_effect |
