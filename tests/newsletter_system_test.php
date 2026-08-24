<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$migration = (string)file_get_contents($root.'/_database/migrations/276_newsletter_system.sql');
$imageMigration = (string)file_get_contents($root.'/_database/migrations/277_newsletter_image_library.sql');
$signatureMigration = (string)file_get_contents($root.'/_database/migrations/278_newsletter_signature_block.sql');
$scheduleMigration = (string)file_get_contents($root.'/_database/migrations/279_newsletter_scheduled_delivery.sql');
$customFieldsMigration = (string)file_get_contents($root.'/_database/migrations/282_newsletter_excel_custom_fields.sql');
$listManagementMigration = (string)file_get_contents($root.'/_database/migrations/283_newsletter_excel_list_management.sql');
$queueCancellationMigration = (string)file_get_contents($root.'/_database/migrations/284_newsletter_queue_cancellation.sql');
$queueStatusMailMigration = (string)file_get_contents($root.'/_database/migrations/285_newsletter_queue_status_mail.sql');
$routes = (string)file_get_contents($root.'/app/Http/routes.php');
$service = (string)file_get_contents($root.'/app/Services/NewsletterService.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/NewsletterController.php');
$audit = (string)file_get_contents($root.'/app/Core/Audit.php');
$layout = (string)file_get_contents($root.'/app/Admin/Layout.php');
$settings = (string)file_get_contents($root.'/app/Views/newsletters/settings.php');
$editor = (string)file_get_contents($root.'/app/Views/newsletters/campaign-edit.php');
$indexView = (string)file_get_contents($root.'/app/Views/newsletters/index.php');
$listCreateView = (string)file_get_contents($root.'/app/Views/newsletters/list-create.php');
$listShowView = (string)file_get_contents($root.'/app/Views/newsletters/list-show.php');
$listEditView = (string)file_get_contents($root.'/app/Views/newsletters/list-edit.php');
$editorCss = (string)file_get_contents($root.'/public/assets/admin/newsletters.css');
$editorJs = (string)file_get_contents($root.'/public/assets/admin/newsletters.js');
$frontController = (string)file_get_contents($root.'/public/index.php');
$mailLogo = $root.'/public/assets/branding/wenzel-logo-mail-v2.png';
$manual = (string)file_get_contents($root.'/_manual/04-betrieb-und-backup.md');

if (!str_contains($editorJs, 'readonly: readOnly') || str_contains($editorJs, '!rich && !text.disabled')) {
    throw new RuntimeException('Der Rich-Text-Editor muss auch bei gesperrten Kampagnen schreibgeschützt angezeigt werden.');
}

foreach (['newsletter_recipient_lists','newsletter_recipients','newsletter_campaigns','newsletter_deliveries','newsletter_campaign_attachments','newsletter_suppressions'] as $table) {
    if (!str_contains($migration, 'CREATE TABLE IF NOT EXISTS '.$table)) {
        throw new RuntimeException('Newsletter-Tabelle fehlt: '.$table);
    }
}
if (!str_contains($imageMigration,'CREATE TABLE IF NOT EXISTS newsletter_images') || !str_contains($imageMigration,'public_token CHAR(64)')) {
    throw new RuntimeException('Newsletter-Bildverwaltungsmigration fehlt.');
}
foreach (["sender_mode ENUM('user','contact','weconnect')",'sender_user_id','sender_contact_id','sender_snapshot_json'] as $needle) {
    if (!str_contains($signatureMigration,$needle)) { throw new RuntimeException('Newsletter-Absendermigration unvollständig: '.$needle); }
}
foreach (['scheduled_at DATETIME NULL','idx_newsletter_campaign_schedule'] as $needle) {
    if (!str_contains($scheduleMigration,$needle)) { throw new RuntimeException('Newsletter-Terminmigration unvollständig: '.$needle); }
}
foreach (['newsletter_recipients','newsletter_deliveries','custom_fields_json'] as $needle) {
    if (!str_contains($customFieldsMigration,$needle)) { throw new RuntimeException('Newsletter-Datenquellenmigration unvollständig: '.$needle); }
}
foreach (['archived_at DATETIME NULL','country_code VARCHAR(8)','language_code VARCHAR(8)','department VARCHAR(150)','ON DELETE SET NULL','fk_newsletter_delivery_recipient','fk_newsletter_campaign_list'] as $needle) {
    if (!str_contains($listManagementMigration,$needle)) { throw new RuntimeException('Newsletter-Listenverwaltungsmigration unvollständig: '.$needle); }
}
foreach (["'cancelled'",'cancelled_at DATETIME NULL','cancelled_by INT UNSIGNED NULL'] as $needle) {
    if (!str_contains($queueCancellationMigration,$needle)) { throw new RuntimeException('Newsletter-Queue-Abbruchmigration unvollständig: '.$needle); }
}
foreach (['completion_notification_claimed_at','completion_notified_at','completion_notification_error','newsletter_queue_status_recipient_email','weconnect@wenzel-logistics.com'] as $needle) {
    if (!str_contains($queueStatusMailMigration,$needle)) { throw new RuntimeException('Newsletter-Queue-Statusmailmigration unvollständig: '.$needle); }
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
    "'/admin/newsletters/images/upload'" => $routes,
    "'/admin/newsletters/lists/edit'" => $routes,
    "'/admin/newsletters/lists/delete'" => $routes,
    "'/admin/newsletters/campaigns/cancel'" => $routes,
    "'/admin/newsletters/campaigns/duplicate-cancelled'" => $routes,
    "'/admin/newsletters/images/archive'" => $routes,
    "'/newsletter/image'" => $routes,
    "'/cron/newsletters/process'" => $routes,
    "Router::PUBLIC" => $routes,
    'newsletter_send_limit_per_hour' => $service,
    'newsletter_header_title' => $service,
    'newsletter_info_footer_text' => $service,
    'recipient_mode' => $service,
    'personalization_fields' => $service,
    'importSourceFields' => $service,
    'personalizationKey' => $service,
    'normalizeTemplateUrl' => $service,
    'source_fields' => $service,
    'custom_fields_json' => $service,
    'recipientVariableMap' => $service,
    'sampleRecipientForCampaign' => $service,
    'updateExcelList' => $service,
    'deleteExcelList' => $service,
    'assertListManagementSchema' => $service,
    'cancelCampaignQueue' => $service,
    'duplicateCancelledCampaign' => $service,
    'notifyCampaignCompletion' => $service,
    'processCompletionNotifications' => $service,
    'completionNotificationSchemaReady' => $service,
    'Newsletter-Queue ' => $service,
    'if ($claimDelivery->rowCount() < 1) { continue; }' => $service,
    'WHERE id=:id AND status="sending"' => $service,
    'archived_at=NOW()' => $service,
    'public function lists(?int $includeArchivedId = null)' => $service,
    'COALESCE(d.custom_fields_json,r.custom_fields_json)' => $service,
    "'{land}'" => $service,
    "'{sprache}'" => $service,
    "'{abteilung}'" => $service,
    'wenzel_send_mail_with_attachments' => $service,
    "private const BLOCK_TYPES = ['heading', 'text', 'button', 'image', 'divider', 'signature']" => $service,
    "private const SIGNATURE_VARIABLES = ['name','position','email','phone','mobile','office','company','website','url','logo_url','extra','photo_url']" => $service,
    'sanitizeRichText' => $service,
    'signatureVariableMap' => $service,
    'replaceSignatureLogoTokens' => $service,
    'centralSignatureHtml' => $service,
    'replaceSignatureContentTokens' => $service,
    'margin:0;padding:0' => $service,
    'wenzel_signature_render_html' => $service,
    "offer_setting_value('app_base_url','https://weconnect.wenzel-logistics.com')" => $service,
    'str_starts_with($path,\'/admin/asset\')' => $service,
    "'/asset/public-logo'" => $service,
    'wenzel_signature_effective_values' => $service,
    'senderIdentity' => $service,
    "['user','contact','weconnect']" => $service,
    'configuredMailSenderContext' => $service,
    'deliveryMailSenderContext' => $service,
    'wenzel_m365_sender_context' => $service,
    "'m365_sender'=>\$m365Sender" => $service,
    'wenzel_mail_sender_context' => $service,
    "['id','name','email','send_as_email','send_as_name','reply_to_email']" => $service,
    "identity['mail_from_email']" => $service,
    'storage/newsletters/images' => $service,
    'campaignSenderSchemaReady' => $service,
    'campaignScheduleSchemaReady' => $service,
    'normalizeScheduledAt' => $service,
    'scheduled_at<=NOW()' => $service,
    'Newsletter campaign editor sender options failed' => $controller,
    'Newsletter campaign editor recipient lists failed' => $controller,
    'Newsletter campaign editor images failed' => $controller,
    'Cache-Control: public, max-age=31536000, immutable' => $controller,
    'DATE_SUB(NOW(), INTERVAL 1 HOUR)' => $service,
    "insertIdForTable('newsletter_recipient_lists')" => $service,
    "insertIdForTable('newsletter_campaigns')" => $service,
    "lastInsertIdForTable" => $service,
    ':created_by,:updated_by' => $service,
    'processQueue()' => $controller,
    "\$_POST['scheduled_at']" => $controller,
    '\\wenzel_system_cron_key()' => $controller,
    "Auth::can('newsletters.manage')" => $layout,
    'Maximale E-Mails pro Stunde' => $settings,
    'Newsletter-Grunddesign' => $settings,
    'Statusmail nach Queue-Ende' => $settings,
    '{absender}' => $settings,
    'data-newsletter-blocks' => $editor,
    'data-newsletter-personalization' => $editor,
    'data-personalization-fields' => $editor,
    'data-personalization-custom-fields' => $editor,
    'data-personalization-sample' => $editor,
    '/vendor/jodit/jodit.min.js' => $editor,
    'data-open-image-library' => $editor,
    'data-image-library' => $editor,
    'data-signature-block' => $editor,
    'data-sender-signature-values' => $editor,
    'vollständige Signatur aus „Meine Signatur“' => $editor,
    '{logo:50}' => $editor,
    '{signatur}' => $editor,
    '{url}' => $editor,
    'name="sender_mode"' => $editor,
    '{absender_email}' => $editor,
    'name="recipient_mode"' => $editor,
    "filePicker('attachments[]'" => $editor,
    'Info-Mail' => $editor,
    "textField('scheduled_at'" => $editor,
    'Versand einplanen' => $editor,
    'Versandqueue abbrechen' => $editor,
    'Als Entwurf weiterbearbeiten' => $editor,
    'next_scheduled_at' => $indexView,
    "'cancelled'=>'Abgebrochen'" => $indexView,
    'height: 240px' => $editorCss,
    'resizePreviewFrame' => $editorJs,
    'ResizeObserver' => $editorJs,
    'updatePersonalizationFields' => $editorJs,
    'data-personalization-custom-fields' => $editorJs,
    'Alle Spalten der Excel-Datei werden vollständig übernommen' => $listCreateView,
    'custom_fields_json' => $listShowView,
    'Excel-Datei ersetzen' => $listEditView,
    'Verwendete Listen werden lediglich ausgeblendet' => $listEditView,
    'wenzel_signature_website_values' => $frontController,
    'href="{url}"' => $frontController,
    'grid-template-columns: repeat(auto-fit,minmax(210px,1fr))' => $editorCss,
    'wc-newsletter-sender-choice__identity' => $editor,
    '{vorname}' => $editor,
    'newsletter_suppressions' => $manual,
    'if ($pdo->inTransaction()) { return; }' => $audit,
] as $needle => $source) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('Newsletter-Invariante fehlt: '.$needle);
    }
}

$queueStart=strpos($service,'public function queueCampaign');
$queueEnd=$queueStart === false ? false : strpos($service,'public function processCampaign',$queueStart);
$queueSection=$queueStart === false ? '' : substr($service,$queueStart,$queueEnd === false ? null : $queueEnd-$queueStart);
if (strpos($queueSection,'$senderSnapshot=$this->senderIdentity($campaign);') === false || strpos($queueSection,'$senderSnapshot=$this->senderIdentity($campaign);') > strpos($queueSection,'$this->pdo->beginTransaction();')) {
    throw new RuntimeException('Die Newsletter-Absenderauflösung läuft noch innerhalb der Queue-Transaktion.');
}

if (str_contains($service, 'border-top:1px solid #d9dde3;line-height:1.55') || str_contains($editorJs, '.preview-signature{margin-top:28px;padding-top:20px;border-top:1px')) {
    throw new RuntimeException('Vor dem Newsletter-Signaturbaustein ist noch eine feste Trennlinie definiert.');
}

if (str_contains($editorCss, 'height: max(880px, calc(100vh - 72px))') || str_contains($editorCss, 'height: 760px') || str_contains($editorCss, 'height: 680px')) {
    throw new RuntimeException('Die Newsletter-Live-Vorschau verwendet noch eine starre Höhe.');
}

if (str_contains($service, '"draft",:user,:user')) {
    throw new RuntimeException('Kampagnen-INSERT verwendet einen benannten PDO-Parameter mehrfach.');
}

$mailLogoInfo=is_file($mailLogo) ? getimagesize($mailLogo) : false;
if (!is_array($mailLogoInfo) || ($mailLogoInfo['mime'] ?? '') !== 'image/png' || (int)$mailLogoInfo[0] < 600 || (int)$mailLogoInfo[1] < 150) {
    throw new RuntimeException('Das öffentliche Outlook-kompatible Newsletter-Logo fehlt oder ist zu klein.');
}
if (function_exists('imagecreatefrompng')) {
    $mailLogoImage=imagecreatefrompng($mailLogo);
    $leftEdgeHasArtwork=false;
    for ($y=0; $mailLogoImage !== false && $y<imagesy($mailLogoImage); $y++) {
        $color=imagecolorat($mailLogoImage,0,$y);
        if (min(($color >> 16) & 255,($color >> 8) & 255,$color & 255)<254) { $leftEdgeHasArtwork=true; break; }
    }
    if (!$leftEdgeHasArtwork) { throw new RuntimeException('Das Newsletter-Logo besitzt links noch weißen Rand.'); }
}

$wrapper = (string)file_get_contents($root.'/public/cron/newsletters-process/index.php');
if (!str_contains($wrapper, '--key=') || !str_contains($wrapper, '/cron/newsletters/process')) {
    throw new RuntimeException('Newsletter-Cron-Wrapper ist nicht sicher aufrufbar.');
}

echo "newsletter system test passed\n";
