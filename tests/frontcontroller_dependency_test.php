<?php
declare(strict_types=1);
$root=dirname(__DIR__);
// Removed public/index.php APIs: no production caller may still depend on one.
$removed=array_fill_keys([
    'admin_brand_subtitle',
    'admin_brand_title',
    'admin_nav',
    'app_settings',
    'branding_asset_path',
    'customer_logo_path',
    'customer_logo_url',
    'db_column_exists',
    'db_existing_order_by',
    'db_has_column',
    'db_table_columns',
    'db_table_exists',
    'design_setting_value',
    'format_eur',
    'format_price_number',
    'login_brand_subtitle',
    'login_logo_style',
    'offer_block_is_deleted',
    'offer_block_soft_delete_supported',
    'offer_bool_from_post',
    'offer_country_options_for_checkboxes',
    'offer_setting',
    'offer_setting_value',
    'offers_tables_ready',
    'permission_category_label',
    'require_offers_ready',
    'serve_login_logo_cropped_svg',
    'slugify_offer_block_name',
    'svs_scale_ready',
    'wenzel_absolute_admin_url',
    'wenzel_admin_filter_memory_handle',
    'wenzel_admin_filter_memory_routes',
    'wenzel_admin_filter_memory_sanitize',
    'wenzel_admin_filter_memory_storage_key',
    'wenzel_admin_list_return_url',
    'wenzel_admin_pagination_controls',
    'wenzel_admin_pagination_state',
    'wenzel_admin_query_url',
    'wenzel_admin_server_live_search_script',
    'wenzel_admin_url_with_query',
    'wenzel_contact_asset_path',
    'wenzel_contact_asset_url',
    'wenzel_contact_display_name',
    'wenzel_cron_provided_key',
    'wenzel_cron_status_line',
    'wenzel_cron_status_read',
    'wenzel_cron_status_record',
    'wenzel_current_user_has_role',
    'wenzel_display_text',
    'wenzel_log_test_mail',
    'wenzel_mail_settings_status_box',
    'wenzel_mail_settings_storage_ready',
    'wenzel_mail_smtp_credentials_change_requested',
    'wenzel_offer_admin_url',
    'wenzel_offer_contact_card_html',
    'wenzel_offer_contact_labels',
    'wenzel_offer_delete',
    'wenzel_offer_delete_collect_document_files',
    'wenzel_offer_delete_related_table',
    'wenzel_offer_delete_unlink_files',
    'wenzel_public_base_url',
    'wenzel_qr_svg_data_uri',
    'wenzel_recent_test_mails',
    'wenzel_require_mail_credentials_superadmin',
    'wenzel_system_cron_key',
    'wenzel_truncated_tooltip_html',
    'wenzel_yes_no_label',
],true);
foreach (['app','public','tools'] as $directory) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory)) as $file) {
        if ($file->getExtension() !== 'php') { continue; }
        $previous=null;
        foreach (token_get_all(file_get_contents($file->getPathname())) as $token) {
            if (is_array($token) && in_array($token[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)) { continue; }
            if (is_array($token) && in_array($token[0],[T_STRING,T_NAME_FULLY_QUALIFIED],true)) {
                $name=ltrim($token[1],'\\');
                if (isset($removed[$name]) && !in_array(is_array($previous)?$previous[0]:null,[T_OBJECT_OPERATOR,T_DOUBLE_COLON],true)) {
                    throw new RuntimeException('Removed global dependency: '.$file->getPathname().':'.$token[2].' '.$name);
                }
            }
            $previous=$token;
        }
    }
}
echo "removed frontcontroller dependencies stay removed\n";
