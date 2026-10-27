<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\CustomerDocumentPasswordCrypto;
use App\Services\CustomerDocumentService;
use App\Services\FaviconGenerator;
use App\Services\SvgSanitizer;
use PDO;
use Throwable;

final class DesignSettingsController extends AbstractController
{
    private const PROJECT_COLOR_DEFAULTS = [
        'project_action_color_accept' => '#82BC21',
        'project_action_color_change' => '#FBBA02',
        'project_action_color_reject' => '#D93025',
    ];

    private const DESIGN_KEYS = [
        'color_primary', 'color_main_action_light', 'color_background_dark', 'color_background_light', 'color_text', 'color_surface', 'color_card_circle',
        'button_text_color', 'button_background_color', 'button_border_color', 'button_hover_text_color',
        'button_hover_background_color', 'button_hover_border_color', 'button_focus_color',
        'button_primary_text_color', 'button_primary_background_color', 'button_primary_border_color',
        'button_primary_hover_text_color', 'button_primary_hover_background_color', 'button_primary_hover_border_color',
        'button_main_action_text_color', 'button_main_action_background_color', 'button_main_action_border_color',
        'button_main_action_hover_text_color', 'button_main_action_hover_background_color', 'button_main_action_hover_border_color',
        'button_danger_text_color', 'button_danger_background_color', 'button_danger_border_color',
        'button_danger_hover_text_color', 'button_danger_hover_background_color', 'button_danger_hover_border_color',
        'button_ghost_text_color', 'button_ghost_hover_text_color', 'button_ghost_hover_background_color', 'button_ghost_hover_border_color',
        'color_success', 'color_warning', 'color_danger', 'color_info', 'chart_revenue_color', 'chart_margin_color',
        'chart_team_color_1', 'chart_team_color_2', 'chart_team_color_3', 'chart_team_color_4',
        'chart_team_color_5', 'chart_team_color_6', 'chart_team_color_7', 'chart_team_color_8',
        'font_family', 'header_logo_height', 'login_logo_height', 'public_request_logo_height',
        'public_request_logo_height_mobile', 'main_nav_item_spacing', 'button_height_px', 'button_font_size_px',
        'button_font_weight', 'button_line_height_percent', 'button_text_transform', 'button_padding_horizontal_px',
        'button_content_gap_px', 'button_border_width_px', 'button_border_radius_px', 'button_icon_size_px',
        'button_shadow_x_px', 'button_shadow_y_px', 'button_shadow_blur_px', 'button_shadow_spread_px',
        'button_shadow_color', 'button_shadow_opacity_percent', 'button_hover_lift_px', 'button_transition_ms',
        'button_focus_width_px', 'button_disabled_opacity_percent',
        'toast_duration_ms', 'admin_brand_title',
        'admin_brand_subtitle', 'login_brand_subtitle', 'tab_design_style', 'tab_design_alignment',
        'tab_design_size', 'admin_footer_company_name', 'admin_footer_template', 'seo_noindex_nofollow',
    ];

    private const OFFER_KEYS = [
        'outlook_addin_font_size_pt',
        'pdf_margin_left_mm', 'pdf_margin_right_mm', 'pdf_margin_top_mm', 'pdf_margin_bottom_mm',
        'pdf_font_family', 'pdf_font_size_base', 'pdf_font_size_heading', 'pdf_engine', 'pdf_use_letterhead',
        'report_pdf_use_letterhead', 'pdf_footer_enabled', 'pdf_footer_left_template', 'pdf_footer_accent_color',
        'pdf_footer_dark_color', 'pdf_font_size_footer', 'pdf_font_size_description', 'pdf_font_size_offer_terms',
        'pdf_list_icon_size_mm', 'pdf_terms_list_icon_size_mm', 'pdf_freight_matrix_row_padding_mm', 'pdf_freight_matrix_large_row_padding_mm', 'pdf_freight_matrix_row_spacing_tiers',
        'pdf_customer_logo_max_width_mm', 'pdf_customer_logo_max_height_mm',
        'pdf_destination_pickup_icon', 'pdf_destination_delivery_icon', 'pdf_toc_enabled',
        'customer_document_font_family', 'customer_document_bold_font_family',
        'customer_document_heading_font_family', 'customer_document_heading_alignment',
        'customer_document_body_alignment',
        'customer_document_body_font_cut', 'customer_document_heading_font_cut',
        'customer_document_address_font_cut', 'customer_document_sender_font_cut',
        'customer_document_meta_label_font_cut',
        'customer_document_meta_value_font_cut',
        'customer_document_heading_italic', 'customer_document_heading_underline',
        'customer_document_font_size_pt', 'customer_document_heading_size_pt',
        'customer_document_line_height', 'customer_document_paragraph_spacing_mm',
        'customer_document_address_font_size_pt', 'customer_document_address_line_height_mm',
        'customer_document_sender_font_size_pt', 'customer_document_sender_margin_bottom_mm',
        'customer_document_first_margin_left_mm', 'customer_document_first_margin_right_mm',
        'customer_document_first_margin_top_mm', 'customer_document_first_margin_bottom_mm',
        'customer_document_following_margin_left_mm', 'customer_document_following_margin_right_mm',
        'customer_document_following_margin_top_mm', 'customer_document_following_margin_bottom_mm',
        'customer_document_meta_x_mm', 'customer_document_meta_y_mm',
        'customer_document_meta_width_mm', 'customer_document_meta_height_mm',
        'customer_document_meta_font_size_pt', 'customer_document_meta_line_height_mm',
        'customer_document_meta_date_gap_mm',
        'customer_document_meta_rows', 'customer_document_place', 'customer_document_sender_line',
    ];

    private const ASSET_KEYS = [
        'main_logo', 'main_logo_mail', 'main_logo_dark', 'main_icon', 'site_favicon', 'login_background_image',
        'offer_letterhead_pdf', 'cooperation_letterhead_pdf', 'report_letterhead_pdf',
        'pdf_destination_pickup_icon_asset', 'pdf_destination_delivery_icon_asset',
        'pdf_intermodal_truck_icon_asset', 'pdf_intermodal_train_icon_asset',
    ];

    public function index(): string
    {
        if (\App\Tenancy\TenantDesignParameters::enabled() && !\App\Tenancy\TenantDesignParameterContext::active()) return (new TenantDesignParameterController())->page('design');
        \require_login();
        Auth::requirePermission('settings.design');

        $pdo = Database::pdo();
        $spacingError = '';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            try {
                if (array_key_exists(\App\Services\FreightMatrixPdfSpacingTiers::KEY, $_POST))
                    \App\Services\FreightMatrixPdfSpacingTiers::parse($_POST[\App\Services\FreightMatrixPdfSpacingTiers::KEY]);
            } catch (\InvalidArgumentException $error) {
                http_response_code(422);
                $spacingError = $error->getMessage();
            }
            if ($spacingError === '') $this->save($pdo);
        }

        $spacingSubmitted = [];
        if ($spacingError !== '') {
            foreach (\App\Tenancy\TenantDesignParameterCatalog::fields() as $key => $field) {
                if ($field['page'] !== 'design' || $field['type'] === 'asset') continue;
                if ($field['type'] === 'bool') $spacingSubmitted[$key] = isset($_POST[$key]) ? '1' : '0';
                elseif (isset($_POST[$key]) && is_scalar($_POST[$key])) $spacingSubmitted[$key] = (string)$_POST[$key];
            }
            $spacingSubmitted['seo_noindex_nofollow'] = isset($_POST['seo_noindex_nofollow']) ? '1' : '0';
            if (isset($_POST['toast_duration_seconds']) && is_scalar($_POST['toast_duration_seconds']))
                $spacingSubmitted['toast_duration_ms'] = (string)round((float)str_replace(',', '.', (string)$_POST['toast_duration_seconds']) * 1000);
        }

        $errors = $_SESSION['design_save_errors'] ?? [];
        $savedPdfValues = $_SESSION['design_saved_pdf_values'] ?? [];
        unset($_SESSION['design_save_errors']);
        unset($_SESSION['design_saved_pdf_values']);
        $customerDocumentLetterheadAvailable = true;
        try {
            $customerDocumentLetterheadPath = CustomerDocumentService::letterheadPath();
        } catch (Throwable) {
            $customerDocumentLetterheadAvailable = false;
            $customerDocumentLetterheadPath = '';
        }
        $customerDocumentFollowingLetterheadPath = CustomerDocumentService::followingPageLetterheadPath();
        if (\App\Tenancy\TenantDesignParameterContext::active()) {
            $customerDocumentLetterheadPath=\App\Tenancy\TenantDesignParameterContext::value('asset:customer_document_letterhead_pdf');
            $customerDocumentFollowingLetterheadPath=\App\Tenancy\TenantDesignParameterContext::value('asset:customer_document_following_letterhead_pdf');
            $customerDocumentLetterheadAvailable=$customerDocumentLetterheadPath!=='';
            $media = new \App\Tenancy\TenantDesignParameterAssets($pdo,(int)\App\Tenancy\TenantDesignParameterContext::scope());
            if ($customerDocumentLetterheadPath !== '') $customerDocumentLetterheadPath = $media->read($customerDocumentLetterheadPath)['file_name'];
            if ($customerDocumentFollowingLetterheadPath !== '') $customerDocumentFollowingLetterheadPath = $media->read($customerDocumentFollowingLetterheadPath)['file_name'];
        }
        $customerDocumentPdfPasswordConfigured = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'customer_document_pdf_owner_password_encrypted', '')) !== '';
        $customerDocumentPdfPasswordHistory = [];
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_document_pdf_password_history')) {
            $passwordHistoryStmt = $pdo->query('SELECT h.id,h.changed_at,u.name changed_by_name
                FROM customer_document_pdf_password_history h
                LEFT JOIN users u ON u.id=h.changed_by
                ORDER BY h.id DESC LIMIT 50');
            $customerDocumentPdfPasswordHistory = $passwordHistoryStmt->fetchAll() ?: [];
        }

        return $this->render('settings/design', [
            'settings' => $this->loadSettings($pdo, 'design_settings', self::DESIGN_KEYS),
            'leadReportDesign' => \App\Services\LeadPdfDesignService::load($pdo),
            'offerSettings' => $this->loadSettings($pdo, 'offer_settings', [...self::OFFER_KEYS,...array_keys(\App\Services\PdfLineStyleService::fields())]),
            'assets' => $this->loadAssets($pdo),
            'errors' => $spacingError !== '' ? [$spacingError] : (is_array($errors) ? $errors : []),
            'spacingSubmitted' => $spacingSubmitted,
            'savedPdfValues' => is_array($savedPdfValues) ? $savedPdfValues : [],
            'customerDocumentLetterheadAvailable' => $customerDocumentLetterheadAvailable,
            'customerDocumentLetterheadPath' => $customerDocumentLetterheadPath,
            'customerDocumentFollowingLetterheadAvailable' => $customerDocumentFollowingLetterheadPath !== null && $customerDocumentFollowingLetterheadPath !== '',
            'customerDocumentFollowingLetterheadPath' => $customerDocumentFollowingLetterheadPath ?? '',
            'customerDocumentPdfPasswordConfigured' => $customerDocumentPdfPasswordConfigured,
            'customerDocumentPdfPasswordHistory' => $customerDocumentPdfPasswordHistory,
        ]);
    }

    public function documentsRedirect(): never
    {
        \require_login();
        Auth::requirePermission('settings.design');
        $this->redirect('/system/settings/design/#dokumente', 303);
    }

    public function projectColors(): string
    {
        if (\App\Tenancy\TenantDesignParameters::enabled() && !\App\Tenancy\TenantDesignParameterContext::active()) return (new TenantDesignParameterController())->page('project-colors');
        \require_login();
        Auth::requirePermission('offers.templates');
        \App\Http\OfferModuleAccess::requireReady();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $labels = [
                'project_action_color_accept' => ['Projekt: Annehmen-Farbe', 'Globale Ampelfarbe für positive Aktionen wie Angebot annehmen.'],
                'project_action_color_change' => ['Projekt: Änderungs-Farbe', 'Globale Ampelfarbe für Prüf-/Änderungsaktionen.'],
                'project_action_color_reject' => ['Projekt: Ablehnen-Farbe', 'Globale Ampelfarbe für negative Aktionen wie Angebot ablehnen.'],
            ];
            foreach (self::PROJECT_COLOR_DEFAULTS as $key => $fallback) {
                $value = strtoupper(trim((string)($_POST[$key] ?? $fallback)));
                if (!preg_match('/^#[0-9A-F]{6}$/', $value)) {
                    $value = $fallback;
                }
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), $key, $value, 'text', $labels[$key][0], $labels[$key][1]);
            }
            Audit::log('design.project_colors.updated', \current_user_id(), 'settings', 'project-colors');
            $this->redirect('/system/settings/project-colors?saved=1');
        }

        return $this->render('settings/project-colors', [
            'colors' => \App\Services\OfferPortalPresentationService::actionColors(\App\Core\Database::pdo()),
        ]);
    }

    private function save(PDO $pdo): never
    {
        @set_time_limit(60);
        $errors = [];
        $customerDocumentFirstLetterheadRequested = !empty($_FILES['customer_document_letterhead_pdf']['name']);
        $customerDocumentFollowingLetterheadRequested = !empty($_FILES['customer_document_following_letterhead_pdf']['name']);
        $customerDocumentLetterheadRequested = $customerDocumentFirstLetterheadRequested || $customerDocumentFollowingLetterheadRequested;
        $customerDocumentPasswordRequested = trim((string)($_POST['customer_document_pdf_owner_password'] ?? '')) !== '';
        $customerDocumentSectionRequested = $customerDocumentLetterheadRequested || $customerDocumentPasswordRequested;

        try {
            $lineInput=array_intersect_key($_POST,\App\Services\PdfLineStyleService::fields());
            \App\Services\PdfLineStyleService::values($lineInput);
            $this->saveCustomerDocumentPdfPassword($pdo);
            $this->saveDesignSettings($pdo);
            \App\Services\FreightMatrixPdfSpacingService::saveLegacy($pdo,(int)\current_user_id(),$_POST);
            $this->saveOfferSettings($pdo);
            \App\Services\PdfLineStyleService::saveLegacy($pdo,(int)\current_user_id(),$lineInput);
            \App\Services\LeadPdfDesignService::save($pdo,$_POST);
            $this->saveBrandingUploads($pdo, $errors);
            $this->savePdfIcons($pdo, $errors);
            $this->saveLetterheads($pdo, $errors);
            $this->saveCustomerDocumentLetterhead($errors);

            Audit::log('design.updated', \current_user_id(), 'settings', 'design', [
                'errors' => $errors,
                'report_letterhead_uploaded' => !empty($_FILES['report_letterhead_pdf']['name']),
                'customer_document_letterhead_uploaded' => $customerDocumentFirstLetterheadRequested,
                'customer_document_following_letterhead_uploaded' => $customerDocumentFollowingLetterheadRequested,
            ]);
            if ($errors) {
                $_SESSION['design_save_errors'] = $errors;
                $this->redirect('/system/settings/design/?error=upload'.($customerDocumentSectionRequested ? '#dokumente' : ''));
            }
            $confirmed = $this->loadSettings($pdo, 'offer_settings', ['pdf_font_size_offer_terms', 'pdf_list_icon_size_mm', 'pdf_terms_list_icon_size_mm', 'pdf_freight_matrix_row_padding_mm', 'pdf_freight_matrix_large_row_padding_mm']);
            $_SESSION['design_saved_pdf_values'] = [
                'pdf_font_size_offer_terms' => (string)($confirmed['pdf_font_size_offer_terms']['setting_value'] ?? ''),
                'pdf_list_icon_size_mm' => (string)($confirmed['pdf_list_icon_size_mm']['setting_value'] ?? ''),
                'pdf_terms_list_icon_size_mm' => (string)($confirmed['pdf_terms_list_icon_size_mm']['setting_value'] ?? ''),
                'pdf_freight_matrix_row_padding_mm' => (string)($confirmed['pdf_freight_matrix_row_padding_mm']['setting_value'] ?? ''),
                'pdf_freight_matrix_large_row_padding_mm' => (string)($confirmed['pdf_freight_matrix_large_row_padding_mm']['setting_value'] ?? ''),
            ];
            $this->redirect('/system/settings/design/?saved=1'.($customerDocumentSectionRequested ? '#dokumente' : ''));
        } catch (Throwable $exception) {
            $_SESSION['design_save_errors'] = ['Speichern fehlgeschlagen: '.$exception->getMessage()];
            $this->redirect('/system/settings/design/?error=save'.($customerDocumentSectionRequested ? '#dokumente' : ''));
        }
    }


    /** These existing global security controls are never copied or inherited with branding. */
    public function saveGlobalControls(PDO $pdo): void
    {
        Auth::requirePermission('settings.design');
        $this->saveCustomerDocumentPdfPassword($pdo);
        if (!isset($_POST['design_security_present'])) return;
        $value=isset($_POST['seo_noindex_nofollow'])?'1':'0';
        $query=$pdo->prepare('SELECT setting_value FROM design_settings WHERE setting_key=?');$query->execute(['seo_noindex_nofollow']);
        if($query->fetchColumn()===$value)return;
        $query=$pdo->prepare('UPDATE design_settings SET setting_value=?,updated_at=NOW() WHERE setting_key=?');$query->execute([$value,'seo_noindex_nofollow']);
        Audit::log('design.crawler_policy.updated', \current_user_id(), 'settings', 'design');
    }

    private function saveCustomerDocumentPdfPassword(PDO $pdo): void
    {
        $password = (string)($_POST['customer_document_pdf_owner_password'] ?? '');
        if ($password === '') {
            return;
        }
        $confirmation = (string)($_POST['customer_document_pdf_owner_password_confirmation'] ?? '');
        if (!hash_equals($password, $confirmation)) {
            throw new \InvalidArgumentException('Die Wiederholung des PDF-Schutzkennworts stimmt nicht überein.');
        }
        $passwordLength = strlen($password);
        if ($passwordLength < 12 || $passwordLength > 32) {
            throw new \InvalidArgumentException('Das PDF-Schutzkennwort muss zwischen 12 und 32 Zeichen lang sein.');
        }
        CustomerDocumentService::requirePdfPasswordHistoryReady($pdo);
        $historyStmt = $pdo->query('SELECT password_hash FROM customer_document_pdf_password_history ORDER BY id DESC');
        foreach ($historyStmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $previousHash) {
            if (is_string($previousHash) && password_verify($password, $previousHash)) {
                throw new \InvalidArgumentException('Dieses PDF-Schutzkennwort wurde bereits verwendet. Bitte ein neues Kennwort wählen.');
            }
        }
        $currentEncrypted = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'customer_document_pdf_owner_password_encrypted', ''));
        if ($currentEncrypted !== '' && hash_equals(CustomerDocumentPasswordCrypto::decrypt($currentEncrypted), $password)) {
            throw new \InvalidArgumentException('Dieses PDF-Schutzkennwort ist bereits aktiv.');
        }
        $encrypted = CustomerDocumentPasswordCrypto::encrypt($password);
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($passwordHash)) {
            throw new \InvalidArgumentException('Die Passworthistorie konnte nicht erzeugt werden.');
        }

        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) $pdo->beginTransaction();
        try {
            $this->saveOfferSetting(
                $pdo,
                'customer_document_pdf_owner_password_encrypted',
                $encrypted,
                'text',
                'Kundendokumente: PDF-Schutzkennwort'
            );
            $insert = $pdo->prepare('INSERT INTO customer_document_pdf_password_history (password_hash,changed_by,changed_at)
                VALUES (:password_hash,:changed_by,NOW())');
            $insert->execute([
                ':password_hash'=>$passwordHash,
                ':changed_by'=>(int)\current_user_id() ?: null,
            ]);
            if ($ownsTransaction) $pdo->commit();
        } catch (Throwable $exception) {
            if ($ownsTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $exception;
        }
        Audit::log('customer_document.pdf_password.updated', \current_user_id(), 'settings', 'customer-document-pdf-password');
    }

    private function saveDesignSettings(PDO $pdo): void
    {
        $colorFallbacks = [
            'color_card_circle' => '#82BC21', 'color_primary' => '#82BC21', 'color_main_action_light' => '#EAF6D5', 'color_background_dark' => '#111429',
            'button_text_color' => '#111429', 'button_background_color' => '#FFFFFF', 'button_border_color' => '#D0D5DD',
            'button_hover_text_color' => '#111429', 'button_hover_background_color' => '#F8FAFC',
            'button_hover_border_color' => '#98A2B3',
            'button_focus_color' => '#82BC21',
            'button_shadow_color' => '#111429',
            'button_primary_text_color' => '#111429', 'button_primary_background_color' => '#82BC21', 'button_primary_border_color' => '#82BC21',
            'button_primary_hover_text_color' => '#111429', 'button_primary_hover_background_color' => '#78AD1F', 'button_primary_hover_border_color' => '#78AD1F',
            'button_main_action_text_color' => '#2E7D32', 'button_main_action_background_color' => '#EAF6D5', 'button_main_action_border_color' => '#2E7D32',
            'button_main_action_hover_text_color' => '#FFFFFF', 'button_main_action_hover_background_color' => '#2E7D32', 'button_main_action_hover_border_color' => '#2E7D32',
            'button_danger_text_color' => '#FFFFFF', 'button_danger_background_color' => '#B42318', 'button_danger_border_color' => '#B42318',
            'button_danger_hover_text_color' => '#FFFFFF', 'button_danger_hover_background_color' => '#9E1F15', 'button_danger_hover_border_color' => '#9E1F15',
            'button_ghost_text_color' => '#111429', 'button_ghost_hover_text_color' => '#111429',
            'button_ghost_hover_background_color' => '#F8FAFC', 'button_ghost_hover_border_color' => '#D0D5DD',
            'color_background_light' => '#F5F5F5', 'color_text' => '#000000', 'color_surface' => '#FFFFFF',
            'color_success' => '#2E7D32', 'color_warning' => '#9A5B00', 'color_danger' => '#B42318',
            'color_info' => '#175CD3', 'chart_revenue_color' => '#82BC21', 'chart_margin_color' => '#111429',
            'chart_team_color_1' => '#82BC21', 'chart_team_color_2' => '#111429', 'chart_team_color_3' => '#2F6FA3',
            'chart_team_color_4' => '#E7A73D', 'chart_team_color_5' => '#8B5FBF', 'chart_team_color_6' => '#2A9D8F',
            'chart_team_color_7' => '#D96C6C', 'chart_team_color_8' => '#65758B',
        ];
        $metadata = $this->designMetadata();
        $statement = $pdo->prepare(
            'INSERT INTO design_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) '
            .'VALUES (:key,:value,:type,:label,:description,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE '
            .'setting_value=VALUES(setting_value),setting_type=VALUES(setting_type),label=VALUES(label),description=VALUES(description),is_active=1,updated_at=NOW()'
        );

        foreach (array_diff(self::DESIGN_KEYS, ['seo_noindex_nofollow']) as $key) {
            $value = trim((string)($_POST[$key] ?? ''));
            if (isset($colorFallbacks[$key])) {
                $value = strtoupper($value);
                if (!preg_match('/^#[0-9A-F]{6}$/', $value)) {
                    $value = $colorFallbacks[$key];
                }
            }
            $value = match ($key) {
                'header_logo_height' => (string)max(24, min(120, (int)$value)),
                'login_logo_height' => (string)max(40, min(260, (int)$value)),
                'public_request_logo_height' => (string)max(48, min(180, (int)$value)),
                'public_request_logo_height_mobile' => (string)max(36, min(120, (int)$value)),
                'main_nav_item_spacing' => (string)max(2, min(24, (int)$value)),
                'button_height_px' => (string)max(36, min(64, (int)$value)),
                'button_font_size_px' => (string)max(10, min(24, (int)$value)),
                'button_font_weight' => (string)(max(4, min(9, (int)round(((int)$value) / 100))) * 100),
                'button_line_height_percent' => (string)max(100, min(180, (int)$value)),
                'button_text_transform' => in_array($value, ['none', 'uppercase'], true) ? $value : 'none',
                'button_padding_horizontal_px' => (string)max(4, min(32, (int)$value)),
                'button_content_gap_px' => (string)max(0, min(20, (int)$value)),
                'button_border_width_px' => (string)max(0, min(4, (int)$value)),
                'button_border_radius_px' => (string)max(0, min(32, (int)$value)),
                'button_icon_size_px' => (string)max(12, min(32, (int)$value)),
                'button_shadow_x_px' => (string)max(-32, min(32, (int)$value)),
                'button_shadow_y_px' => (string)max(-32, min(32, (int)$value)),
                'button_shadow_blur_px' => (string)max(0, min(64, (int)$value)),
                'button_shadow_spread_px' => (string)max(-16, min(32, (int)$value)),
                'button_shadow_opacity_percent' => (string)max(0, min(100, (int)$value)),
                'button_hover_lift_px' => (string)max(0, min(4, (int)$value)),
                'button_transition_ms' => (string)max(0, min(1000, (int)$value)),
                'button_focus_width_px' => (string)max(0, min(8, (int)$value)),
                'button_disabled_opacity_percent' => (string)max(20, min(100, (int)$value)),
                'toast_duration_ms' => (string)max(1500, min(30000, (int)$value)),
                'tab_design_style' => in_array($value, ['modern', 'underline', 'cards'], true) ? $value : 'modern',
                'tab_design_alignment' => in_array($value, ['left', 'stretch'], true) ? $value : 'left',
                'tab_design_size' => in_array($value, ['compact', 'standard'], true) ? $value : 'standard',
                'admin_footer_company_name' => mb_substr($value !== '' ? $value : 'Wenzel Kalkulation', 0, 190),
                'admin_footer_template' => mb_substr($value !== '' ? $value : '{company} · Professioneller Admin-Bereich · {username} · {date} · {time}', 0, 1000),
                default => $value,
            };
            [$type, $label, $description] = $metadata[$key] ?? ['text', $key, 'Globale Design-Einstellung'];
            $statement->execute(compact('key', 'value', 'type', 'label', 'description'));
        }

        $statement->execute([
            'key' => 'seo_noindex_nofollow', 'value' => isset($_POST['seo_noindex_nofollow']) ? '1' : '0',
            'type' => 'number', 'label' => 'Suchmaschinen ausschließen',
            'description' => 'Setzt noindex, nofollow, X-Robots-Tag und robots.txt für die gesamte Anwendung.',
        ]);
    }

    private function saveOfferSettings(PDO $pdo): void
    {
        $numberLabels = [
            'outlook_addin_font_size_pt' => 'Outlook Add-in: Standardschriftgröße',
            'pdf_margin_left_mm' => 'PDF-Rand links', 'pdf_margin_right_mm' => 'PDF-Rand rechts',
            'pdf_margin_top_mm' => 'PDF-Rand oben', 'pdf_margin_bottom_mm' => 'PDF-Rand unten',
            'pdf_font_size_base' => 'PDF-Standardtextgröße', 'pdf_font_size_heading' => 'PDF-Überschriftgröße',
            'pdf_font_size_footer' => 'PDF-Fußzeile Schriftgröße',
            'pdf_font_size_description' => 'PDF-Beschreibungstext verkleinert',
            'pdf_font_size_offer_terms' => 'PDF-Schriftgröße Offertbedingungen',
            'pdf_list_icon_size_mm' => 'PDF-Icongröße Aufzählungen',
            'pdf_terms_list_icon_size_mm' => 'PDF-Icongröße Offert- und Lieferbedingungen',
            'pdf_freight_matrix_row_padding_mm' => 'PDF-Zeilenabstand Frachtmatrix',
            'pdf_customer_logo_max_width_mm' => 'Kundenlogo: maximale Breite mm',
            'pdf_customer_logo_max_height_mm' => 'Kundenlogo: maximale Höhe mm',
            'customer_document_font_size_pt' => 'Kundendokumente: Schriftgröße',
            'customer_document_heading_size_pt' => 'Kundendokumente: Betreffgröße',
            'customer_document_line_height' => 'Kundendokumente: Zeilenhöhe',
            'customer_document_paragraph_spacing_mm' => 'Kundendokumente: Absatzabstand',
            'customer_document_address_font_size_pt' => 'Kundendokumente: Anschrift Schriftgröße',
            'customer_document_address_line_height_mm' => 'Kundendokumente: Anschrift Zeilenabstand',
            'customer_document_sender_font_size_pt' => 'Kundendokumente: Dachzeile Schriftgröße',
            'customer_document_sender_margin_bottom_mm' => 'Kundendokumente: Dachzeile Abstand',
            'customer_document_first_margin_left_mm' => 'Kundendokumente Seite 1: Rand links',
            'customer_document_first_margin_right_mm' => 'Kundendokumente Seite 1: Rand rechts',
            'customer_document_first_margin_top_mm' => 'Kundendokumente Seite 1: Rand oben',
            'customer_document_first_margin_bottom_mm' => 'Kundendokumente Seite 1: Rand unten',
            'customer_document_following_margin_left_mm' => 'Kundendokumente Folgeseiten: Rand links',
            'customer_document_following_margin_right_mm' => 'Kundendokumente Folgeseiten: Rand rechts',
            'customer_document_following_margin_top_mm' => 'Kundendokumente Folgeseiten: Rand oben',
            'customer_document_following_margin_bottom_mm' => 'Kundendokumente Folgeseiten: Rand unten',
            'customer_document_meta_x_mm' => 'Kundendokumente: Datenblock links',
            'customer_document_meta_y_mm' => 'Kundendokumente: Datenblock oben',
            'customer_document_meta_width_mm' => 'Kundendokumente: Datenblock Breite',
            'customer_document_meta_height_mm' => 'Kundendokumente: Datenblock Höhe',
            'customer_document_meta_font_size_pt' => 'Kundendokumente: Datenblock Schriftgröße',
            'customer_document_meta_line_height_mm' => 'Kundendokumente: Datenblock Zeilenhöhe',
            'customer_document_meta_date_gap_mm' => 'Kundendokumente: Abstand Datenblock zu Ort/Datum',
        ];
        $numberRanges = [
            'outlook_addin_font_size_pt' => [8.0, 16.0, 11.0],
            'pdf_margin_left_mm' => [0.0, 100.0, 15.0],
            'pdf_margin_right_mm' => [0.0, 100.0, 15.0],
            'pdf_margin_top_mm' => [0.0, 100.0, 20.0],
            'pdf_margin_bottom_mm' => [0.0, 100.0, 20.0],
            'pdf_font_size_base' => [6.0, 18.0, 10.0],
            'pdf_font_size_heading' => [10.0, 30.0, 16.0],
            'pdf_font_size_footer' => [5.0, 12.0, 7.5],
            'pdf_font_size_description' => [5.0, 18.0, 9.0],
            'pdf_font_size_offer_terms' => [5.0, 18.0, 10.0],
            'pdf_list_icon_size_mm' => [1.0, 12.0, 3.2],
            'pdf_terms_list_icon_size_mm' => [1.0, 12.0, 3.2],
            'pdf_freight_matrix_row_padding_mm' => [0.0, 10.0, 2.0],
            'pdf_customer_logo_max_width_mm' => [1.0, 100.0, 60.0],
            'pdf_customer_logo_max_height_mm' => [1.0, 60.0, 18.0],
            'customer_document_font_size_pt' => [6.0, 16.0, 9.0],
            'customer_document_heading_size_pt' => [8.0, 24.0, 11.0],
            'customer_document_line_height' => [1.0, 2.5, 1.45],
            'customer_document_paragraph_spacing_mm' => [0.0, 15.0, 4.0],
            'customer_document_address_font_size_pt' => [5.0, 16.0, 9.0],
            'customer_document_address_line_height_mm' => [2.0, 10.0, 4.5],
            'customer_document_sender_font_size_pt' => [4.0, 12.0, 5.5],
            'customer_document_sender_margin_bottom_mm' => [0.0, 15.0, 5.0],
            'customer_document_first_margin_left_mm' => [0.0, 100.0, 15.0],
            'customer_document_first_margin_right_mm' => [0.0, 100.0, 15.0],
            'customer_document_first_margin_top_mm' => [0.0, 250.0, 112.0],
            'customer_document_first_margin_bottom_mm' => [0.0, 100.0, 20.0],
            'customer_document_following_margin_left_mm' => [0.0, 100.0, 15.0],
            'customer_document_following_margin_right_mm' => [0.0, 100.0, 15.0],
            'customer_document_following_margin_top_mm' => [0.0, 250.0, 20.0],
            'customer_document_following_margin_bottom_mm' => [0.0, 100.0, 20.0],
            'customer_document_meta_x_mm' => [10.0, 190.0, 128.0],
            'customer_document_meta_y_mm' => [20.0, 180.0, 80.0],
            'customer_document_meta_width_mm' => [35.0, 100.0, 67.0],
            'customer_document_meta_height_mm' => [8.0, 60.0, 18.0],
            'customer_document_meta_font_size_pt' => [5.0, 12.0, 7.0],
            'customer_document_meta_line_height_mm' => [2.0, 10.0, 4.0],
            'customer_document_meta_date_gap_mm' => [0.0, 30.0, 3.0],
        ];
        foreach ($numberLabels as $key => $label) {
            if (array_key_exists($key, $_POST)) {
                $rawValue = str_replace(',', '.', trim((string)$_POST[$key]));
                [$minimum, $maximum, $default] = $numberRanges[$key];
                $number = is_numeric($rawValue) ? (float)$rawValue : $default;
                $number = max($minimum, min($maximum, $number));
                $value = rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
                $this->saveOfferSetting($pdo, $key, $value, 'number', $label);
            }
        }

        $font = (string)($_POST['pdf_font_family'] ?? 'Helvetica');
        $font = in_array($font, ['Helvetica', 'Times-Roman', 'Courier', 'Montserrat'], true) ? $font : 'Helvetica';
        $this->saveOfferSetting($pdo, 'pdf_font_family', $font, 'text', 'PDF-Schriftart');
        $documentFont = (string)($_POST['customer_document_font_family'] ?? 'Montserrat');
        $documentFont = in_array($documentFont, ['Montserrat', 'Helvetica', 'Times', 'Courier'], true) ? $documentFont : 'Montserrat';
        $this->saveOfferSetting($pdo, 'customer_document_font_family', $documentFont, 'text', 'Kundendokumente: Schriftart');
        $documentBoldFont = (string)($_POST['customer_document_bold_font_family'] ?? 'Montserrat');
        $documentBoldFont = in_array($documentBoldFont, ['Montserrat', 'Helvetica', 'Times', 'Courier'], true) ? $documentBoldFont : 'Montserrat';
        $this->saveOfferSetting($pdo, 'customer_document_bold_font_family', $documentBoldFont, 'text', 'Kundendokumente: Fettschrift');
        $documentHeadingFont = (string)($_POST['customer_document_heading_font_family'] ?? 'Montserrat');
        $documentHeadingFont = in_array($documentHeadingFont, ['Montserrat', 'Helvetica', 'Times', 'Courier'], true) ? $documentHeadingFont : 'Montserrat';
        $this->saveOfferSetting($pdo, 'customer_document_heading_font_family', $documentHeadingFont, 'text', 'Kundendokumente: Betreffschrift');
        $headingAlignment = (string)($_POST['customer_document_heading_alignment'] ?? 'left');
        $headingAlignment = in_array($headingAlignment, ['left', 'center', 'right'], true) ? $headingAlignment : 'left';
        $this->saveOfferSetting($pdo, 'customer_document_heading_alignment', $headingAlignment, 'text', 'Kundendokumente: Betreffausrichtung');
        $bodyAlignment = (string)($_POST['customer_document_body_alignment'] ?? 'left');
        $bodyAlignment = in_array($bodyAlignment, ['left', 'justify'], true) ? $bodyAlignment : 'left';
        $this->saveOfferSetting($pdo, 'customer_document_body_alignment', $bodyAlignment, 'text', 'Kundendokumente: Fließtextausrichtung');
        foreach ([
            'customer_document_body_font_cut' => ['regular', 'Kundendokumente: Fließtext-Schriftschnitt'],
            'customer_document_heading_font_cut' => ['bold', 'Kundendokumente: Betreff-Schriftschnitt'],
            'customer_document_address_font_cut' => ['regular', 'Kundendokumente: Anschrift-Schriftschnitt'],
            'customer_document_sender_font_cut' => ['regular', 'Kundendokumente: Dachzeile-Schriftschnitt'],
            'customer_document_meta_label_font_cut' => ['semibold', 'Kundendokumente: Datenblock-Bezeichnungen'],
            'customer_document_meta_value_font_cut' => ['regular', 'Kundendokumente: Datenblock-Werte'],
        ] as $key => [$fallback, $label]) {
            $cut = (string)($_POST[$key] ?? $fallback);
            $cut = in_array($cut, ['regular', 'semibold', 'bold'], true) ? $cut : $fallback;
            $this->saveOfferSetting($pdo, $key, $cut, 'text', $label);
        }
        $metaRows = trim((string)($_POST['customer_document_meta_rows'] ?? ''));
        $metaRows = mb_substr($metaRows !== '' ? $metaRows : "Kundennummer|{customer.number}\nDokumentnummer|{document.number}", 0, 3000);
        $this->saveOfferSetting($pdo, 'customer_document_meta_rows', $metaRows, 'text', 'Kundendokumente: Datenblock');
        $documentPlace = mb_substr(trim((string)($_POST['customer_document_place'] ?? 'Werndorf')) ?: 'Werndorf', 0, 190);
        $this->saveOfferSetting($pdo, 'customer_document_place', $documentPlace, 'text', 'Kundendokumente: Ort vor Datum');
        $senderLine = mb_substr(trim((string)($_POST['customer_document_sender_line'] ?? '')), 0, 500);
        $this->saveOfferSetting(
            $pdo,
            'customer_document_sender_line',
            $senderLine !== '' ? $senderLine : 'Wenzel Logistics GmbH - Am Terminal 5A - 8402 Werndorf',
            'text',
            'Kundendokumente: Dachzeile Anschrift'
        );
        $engine = (string)($_POST['pdf_engine'] ?? 'auto');
        $engine = in_array($engine, ['auto', 'mpdf', 'native'], true) ? $engine : 'auto';
        $this->saveOfferSetting($pdo, 'pdf_engine', $engine, 'text', 'PDF-Engine');
        foreach ([
            'pdf_use_letterhead', 'report_pdf_use_letterhead', 'pdf_footer_enabled', 'pdf_toc_enabled',
            'customer_document_heading_italic', 'customer_document_heading_underline',
        ] as $key) {
            $this->saveOfferSetting($pdo, $key, isset($_POST[$key]) ? '1' : '0', 'bool', $key);
        }
        $template = \App\Services\PdfFooterTemplateService::normalize(trim((string)($_POST['pdf_footer_left_template'] ?? '')));
        $this->saveOfferSetting($pdo, 'pdf_footer_left_template', $template ?: '{{offer_number}} / {{customer_name}} / {{offer_date}}', 'text', 'PDF-Fußzeile links');
        $accent = trim((string)($_POST['pdf_footer_accent_color'] ?? ''));
        $this->saveOfferSetting($pdo, 'pdf_footer_accent_color', preg_match('/^#[0-9A-Fa-f]{6}$/', $accent) ? $accent : '#82BC21', 'color', 'PDF-Fußzeile Akzentfarbe');
    }

    /** @param list<string> $errors */
    private function saveBrandingUploads(PDO $pdo, array &$errors): void
    {
        $definitions = [
            'main_logo' => ['logo', 'Wenzel Hauptlogo'], 'main_logo_dark' => ['logo', 'Wenzel Logo dunkel'],
            'main_logo_mail' => ['logo', 'Logo für Mail'],
            'main_icon' => ['icon', 'Wenzel Icon'], 'site_favicon' => ['icon', 'Favicon'],
            'login_background_image' => ['background', 'Login-Hintergrundbild'],
        ];
        foreach ($definitions as $key => [$type, $label]) {
            $allowed = match ($key) {
                'site_favicon' => ['svg'],
                'main_logo_mail' => ['png', 'jpg', 'jpeg'],
                default => ['svg', 'png', 'jpg', 'jpeg', 'webp'],
            };
            $subDir = $key === 'login_background_image' ? 'login-backgrounds' : ($key === 'site_favicon' ? 'favicons' : 'logos');
            $this->storeUpload($pdo, $key, $key, $type, $label, $subDir, $allowed, 5 * 1024 * 1024, $errors);
        }
    }

    /** @param list<string> $errors */
    private function savePdfIcons(PDO $pdo, array &$errors): void
    {
        $definitions = [
            'pdf_destination_pickup_icon_file' => ['pdf_destination_pickup_icon_asset', 'Destinationen-Icon Abholung / ausgehend'],
            'pdf_destination_delivery_icon_file' => ['pdf_destination_delivery_icon_asset', 'Destinationen-Icon Lieferung / eintreffend'],
        ];
        foreach (\App\Services\IntermodalDiagramAssetService::DEFINITIONS as $definition) {
            $definitions[$definition['file']]=[$definition['asset'],$definition['label']];
        }
        foreach ($definitions as $fileKey => [$assetKey, $label]) {
            $this->storeUpload($pdo, $fileKey, $assetKey, 'icon', $label, 'destination-icons', ['svg', 'png', 'jpg', 'jpeg', 'webp'], 1024 * 1024, $errors);
        }
    }

    /** @param list<string> $errors */
    private function saveLetterheads(PDO $pdo, array &$errors): void
    {
        $definitions = [
            'offer_letterhead_pdf' => ['offer_letterhead_pdf', 'letterhead', 'Briefpapier PDF für Angebote', 'letterhead'],
            'cooperation_letterhead_pdf' => ['cooperation_letterhead_pdf', 'letterhead', 'Briefpapier PDF für Kooperationsvereinbarungen', 'cooperation-letterhead'],
            'report_letterhead_pdf' => ['report_letterhead_pdf', 'letterhead', 'Briefpapier PDF für Berichte', 'report-letterhead'],
        ];
        foreach ($definitions as $fileKey => [$assetKey, $type, $label, $subDir]) {
            $this->storeUpload($pdo, $fileKey, $assetKey, $type, $label, $subDir, ['pdf'], 20 * 1024 * 1024, $errors);
        }
    }

    /** @param list<string> $errors */
    private function saveCustomerDocumentLetterhead(array &$errors): void
    {
        $definitions = [
            'customer_document_letterhead_pdf' => [
                'customer_document_letterhead_path',
                'storeLetterheadUpload',
                'Briefpapier Seite 1',
                'PDF-Briefpapier für die erste Seite von DIN-Anschreiben.',
            ],
            'customer_document_following_letterhead_pdf' => [
                'customer_document_following_letterhead_path',
                'storeFollowingPageLetterheadUpload',
                'Briefpapier Folgeseiten',
                'PDF-Briefpapier für alle Seiten ab Seite 2 von DIN-Anschreiben.',
            ],
        ];
        foreach ($definitions as $fileKey => [$settingKey, $method, $label, $description]) {
            $file = $_FILES[$fileKey] ?? null;
            if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                $path = CustomerDocumentService::$method($file);
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), $settingKey, $path, 'text', $label, $description);
            } catch (Throwable $exception) {
                $errors[] = $label.': '.$exception->getMessage();
            }
        }
    }

    /** @param list<string> $allowedExtensions @param list<string> $errors */
    private function storeUpload(PDO $pdo, string $fileKey, string $assetKey, string $assetType, string $label, string $subDir, array $allowedExtensions, int $maxBytes, array &$errors): void
    {
        $file = $_FILES[$fileKey] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return;
        }
        $error = (int)($file['error'] ?? UPLOAD_ERR_OK);
        if ($error !== UPLOAD_ERR_OK) {
            $errors[] = $label.': '.$this->uploadError($error);
            return;
        }
        if ((int)($file['size'] ?? 0) > $maxBytes) {
            $errors[] = $label.': maximal '.($maxBytes >= 1024 * 1024 ? (int)($maxBytes / 1024 / 1024).' MB' : (int)($maxBytes / 1024).' KB').' erlaubt.';
            return;
        }
        $tmpName = (string)($file['tmp_name'] ?? '');
        $extension = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if ($tmpName === '' || !is_uploaded_file($tmpName) || !in_array($extension, $allowedExtensions, true)) {
            $errors[] = $label.': Dateityp nicht erlaubt.';
            return;
        }

        $dir = dirname(__DIR__, 3).'/storage/branding/'.$subDir;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            $errors[] = $label.': Zielverzeichnis konnte nicht angelegt werden.';
            return;
        }
        $filename = preg_replace('/[^a-z0-9_-]+/i', '-', $assetKey).'-'.date('YmdHis').'-'.bin2hex(random_bytes(4)).'.'.$extension;
        $target = $dir.'/'.$filename;
        try {
            if ($assetKey === 'main_logo_mail') {
                \App\Services\BrandAssetService::validateMailLogo($tmpName, $extension);
            }
            $stored = $extension === 'svg'
                ? file_put_contents($target, SvgSanitizer::sanitizeFile($tmpName), LOCK_EX) !== false
                : move_uploaded_file($tmpName, $target);
        } catch (Throwable $exception) {
            error_log('Branding SVG rejected ('.$assetKey.'): '.$exception->getMessage());
            $stored = false;
        }
        if (!$stored) {
            $errors[] = $label.': Datei konnte nicht gespeichert werden.';
            return;
        }
        if ($assetKey === 'site_favicon' && $extension === 'svg') {
            try {
                FaviconGenerator::generate($target, dirname(__DIR__, 3).'/public');
            } catch (Throwable $exception) {
                @unlink($target);
                $errors[] = $label.': '.$exception->getMessage();
                return;
            }
        }
        $mime = match ($extension) {
            'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp', 'ico' => 'image/x-icon', 'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
        $statement = $pdo->prepare(
            'INSERT INTO branding_assets (asset_key,asset_type,name,file_path,mime_type,is_svg,is_active,created_at,updated_at) '
            .'VALUES (:key,:type,:name,:path,:mime,:svg,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE '
            .'asset_type=VALUES(asset_type),name=VALUES(name),file_path=VALUES(file_path),mime_type=VALUES(mime_type),is_svg=VALUES(is_svg),is_active=1,updated_at=NOW()'
        );
        $statement->execute([
            'key' => $assetKey, 'type' => $assetType, 'name' => $label,
            'path' => 'storage/branding/'.$subDir.'/'.$filename, 'mime' => $mime, 'svg' => $extension === 'svg' ? 1 : 0,
        ]);
    }

    private function saveOfferSetting(PDO $pdo, string $key, string $value, string $type, string $label): void
    {
        $type = match (strtolower(trim($type))) {
            'number' => 'number',
            'bool', 'boolean' => 'bool',
            'json' => 'json',
            default => 'text',
        };
        $description = 'PDF-Einstellung';
        $statement = $pdo->prepare(
            'INSERT INTO offer_settings '
            .'(setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) '
            .'VALUES (:setting_key,:setting_value,:setting_type,:label,:description,1,NOW(),NOW()) '
            .'ON DUPLICATE KEY UPDATE '
            .'setting_value=VALUES(setting_value),setting_type=VALUES(setting_type),label=VALUES(label),'
            .'description=VALUES(description),is_active=1,updated_at=NOW()'
        );
        $statement->execute([
            ':setting_key' => $key,
            ':setting_value' => $value,
            ':setting_type' => $type,
            ':label' => $label,
            ':description' => $description,
        ]);

        $verify = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:setting_key AND is_active=1 LIMIT 1');
        $verify->execute([':setting_key' => $key]);
        $storedValue = $verify->fetchColumn();
        if ($storedValue === false || (string)$storedValue !== $value) {
            throw new \RuntimeException('PDF-Einstellung „'.$label.'“ konnte nicht gespeichert werden.');
        }
    }

    /** @return array<string,array{0:string,1:string,2:string}> */
    private function designMetadata(): array
    {
        $metadata = [];
        foreach (self::DESIGN_KEYS as $key) {
            $metadata[$key] = ['text', $key, 'Globale Design-Einstellung'];
        }
        foreach (['color_card_circle' => 'Kreise in Kennzahlenkarten', 'color_primary' => 'Logofarbe / Primärfarbe', 'color_main_action_light' => 'Hauptfunktion hellgrün', 'color_background_dark' => 'Navbar dunkel', 'color_background_light' => 'Hintergrund dezent', 'color_text' => 'Schriftfarbe', 'color_surface' => 'Oberfläche', 'button_text_color' => 'Sekundärbutton: Schriftfarbe', 'button_background_color' => 'Sekundärbutton: Hintergrundfarbe', 'button_border_color' => 'Sekundärbutton: Rahmenfarbe', 'button_hover_text_color' => 'Sekundärbutton: Hover-Schriftfarbe', 'button_hover_background_color' => 'Sekundärbutton: Hover-Hintergrundfarbe', 'button_hover_border_color' => 'Sekundärbutton: Hover-Rahmenfarbe', 'button_focus_color' => 'Buttons: Fokusfarbe', 'color_success' => 'Erfolg / Dunkelgrün', 'color_warning' => 'Warnung', 'color_danger' => 'Fehler', 'color_info' => 'Information'] as $key => $label) {
            $metadata[$key] = ['color', $label, 'Globale Farbe des WeConnect Design-Systems.'];
        }
        $variantLabels = [
            'primary' => 'Primärbutton',
            'main_action' => 'Hauptfunktion hellgrün',
            'danger' => 'Gefahr-/Löschen-Button',
            'ghost' => 'Ghost-Button',
        ];
        foreach ($variantLabels as $variant => $variantLabel) {
            foreach (['text_color' => 'Schriftfarbe', 'background_color' => 'Hintergrundfarbe', 'border_color' => 'Rahmenfarbe', 'hover_text_color' => 'Hover-Schriftfarbe', 'hover_background_color' => 'Hover-Hintergrundfarbe', 'hover_border_color' => 'Hover-Rahmenfarbe'] as $suffix => $propertyLabel) {
                $key = 'button_'.$variant.'_'.$suffix;
                if (in_array($key, self::DESIGN_KEYS, true)) {
                    $metadata[$key] = ['color', $variantLabel.': '.$propertyLabel, 'Variantenspezifische Buttonfarbe im WeConnect Design-System.'];
                }
            }
        }
        foreach (['chart_revenue_color' => 'Diagramm: Umsatz', 'chart_margin_color' => 'Diagramm: Deckungsbeitrag'] as $key => $label) {
            $metadata[$key] = ['color', $label, 'Globale Diagrammfarbe.'];
        }
        for ($index = 1; $index <= 8; $index++) {
            $metadata['chart_team_color_'.$index] = ['color', 'Diagramm: Teamfarbe '.$index, 'Farbe der globalen Team-Farbpalette.'];
        }
        $metadata['main_nav_item_spacing'] = ['number', 'Abstand Hauptmenüpunkte', 'Gesamtzwischenraum zwischen Hauptmenüpunkten in Pixel.'];
        $metadata['button_height_px'] = ['number', 'Globale Buttonhöhe', 'Höhe regulärer Buttons und Icon-Buttons in Pixel.'];
        $metadata['button_font_size_px'] = ['number', 'Buttons: Schriftgröße', 'Globale Schriftgröße in Pixel.'];
        $metadata['button_font_weight'] = ['number', 'Buttons: Schriftstärke', 'Globale Schriftstärke von 400 bis 900.'];
        $metadata['button_line_height_percent'] = ['number', 'Buttons: Zeilenhöhe', 'Globale Zeilenhöhe in Prozent.'];
        $metadata['button_text_transform'] = ['text', 'Buttons: Groß-/Kleinschreibung', 'Normale Schreibweise oder Großbuchstaben.'];
        $metadata['button_padding_horizontal_px'] = ['number', 'Buttons: horizontaler Innenabstand', 'Horizontaler Innenabstand in Pixel.'];
        $metadata['button_content_gap_px'] = ['number', 'Buttons: Icon-Text-Abstand', 'Abstand zwischen Icon und Beschriftung in Pixel.'];
        $metadata['button_border_width_px'] = ['number', 'Buttons: Rahmenbreite', 'Globale Rahmenbreite in Pixel.'];
        $metadata['button_border_radius_px'] = ['number', 'Buttons: Rundung', 'Globaler Eckenradius in Pixel.'];
        $metadata['button_icon_size_px'] = ['number', 'Buttons: Icongröße', 'Globale Icongröße in Pixel.'];
        $metadata['button_shadow_x_px'] = ['number', 'Buttons: Schatten horizontal', 'Horizontaler Schattenversatz in Pixel.'];
        $metadata['button_shadow_y_px'] = ['number', 'Buttons: Schatten vertikal', 'Vertikaler Schattenversatz in Pixel.'];
        $metadata['button_shadow_blur_px'] = ['number', 'Buttons: Schattenweichzeichnung', 'Weichzeichnungsradius des Schattens in Pixel.'];
        $metadata['button_shadow_spread_px'] = ['number', 'Buttons: Schattenausbreitung', 'Ausbreitung des Schattens in Pixel.'];
        $metadata['button_shadow_color'] = ['color', 'Buttons: Schattenfarbe', 'Globale Schattenfarbe für reguläre und Icon-Buttons.'];
        $metadata['button_shadow_opacity_percent'] = ['number', 'Buttons: Schattendeckkraft', 'Deckkraft des Schattens in Prozent; 0 deaktiviert ihn.'];
        $metadata['button_hover_lift_px'] = ['number', 'Buttons: Hover-Anhebung', 'Vertikale Bewegung beim Darüberfahren in Pixel.'];
        $metadata['button_transition_ms'] = ['number', 'Buttons: Übergangsdauer', 'Dauer visueller Zustandswechsel in Millisekunden.'];
        $metadata['button_focus_width_px'] = ['number', 'Buttons: Fokusbreite', 'Breite der Tastatur-Fokusmarkierung in Pixel.'];
        $metadata['button_disabled_opacity_percent'] = ['number', 'Buttons: Deaktiviert-Deckkraft', 'Deckkraft deaktivierter Buttons in Prozent.'];
        $metadata['toast_duration_ms'] = ['number', 'Anzeigedauer Toast-Meldungen', 'Globale Anzeigedauer in Millisekunden.'];
        $metadata['public_request_logo_height'] = ['number', 'Anfrageformular: Logohöhe Desktop', 'Logohöhe in Pixel.'];
        $metadata['public_request_logo_height_mobile'] = ['number', 'Anfrageformular: Logohöhe mobil', 'Mobile Logohöhe in Pixel.'];
        $metadata['tab_design_style'] = ['text', 'Registerkarten: Stil', 'Globaler Darstellungsstil.'];
        $metadata['tab_design_alignment'] = ['text', 'Registerkarten: Ausrichtung', 'Globale Ausrichtung.'];
        $metadata['tab_design_size'] = ['text', 'Registerkarten: Größe', 'Globale Höhe und Innenabstände.'];
        $metadata['admin_footer_company_name'] = ['text', 'Admin-Fußzeile: Firmenname', 'Firmenname für die Variable {company}.'];
        $metadata['admin_footer_template'] = ['text', 'Admin-Fußzeile: Vorlage', 'Vorlage mit {company}, {username}, {date} und {time}; doppelte geschweifte Klammern sind ebenfalls zulässig.'];
        return $metadata;
    }

    /** @param list<string> $keys @return array<string,array<string,mixed>> */
    private function loadSettings(PDO $pdo, string $table, array $keys): array
    {
        if (\App\Tenancy\TenantDesignParameterContext::active()) {
            $result=[];
            foreach($keys as $key) {
                if(\App\Tenancy\TenantDesignParameterContext::contains($key)) {
                    $values=\App\Tenancy\TenantDesignParameterContext::panel()['effective'];
                    if(($values[$key]??null)!==null)$result[$key]=['setting_value'=>$values[$key]];
                } else {
                    $q=$pdo->prepare('SELECT setting_value FROM '.$table.' WHERE setting_key=? AND is_active=1');$q->execute([$key]);$v=$q->fetchColumn();
                    if($v!==false)$result[$key]=['setting_value'=>$v];
                }
            }
            return $result;
        }
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        try {
            $statement = $pdo->prepare('SELECT setting_key,setting_value FROM '.$table.' WHERE setting_key IN ('.$placeholders.')');
            $statement->execute($keys);
            $settings = [];
            foreach ($statement->fetchAll() as $row) {
                $settings[(string)$row['setting_key']] = $row;
            }
            return $settings;
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array<string,array<string,mixed>> */
    private function loadAssets(PDO $pdo): array
    {
        if (\App\Tenancy\TenantDesignParameterContext::active()) {
            $result=[];
            foreach(\App\Tenancy\TenantDesignParameterCatalog::FILES as $key) {
                $sha=\App\Tenancy\TenantDesignParameterContext::value('asset:'.$key);
                if($sha!==''){$asset=(new \App\Tenancy\TenantDesignParameterAssets($pdo,(int)\App\Tenancy\TenantDesignParameterContext::scope()))->read($sha);$result[$key]=['file_path'=>$asset['file_name'],'mime_type'=>$asset['mime_type'],'updated_at'=>$sha];}
            }
            return $result;
        }
        $placeholders = implode(',', array_fill(0, count(self::ASSET_KEYS), '?'));
        $statement = $pdo->prepare('SELECT asset_key,file_path,mime_type,updated_at FROM branding_assets WHERE asset_key IN ('.$placeholders.') AND is_active=1');
        $statement->execute(self::ASSET_KEYS);
        $assets = [];
        foreach ($statement->fetchAll() as $row) {
            $assets[(string)$row['asset_key']] = $row;
        }
        return $assets;
    }

    private function uploadError(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Die Datei ist größer als am Server erlaubt.',
            UPLOAD_ERR_PARTIAL => 'Die Datei wurde nur teilweise hochgeladen.',
            UPLOAD_ERR_NO_TMP_DIR => 'Temporäres Upload-Verzeichnis fehlt.',
            UPLOAD_ERR_CANT_WRITE => 'Datei konnte nicht auf den Server geschrieben werden.',
            UPLOAD_ERR_EXTENSION => 'Upload wurde durch eine PHP-Erweiterung gestoppt.',
            default => 'Unbekannter Upload-Fehler.',
        };
    }
}
