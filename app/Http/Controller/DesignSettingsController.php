<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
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
        'color_primary', 'color_background_dark', 'color_background_light', 'color_text', 'color_surface',
        'color_success', 'color_warning', 'color_danger', 'color_info', 'chart_revenue_color', 'chart_margin_color',
        'chart_team_color_1', 'chart_team_color_2', 'chart_team_color_3', 'chart_team_color_4',
        'chart_team_color_5', 'chart_team_color_6', 'chart_team_color_7', 'chart_team_color_8',
        'font_family', 'header_logo_height', 'login_logo_height', 'public_request_logo_height',
        'public_request_logo_height_mobile', 'main_nav_item_spacing', 'toast_duration_ms', 'admin_brand_title',
        'admin_brand_subtitle', 'login_brand_subtitle', 'tab_design_style', 'tab_design_alignment',
        'tab_design_size', 'admin_footer_company_name', 'admin_footer_template', 'seo_noindex_nofollow',
    ];

    private const OFFER_KEYS = [
        'outlook_addin_font_size_pt',
        'pdf_margin_left_mm', 'pdf_margin_right_mm', 'pdf_margin_top_mm', 'pdf_margin_bottom_mm',
        'pdf_font_family', 'pdf_font_size_base', 'pdf_font_size_heading', 'pdf_engine', 'pdf_use_letterhead',
        'report_pdf_use_letterhead', 'pdf_footer_enabled', 'pdf_footer_left_template', 'pdf_footer_accent_color',
        'pdf_footer_dark_color', 'pdf_font_size_footer', 'pdf_font_size_description', 'pdf_font_size_offer_terms',
        'pdf_list_icon_size_mm', 'pdf_terms_list_icon_size_mm', 'pdf_freight_matrix_row_padding_mm',
        'pdf_destination_pickup_icon', 'pdf_destination_delivery_icon', 'pdf_toc_enabled',
    ];

    private const ASSET_KEYS = [
        'main_logo', 'main_logo_dark', 'main_icon', 'site_favicon', 'login_background_image',
        'offer_letterhead_pdf', 'cooperation_letterhead_pdf', 'report_letterhead_pdf',
        'pdf_destination_pickup_icon_asset', 'pdf_destination_delivery_icon_asset',
    ];

    public function index(): string
    {
        \require_login();
        Auth::requirePermission('settings.design');

        $pdo = Database::pdo();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $this->save($pdo);
        }

        $errors = $_SESSION['design_save_errors'] ?? [];
        $savedPdfValues = $_SESSION['design_saved_pdf_values'] ?? [];
        unset($_SESSION['design_save_errors']);
        unset($_SESSION['design_saved_pdf_values']);

        return $this->render('settings/design', [
            'settings' => $this->loadSettings($pdo, 'design_settings', self::DESIGN_KEYS),
            'offerSettings' => $this->loadSettings($pdo, 'offer_settings', self::OFFER_KEYS),
            'assets' => $this->loadAssets($pdo),
            'errors' => is_array($errors) ? $errors : [],
            'savedPdfValues' => is_array($savedPdfValues) ? $savedPdfValues : [],
        ]);
    }

    public function projectColors(): string
    {
        \require_login();
        Auth::requirePermission('offers.templates');
        \require_offers_ready();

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
                \wenzel_offer_setting_save($key, $value, 'text', $labels[$key][0], $labels[$key][1]);
            }
            Audit::log('design.project_colors.updated', \current_user_id(), 'settings', 'project-colors');
            $this->redirect('/admin/settings/project-colors?saved=1');
        }

        return $this->render('settings/project-colors', [
            'colors' => \wenzel_portal_action_colors(),
        ]);
    }

    private function save(PDO $pdo): never
    {
        @set_time_limit(60);
        $errors = [];

        try {
            $this->saveDesignSettings($pdo);
            $this->saveOfferSettings($pdo);
            $this->saveBrandingUploads($pdo, $errors);
            $this->saveDestinationIcons($pdo, $errors);
            $this->saveLetterheads($pdo, $errors);

            Audit::log('design.updated', \current_user_id(), 'settings', 'design', [
                'errors' => $errors,
                'report_letterhead_uploaded' => !empty($_FILES['report_letterhead_pdf']['name']),
            ]);
            if ($errors) {
                $_SESSION['design_save_errors'] = $errors;
                $this->redirect('/admin/settings/design/?error=upload');
            }
            $confirmed = $this->loadSettings($pdo, 'offer_settings', ['pdf_font_size_offer_terms', 'pdf_list_icon_size_mm', 'pdf_terms_list_icon_size_mm', 'pdf_freight_matrix_row_padding_mm']);
            $_SESSION['design_saved_pdf_values'] = [
                'pdf_font_size_offer_terms' => (string)($confirmed['pdf_font_size_offer_terms']['setting_value'] ?? ''),
                'pdf_list_icon_size_mm' => (string)($confirmed['pdf_list_icon_size_mm']['setting_value'] ?? ''),
                'pdf_terms_list_icon_size_mm' => (string)($confirmed['pdf_terms_list_icon_size_mm']['setting_value'] ?? ''),
                'pdf_freight_matrix_row_padding_mm' => (string)($confirmed['pdf_freight_matrix_row_padding_mm']['setting_value'] ?? ''),
            ];
            $this->redirect('/admin/settings/design/?saved=1');
        } catch (Throwable $exception) {
            $_SESSION['design_save_errors'] = ['Speichern fehlgeschlagen: '.$exception->getMessage()];
            $this->redirect('/admin/settings/design/?error=save');
        }
    }

    private function saveDesignSettings(PDO $pdo): void
    {
        $colorFallbacks = [
            'color_primary' => '#82BC21', 'color_background_dark' => '#111429',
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
        $engine = (string)($_POST['pdf_engine'] ?? 'auto');
        $engine = in_array($engine, ['auto', 'mpdf', 'native'], true) ? $engine : 'auto';
        $this->saveOfferSetting($pdo, 'pdf_engine', $engine, 'text', 'PDF-Engine');
        foreach (['pdf_use_letterhead', 'report_pdf_use_letterhead', 'pdf_footer_enabled', 'pdf_toc_enabled'] as $key) {
            $this->saveOfferSetting($pdo, $key, isset($_POST[$key]) ? '1' : '0', 'bool', $key);
        }
        $template = trim((string)($_POST['pdf_footer_left_template'] ?? ''));
        $this->saveOfferSetting($pdo, 'pdf_footer_left_template', $template ?: '{{offer_number}} / {{customer_name}} / {{offer_date}}', 'text', 'PDF-Fußzeile links');
        $accent = trim((string)($_POST['pdf_footer_accent_color'] ?? ''));
        $this->saveOfferSetting($pdo, 'pdf_footer_accent_color', preg_match('/^#[0-9A-Fa-f]{6}$/', $accent) ? $accent : '#82BC21', 'color', 'PDF-Fußzeile Akzentfarbe');
    }

    /** @param list<string> $errors */
    private function saveBrandingUploads(PDO $pdo, array &$errors): void
    {
        $definitions = [
            'main_logo' => ['logo', 'Wenzel Hauptlogo'], 'main_logo_dark' => ['logo', 'Wenzel Logo dunkel'],
            'main_icon' => ['icon', 'Wenzel Icon'], 'site_favicon' => ['icon', 'Favicon'],
            'login_background_image' => ['background', 'Login-Hintergrundbild'],
        ];
        foreach ($definitions as $key => [$type, $label]) {
            $allowed = $key === 'site_favicon' ? ['svg'] : ['svg', 'png', 'jpg', 'jpeg', 'webp'];
            $subDir = $key === 'login_background_image' ? 'login-backgrounds' : ($key === 'site_favicon' ? 'favicons' : 'logos');
            $this->storeUpload($pdo, $key, $key, $type, $label, $subDir, $allowed, 5 * 1024 * 1024, $errors);
        }
    }

    /** @param list<string> $errors */
    private function saveDestinationIcons(PDO $pdo, array &$errors): void
    {
        $definitions = [
            'pdf_destination_pickup_icon_file' => ['pdf_destination_pickup_icon_asset', 'Destinationen-Icon Abholung / ausgehend'],
            'pdf_destination_delivery_icon_file' => ['pdf_destination_delivery_icon_asset', 'Destinationen-Icon Lieferung / eintreffend'],
        ];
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
        foreach (['color_primary' => 'Logofarbe / Primärfarbe', 'color_background_dark' => 'Navbar dunkel', 'color_background_light' => 'Hintergrund dezent', 'color_text' => 'Schriftfarbe', 'color_surface' => 'Oberfläche', 'color_success' => 'Erfolg', 'color_warning' => 'Warnung', 'color_danger' => 'Fehler', 'color_info' => 'Information'] as $key => $label) {
            $metadata[$key] = ['color', $label, 'Globale Farbe des WeConnect Design-Systems.'];
        }
        foreach (['chart_revenue_color' => 'Diagramm: Umsatz', 'chart_margin_color' => 'Diagramm: Deckungsbeitrag'] as $key => $label) {
            $metadata[$key] = ['color', $label, 'Globale Diagrammfarbe.'];
        }
        for ($index = 1; $index <= 8; $index++) {
            $metadata['chart_team_color_'.$index] = ['color', 'Diagramm: Teamfarbe '.$index, 'Farbe der globalen Team-Farbpalette.'];
        }
        $metadata['main_nav_item_spacing'] = ['number', 'Abstand Hauptmenüpunkte', 'Gesamtzwischenraum zwischen Hauptmenüpunkten in Pixel.'];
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
