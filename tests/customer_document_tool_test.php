<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$migration = (string)file_get_contents($root.'/_database/migrations/242_customer_documents.sql');
$dateMigration = (string)file_get_contents($root.'/_database/migrations/243_customer_document_date.sql');
$offerMigration = (string)file_get_contents($root.'/_database/migrations/244_customer_document_offer.sql');
$approvalModeMigration = (string)file_get_contents($root.'/_database/migrations/245_customer_document_approval_mode.sql');
$versionMigration = (string)file_get_contents($root.'/_database/migrations/246_customer_document_versions.sql');
$pdfPasswordMigration = (string)file_get_contents($root.'/_database/migrations/247_customer_document_pdf_password.sql');
$service = (string)file_get_contents($root.'/app/Services/CustomerDocumentService.php');
$passwordCrypto = (string)file_get_contents($root.'/app/Services/CustomerDocumentPasswordCrypto.php');
$documentPdf = (string)file_get_contents($root.'/app/Services/CustomerDocumentPdf.php');
$controller = (string)file_get_contents($root.'/app/Http/Controller/CustomerDocumentController.php');
$designController = (string)file_get_contents($root.'/app/Http/Controller/DesignSettingsController.php');
$designView = (string)file_get_contents($root.'/app/Views/settings/design.php');
$routes = (string)file_get_contents($root.'/app/Http/routes.php');
$navigation = (string)file_get_contents($root.'/app/Admin/Layout.php');
$editView = (string)file_get_contents($root.'/app/Views/documents/edit.php');
$indexView = (string)file_get_contents($root.'/app/Views/documents/index.php');
$showView = (string)file_get_contents($root.'/app/Views/documents/show.php');
$customerShowService = (string)file_get_contents($root.'/app/Services/CustomerShowService.php');
$customerShowView = (string)file_get_contents($root.'/app/Views/customers/show.php');
$liveSearch = (string)file_get_contents($root.'/public/assets/admin/customer-document-livesearch.js');
$filePicker = (string)file_get_contents($root.'/public/assets/admin/file-picker.js');
$designSystemGuide = (string)file_get_contents($root.'/_readme/DESIGN_SYSTEM.md');

$assertContains = static function (string $haystack, string $needle, string $message): void {
    if (!str_contains($haystack, $needle)) {
        fwrite(STDERR, $message.': '.$needle.PHP_EOL);
        exit(1);
    }
};

foreach ([
    'CREATE TABLE IF NOT EXISTS customer_documents',
    'CREATE TABLE IF NOT EXISTS customer_document_attachments',
    'CREATE TABLE IF NOT EXISTS customer_document_approvals',
    'CREATE TABLE IF NOT EXISTS customer_document_versions',
    'CREATE TABLE IF NOT EXISTS customer_document_pdf_password_history',
    'CREATE TABLE IF NOT EXISTS customer_document_access_log',
    'CREATE TABLE IF NOT EXISTS customer_document_events',
] as $table) {
    $assertContains($migration, $table, 'Missing document data model');
}
$assertContains($migration, 'document_date DATE NULL', 'Missing document date in fresh document schema');
$assertContains($dateMigration, 'ADD COLUMN IF NOT EXISTS document_date DATE NULL', 'Missing document-date upgrade migration');
$assertContains($migration, 'offer_id INT UNSIGNED NULL', 'Missing offer reference in fresh document schema');
$assertContains($offerMigration, 'ADD COLUMN IF NOT EXISTS offer_id INT UNSIGNED NULL', 'Missing customer-document offer upgrade migration');
$assertContains($offerMigration, 'REFERENCES offers(id) ON DELETE SET NULL', 'Missing customer-document offer foreign key');
$assertContains($migration, 'approval_mode ENUM(\'all\',\'any\') NOT NULL DEFAULT \'all\'', 'Missing approval mode in fresh document schema');
$assertContains($migration, 'ENUM(\'pending\',\'approved\',\'rejected\',\'not_required\')', 'Missing terminal not-required approval status in fresh schema');
$assertContains($approvalModeMigration, 'ADD COLUMN IF NOT EXISTS approval_mode ENUM(\'all\',\'any\')', 'Missing approval-mode upgrade migration');
$assertContains($approvalModeMigration, 'ENUM(\'pending\',\'approved\',\'rejected\',\'not_required\')', 'Approval-mode upgrade migration does not extend approval states');
$assertContains($versionMigration, 'CREATE TABLE IF NOT EXISTS customer_document_versions', 'Missing customer-document version upgrade migration');
$assertContains($versionMigration, 'snapshot_json LONGTEXT NOT NULL', 'Document versions do not persist complete snapshots');
$assertContains($versionMigration, 'ENUM(\'baseline\',\'save\',\'restore\')', 'Document version schema cannot preserve a pre-migration baseline');
$assertContains($versionMigration, 'UNIQUE KEY uq_customer_document_version (document_id, version_number)', 'Document version numbers are not protected against duplicates');
$assertContains($pdfPasswordMigration, 'CREATE TABLE IF NOT EXISTS customer_document_pdf_password_history', 'Missing PDF password-history migration');
$assertContains($pdfPasswordMigration, 'password_hash VARCHAR(255) NOT NULL', 'PDF password history must contain only irreversible password hashes');
$assertContains($pdfPasswordMigration, '\'customer_document_pdf_owner_password_encrypted\'', 'Missing encrypted PDF owner-password setting');

foreach ([
    '\'BR\'.$yearShort.\'-\'.str_pad((string)$sequence, 5, \'0\', STR_PAD_LEFT).\'-\'.self::customerNumber($customer)',
    'WriteFixedPosHTML($metaHtml, (float)$layout[\'meta_x\']',
    'documentSettingNumber(\'customer_document_meta_x_mm\', 128',
    'documentSettingNumber(\'customer_document_meta_y_mm\', 80',
    'font-size:7pt',
    '.meta td{padding:0;font-size:\'.$layout[\'meta_font_size\'].\'pt;line-height:\'.$layout[\'meta_line_height\'].\'mm}',
    'class="meta-label"',
    'class="meta-value"',
    'if (trim(strip_tags($resolvedValue)) === \'\')',
    '.meta td.meta-label{',
    '.meta td.meta-value{',
    'SetDocTemplate(self::documentLetterheadTemplatePath($pdo,$document), true)',
    '\'tempDir\'=>self::mpdfTempRoot()',
    'Seite {PAGENO} von {nbpg}',
    'applyTemplateVariables',
    'pipeRowsToTables',
    'class="pipe-table"',
    '.pipe-table{table-layout:fixed;',
    '.pipe-table td:last-child{padding-right:0}',
    '210 - (float)$layout[\'margin_left\'] - (float)$layout[\'margin_right\']',
    'count($columnWidths) === 2',
    'max(12.0, $maximumWidth - $firstColumnWidth)',
    'documentIdByToken',
    '\'R\'=>\'Montserrat-Regular.ttf\'',
    '\'R\'=>\'Montserrat-SemiBold.ttf\'',
    '\'R\'=>\'Montserrat-Bold.ttf\'',
    'countryNameForAddress',
    'self::countryNameForAddress((string)($document[\'customer_country_code\'] ?? \'\'))',
    '\'{customer_briefanrede}\'',
    '\'{contact.first_name}\'',
    '\'{customer.contact}\'',
    '\'{user.signature}\'',
    '\'{document.page_break}\'',
    '\'{offer.number}\'',
    '\'{offer.title}\'',
    '\'<pagebreak />\'',
    'documentUserSignatureHtml',
    'preg_replace(\'/<img\\b(?=[^>]*\\{logo_url\\})[^>]*>/isu\', \'\', $template)',
    'SetAssociatedFiles',
    '"draft",:public_token,:created_by',
    'self::systemUrl(\'/dokument?token=\'',
] as $invariant) {
    $assertContains($service, $invariant, 'Missing document service invariant');
}
$assertContains($service, 'storeLetterheadUpload', 'Missing shared letterhead upload service');
$assertContains($service, 'Die Migration 244_customer_document_offer.sql wurde noch nicht ausgeführt.', 'Missing actionable offer-reference migration guard');
$assertContains($service, 'App\\Core\\DatabaseSchema::cachedTableExists($pdo, \'customer_document_pdf_password_history\')', 'Missing PDF password-history migration guard');
$assertContains($service, '247_customer_document_pdf_password.sql wurde noch nicht ausgeführt', 'Missing actionable PDF password-history migration error');
$assertContains($service, 'SetProtection(', 'Generated customer-document PDFs are not protected');
$assertContains($service, '[\'print\', \'print-highres\', \'copy\', \'extract\']', 'PDF protection does not explicitly exclude modification permissions');
$assertContains($service, 'self::pdfOwnerPassword()', 'PDF protection does not use the configured owner password');
if (substr_count($service, 'self::applyPdfProtection(') < 2) {
    fwrite(STDERR, 'Both plain and attachment-merged generated PDFs must be protected.
');
    exit(1);
}
$assertContains($passwordCrypto, 'aes-256-gcm', 'PDF owner password is not encrypted with authenticated encryption');
$assertContains($passwordCrypto, 'CUSTOMER_DOCUMENT_PDF_PASSWORD_KEY', 'PDF owner password has no dedicated encryption-key option');
$assertContains($passwordCrypto, 'APP_KEY', 'PDF owner password encryption has no application-key fallback');
$assertContains($service, 'storeFollowingPageLetterheadUpload', 'Missing following-page letterhead upload service');
$assertContains($service, 'Wenzel_Briefpapier_Folgeseite.pdf', 'Missing following-page letterhead storage target');
$assertContains($service, 'documentLetterheadTemplatePath', 'Missing combined letterhead template handling');
$assertContains($designController, 'saveCustomerDocumentLetterhead', 'Missing design-settings letterhead upload handling');
$assertContains($designView, 'customer_document_letterhead_pdf', 'Missing general letterhead upload in design settings');
$assertContains($designView, 'Anschreiben – Seite 1', 'Missing first-page letterhead label in document design section');
$assertContains($designView, 'customer_document_following_letterhead_pdf', 'Missing following-page letterhead upload in design settings');
$assertContains($designView, 'name="customer_document_pdf_owner_password"', 'Missing PDF owner-password setting');
$assertContains($designView, 'name="customer_document_pdf_owner_password_confirmation"', 'Missing PDF owner-password confirmation');
$assertContains($designView, 'Passworthistorie', 'Missing PDF password-history display');
$assertContains($designController, 'password_verify($password, $previousHash)', 'Previously used PDF passwords are not rejected');
$assertContains($designController, 'CustomerDocumentPasswordCrypto::encrypt($password)', 'PDF owner password is not encrypted before storage');
$assertContains($designController, 'password_hash($password, PASSWORD_DEFAULT)', 'PDF password history is not irreversibly hashed');
$assertContains($designView, 'Anschreiben – ab Seite 2', 'Missing following-page letterhead label in document design section');
$assertContains($designView, 'customer_document_font_family', 'Missing maintainable customer-document font');
$assertContains($designView, 'customer_document_body_font_cut', 'Missing body font-cut assignment');
$assertContains($designView, '\'justify\'=>\'Blocksatz\'', 'Missing optional justified body alignment');
$assertContains($designView, 'customer_document_heading_font_cut', 'Missing subject font-cut assignment');
$assertContains($designView, 'customer_document_meta_label_font_cut', 'Missing data-block font-cut assignment');
$assertContains($designView, 'customer_document_bold_font_family', 'Missing maintainable bold font');
$assertContains($designView, 'customer_document_heading_underline', 'Missing maintainable subject formatting');
$assertContains($designView, 'customer_document_meta_rows', 'Missing maintainable customer/document data block');
$assertContains($designView, 'customer_document_meta_date_gap_mm', 'Missing maintainable spacing between data block and place/date');
$assertContains($service, 'documentSettingNumber(\'customer_document_meta_date_gap_mm\', 3, 0, 30)', 'Data-block date spacing is not read');
$assertContains($service, '$metaRowCount = max(1, substr_count($metaHtml, \'<tr>\'))', 'Visible data-block row count is not measured');
$assertContains($service, '$metaContentHeight = $metaRowCount * (float)$layout[\'meta_line_height\']', 'Visible data-block height is not calculated');
$assertContains($service, '$metaContentHeight + (float)$layout[\'meta_date_gap\']', 'Data-block date spacing is not applied after visible rows');
$assertContains($designView, 'customer_document_address_font_size_pt', 'Missing maintainable address font size');
$assertContains($designView, 'customer_document_address_line_height_mm', 'Missing maintainable address line spacing');
$assertContains($designView, 'customer_document_sender_line', 'Missing maintainable address sender line');
$assertContains($designView, 'customer_document_sender_font_cut', 'Missing maintainable sender-line font cut');
$assertContains($designView, '{customer.contact}</code> (Ansprechpartner des Kunden)', 'Missing customer contact variable in data-block help');
$assertContains($designView, 'Schriftgröße und Zeilenabstand werden unabhängig angewendet.', 'Missing independent data-block typography explanation');
$assertContains($designView, 'wc-document-type-blocks', 'Missing visual typography block layout');
foreach (['Betreff', 'Fließtext', 'Anschrift', 'Datenblock'] as $typographyBlock) {
    $assertContains($designView, '<h4>'.$typographyBlock.'</h4>', 'Missing typography block: '.$typographyBlock);
}
$assertContains($service, 'WriteFixedPosHTML($addressHtml, (float)$layout[\'margin_left\']', 'Customer-document left margin is not used for the address block');
$assertContains($service, '\'shrink_tables_to_fit\'=>1', 'Customer-document tables must retain their configured physical font sizes');
$assertContains($service, 'App\\Services\\SettingsReader::offer(\\App\\Core\\Database::optionalPdo(), \'customer_document_body_alignment\', \'left\')', 'Customer-document body alignment is not read');
$assertContains($service, 'text-align:\'.$layout[\'body_alignment\'].\'', 'Customer-document body alignment is not applied');
foreach (['$addressHtml', '$metaHtml', '$dateHtml'] as $fixedTextBlock) {
    $fixedBlockPattern = preg_quote('WriteFixedPosHTML('.$fixedTextBlock, '/').'.*?\'visible\'';
    if (!preg_match('/'.$fixedBlockPattern.'/s', $service)) {
        fwrite(STDERR, 'Fixed text block may be auto-scaled: '.$fixedTextBlock.PHP_EOL);
        exit(1);
    }
}
foreach (['first', 'following'] as $pageMarginScope) {
    foreach (['left', 'right', 'top', 'bottom'] as $marginSide) {
        $marginKey = 'customer_document_'.$pageMarginScope.'_margin_'.$marginSide.'_mm';
        $assertContains($designController, '\''.$marginKey.'\'', 'Missing customer-document page margin setting');
        $assertContains($service, 'documentSettingNumber(\''.$marginKey.'\'', 'Customer-document page margin is not read');
    }
}
$assertContains($designView, 'Seitenränder der Kundenanschreiben', 'Missing customer-document margin section');
$assertContains($designView, '\'customer_document_\'.$pageKey.\'_margin_\'.$side.\'_mm\'', 'Missing customer-document margin controls');
$assertContains($service, 'new CustomerDocumentPdf(', 'Customer-document PDF does not apply separate following-page margins');
$assertContains($documentPdf, 'if ($previousPage >= 1)', 'Following-page margins are not activated after page 1');
$assertContains($documentPdf, 'MarginCorrection', 'Automatic page breaks do not transfer the independent left margin');
if (str_contains($designView, 'customer_document_font_weight') || str_contains($designView, 'customer_document_semibold_weight') || str_contains($designView, 'customer_document_bold_weight')) {
    fwrite(STDERR, 'Numeric Montserrat font weights must not be exposed in document settings.
');
    exit(1);
}
foreach (['Montserrat-Regular.ttf', 'Montserrat-SemiBold.ttf', 'Montserrat-Bold.ttf'] as $fontFile) {
    $fontPath = $root.'/storage/fonts/montserrat/'.$fontFile;
    if (!is_file($fontPath) || filesize($fontPath) < 10000) {
        fwrite(STDERR, 'Missing static document font: '.$fontFile.PHP_EOL);
        exit(1);
    }
}

foreach ([
    '\'request_review\'',
    '\'approve\'',
    '\'reject\'',
    '\'release\'',
    '\'revoke\'',
    '\'send_contact\'',
    '\'send_internal\'',
    '\'restore_version\'',
    'safeReferrer',
    'customer_document_access_log',
    'CustomerDocumentService::documentIdByToken',
] as $action) {
    $assertContains($controller, $action, 'Missing document workflow action');
}
$assertContains($controller, '\'Bitte prüfen und entscheiden Sie das Dokument.\', true', 'Approval notification does not request the document detail block');
foreach (['Kundenname', 'Ansprechpartner', 'Interner Titel', 'Betreff', 'Bezug zu Angebot', 'Datum'] as $approvalMailField) {
    $assertContains($controller, '\''.$approvalMailField.'\'=>', 'Missing approval-mail field: '.$approvalMailField);
}
$assertContains($controller, '$document[\'document_date\']', 'Approval mail does not use the customer-document date');
$assertContains($controller, '$document[\'offer_number\']', 'Approval mail does not include the related offer number');
$assertContains($controller, '$document[\'offer_title\']', 'Approval mail does not include the related offer title');
$assertContains($controller, '\'Freigaberegel\'=>', 'Approval mail does not include the selected approval rule');
$assertContains($controller, '[\'all\', \'any\']', 'Approval mode is not validated');
$assertContains($controller, 'AND status="pending"', 'Approval decisions are not protected against duplicate decisions');
$assertContains($controller, 'FOR UPDATE', 'Approval workflow is not protected against concurrent decisions');
$assertContains($controller, 'status="not_required"', 'No longer required approval decisions are not closed neutrally');
$assertContains($controller, 'CustomerDocumentService::requireApprovalWorkflowReady($pdo)', 'Approval migration checks are not limited to approval actions');
$assertContains($controller, '$documentVersionsReady = \\App\\Core\\DatabaseSchema::cachedTableExists', 'Document editor does not degrade safely before the version migration');
$assertContains($controller, 'Das Dokument kann ohne Versionssicherung nicht gespeichert werden.', 'Saving is not blocked safely when version storage is unavailable');
$assertContains($controller, 'CustomerDocumentService::createVersion($pdo, $id, (int)current_user_id())', 'A document version is not created on every successful editor save');
$assertContains($controller, 'CustomerDocumentService::createVersion($pdo, $id, (int)current_user_id(), \'baseline\')', 'The first edit of an existing document does not preserve its previous state');
$assertContains($controller, '\'version_restored\'', 'Restoring a document version is not written to the document event history');
$assertContains($controller, 'status="draft",public_enabled=0', 'Restoring a version does not reset the document workflow');
$assertContains($controller, 'DELETE FROM customer_document_approvals WHERE document_id=:id', 'Restoring or editing does not reset document approvals');

foreach ([
    '/system/documents',
    '/system/documents/edit',
    '/system/documents/upload',
    '/system/documents/pdf',
    '/system/documents/action',
    '/system/settings/documents',
    '/dokument',
    '/dokument/download',
] as $route) {
    $assertContains($routes, $route, 'Missing document route');
}

$assertContains($navigation, '[\'/system/documents\', \'Dokumente\', \'file-text\']', 'Missing Leads document submenu');
$assertContains($routes, '[DesignSettingsController::class, \'documentsRedirect\'], \'settings.design\'', 'Legacy document settings do not redirect to the central design settings');
$assertContains($designController, '$this->redirect(\'/system/settings/design/#dokumente\', 303)', 'Legacy document settings redirect target is missing');
$assertContains($indexView, 'Ui::button(\'Briefpapier einstellen\', \'/system/settings/design/#dokumente\'', 'Document overview does not link to central design settings');
if (str_contains($navigation, '[\'/system/settings/documents\', \'Dokumente & Briefpapier\', \'file-text\']')) {
    fwrite(STDERR, 'Duplicate document settings navigation remains.
');
    exit(1);
}
if (str_contains($controller, 'public function settings(): void')) {
    fwrite(STDERR, 'Duplicate customer-document settings handler remains.
');
    exit(1);
}

foreach ([
    '/vendor/jodit/jodit.min.css',
    '/vendor/jodit/jodit.min.js',
    'Jodit.make',
    'attachment_ids[]',
    "EditorVariableCatalogService::attributes('document')",
    'WenzelEditorVariables?.jodit(editor,textarea)',
] as $editorFeature) {
    $assertContains($editView, $editorFeature, 'Missing protected letter editor feature');
}
if (str_contains($editView, 'data-document-variable') || str_contains($editView, 'Variablen werden beim Erstellen des PDFs ersetzt.')) {
    fwrite(STDERR, "Duplicate variable buttons or obsolete hint remain below the letter editor.\n");
    exit(1);
}

foreach ([
    'data-document-live-picker',
    'data-kind="customer"',
    'data-kind="contact"',
    '/assets/admin/customer-document-livesearch.js',
] as $liveSearchFeature) {
    $assertContains($editView.$indexView, $liveSearchFeature, 'Missing document live-search feature');
}
$assertContains($liveSearch, '/system/leads/customer-search', 'Missing customer live-search endpoint');
$assertContains($liveSearch, '/system/leads/contact-search', 'Missing contact live-search endpoint');
$assertContains($liveSearch, 'documentNewLetterButton', 'Missing selected customer/contact transfer to new letter');
$assertContains($controller, '\'customer_contact_id\'=>$initialContactId', 'Missing initial contact selection for new letter');
$assertContains($controller, '<p>{customer_briefanrede}</p>', 'Missing default letter salutation variable');
$assertContains($controller, '$title = $subject;', 'Missing server-side internal-title fallback');
$assertContains($editView, 'data-title-autofill', 'Missing subject-to-internal-title synchronization');
$assertContains($editView, '\'name\'=>\'save_action\',\'value\'=>\'save\'', 'Missing save action in document editor');
$assertContains($editView, '<div class="w-actionbar">', 'Document editor is missing the globally defined action bar');
$assertContains($editView, '<div class="w-actions">', 'Document editor actions are not placed in the defined action bar');
$assertContains($editView, '<h2 class="w-card-title">', 'Document editor action bar is missing its defined title element');
$assertContains($editView, 'page_back_action(\'/system/documents\', \'Zurück zur Übersicht\')', 'Missing document overview back action in the defined page-header position');
$assertContains($editView, '\'{document.page_break}\' => \'Seitenumbruch\'', 'Missing page-break variable button in document editor');
$assertContains($editView, '\'left\',\'center\',\'right\',\'justify\'', 'Missing justified alignment in customer-document editor');
$assertContains($service, 'data-document-align', 'Safe paragraph alignment is not preserved by body sanitizer');
$assertContains($editView, 'name="document_date"', 'Missing editable customer-document date');
$assertContains($editView, 'data-kind="offer"', 'Missing offer live-search field in document editor');
$assertContains($editView, 'name="offer_id"', 'Missing selected offer id in document editor');
$assertContains($indexView, 'id="documentUploadOfferSearch"', 'Missing offer live-search field for customer-document uploads');
$assertContains($indexView, 'name="offer_id"', 'Missing offer reference in customer-document upload form');
$assertContains($controller, '$offerId = (int)($_POST[\'offer_id\'] ?? 0)', 'Uploaded customer document does not read its offer reference');
$assertContains($controller, '$offerId ?: null', 'Uploaded customer document does not pass its offer reference');
$assertContains($service, 'public static function storeUpload(PDO $pdo, int $customerId, ?int $contactId, ?int $offerId', 'Customer-document upload does not accept an offer reference');
$assertContains($service, '\'application/vnd.ms-outlook\'', 'Customer-document upload does not allow Outlook MSG files');
$assertContains($service, '(customer_id,customer_contact_id,offer_id,document_type', 'Uploaded customer document does not persist its offer reference');
$assertContains($service, 'Das ausgewählte Angebot gehört nicht zum ausgewählten Kunden.', 'Uploaded customer document does not validate its offer ownership');
$assertContains($editView, 'Ui::button(\'Angebot öffnen\'', 'Missing open-offer button next to offer picker');
$assertContains($editView, '\'data-offer-open-button\'=>\'1\'', 'Open-offer button is not connected to live selection');
$assertContains($controller, 'public function offerSearch()', 'Missing customer-document offer search endpoint');
$assertContains($controller, 'AND customer_id=:customer_id', 'Selected document offer must be restricted to its customer');
$assertContains($routes, '\'/system/documents/offer-search\'', 'Missing customer-document offer search route');
$assertContains($liveSearch, '\'/system/documents/offer-search?customer_id=\'', 'Offer picker is not connected to its live-search endpoint');
$assertContains($liveSearch, 'window.open(\'/system/offers/show?id=\'', 'Selected offer is not opened in a new window');
$assertContains($liveSearch, 'offerOpenButton.disabled = !offerId', 'Open-offer button state is not synchronized');
$assertContains($showView, 'Bezug auf Angebot', 'Missing offer reference in document detail');
$assertContains($showView, 'w-offer-action-surface tone-', 'Document detail is missing the defined detail action surface');
$assertContains($showView, 'aria-label="Dokumentaktionen"', 'Document action surface is missing its accessible definition');
$assertContains($showView, 'w-offer-action-facts', 'Document action surface is missing its context facts');
$assertContains($showView, 'w-offer-action-groups-compact', 'Document action surface is missing grouped actions');
$assertContains($showView, 'w-offer-action-surface__footer', 'Document action surface is missing its defined footer');
$assertContains($showView, '<span>Freigabe</span>', 'Document action surface is missing its approval-process action group');
$assertContains($showView, '\'label\'=>\'Freigabe starten\'', 'Draft documents are missing the approval-start action');
$assertContains($showView, '\'label\'=>\'Freigabe entscheiden\'', 'Pending approvers are missing the approval-decision action');
$assertContains($showView, '\'label\'=>\'Extern freigeben\'', 'Approved documents are missing the external-release action');
$assertContains($showView, 'id="document-approval"', 'Approval action does not target the internal approval section');
$assertContains($showView, 'id="document-release"', 'Release action does not target the release and dispatch section');
$assertContains($showView, 'page_back_action(\'/system/documents\', \'Zurück zur Übersicht\')', 'Document detail is missing the global header back action');
$assertContains($showView, 'Ui::toast(\'Die Dokumentaktion wurde ausgeführt.\', \'success\', \'Aktion ausgeführt\')', 'Completed document actions must use the global toast');
$assertContains($showView, 'Ui::toast((string)$_GET[\'action_error\'], \'danger\', \'Dokumentaktion fehlgeschlagen\')', 'Failed document actions must use the global danger toast');
if (str_contains($showView, 'Ui::alert(\'Die Dokumentaktion wurde ausgeführt.')) {
    fwrite(STDERR, 'Completed document actions must not be rendered as content alerts.
');
    exit(1);
}
if (strpos($showView, 'page_back_action(\'/system/documents\'') > strpos($showView, 'page_start(')) {
    fwrite(STDERR, 'Document detail header back action must be defined before page_start().
');
    exit(1);
}
$assertContains($designSystemGuide, 'page_back_action(\'/ziel\', \'Zurück zur Übersicht\')', 'Design-system guide is missing the global header back-action rule');
$assertContains($designSystemGuide, 'ersetzt den globalen Header-Rücksprung nicht', 'Design-system guide does not distinguish the header back action from content actions');
$assertContains($designSystemGuide, 'Query-Parameter wie `saved`, `action_done` oder `action_error`', 'Design-system guide is missing the binding redirect-toast rule');
if (str_contains($showView, '<div class="wc-actionbar">')) {
    fwrite(STDERR, 'Document detail must not use the obsolete action bar.
');
    exit(1);
}
$assertContains($editView, '\'name\'=>\'save_action\',\'value\'=>\'save_close\'', 'Missing save-and-close action in document editor');
$assertContains($editView, 'Speichern & schließen', 'Missing save-and-close button in document editor');
$assertContains($editView, 'Ui::button(\'PDF anzeigen\', \'/system/documents/pdf?id=\'.(int)$document[\'id\'].\'&disposition=inline\'', 'PDF preview button must request inline display');
$assertContains($editView, '\'target\'=>\'_blank\',\'rel\'=>\'noopener\'', 'PDF preview must open safely in a new tab');
$assertContains($editView, 'Sie können ihn weiter bearbeiten.', 'Missing save confirmation in the open document editor');
$assertContains($editView, 'Ui::toast(\'Der Entwurf wurde gespeichert. Sie können ihn weiter bearbeiten.\'', 'Document save confirmation must use the global WeConnect toast');
if (strpos($editView, 'Betreff im Brief *') > strpos($editView, 'Interner Titel *')) {
    fwrite(STDERR, 'Document subject must be positioned before the internal title.
');
    exit(1);
}
$assertContains($controller, 'redirect(\'/system/documents/edit?id=\'.$id.\'&saved=1\')', 'Save must keep the customer-document editor open');
$assertContains($controller, 'if ($saveAction === \'save_close\')', 'Missing separate save-and-close redirect');
$assertContains($controller, 'App\\Core\\DatabaseSchema::cachedHasColumn($pdo, \'customer_documents\', \'document_date\')', 'Missing document-date migration guard');
$assertContains($controller, '243_customer_document_date.sql wurde noch nicht ausgeführt', 'Missing actionable document-date migration error');
$assertContains($controller, '$saveAction === \'save_close\'', 'Missing save-and-close redirect logic');
$assertContains($controller, 'redirect(\'/system/documents?saved=1\')', 'Save-and-close must return to the document list');
$assertContains($customerShowService, 'CustomerDocumentService::ready', 'Customer detail does not load customer documents safely');
$assertContains($customerShowView, 'customer-tab-panel-documents', 'Customer detail is missing the documents tab');
$assertContains($customerShowView, 'Ui::filePicker(\'documents[]\'', 'Customer detail is missing multi-file upload');
$assertContains($customerShowView.$indexView, '.msg,message/rfc822,application/vnd.ms-outlook', 'Customer-document file pickers do not offer Outlook MSG files');
$assertContains($controller, 'normalizeUploads', 'Customer-document controller does not normalize multi-file uploads');
$assertContains($controller, '\'&documents_uploaded=\'.count($uploadedIds)', 'Multi-file upload does not return to the customer document tab');
$assertContains($filePicker, 'picker.addEventListener(\'drop\'', 'Global file picker is missing drag-and-drop support');
$assertContains($filePicker, 'input.files = droppedFiles', 'Dropped files are not transferred to the file input');

foreach ([
    'Eine Freigabe reicht (1 von X)',
    'Alle ausgewählten Personen müssen freigeben (X von X)',
    'Dokument freigeben',
    'An Ansprechpartner senden',
    'Dokument senden',
    'release_and_send',
    'Intern senden',
    'PDF öffnen',
    'PDF herunterladen',
] as $uiFeature) {
    $assertContains($showView, $uiFeature, 'Missing document user interface feature');
}
$assertContains($service, 'App\\Core\\DatabaseSchema::cachedHasColumn($pdo, \'customer_documents\', \'approval_mode\')', 'Missing approval-mode migration guard');
$assertContains($service, '245_customer_document_approval_mode.sql wurde noch nicht ausgeführt', 'Missing actionable approval-mode migration error');
$assertContains($showView, 'name="approval_mode"', 'Approval start form is missing the selectable approval rule');
$assertContains($showView, 'Nicht mehr erforderlich', 'Approval history is missing the neutral terminal status label');
$assertContains($showView, 'Datenbankaktualisierung erforderlich', 'Document detail does not report missing feature migrations without crashing');
$assertContains($service, 'public static function createVersion(', 'Missing document snapshot creation service');
$assertContains($service, 'public static function versionRows(', 'Missing document version history service');
$assertContains($service, 'App\\Core\\DatabaseSchema::cachedTableExists($pdo, \'customer_document_versions\')', 'Missing document-version migration guard');
$assertContains($service, '246_customer_document_versions.sql wurde noch nicht ausgeführt', 'Missing actionable document-version migration error');
$assertContains($editView, 'Letzte Änderung rückgängig', 'Document editor is missing its direct undo action');
$assertContains($editView, 'Dokumentversionen', 'Document editor is missing the version history');
$assertContains($editView, 'name="version_id"', 'Document versions cannot be selected for restoration');
$assertContains($editView, 'Ui::toast(\'Die gewählte Dokumentversion wurde als neuer Entwurf wiederhergestellt.\'', 'Version restore confirmation must use the global toast');

$letterhead = $root.'/storage/customer_document_templates/Wenzel_Briefpapier.pdf';
if (!is_file($letterhead) || filesize($letterhead) < 1000) {
    fwrite(STDERR, 'Default Wenzel letterhead is missing.
');
    exit(1);
}

echo 'customer_document_tool_test: ok
';
