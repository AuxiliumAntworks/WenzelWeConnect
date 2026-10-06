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
$attachmentLinksMigration = (string)file_get_contents($root.'/_database/migrations/286_newsletter_attachment_links.sql');
$campaignFeedbackMigration = (string)file_get_contents($root.'/_database/migrations/287_newsletter_campaign_feedback.sql');
$campaignTemplatesMigration = (string)file_get_contents($root.'/_database/migrations/288_newsletter_campaign_templates.sql');
$feedbackCustomerMigration = (string)file_get_contents($root.'/_database/migrations/289_newsletter_feedback_customer.sql');
$systemRecipientModeMigration = (string)file_get_contents($root.'/_database/migrations/290_newsletter_system_recipient_mode.sql');
$systemSourceLinksMigration = (string)file_get_contents($root.'/_database/migrations/291_newsletter_system_source_links.sql');
$campaignCopyRecipientsMigration = (string)file_get_contents($root.'/_database/migrations/292_newsletter_campaign_cc_bcc.sql');
$uniqueLeadCampaignMigration = (string)file_get_contents($root.'/_database/migrations/293_newsletter_campaign_unique_lead.sql');
$campaignSoftDeleteMigration = (string)file_get_contents($root.'/_database/migrations/294_newsletter_campaign_soft_delete.sql');
$globalAttachmentsMigration = (string)file_get_contents($root.'/_database/migrations/295_newsletter_global_attachments.sql');
$routes = (string)file_get_contents($root.'/app/Http/routes.php');
$service = (string)file_get_contents($root.'/app/Services/NewsletterService.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/NewsletterController.php');
$audit = (string)file_get_contents($root.'/app/Core/Audit.php');
$layout = (string)file_get_contents($root.'/app/Admin/Layout.php').file_get_contents($root.'/app/Admin/NavigationCatalog.php');
$settings = (string)file_get_contents($root.'/app/Views/newsletters/settings.php');
$editor = (string)file_get_contents($root.'/app/Views/newsletters/campaign-edit.php');
$indexView = (string)file_get_contents($root.'/app/Views/newsletters/index.php');
$listCreateView = (string)file_get_contents($root.'/app/Views/newsletters/list-create.php');
$listShowView = (string)file_get_contents($root.'/app/Views/newsletters/list-show.php');
$listEditView = (string)file_get_contents($root.'/app/Views/newsletters/list-edit.php');
$templatesView = (string)file_get_contents($root.'/app/Views/newsletters/templates.php');
$templateEditView = (string)file_get_contents($root.'/app/Views/newsletters/template-edit.php');
$attachmentsView = (string)file_get_contents($root.'/app/Views/newsletters/attachments.php');
$customerFormService = (string)file_get_contents($root.'/app/Services/CustomerFormService.php');
$customerFormView = (string)file_get_contents($root.'/app/Views/customers/form.php');
$customerShowView = (string)file_get_contents($root.'/app/Views/customers/show.php');
$leadController = (string)file_get_contents($root.'/app/Http/Controller/LeadController.php');
$leadDetailView = (string)file_get_contents($root.'/app/Admin/lead_detail_view.php');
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
foreach (['sender_mode ENUM(\'user\',\'contact\',\'weconnect\')','sender_user_id','sender_contact_id','sender_snapshot_json'] as $needle) {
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
foreach (['\'cancelled\'','cancelled_at DATETIME NULL','cancelled_by INT UNSIGNED NULL'] as $needle) {
    if (!str_contains($queueCancellationMigration,$needle)) { throw new RuntimeException('Newsletter-Queue-Abbruchmigration unvollständig: '.$needle); }
}
foreach (['completion_notification_claimed_at','completion_notified_at','completion_notification_error','newsletter_queue_status_recipient_email','weconnect@wenzel-logistics.com'] as $needle) {
    if (!str_contains($queueStatusMailMigration,$needle)) { throw new RuntimeException('Newsletter-Queue-Statusmailmigration unvollständig: '.$needle); }
}
foreach (['attachments_as_links TINYINT(1)','public_token CHAR(64)','uq_newsletter_attachment_public_token'] as $needle) {
    if (!str_contains($attachmentLinksMigration,$needle)) { throw new RuntimeException('Newsletter-Anhang-Linkmigration unvollständig: '.$needle); }
}
foreach (['feedback_status VARCHAR(40)','feedback_note TEXT','feedback_updated_at DATETIME','feedback_updated_by INT UNSIGNED','idx_newsletter_delivery_feedback'] as $needle) {
    if (!str_contains($campaignFeedbackMigration,$needle)) { throw new RuntimeException('Newsletter-Rückmeldungsmigration unvollständig: '.$needle); }
}
foreach (['CREATE TABLE IF NOT EXISTS newsletter_campaign_templates','Standard-Newsletter','Firmenvorstellung','content_json LONGTEXT','uq_newsletter_campaign_template_name'] as $needle) {
    if (!str_contains($campaignTemplatesMigration,$needle)) { throw new RuntimeException('Newsletter-Vorlagenmigration unvollständig: '.$needle); }
}
foreach (['customer_id INT UNSIGNED','customer_linked_at DATETIME','customer_linked_by INT UNSIGNED','idx_newsletter_delivery_customer','fk_newsletter_delivery_customer','ON DELETE SET NULL'] as $needle) {
    if (!str_contains($feedbackCustomerMigration,$needle)) { throw new RuntimeException('Newsletter-Unternehmensmigration unvollständig: '.$needle); }
}
$recipientSection = substr($migration, strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_recipients'), strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_campaigns') - strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_recipients'));
$campaignSection = substr($migration, strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_campaigns'), strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_deliveries') - strpos($migration, 'CREATE TABLE IF NOT EXISTS newsletter_campaigns'));
if (!str_contains($campaignSection, 'recipient_mode ENUM') || str_contains($recipientSection, 'recipient_mode ENUM')) {
    throw new RuntimeException('Die Direktempfänger-Konfiguration liegt nicht ausschließlich auf Kampagnenebene.');
}
foreach (['ENUM(\'list\',\'direct\',\'system\')','ALTER TABLE newsletter_campaigns'] as $needle) {
    if (!str_contains($systemRecipientModeMigration,$needle)) { throw new RuntimeException('Newsletter-Systemquellenmigration unvollständig: '.$needle); }
}
foreach (['system_customer_id','system_customer_contact_id','system_lead_id','JSON_EXTRACT','company_presentation','ON DELETE SET NULL'] as $needle) {
    if (!str_contains($systemSourceLinksMigration,$needle)) { throw new RuntimeException('Newsletter-Systemverknüpfungsmigration unvollständig: '.$needle); }
}
foreach (['cc_recipients TEXT','bcc_recipients TEXT','ALTER TABLE newsletter_campaigns'] as $needle) {
    if (!str_contains($campaignCopyRecipientsMigration,$needle)) { throw new RuntimeException('Newsletter-CC/BCC-Migration unvollständig: '.$needle); }
}
foreach (['newsletter_campaign_lead_keeper','SET c.system_lead_id=NULL','ADD UNIQUE KEY uq_newsletter_campaign_system_lead'] as $needle) {
    if (!str_contains($uniqueLeadCampaignMigration,$needle)) { throw new RuntimeException('Newsletter-Lead-Kampagnenmigration unvollständig: '.$needle); }
}
foreach (['deleted_at DATETIME','deleted_by INT UNSIGNED','idx_newsletter_campaign_deleted','fk_newsletter_campaign_deleted_by'] as $needle) {
    if (!str_contains($campaignSoftDeleteMigration,$needle)) { throw new RuntimeException('Newsletter-Löschmigration unvollständig: '.$needle); }
}
foreach (['CREATE TABLE IF NOT EXISTS newsletter_global_attachments','CREATE TABLE IF NOT EXISTS newsletter_campaign_global_attachments','public_token CHAR(64)','ON DELETE RESTRICT','archived_at DATETIME'] as $needle) {
    if (!str_contains($globalAttachmentsMigration,$needle)) { throw new RuntimeException('Newsletter-Anhangsbibliotheksmigration unvollständig: '.$needle); }
}
foreach ([
    '(\'newsletters.manage\'' => $migration,
    'LOWER(r.code) IN (\'superadmin\',\'sysadmin\')' => $migration,
    '\'/system/newsletters\'' => $routes,
    '\'/system/settings/newsletters\'' => $routes,
    '\'/system/newsletters/images/upload\'' => $routes,
    '\'/system/newsletters/lists/edit\'' => $routes,
    '\'/system/newsletters/lists/delete\'' => $routes,
    '\'/system/newsletters/campaigns/cancel\'' => $routes,
    '\'/system/newsletters/campaigns/delete\'' => $routes,
    '\'/system/newsletters/campaigns/duplicate-cancelled\'' => $routes,
    '\'/system/newsletters/campaigns/resend-system-contact\'' => $routes,
    '\'/system/newsletters/campaigns/progress\'' => $routes,
    '\'/system/newsletters/campaigns/feedback\'' => $routes,
    '\'/system/newsletters/campaigns/feedback/customer\'' => $routes,
    '\'/system/newsletters/templates\'' => $routes,
    '\'/system/newsletters/templates/create\'' => $routes,
    '\'/system/newsletters/attachments\'' => $routes,
    '\'/system/newsletters/attachments/upload\'' => $routes,
    '\'/system/newsletters/attachments/archive\'' => $routes,
    '\'/system/newsletters/templates/from-campaign\'' => $routes,
    '\'/system/newsletters/templates/delete\'' => $routes,
    '\'/system/newsletters/templates/edit\'' => $routes,
    '\'/system/newsletters/images/archive\'' => $routes,
    '\'/newsletter/image\'' => $routes,
    '\'/newsletter/attachment\'' => $routes,
    '\'/cron/newsletters/process\'' => $routes,
    'Router::PUBLIC' => $routes,
    'newsletter_send_limit_per_hour' => $service,
    'newsletter_header_title' => $service,
    'newsletter_info_footer_text' => $service,
    'recipient_mode' => $service,
    '[\'list\',\'direct\',\'system\']' => $service,
    'customerContactPreset' => $service,
    'leadContactPreset' => $service,
    'newsletter_company_presentation_subject' => $service,
    'newsletter_company_presentation_body' => $service,
    'personalization_fields' => $service,
    'importSourceFields' => $service,
    'personalizationKey' => $service,
    'normalizeTemplateUrl' => $service,
    'return $this->absoluteMailUrl(\'/newsletter/image?token=\'' => $service,
    'return $this->absoluteMailUrl(\'/newsletter/attachment?token=\'' => $service,
    '$unsubscribeUrl = $this->absoluteMailUrl(\'/newsletter/unsubscribe?token=\'' => $service,
    'source_fields' => $service,
    'custom_fields_json' => $service,
    'recipientVariableMap' => $service,
    'sampleRecipientForCampaign' => $service,
    'updateExcelList' => $service,
    'deleteExcelList' => $service,
    'assertListManagementSchema' => $service,
    'cancelCampaignQueue' => $service,
    'duplicateCancelledCampaign' => $service,
    'duplicateCampaignForAnotherSystemContact' => $service,
    'reopenCancelledSystemCampaign' => $service,
    'status="draft",recipient_count=0,sent_count=0,failed_count=0' => $service,
    'DELETE FROM newsletter_deliveries WHERE campaign_id=:id' => $service,
    'newsletter.campaign_reopened_as_draft' => $controller,
    'newsletter.campaign_duplicated_for_system_contact' => $controller,
    'notifyCampaignCompletion' => $service,
    'processCompletionNotifications' => $service,
    'completionNotificationSchemaReady' => $service,
    'Newsletter-Queue ' => $service,
    'if ($claimDelivery->rowCount() < 1) { continue; }' => $service,
    'WHERE id=:id AND status="sending"' => $service,
    'archived_at=NOW()' => $service,
    'public function lists(?int $includeArchivedId = null)' => $service,
    'COALESCE(d.custom_fields_json,r.custom_fields_json)' => $service,
    '\'{land}\'' => $service,
    '\'{sprache}\'' => $service,
    '\'{abteilung}\'' => $service,
    '\\App\\Services\\MailDeliveryService::attachments' => $service,
    'publicAttachment' => $service,
    'attachmentLinksHtml' => $service,
    'attachmentLinkSchemaReady' => $service,
    'campaignDeliveries' => $service,
    'saveDeliveryFeedback' => $service,
    'campaignFeedbackSchemaReady' => $service,
    'FEEDBACK_OPTIONS' => $service,
    'customerPrefillForDelivery' => $service,
    'feedbackCustomerSchemaReady' => $service,
    'systemRecipientLinkSchemaReady' => $service,
    'campaignCopyRecipientSchemaReady' => $service,
    'public function campaignForSystemLead' => $service,
    'deleteDraftCampaign' => $service,
    'campaignDeletionSchemaReady' => $service,
    'globalAttachments' => $service,
    'saveGlobalAttachment' => $service,
    'archiveGlobalAttachment' => $service,
    'syncCampaignGlobalAttachments' => $service,
    'globalAttachmentSchemaReady' => $service,
    'newsletters/library' => $service,
    'newsletter_campaign_global_attachments' => $service,
    'deleted_at IS NULL' => $service,
    'unset($storedRecipient[\'custom_fields\'])' => $service,
    '$existing && (string)($existing[\'recipient_mode\'] ?? \'\')===\'system\'' => $service,
    'Der gespeicherte Systemempfänger dieser Kampagne ist unvollständig' => $service,
    'storedSystemRecipients' => $service,
    'metadata[\'recipient_email\']' => $service,
    '$existing[\'recipient_mode\'] ?? \'list\'' => $service,
    'newsletter_campaign_id' => $service,
    'recipient_mode IN ("system","direct")' => $service,
    'JSON_EXTRACT(direct_recipients_json' => $service,
    'für eine weitere Unternehmensvorstellung einen neuen Lead anlegen' => $service,
    'normalizeCopyRecipients' => $service,
    '$cc=$test ? \'\'' => $service,
    '$bcc=$test ? \'\'' => $service,
    'system_customer_contact_id' => $service,
    '[\':customer_id\']' => $service,
    'campaignTemplates' => $service,
    'createCampaignTemplate' => $service,
    'campaignTemplatePreset' => $service,
    'saveCampaignAsTemplate' => $service,
    'deleteCampaignTemplate' => $service,
    'updateCampaignTemplate' => $service,
    '!empty($campaign[\'attachments_as_links\']) ? []' => $service,
    'private const BLOCK_TYPES = [\'heading\', \'text\', \'button\', \'image\', \'two_column\', \'divider\', \'signature\']' => $service,
    'private const SIGNATURE_VARIABLES = [\'name\',\'position\',\'email\',\'phone\',\'mobile\',\'office\',\'company\',\'website\',\'url\',\'logo_url\',\'extra\',\'photo_url\']' => $service,
    'sanitizeRichText' => $service,
    'signatureVariableMap' => $service,
    'replaceSignatureLogoTokens' => $service,
    'centralSignatureHtml' => $service,
    'replaceSignatureContentTokens' => $service,
    'margin:0;padding:0' => $service,
    'App\\Services\\SignatureTemplateService::renderHtml' => $service,
    'App\\Services\\SettingsReader::offer(\\App\\Core\\Database::optionalPdo(), \'app_base_url\',\'https://weconnect.wenzel-logistics.com\')' => $service,
    'str_starts_with($path,\'/system/asset\')' => $service,
    '\'/asset/public-logo\'' => $service,
    'App\\Services\\UserSignatureService::effectiveValues' => $service,
    'senderIdentity' => $service,
    '[\'user\',\'contact\',\'weconnect\']' => $service,
    'configuredMailSenderContext' => $service,
    'deliveryMailSenderContext' => $service,
    '\\App\\Services\\M365SenderService::context' => $service,
    '\'m365_sender\'=>$m365Sender' => $service,
    '\\App\\Services\\MailSenderService::context' => $service,
    '[\'id\',\'name\',\'email\',\'send_as_email\',\'send_as_name\',\'reply_to_email\']' => $service,
    'identity[\'mail_from_email\']' => $service,
    'storage/newsletters/images' => $service,
    'campaignSenderSchemaReady' => $service,
    'campaignScheduleSchemaReady' => $service,
    'normalizeScheduledAt' => $service,
    'scheduled_at<=NOW()' => $service,
    'Newsletter campaign editor sender options failed' => $controller,
    'campaignForSystemLead' => $controller,
    'newsletter.campaign_deleted' => $controller,
    'preset=company_presentation' => $controller,
    'preg_match(\'/^[1-9][0-9]*$/\',$leadIdRaw)' => $controller,
    'Die Lead-ID ist ungültig' => $controller,
    'Newsletter campaign editor recipient lists failed' => $controller,
    'Newsletter campaign editor images failed' => $controller,
    'Newsletter campaign editor global attachments failed' => $controller,
    '!empty($_POST[\'global_attachments_loaded\'])' => $controller,
    'newsletter.global_attachment_created' => $controller,
    'newsletter.global_attachment_archived' => $controller,
    'Cache-Control: public, max-age=31536000, immutable' => $controller,
    'DATE_SUB(NOW(),INTERVAL 1 HOUR)' => $service,
    'insertIdForTable(\'newsletter_recipient_lists\')' => $service,
    'insertIdForTable(\'newsletter_campaigns\')' => $service,
    'lastInsertIdForTable' => $service,
    ':created_by,:updated_by' => $service,
    'processQueue()' => $controller,
    'campaignProgress()' => $controller,
    'saveCampaignFeedback()' => $controller,
    'newsletter.delivery_feedback_saved' => $controller,
    'prepareCustomerFromFeedback()' => $controller,
    'Auth::requirePermission(\'customers.edit\')' => $controller,
    'saveCampaignTemplate()' => $controller,
    'deleteCampaignTemplate()' => $controller,
    'editCampaignTemplate()' => $controller,
    'createCampaignTemplate()' => $controller,
    '\'source\'=>\'direct\'' => $controller,
    'newsletter.campaign_template_updated' => $controller,
    '$_POST[\'scheduled_at\']' => $controller,
    '\\App\\Services\\CronAccessService::key(\\App\\Core\\Database::pdo())' => $controller,
    'Auth::can(\'newsletters.manage\')' => $layout,
    'Maximale E-Mails pro Stunde' => $settings,
    'Newsletter-Grunddesign' => $settings,
    'Statusmail nach Queue-Ende' => $settings,
    'Vorlage Unternehmensvorstellung' => $settings,
    'data-newsletter-template-editor' => $settings,
    '{absender}' => $settings,
    'data-newsletter-blocks' => $editor,
    'campaignPreset' => $editor,
    'data-newsletter-personalization' => $editor,
    'data-direct-recipient-context' => $editor,
    'Verfügbare Variablen' => $editor,
    'Personalisierung aus Datenquelle' => $editor,
    'System &amp; Absender' => $editor,
    'Signaturbaustein' => $editor,
    '{briefanrede}' => $editor,
    '{logo_url}' => $editor,
    '{photo_url}' => $editor,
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
    'value="system"' => $editor,
    'systemRecipientLocked' => $editor,
    'data-system-contact-search' => $editor,
    'Systemempfänger' => $editor,
    'name="system_customer_id"' => $editor,
    'name="system_customer_contact_id"' => $editor,
    'name="system_lead_id"' => $editor,
    'Ausgangslead öffnen' => $editor,
    'name="cc_recipients"' => $editor,
    'name="bcc_recipients"' => $editor,
    'Kopie jeder einzelnen personalisierten Mail' => $editor,
    'filePicker(\'attachments[]\'' => $editor,
    'name="attachments_as_links"' => $editor,
    'name="global_attachment_ids[]"' => $editor,
    'name="global_attachments_loaded"' => $editor,
    'Globale Anhänge verwalten' => $editor,
    'Als Download-Links in die Mail einbauen' => $editor,
    'Info-Mail' => $editor,
    '<table role="presentation" width="\'.$mailWidth.\'"' => $service,
    'font-size:16px;line-height:1.65;color:#252a35;text-align:left' => $service,
    'textField(\'scheduled_at\'' => $editor,
    'Versand einplanen' => $editor,
    'Versandqueue abbrechen' => $editor,
    'Kampagne löschen' => $editor,
    'action="/system/newsletters/campaigns/delete"' => $editor,
    'Als Entwurf weiterbearbeiten' => $editor,
    'Auf Entwurf zurückstellen' => $editor,
    'Erneut senden an anderen System-Kontakt' => $editor,
    'wenzel_page_header_aside_html' => $editor,
    'wc-page-header__back' => $editor,
    'wc-focus-surface__title' => $editor,
    'wc-focus-surface__summary' => $editor,
    'data-newsletter-campaign-progress' => $editor,
    'data-progress-pending' => $editor,
    'Kampagnen-Rückmeldungen' => $editor,
    'name="feedback_status"' => $editor,
    'name="feedback_note"' => $editor,
    'Unternehmen anlegen' => $editor,
    'Unternehmen öffnen' => $editor,
    'Als Vorlage speichern' => $editor,
    'campaignPreset[\'design_style\']' => $editor,
    'next_scheduled_at' => $indexView,
    '\'cancelled\'=>\'Abgebrochen\'' => $indexView,
    'wc-focus-surface__main' => $indexView,
    'wc-focus-surface__content' => $indexView,
    'wc-focus-surface__title' => $indexView,
    'wc-focus-surface__summary' => $indexView,
    'wc-focus-surface__actions' => $indexView,
    'wc-newsletter-campaign-actions__status' => $indexView,
    'newsletters.css?v=10' => $indexView,
    'height: 240px' => $editorCss,
    'resizePreviewFrame' => $editorJs,
    'ResizeObserver' => $editorJs,
    'updatePersonalizationFields' => $editorJs,
    'directRecipientSample' => $editorJs,
    'function campaignProgress()' => $editorJs,
    'data-personalization-custom-fields' => $editorJs,
    'Alle Spalten der Excel-Datei werden vollständig übernommen' => $listCreateView,
    'custom_fields_json' => $listShowView,
    'Excel-Datei ersetzen' => $listEditView,
    'Verwendete Listen werden lediglich ausgeblendet' => $listEditView,
    'Kampagne erstellen' => $templatesView,
    'Neue Vorlage' => $templatesView,
    '/system/newsletters/templates/create' => $templatesView,
    'Systemvorlage' => $templatesView,
    'Bearbeiten' => $templatesView,
    'data-newsletter-campaign-form' => $templateEditView,
    '{briefanrede}' => $templateEditView,
    'data-newsletter-blocks' => $templateEditView,
    'data-newsletter-preview-frame' => $templateEditView,
    'Vorlage speichern' => $templateEditView,
    'Vorlage anlegen' => $templateEditView,
    'Vorstellung Ansprechpartner' => $templateEditView,
    'data-open-image-library' => $templateEditView,
    'Zentralen Anhang speichern' => $attachmentsView,
    'Bereits verknüpfte Kampagnen bleiben unverändert' => $attachmentsView,
    'Globale Anhänge' => $indexView,
    'customer_form_newsletter_delivery_id' => $customerFormService,
    'newsletter.delivery_customer_created' => $customerFormService,
    'createCompanyPresentationLead' => $service,
    'presentation_recipient_kind' => $service,
    'Beim Unternehmen ist keine gültige allgemeine E-Mail-Adresse hinterlegt.' => $service,
    'customer_contact_id IS NULL' => $service,
    'direct_recipient_context_json' => $editor,
    '\'custom_fields_json\'=>null' => $service,
    'companyPresentationTemplatePreset' => $service,
    'customerContactFormalSalutation' => $service,
    '[\'{briefanrede}\',\'{anrede}\',\'{contact.salutation_formal}\']' => $service,
    '"company_presentation"' => $service,
    'newsletter.company_presentation_prepared' => $controller,
    '/system/newsletters/company-presentation/customer' => $routes,
    'Vorstellung senden' => $customerShowView,
    'name="customer_contact_id"' => $customerShowView,
    'Allgemeine Unternehmensadresse' => $customerShowView,
    'customerPresentationGeneralEmail' => $customerShowView,
    'customer_linked_at=NOW()' => $customerFormService,
    'name="newsletter_delivery_id"' => $customerFormView,
    'new NewsletterService($pdo)' => $leadController,
    'leadCompanyPresentationCampaign' => $leadController,
    'Kampagne öffnen' => $leadDetailView,
    'Verknüpfte Kampagne öffnen' => $leadDetailView,
    'Neue Leadkampagne' => $leadDetailView,
    '/system/newsletters/company-presentation/customer' => $leadDetailView,
    'SignatureTemplateService::websiteValues' => file_get_contents($root.'/app/Services/UserSignatureService.php'),
    'href="{url}"' => file_get_contents($root.'/app/Views/UserSignatureRenderer.php'),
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

if (str_contains($service,'direct_recipient_context_json')) {
    throw new RuntimeException('Systemempfänger dürfen beim Speichern nicht aus dem manipulierbaren Vorschaukontext übernommen werden.');
}

$saveCampaignStart=strpos($service,'public function saveCampaign(');
$saveCampaignEnd=$saveCampaignStart===false ? false : strpos($service,'public function findCampaign(',$saveCampaignStart);
$saveCampaignSection=$saveCampaignStart===false ? '' : substr($service,$saveCampaignStart,$saveCampaignEnd===false ? null : $saveCampaignEnd-$saveCampaignStart);
$storedSnapshotBranch=strpos($saveCampaignSection,'$existing && (string)($existing[\'recipient_mode\'] ?? \'\')===\'system\'');
$liveContactLookup=strpos($saveCampaignSection,'$this->companyPresentationRecipientPreset($systemCustomerId,$systemContactId)');
if ($storedSnapshotBranch===false || $liveContactLookup===false || $storedSnapshotBranch>$liveContactLookup) {
    throw new RuntimeException('Bestehende Systemkampagnen verwenden nicht vorrangig ihren gespeicherten Empfänger-Snapshot.');
}

$resendStart=strpos($service,'public function duplicateCampaignForAnotherSystemContact');
$resendEnd=$resendStart===false ? false : strpos($service,'private function reopenCancelledSystemCampaign',$resendStart);
$resendSection=$resendStart===false ? '' : substr($service,$resendStart,$resendEnd===false ? null : $resendEnd-$resendStart);
foreach (['recipient_mode="system"','status IN ("sent","failed","cancelled")','NULL,"system",design_style,NULL,NULL,NULL,NULL','newsletter_campaign_attachments','newsletter_campaign_global_attachments'] as $needle) {
    if (!str_contains($resendSection,$needle)) { throw new RuntimeException('Neuer Systemkontakt-Entwurf ist nicht sicher oder vollständig: '.$needle); }
}

$queueStart=strpos($service,'public function queueCampaign');
$queueEnd=$queueStart === false ? false : strpos($service,'public function processCampaign',$queueStart);
$queueSection=$queueStart === false ? '' : substr($service,$queueStart,$queueEnd === false ? null : $queueEnd-$queueStart);
if (strpos($queueSection,'$senderSnapshot=$this->senderIdentity($campaign);') === false || strpos($queueSection,'$senderSnapshot=$this->senderIdentity($campaign);') > strpos($queueSection,'$this->beginWrite();')) {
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

if (str_contains($service, 'min(25, $limit)') || !str_contains($service, 'min(100, $limit)')) {
    throw new RuntimeException('Die einstellbare Newsletter-Batchgröße bis 100 wird intern weiterhin kleiner begrenzt.');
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

echo 'newsletter system test passed
';
