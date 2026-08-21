<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$migration = (string)file_get_contents($root.'/_database/migrations/276_newsletter_system.sql');
$routes = (string)file_get_contents($root.'/app/Http/routes.php');
$service = (string)file_get_contents($root.'/app/Services/NewsletterService.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/NewsletterController.php');
$layout = (string)file_get_contents($root.'/app/Admin/Layout.php');
$settings = (string)file_get_contents($root.'/app/Views/newsletters/settings.php');
$editor = (string)file_get_contents($root.'/app/Views/newsletters/campaign-edit.php');
$manual = (string)file_get_contents($root.'/_manual/04-betrieb-und-backup.md');

foreach (['newsletter_recipient_lists','newsletter_recipients','newsletter_campaigns','newsletter_deliveries','newsletter_campaign_attachments','newsletter_suppressions'] as $table) {
    if (!str_contains($migration, 'CREATE TABLE IF NOT EXISTS '.$table)) {
        throw new RuntimeException('Newsletter-Tabelle fehlt: '.$table);
    }
}
$recipientSection = substr($migration, strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_recipients'), strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_campaigns') - strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_recipients'));
$campaignSection = substr($migration, strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_campaigns'), strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_deliveries') - strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_campaigns'));
if (!str_contains($campaignSection, 'recipient_mode ENUM') || str_contains($recipientSection, 'recipient_mode ENUM')) {
    throw new RuntimeException('Die Direktempfänger-Konfiguration liegt nicht ausschließlich auf Kampagnenebene.');
}
foreach ([
    "('newsletters.manage'" => $migration,
    "LOWER(r.code) IN ('superadmin','sysadmin')" => $migration,
    "'/admin/newsletters'" => $routes,
    "'/admin/settings/newsletters'" => $routes,
    "'/cron/newsletters/process'" => $routes,
    "Router::PUBLIC" => $routes,
    'newsletter_send_limit_per_hour' => $service,
    'newsletter_header_title' => $service,
    'newsletter_info_footer_text' => $service,
    'recipient_mode' => $service,
    'wenzel_send_mail_with_attachments' => $service,
    'DATE_SUB(NOW(), INTERVAL 1 HOUR)' => $service,
    "insertIdForTable('newsletter_recipient_lists')" => $service,
    "insertIdForTable('newsletter_campaigns')" => $service,
    "lastInsertIdForTable" => $service,
    'processQueue()' => $controller,
    '\\wenzel_system_cron_key()' => $controller,
    "Auth::can('newsletters.manage')" => $layout,
    'Maximale E-Mails pro Stunde' => $settings,
    'Newsletter-Grunddesign' => $settings,
    '{absender}' => $settings,
    'data-newsletter-blocks' => $editor,
    'name="recipient_mode"' => $editor,
    "filePicker('attachments[]'" => $editor,
    'Info-Mail' => $editor,
    '{vorname}' => $editor,
    'newsletter_suppressions' => $manual,
] as $needle => $source) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('Newsletter-Invariante fehlt: '.$needle);
    }
}

$wrapper = (string)file_get_contents($root.'/public/cron/newsletters-process/index.php');
if (!str_contains($wrapper, '--key=') || !str_contains($wrapper, '/cron/newsletters/process')) {
    throw new RuntimeException('Newsletter-Cron-Wrapper ist nicht sicher aufrufbar.');
}

echo "newsletter system test passed\n";
