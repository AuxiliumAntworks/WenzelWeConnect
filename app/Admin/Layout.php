<?php
namespace App\Admin;

use App\Core\SecurityHeaders;

use App\Core\PageRuntime;
use App\Core\Database;
use App\Auth\Auth;
use App\Help\HelpService;
use App\Views\SubmenuLinkRenderer;
use Throwable;

final class Layout
{
    private static bool $htmlBufferActive = false;
    private static ?array $designPreview = null;

    /** Request-local preview only; never changes the operational tenant or global cache. */
    public static function withDesignPreview(array $values, callable $render): string
    {
        $previous = self::$designPreview;
        self::$designPreview = \App\Tenancy\TenantDesignCatalog::validate($values, true);
        try { return $render(); } finally { self::$designPreview = $previous; }
    }


    private static function formatHtmlSource(string $html): string
    {
        $protected = [];
        $html = preg_replace_callback(
            '~<(script|style|pre|textarea)\b[^>]*>.*?</\1>~is',
            static function (array $match) use (&$protected): string {
                $key = '___WENZEL_RAW_BLOCK_' . count($protected) . '___';
                $protected[$key] = $match[0];
                return $key;
            },
            $html
        ) ?? $html;

        $html = preg_replace('~>\s*<~', ">\n<", trim($html)) ?? trim($html);
        // UTF-8 continuation bytes (e.g. 0x85 in ą/Å) are not line breaks.
        $lines = preg_split('/\R/u', $html) ?: [$html];
        $indent = 0;
        $formatted = [];
        $voidTags = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if (preg_match('~^</~', $line)) {
                $indent = max(0, $indent - 1);
            }

            $formatted[] = str_repeat('  ', $indent) . $line;

            if (preg_match('~^<([a-zA-Z][a-zA-Z0-9:-]*)\b[^>]*>$~', $line, $openMatch)) {
                $tag = strtolower($openMatch[1]);
                $isClosingOnSameLine = preg_match('~</' . preg_quote($tag, '~') . '>$~i', $line) === 1;
                $isSelfClosing = str_ends_with($line, '/>') || in_array($tag, $voidTags, true);
                if (!$isClosingOnSameLine && !$isSelfClosing && !str_starts_with($line, '<!') && !str_starts_with($line, '<?')) {
                    $indent++;
                }
            }
        }

        $html = implode("\n", $formatted) . "\n";
        foreach ($protected as $key => $block) {
            $html = str_replace($key, $block, $html);
        }

        return $html;
    }

    public static function settings(): array
    {
        static $settingsCache = [];
        $cacheKey=\App\Tenancy\TenantDesignParameterContext::active()?'design-preview':'operative';
        $settings=$settingsCache[$cacheKey]??null;
        if ($settings !== null) {
            return \App\Services\LoginBranding::settings(self::tenantBackendDesign(\App\Tenancy\TenantDesignParameterContext::layout(array_replace($settings, self::$designPreview ?? []))));
        }

        $settings = [
            'color_primary' => '#82BC21',
            'color_main_action_light' => '#EAF6D5',
            'color_background_dark' => '#111429',
            'color_background_light' => '#F5F5F5',
            'color_text' => '#000000',
            'color_surface' => '#FFFFFF',
            'color_card_circle' => '#82BC21',
            'color_success' => '#2E7D32',
            'color_warning' => '#9A5B00',
            'color_danger' => '#B42318',
            'color_info' => '#175CD3',
            'font_family' => 'Montserrat',
            'main_nav_item_spacing' => '9',
            'button_height_px' => '44',
            'button_font_size_px' => '14',
            'button_font_weight' => '800',
            'button_line_height_percent' => '115',
            'button_text_transform' => 'none',
            'button_padding_horizontal_px' => '16',
            'button_content_gap_px' => '8',
            'button_border_width_px' => '1',
            'button_border_radius_px' => '12',
            'button_icon_size_px' => '18',
            'button_shadow_x_px' => '0',
            'button_shadow_y_px' => '4',
            'button_shadow_blur_px' => '12',
            'button_shadow_spread_px' => '0',
            'button_shadow_color' => '#111429',
            'button_shadow_opacity_percent' => '12',
            'button_hover_lift_px' => '1',
            'button_transition_ms' => '150',
            'button_focus_width_px' => '3',
            'button_disabled_opacity_percent' => '50',
            'button_text_color' => '#111429',
            'button_background_color' => '#FFFFFF',
            'button_border_color' => '#D0D5DD',
            'button_hover_text_color' => '#111429',
            'button_hover_background_color' => '#F8FAFC',
            'button_hover_border_color' => '#98A2B3',
            'button_focus_color' => '#82BC21',
            'spacing_inline_px' => '8',
            'spacing_field_px' => '12',
            'spacing_block_px' => '16',
            'spacing_section_px' => '24',
            'spacing_page_px' => '32',
            'seo_noindex_nofollow' => '1',
            'toast_duration_ms' => '5000',
            'admin_brand_title' => 'Wenzel Admin',
            'admin_brand_subtitle' => 'Angebots- und Kalkulationstool',
            'login_brand_subtitle' => 'Einheitlicher Backend-Zugang',
            'admin_footer_company_name' => 'Wenzel Kalkulation',
            'admin_footer_template' => '{company} · Professioneller Admin-Bereich · {username} · {date} · {time}',
            'tab_design_style' => 'modern',
            'tab_design_alignment' => 'left',
            'tab_design_size' => 'standard',
            'chart_revenue_color' => '#82BC21',
            'chart_margin_color' => '#111429',
            'chart_team_color_1' => '#82BC21',
            'chart_team_color_2' => '#111429',
            'chart_team_color_3' => '#2F6FA3',
            'chart_team_color_4' => '#E7A73D',
            'chart_team_color_5' => '#8B5FBF',
            'chart_team_color_6' => '#2A9D8F',
            'chart_team_color_7' => '#D96C6C',
            'chart_team_color_8' => '#65758B',
            'project_action_color_accept' => '#82BC21',
            'project_action_color_change' => '#FBBA02',
            'project_action_color_reject' => '#D93025',
        ];

        try {
            foreach (\App\Tenancy\TenantDesignParameterContext::active()?[]:Database::pdo()->query('SELECT setting_key, setting_value FROM design_settings WHERE is_active = 1') as $row) {
                if (($row['setting_value'] ?? '') !== '') {
                    $settings[(string)$row['setting_key']] = (string)$row['setting_value'];
                }
            }
            if (\App\Tenancy\TenantDesignParameterContext::active()) {
                $crawlerPolicy=Database::pdo()->query("SELECT setting_value FROM design_settings WHERE is_active=1 AND setting_key='seo_noindex_nofollow'")->fetchColumn();
                if ($crawlerPolicy!==false) $settings['seo_noindex_nofollow']=(string)$crawlerPolicy;
            }
        } catch (Throwable) {
            // Defaults bleiben aktiv.
        }

        // Globale Aktionsfarben gehören zur Designsprache, bleiben aber aus
        // Kompatibilitätsgründen in offer_settings administrierbar.
        try {
            $actionRows = \App\Tenancy\TenantDesignParameterContext::active()?[]:Database::pdo()->query("SELECT setting_key, setting_value FROM offer_settings WHERE is_active = 1 AND setting_key IN ('project_action_color_accept','project_action_color_change','project_action_color_reject','customer_portal_color_accept','customer_portal_color_change','customer_portal_color_reject')")->fetchAll();
            $actionValues = [];
            foreach ($actionRows ?: [] as $row) {
                $value = strtoupper(trim((string)($row['setting_value'] ?? '')));
                if (preg_match('/^#[0-9A-F]{6}$/', $value)) {
                    $actionValues[(string)$row['setting_key']] = $value;
                }
            }
            $settings['project_action_color_accept'] = $actionValues['project_action_color_accept'] ?? $actionValues['customer_portal_color_accept'] ?? $settings['project_action_color_accept'];
            $settings['project_action_color_change'] = $actionValues['project_action_color_change'] ?? $actionValues['customer_portal_color_change'] ?? $settings['project_action_color_change'];
            $settings['project_action_color_reject'] = $actionValues['project_action_color_reject'] ?? $actionValues['customer_portal_color_reject'] ?? $settings['project_action_color_reject'];
        } catch (Throwable) {
            // Defaults bleiben aktiv, wenn offer_settings noch nicht verfügbar ist.
        }

        $settingsCache[$cacheKey]=$settings;
        return \App\Services\LoginBranding::settings(self::tenantBackendDesign(\App\Tenancy\TenantDesignParameterContext::layout(array_replace($settings, self::$designPreview ?? []))));
    }

    /** User decision 09.11.2026: further tenants see their own design in the backend; previews keep their values. */
    private static function tenantBackendDesign(array $settings): array
    {
        return self::$designPreview === null ? \App\Tenancy\TenantBackendDesign::settings($settings) : $settings;
    }

    public static function assetUrl(string $key, string $fallback = '/asset/public-logo'): string
    {
        if (\App\Tenancy\TenantDesignParameterContext::active()) {
            $asset=\App\Tenancy\TenantDesignParameterContext::value('asset:'.$key);
            if ($asset===''&&$key==='main_logo_dark') $asset=\App\Tenancy\TenantDesignParameterContext::value('asset:main_logo');
            return $asset!==''?\App\Tenancy\TenantDesignParameterContext::assetUrl($key):'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>');
        }
        if (self::$designPreview !== null && in_array($key, ['main_logo', 'main_logo_dark'], true)) {
            return self::$designPreview['logo'] ?: 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>');
        }
        if (self::$designPreview === null && ($tenantUrl = \App\Tenancy\TenantBackendDesign::assetUrl($key)) !== null) return $tenantUrl;
        return '/system/asset?key=' . rawurlencode($key) . '&fallback=' . rawurlencode($fallback);
    }

    private static function staticAssetVersion(string $publicPath, string $fallback): string
    {
        $absolutePath = dirname(__DIR__, 2) . '/public/' . ltrim($publicPath, '/');
        if (in_array($publicPath, ['assets/admin/page-screenshot.js', 'vendor/html2canvas-pro/html2canvas-pro-2.5.2.min.js', 'assets/admin/country-select.js', 'assets/design-system/wc-design-system.css', 'assets/admin/responsive-admin.js', 'assets/admin/admin-pro.css', 'assets/admin/tenant-toolbar.css', 'assets/admin/tenant-toolbar.js', 'assets/admin/account-links.css', 'assets/admin/account-links.js'], true)) {
            $hash = @hash_file('sha256', $absolutePath);
            return $hash !== false ? substr($hash, 0, 12) : $fallback;
        }
        $modifiedAt = @filemtime($absolutePath);
        return $modifiedAt !== false ? (string)$modifiedAt : $fallback;
    }

    private static function sysadminDebugModeActive(): bool
    {
        if (empty($_SESSION['sysadmin_debug_mode'])) { return false; }
        try {
            $user = Auth::user();
            return $user && Auth::isSysadmin((int)($user['id'] ?? 0));
        } catch (Throwable) {
            return false;
        }
    }

    public static function htmlStart(string $title = 'Wenzel Admin'): void
    {
        SecurityHeaders::send();

        if (!self::$htmlBufferActive) {
            ob_start();
            self::$htmlBufferActive = true;
        }

        $s = self::settings();
        $primary = e($s['color_primary'] ?? '#82BC21');
        $mainActionLight = e($s['color_main_action_light'] ?? '#EAF6D5');
        $dark = e($s['color_background_dark'] ?? '#111429');
        $light = e($s['color_background_light'] ?? '#F5F5F5');
        $surface = e($s['color_surface'] ?? '#FFFFFF');
        $cardCircle = (string)($s['color_card_circle'] ?? '#82BC21');
        if (!\App\Tenancy\TenantDesignParameterContext::active() && \App\Tenancy\TenantDesignParameters::enabled() && \App\Tenancy\TenantWorkspace::enabled()) {
            $pdo = Database::optionalPdo();
            if ($pdo !== null) {
                $cardCircle = (new \App\Tenancy\TenantCardCircleColor($pdo))->forWorkspace((int)(Auth::user()['id'] ?? 0), $_SESSION ?? [], $cardCircle);
            }
        }
        $cardCircle = \App\Tenancy\TenantCardCircleColor::rgba($cardCircle);

        $text = e($s['color_text'] ?? '#000000');
        $success = e($s['color_success'] ?? '#2E7D32');
        $warning = e($s['color_warning'] ?? '#9A5B00');
        $danger = e($s['color_danger'] ?? '#B42318');
        $info = e($s['color_info'] ?? '#175CD3');
        $buttonTextColor = e($s['button_text_color'] ?? '#111429');
        $buttonBackgroundColor = e($s['button_background_color'] ?? '#FFFFFF');
        $buttonBorderColor = e($s['button_border_color'] ?? '#D0D5DD');
        $buttonHoverTextColor = e($s['button_hover_text_color'] ?? '#111429');
        $buttonHoverBackgroundColor = e($s['button_hover_background_color'] ?? '#F8FAFC');
        $buttonHoverBorderColor = e($s['button_hover_border_color'] ?? '#98A2B3');
        $buttonFocusColor = e($s['button_focus_color'] ?? '#82BC21');
        $buttonVariantDefinitions = [
            'button-primary-text-color' => ['button_primary_text_color', '#111429'],
            'button-primary-background-color' => ['button_primary_background_color', (string)($s['color_primary'] ?? '#82BC21')],
            'button-primary-border-color' => ['button_primary_border_color', (string)($s['color_primary'] ?? '#82BC21')],
            'button-primary-hover-text-color' => ['button_primary_hover_text_color', '#111429'],
            'button-primary-hover-background-color' => ['button_primary_hover_background_color', (string)($s['color_primary'] ?? '#78AD1F')],
            'button-primary-hover-border-color' => ['button_primary_hover_border_color', (string)($s['color_primary'] ?? '#78AD1F')],
            'button-main-action-text-color' => ['button_main_action_text_color', (string)($s['color_success'] ?? '#2E7D32')],
            'button-main-action-background-color' => ['button_main_action_background_color', (string)($s['color_main_action_light'] ?? '#EAF6D5')],
            'button-main-action-border-color' => ['button_main_action_border_color', (string)($s['color_success'] ?? '#2E7D32')],
            'button-main-action-hover-text-color' => ['button_main_action_hover_text_color', '#FFFFFF'],
            'button-main-action-hover-background-color' => ['button_main_action_hover_background_color', (string)($s['color_success'] ?? '#2E7D32')],
            'button-main-action-hover-border-color' => ['button_main_action_hover_border_color', (string)($s['color_success'] ?? '#2E7D32')],
            'button-danger-text-color' => ['button_danger_text_color', '#FFFFFF'],
            'button-danger-background-color' => ['button_danger_background_color', (string)($s['color_danger'] ?? '#B42318')],
            'button-danger-border-color' => ['button_danger_border_color', (string)($s['color_danger'] ?? '#B42318')],
            'button-danger-hover-text-color' => ['button_danger_hover_text_color', '#FFFFFF'],
            'button-danger-hover-background-color' => ['button_danger_hover_background_color', (string)($s['color_danger'] ?? '#9E1F15')],
            'button-danger-hover-border-color' => ['button_danger_hover_border_color', (string)($s['color_danger'] ?? '#9E1F15')],
            'button-ghost-text-color' => ['button_ghost_text_color', '#111429'],
            'button-ghost-hover-text-color' => ['button_ghost_hover_text_color', '#111429'],
            'button-ghost-hover-background-color' => ['button_ghost_hover_background_color', '#F8FAFC'],
            'button-ghost-hover-border-color' => ['button_ghost_hover_border_color', '#D0D5DD'],
        ];
        $buttonVariantVariables = '';
        foreach ($buttonVariantDefinitions as $cssName => [$settingKey, $fallback]) {
            $buttonVariantVariables .= '--w-'.$cssName.':'.e($s[$settingKey] ?? $fallback).';';
        }
        $font = e($s['font_family'] ?? 'Montserrat');
        $headerLogoHeight = (int)($s['header_logo_height'] ?? 44);
        if ($headerLogoHeight < 10 || $headerLogoHeight > 240) {
            $headerLogoHeight = 44;
        }

        $mainNavItemSpacing = (int)($s['main_nav_item_spacing'] ?? 9);
        if ($mainNavItemSpacing < 2 || $mainNavItemSpacing > 24) {
            $mainNavItemSpacing = 9;
        }

        $buttonHeight = (int)($s['button_height_px'] ?? 44);
        if ($buttonHeight < 36 || $buttonHeight > 64) {
            $buttonHeight = 44;
        }
        $buttonFontSize = max(10, min(24, (int)($s['button_font_size_px'] ?? 14)));
        $buttonFontWeight = max(400, min(900, (int)($s['button_font_weight'] ?? 800)));
        $buttonLineHeight = max(100, min(180, (int)($s['button_line_height_percent'] ?? 115)));
        $buttonTextTransformValue = (string)($s['button_text_transform'] ?? 'none');
        $buttonTextTransform = in_array($buttonTextTransformValue, ['none', 'uppercase'], true) ? $buttonTextTransformValue : 'none';
        $buttonPaddingHorizontal = max(4, min(32, (int)($s['button_padding_horizontal_px'] ?? 16)));
        $buttonContentGap = max(0, min(20, (int)($s['button_content_gap_px'] ?? 8)));
        $buttonBorderWidth = max(0, min(4, (int)($s['button_border_width_px'] ?? 1)));
        $buttonBorderRadius = max(0, min(32, (int)($s['button_border_radius_px'] ?? 12)));
        $buttonIconSize = max(12, min(32, (int)($s['button_icon_size_px'] ?? 18)));
        $buttonShadowX = max(-32, min(32, (int)($s['button_shadow_x_px'] ?? 0)));
        $buttonShadowY = max(-32, min(32, (int)($s['button_shadow_y_px'] ?? 4)));
        $buttonShadowBlur = max(0, min(64, (int)($s['button_shadow_blur_px'] ?? 12)));
        $buttonShadowSpread = max(-16, min(32, (int)($s['button_shadow_spread_px'] ?? 0)));
        $buttonShadowColor = e($s['button_shadow_color'] ?? '#111429');
        $buttonShadowOpacity = max(0, min(100, (int)($s['button_shadow_opacity_percent'] ?? 12)));
        $buttonHoverLift = max(0, min(4, (int)($s['button_hover_lift_px'] ?? 1)));
        $buttonTransition = max(0, min(1000, (int)($s['button_transition_ms'] ?? 150)));
        $buttonFocusWidth = max(0, min(8, (int)($s['button_focus_width_px'] ?? 3)));
        $buttonDisabledOpacity = max(20, min(100, (int)($s['button_disabled_opacity_percent'] ?? 50))) / 100;

        $toastDuration = (int)($s['toast_duration_ms'] ?? 5000);
        if ($toastDuration < 1500 || $toastDuration > 30000) {
            $toastDuration = 5000;
        }

        $spacingValue = static function (mixed $value, int $fallback): int {
            $value = (int)$value;
            return $value >= 4 && $value <= 64 && $value % 4 === 0 ? $value : $fallback;
        };
        $spacingInline = $spacingValue($s['spacing_inline_px'] ?? null, 8);
        $spacingField = $spacingValue($s['spacing_field_px'] ?? null, 12);
        $spacingBlock = $spacingValue($s['spacing_block_px'] ?? null, 16);
        $spacingSection = $spacingValue($s['spacing_section_px'] ?? null, 24);
        $spacingPage = $spacingValue($s['spacing_page_px'] ?? null, 32);

        $loginLogoHeight = (int)($s['login_logo_height'] ?? 92);
        if ($loginLogoHeight < 40 || $loginLogoHeight > 260) {
            $loginLogoHeight = 92;
        }

        $tabDesignStyle = (string)($s['tab_design_style'] ?? 'modern');
        if (!in_array($tabDesignStyle, ['modern', 'underline', 'cards'], true)) {
            $tabDesignStyle = 'modern';
        }
        $tabDesignAlignment = (string)($s['tab_design_alignment'] ?? 'left');
        if (!in_array($tabDesignAlignment, ['left', 'stretch'], true)) {
            $tabDesignAlignment = 'left';
        }
        $tabDesignSize = (string)($s['tab_design_size'] ?? 'standard');
        if (!in_array($tabDesignSize, ['compact', 'standard'], true)) {
            $tabDesignSize = 'standard';
        }
        $tabBodyClasses = 'w-tabs-style-' . $tabDesignStyle . ' w-tabs-align-' . $tabDesignAlignment . ' w-tabs-size-' . $tabDesignSize;
        $actionAcceptRaw = (string)($s['project_action_color_accept'] ?? '#82BC21');
        $actionChangeRaw = (string)($s['project_action_color_change'] ?? '#FBBA02');
        $actionRejectRaw = (string)($s['project_action_color_reject'] ?? '#D93025');
        $contrastColor = static function (string $hex): string {
            $hex = ltrim($hex, '#');
            if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) { return '#111429'; }
            $r = hexdec(substr($hex, 0, 2));
            $g = hexdec(substr($hex, 2, 2));
            $b = hexdec(substr($hex, 4, 2));
            $luminance = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
            return $luminance > 0.58 ? '#111429' : '#FFFFFF';
        };
        $normalizeHexColor = static function (mixed $value, string $fallback): string {
            $candidate = strtoupper(trim((string)$value));
            return preg_match('/^#[0-9A-F]{6}$/', $candidate) ? $candidate : $fallback;
        };
        $chartRevenue = e($normalizeHexColor($s['chart_revenue_color'] ?? '', '#82BC21'));
        $chartMargin = e($normalizeHexColor($s['chart_margin_color'] ?? '', '#111429'));
        $chartTeamColors = [];
        $chartTeamDefaults = ['#82BC21','#111429','#2F6FA3','#E7A73D','#8B5FBF','#2A9D8F','#D96C6C','#65758B'];
        foreach ($chartTeamDefaults as $chartIndex => $chartFallback) {
            $chartTeamColors[] = e($normalizeHexColor($s['chart_team_color_'.($chartIndex + 1)] ?? '', $chartFallback));
        }
        $actionAccept = e($actionAcceptRaw);
        $actionChange = e($actionChangeRaw);
        $actionReject = e($actionRejectRaw);
        $actionAcceptText = e($contrastColor($actionAcceptRaw));
        $actionChangeText = e($contrastColor($actionChangeRaw));
        $actionRejectText = e($contrastColor($actionRejectRaw));

        // Nutzerauftrag 26.11.2026: einheitliche Livesuche-Verzögerung für alle Livesuchen (Einstellung „Livesuche“).
        try { $liveSearchDelay = \App\Services\LiveSearchDelaySettings::delay(\App\Core\Database::optionalPdo()); } catch (Throwable) { $liveSearchDelay = \App\Services\LiveSearchDelaySettings::DEFAULT_MS; }
        echo '<!doctype html><html lang="de" data-live-search-delay="' . (int)$liveSearchDelay . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>' . e($title) . '</title>';
        if (($s['seo_noindex_nofollow'] ?? '1') === '1') {
            echo '<meta name="robots" content="noindex,nofollow,noarchive,nosnippet">';
        }
        echo '<link rel="icon" href="' . e(\App\Tenancy\TenantBackendDesign::assetUrl('site_favicon', false) ?? \App\Services\LoginBranding::assetUrl('site_favicon', '/asset/favicon')) . '">';
        echo '<link rel="stylesheet" href="/storage/fonts/montserrat/montserrat-local.css?v=1">';
        echo '<link rel="stylesheet" href="/vendor/uikit/uikit.min.css">';
        echo '<style>:root{'
            . '--w-button-height:' . $buttonHeight . 'px;'
            . '--w-button-font-size:' . $buttonFontSize . 'px;'
            . '--w-button-font-weight:' . $buttonFontWeight . ';'
            . '--w-button-line-height:' . ($buttonLineHeight / 100) . ';'
            . '--w-button-text-transform:' . $buttonTextTransform . ';'
            . '--w-button-padding-horizontal:' . $buttonPaddingHorizontal . 'px;'
            . '--w-button-content-gap:' . $buttonContentGap . 'px;'
            . '--w-button-border-width:' . $buttonBorderWidth . 'px;'
            . '--w-button-border-radius:' . $buttonBorderRadius . 'px;'
            . '--w-button-icon-size:' . $buttonIconSize . 'px;'
            . '--w-button-shadow-x:' . $buttonShadowX . 'px;'
            . '--w-button-shadow-y:' . $buttonShadowY . 'px;'
            . '--w-button-shadow-blur:' . $buttonShadowBlur . 'px;'
            . '--w-button-shadow-spread:' . $buttonShadowSpread . 'px;'
            . '--w-button-shadow-color:' . $buttonShadowColor . ';'
            . '--w-button-shadow-opacity:' . $buttonShadowOpacity . '%;'
            . '--w-button-hover-lift:' . $buttonHoverLift . 'px;'
            . '--w-button-transition:' . $buttonTransition . 'ms;'
            . '--w-button-focus-width:' . $buttonFocusWidth . 'px;'
            . '--w-button-disabled-opacity:' . $buttonDisabledOpacity . ';'
            . '--w-button-text-color:' . $buttonTextColor . ';'
            . '--w-button-background-color:' . $buttonBackgroundColor . ';'
            . '--w-button-border-color:' . $buttonBorderColor . ';'
            . '--w-button-hover-text-color:' . $buttonHoverTextColor . ';'
            . '--w-button-hover-background-color:' . $buttonHoverBackgroundColor . ';'
            . '--w-button-hover-border-color:' . $buttonHoverBorderColor . ';'
            . '--w-button-focus-color:' . $buttonFocusColor . ';'
            . $buttonVariantVariables
            . '}</style>';
        echo '<style>:root{--w-primary:' . $primary . ';--w-color-main-action-light:' . $mainActionLight . ';--w-dark:' . $dark . ';--w-light:' . $light . ';--w-surface:' . $surface . ';--w-card-circle-background:' . $cardCircle . ';--w-text:' . $text . ';--w-color-success:' . $success . ';--w-color-warning:' . $warning . ';--w-color-danger:' . $danger . ';--w-color-info:' . $info . ';--w-font:"' . $font . '",Arial,sans-serif;--w-header-logo-height:' . $headerLogoHeight . 'px;--w-login-logo-height:' . $loginLogoHeight . 'px;--w-main-nav-item-spacing:' . $mainNavItemSpacing . 'px;--w-toast-duration:' . $toastDuration . 'ms;--w-gap-inline:' . $spacingInline . 'px;--w-gap-field:' . $spacingField . 'px;--w-gap-block:' . $spacingBlock . 'px;--w-gap-section:' . $spacingSection . 'px;--w-gap-page:' . $spacingPage . 'px;--w-action-positive:' . $actionAccept . ';--w-action-review:' . $actionChange . ';--w-action-negative:' . $actionReject . ';--w-action-on-positive:' . $actionAcceptText . ';--w-action-on-review:' . $actionChangeText . ';--w-action-on-negative:' . $actionRejectText . ';--w-chart-revenue:' . $chartRevenue . ';--w-chart-margin:' . $chartMargin . ';--w-chart-team-1:' . $chartTeamColors[0] . ';--w-chart-team-2:' . $chartTeamColors[1] . ';--w-chart-team-3:' . $chartTeamColors[2] . ';--w-chart-team-4:' . $chartTeamColors[3] . ';--w-chart-team-5:' . $chartTeamColors[4] . ';--w-chart-team-6:' . $chartTeamColors[5] . ';--w-chart-team-7:' . $chartTeamColors[6] . ';--w-chart-team-8:' . $chartTeamColors[7] . ';}</style>';
        echo '<link rel="stylesheet" href="/assets/admin/admin-pro.css?v=' . self::staticAssetVersion('assets/admin/admin-pro.css', '1456') . '">';
        echo '<link rel="stylesheet" href="/assets/admin/offer-pane.css?v=' . self::staticAssetVersion('assets/admin/offer-pane.css', '1') . '">';
        if (\App\Tenancy\TenantWorkspace::enabled()) {
            echo '<link rel="stylesheet" href="/assets/admin/tenant-workspace.css"><script src="/assets/admin/tenant-workspace.js" defer></script>';
            // Verknüpfte Mandantenkonten: Wechsel-Icon und Bestätigungsdialog (Inhaltsversion).
            echo '<link rel="stylesheet" href="/assets/admin/account-links.css?v=' . self::staticAssetVersion('assets/admin/account-links.css', '1') . '"><script src="/assets/admin/account-links.js?v=' . self::staticAssetVersion('assets/admin/account-links.js', '1') . '" defer' . (\App\Auth\AccountLinkService::sessionHasLinks(\App\Core\Database::pdo()) ? ' data-account-links="1"' : '') . '></script>';
        }
        echo '<link rel="stylesheet" href="/assets/admin/helpdesk.css?v=' . self::staticAssetVersion('assets/admin/helpdesk.css', '1') . '">';
        echo '<link rel="stylesheet" href="/assets/admin/editor-variables.css?v=' . self::staticAssetVersion('assets/admin/editor-variables.css', '1') . '"><script src="/assets/admin/editor-variables.js?v=' . self::staticAssetVersion('assets/admin/editor-variables.js', '1') . '"></script>';
        echo '<link rel="stylesheet" href="/assets/admin/company-picker.css?v=' . self::staticAssetVersion('assets/admin/company-picker.css', '1') . '"><script src="/assets/admin/company-picker.js?v=' . self::staticAssetVersion('assets/admin/company-picker.js', '1') . '"></script>';
        echo '<link rel="stylesheet" href="/assets/design-system/wc-design-system.css?v=' . self::staticAssetVersion('assets/design-system/wc-design-system.css', '1390') . '">';
        echo '<style>.uk-navbar-container.w-top,.w-top{background:' . $dark . ' !important;background-color:' . $dark . ' !important}.w-top .w-logo{height:' . $headerLogoHeight . 'px !important;width:auto !important;max-height:none !important;max-width:none !important}</style>';
        if (self::sysadminDebugModeActive()) {
            echo '<script>(function(){var events=[];window.__wDebugEvents=events;function cleanUrl(value){try{var url=new URL(String(value||""),window.location.href);return url.origin+url.pathname;}catch(e){return String(value||"").slice(0,500);}}function add(type,message,source,line,column,stack){events.push({time:new Date().toISOString(),type:type,message:String(message||"").slice(0,1000),source:cleanUrl(source),line:Number(line||0),column:Number(column||0),stack:String(stack||"").slice(0,1800)});if(events.length>30)events.shift();}window.addEventListener("error",function(event){if(event.target&&event.target!==window){var source=event.target.src||event.target.href||event.target.tagName||"Ressource";add("resource","Ressource konnte nicht geladen werden",source,0,0,"");return;}add("javascript",event.message,event.filename,event.lineno,event.colno,event.error&&event.error.stack);},true);window.addEventListener("unhandledrejection",function(event){var reason=event.reason;add("promise",reason&&reason.message?reason.message:reason,"",0,0,reason&&reason.stack);});})();</script>';
        }
        $filterMemoryRoute = trim((string)($GLOBALS['wenzel_admin_filter_memory_route'] ?? ''));
        $filterMemoryAttribute = $filterMemoryRoute !== '' ? ' data-w-filter-memory-route="' . e($filterMemoryRoute) . '"' : '';
        echo '</head><body class="wc-design-system ' . e($tabBodyClasses) . '"' . $filterMemoryAttribute . '>';
    }

    public static function htmlEnd(): void
    {
        echo '<button class="wc-back-to-top" type="button" data-wc-back-to-top aria-label="Zum Seitenanfang" title="Zum Seitenanfang" aria-hidden="true" tabindex="-1"><span aria-hidden="true" uk-icon="icon: chevron-up; ratio: 1.15"></span></button>';
        echo '<script>(function(){var path=window.location.pathname||"";var isWeMail=path==="/mail"||path==="/system/wemail";if(isWeMail){window.name="wenzel-wemail";}else if(window.name!=="wenzel-wemail"){window.name="wenzel-weconnect";}})();</script>';
        echo '<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script>';
        echo '<script src="/assets/admin/offer-pane.js?v=' . self::staticAssetVersion('assets/admin/offer-pane.js', '1') . '"></script>';
        echo '<script src="/assets/admin/global-toast.js?v=1351"></script><script src="/assets/admin/filter-memory.js?v=1375"></script>';
        // Schutz vor abgeschnittenen Formularen (13.11.2026); Grenze = PHP max_input_vars des Webservers.
        echo '<script src="/assets/admin/input-limit-guard.js?v=' . self::staticAssetVersion('assets/admin/input-limit-guard.js', '1') . '" data-max-input-vars="' . max(0, (int)ini_get('max_input_vars')) . '"></script>';
        echo '<script src="/vendor/editorjs/editorjs.umd.js?v=1"></script><script src="/vendor/editorjs/header.umd.js?v=1"></script><script src="/vendor/editorjs/list.umd.js?v=1"></script>';
        echo '<script src="/assets/admin/country-select.js?v=' . self::staticAssetVersion('assets/admin/country-select.js', '4') . '"></script><script src="/assets/admin/editorjs-init.js?v=' . self::staticAssetVersion('assets/admin/editorjs-init.js', '1461') . '"></script><script src="/assets/admin/mail-settings.js?v=347"></script><script src="/assets/admin/file-picker.js?v=' . self::staticAssetVersion('assets/admin/file-picker.js', '3') . '"></script><script src="/assets/admin/dropdown.js?v=1"></script><script src="/assets/admin/tag-picker.js?v=' . self::staticAssetVersion('assets/admin/tag-picker.js', '1') . '"></script><script src="/assets/admin/admin-footer-clock.js?v=' . self::staticAssetVersion('assets/admin/admin-footer-clock.js', '1') . '"></script><script src="/assets/admin/improvement-suggestions.js?v=' . self::staticAssetVersion('assets/admin/improvement-suggestions.js', '1') . '"></script><script src="/assets/admin/responsive-admin.js?v=' . self::staticAssetVersion('assets/admin/responsive-admin.js', '356') . '"></script><script src="/assets/admin/row-link.js?v=' . self::staticAssetVersion('assets/admin/row-link.js', '1') . '"></script>';
        if (self::sysadminDebugModeActive()) {
            echo '<script src="/assets/admin/debug-mode.js?v=' . self::staticAssetVersion('assets/admin/debug-mode.js', '1') . '"></script>';
        }
        echo '</body></html>';

        if (self::$htmlBufferActive) {
            $html = (string)ob_get_clean();
            self::$htmlBufferActive = false;
            echo self::formatHtmlSource($html);
        }
    }

    public static function nav(?array $user = null, string $activePath = ''): void
    {
        echo '<link rel="stylesheet" href="/assets/admin/tenant-toolbar.css?v=' . self::staticAssetVersion('assets/admin/tenant-toolbar.css', '1') . '"><script src="/assets/admin/tenant-toolbar.js?v=' . self::staticAssetVersion('assets/admin/tenant-toolbar.js', '1') . '" defer></script>';
        echo '<link rel="stylesheet" href="/assets/admin/navigation-panel.css?v=' . self::staticAssetVersion('assets/admin/navigation-panel.css', '1') . '"><script src="/assets/admin/navigation-panel.js?v=' . self::staticAssetVersion('assets/admin/navigation-panel.js', '1') . '" defer></script>';
        $activePath = $activePath ?: (parse_url($_SERVER['REQUEST_URI'] ?? '/system', PHP_URL_PATH) ?: '/system');
        $isSysadmin = $user && Auth::isSysadmin((int)($user['id'] ?? 0));
        $isSuperadmin = $user && Auth::isSuperadmin((int)($user['id'] ?? 0));

        $navigation = \App\Tenancy\TenantNavigationFilter::navigation(\App\Tenancy\TenantMenuPresentation::navigation(NavigationCatalog::groups($user), $user));
        $mainItems = array_merge(...array_values($navigation['main']['sections']));
        $customerItems = array_merge(...array_values($navigation['customers']['sections']));
        $controllingSections = $navigation['controlling']['sections'] ?? [''=>[]];
        $controllingItems = array_merge(...array_values($controllingSections));
        $leadSections = $navigation['leads']['sections'];
        $leadItems = array_merge(...array_values($leadSections));
        $offerSections = $navigation['offers']['sections'];
        $offerItems = array_merge(...array_values($offerSections));
        $toolItems = array_merge(...array_values($navigation['tools']['sections']));
        $settingsSections = $navigation['settings']['sections'];
        $settingsItems = array_merge(...array_values($settingsSections));

        if ($user && \App\Tenancy\TenantWorkspace::enabled()) {
            foreach ($offerSections as &$items) {
                foreach ($items as &$item) { $item[0] = \App\Views\TenantWorkspaceRenderer::offersUrl($item[0], $user); }
                unset($item);
            }
            unset($items);
        }
        $currentScope = trim((string)($_GET['scope'] ?? ''));
        $isActive = static function (string $href) use ($activePath, $currentScope): bool {
            $hrefPath = (string)(parse_url($href, PHP_URL_PATH) ?: $href);
            $hrefQuery = [];
            $queryString = (string)(parse_url($href, PHP_URL_QUERY) ?: '');
            if ($queryString !== '') { parse_str($queryString, $hrefQuery); }

            // Query-basierte Menüpunkte sauber unterscheiden, z. B. /system/offers?scope=mine.
            if (isset($hrefQuery['scope'])) {
                return rtrim($activePath, '/') === rtrim($hrefPath, '/') && $currentScope === (string)$hrefQuery['scope'];
            }
            if (isset($hrefQuery['status'])) {
                return rtrim($activePath, '/') === rtrim($hrefPath, '/') && trim((string)($_GET['status'] ?? '')) === (string)$hrefQuery['status'];
            }
            if ($hrefPath === '/system/offers') {
                return rtrim($activePath, '/') === '/system/offers' && $currentScope === '';
            }
            if ($hrefPath === '/system/leads') {
                return rtrim($activePath, '/') === '/system/leads' && $currentScope === '';
            }
            if ($hrefPath === '/system/tenders') {
                return rtrim($activePath, '/') === '/system/tenders' && trim((string)($_GET['status'] ?? '')) === '';
            }
            return rtrim($activePath, '/') === rtrim($hrefPath, '/') || ($hrefPath !== '/system' && str_starts_with(rtrim($activePath, '/') . '/', rtrim($hrefPath, '/') . '/'));
        };

        $controllingActive = false;
        foreach ($controllingItems as [$href]) {
            if ($isActive($href)) { $controllingActive = true; break; }
        }

        $customerActive = false;
        foreach ($customerItems as [$href]) {
            if ($isActive($href)) { $customerActive = true; break; }
        }
        if ($isActive('/system/customer-contact/edit') || $isActive('/system/customer-address/edit')) { $customerActive = true; }

        $leadActive = false;
        foreach ($leadItems as [$href]) {
            if ($isActive($href)) { $leadActive = true; break; }
        }

        $offerActive = false;
        foreach ($offerItems as [$href]) {
            if ($isActive($href)) { $offerActive = true; break; }
        }

        $toolsActive = false;
        foreach ($toolItems as [$href]) {
            if ($isActive($href)) { $toolsActive = true; break; }
        }

        $settingsActive = false;
        foreach ($settingsItems as [$href]) {
            if ($isActive($href)) { $settingsActive = true; break; }
        }
        $legacySettingsPaths = [
            '/system/offers/blocks',
            '/system/offers/services',
            '/system/offers/tariffs',
            '/system/offers/tariff-matrix',
            '/system/offers/matrix-admin',
        ];
        foreach ($legacySettingsPaths as $href) {
            if ($isActive($href)) { $settingsActive = true; $offerActive = false; break; }
        }

        $brandSettings = self::settings();
        $brandTitle = trim((string)($brandSettings['admin_brand_title'] ?? 'Wenzel Admin')) ?: 'Wenzel Admin';
        $brandSubtitle = trim((string)($brandSettings['admin_brand_subtitle'] ?? 'Angebots- und Kalkulationstool')) ?: 'Angebots- und Kalkulationstool';
        echo '<nav class="uk-navbar-container w-top uk-light"><div class="uk-container w-container" uk-navbar>';
        echo '<div class="uk-navbar-left"><a class="uk-navbar-item uk-logo" href="/system"><div class="w-brand-lockup"><img class="w-logo" src="' . e(self::assetUrl('main_logo_dark', '/asset/public-logo-dark')) . '" alt="' . e(\App\Tenancy\TenantBackendDesign::name('Wenzel')) . '"><div class="w-brand-copy"><strong>' . e($brandTitle) . '</strong><span>' . e($brandSubtitle) . '</span></div></div></a></div>';
        echo '<div class="uk-navbar-right"><ul class="uk-navbar-nav">';

        foreach ($mainItems as [$href, $label, $icon]) {
            if ($href === '/mail' && $user) { continue; }
            $newWindow = $href === '/mail' ? ' target="wenzel-wemail"' : '';
            echo '<li' . ($isActive($href) ? ' class="uk-active"' : '') . '><a href="' . e($href) . '"'.$newWindow.'><span class="w-nav-icon" uk-icon="' . e($icon) . '"></span><span>' . e($label) . '</span></a></li>';
        }

        // Nutzerauftrag 18.11.2026: Hauptpunkt „Controlling“ (Budget, Umsätze), nur mit mindestens einem berechtigten Unterpunkt.
        if ($controllingItems !== []) {
        $controllingHref = (string)$controllingItems[0][0];
        echo '<li' . ($controllingActive ? ' class="uk-active"' : '') . '>';
        echo '<a href="' . e($controllingHref) . '"><span class="w-nav-icon" uk-icon="album"></span><span>Controlling</span><span class="w-nav-parent-icon" uk-navbar-parent-icon></span></a>';
        echo '<div class="uk-navbar-dropdown w-navbar-dropdown wc-nav-panel wc-nav-panel--controlling">';
        echo '<div class="w-dropdown-intro"><strong>Controlling</strong><span>Budget und Umsätze</span></div><ul class="uk-nav uk-navbar-dropdown-nav">';
        foreach ($controllingSections as $sectionLabel => $sectionItems) {
            if ($sectionLabel !== '') echo '<li class="uk-nav-header">'.e($sectionLabel).'</li>';
            foreach ($sectionItems as [$href, $label, $icon]) echo SubmenuLinkRenderer::item($href, $label, $icon, $isActive($href));
        }
        echo '</ul></div></li>';
        }

        $customersHref = \App\Tenancy\TenantNavigationFilter::parent('/system/customers', $navigation['customers']['sections']);
        if ($customersHref !== null) {
        echo '<li' . ($customerActive ? ' class="uk-active"' : '') . '>';
        echo '<a href="' . e($customersHref) . '"><span class="w-nav-icon" uk-icon="users"></span><span>Kunden</span><span class="w-nav-parent-icon" uk-navbar-parent-icon></span></a>';
        echo '<div class="uk-navbar-dropdown w-navbar-dropdown wc-nav-panel wc-nav-panel--customers">';
        echo '<div class="w-dropdown-intro"><strong>Kunden</strong><span>Unternehmen, Ansprechpartner und Adressen</span></div><ul class="uk-nav uk-navbar-dropdown-nav">';
        foreach ($navigation['customers']['sections'] as $sectionLabel => $sectionItems) {
            if ($sectionLabel !== '') echo '<li class="uk-nav-header">'.e($sectionLabel).'</li>';
            foreach ($sectionItems as [$href, $label, $icon]) echo SubmenuLinkRenderer::item($href, $label, $icon, $isActive($href));
        }
        echo '</ul>' . \App\Views\RecentNavigationRenderer::columns() . '</div></li>';
        }

        $leadsHref = \App\Tenancy\TenantNavigationFilter::parent('/system/leads', $leadSections);
        if ($leadsHref !== null) {
        echo '<li' . ($leadActive ? ' class="uk-active"' : '') . '>';
        echo '<a href="' . e($leadsHref) . '"><span class="w-nav-icon" uk-icon="comments"></span><span>Leads</span><span class="w-nav-parent-icon" uk-navbar-parent-icon></span></a>';
        echo '<div class="uk-navbar-dropdown w-navbar-dropdown wc-nav-panel wc-nav-panel--leads"><div class="w-dropdown-intro"><strong>Leads</strong><span>Aktivitäten und Termine</span></div>';
        foreach ($leadSections as $sectionLabel => $sectionItems) {
            echo '<ul class="uk-nav uk-navbar-dropdown-nav wc-nav-lead-section">';
            if ($sectionLabel !== '' && $sectionLabel !== 'Leads') {
                echo '<li class="wc-nav-lead-heading">' . e($sectionLabel) . '</li>';
            }
            foreach ($sectionItems as [$href, $label, $icon]) {
                echo SubmenuLinkRenderer::item($href, $label, $icon, $isActive($href));
            }
            echo '</ul>';
        }
        echo \App\Views\RecentNavigationRenderer::leadColumn();
        echo '</div></li>';
        }

        $offersMainHref = \App\Tenancy\TenantNavigationFilter::parent($user ? \App\Views\TenantWorkspaceRenderer::offersUrl('/system/offers?scope=mine', $user) : '/system/offers?scope=mine', $offerSections);
        if ($offersMainHref !== null) {
        echo '<li' . ($offerActive ? ' class="uk-active"' : '') . '>';
        echo '<a href="' . e($offersMainHref) . '"><span class="w-nav-icon" uk-icon="file-text"></span><span>Angebote</span><span class="w-nav-parent-icon" uk-navbar-parent-icon></span></a>';
        echo '<div class="uk-navbar-dropdown w-navbar-dropdown wc-nav-panel wc-nav-mega wc-nav-mega--offers">';
        echo '<div class="w-dropdown-intro wc-nav-mega__intro"><strong>Angebote</strong><span>Angebote, Preisanfragen und Ausschreibungen zentral bearbeiten</span></div>';
        echo '<div class="wc-nav-mega__grid">';
        foreach ($offerSections as $sectionLabel => $sectionItems) {
            echo '<div class="wc-nav-mega__section"><div class="wc-nav-mega__title">' . e($sectionLabel) . '</div><ul class="uk-nav uk-navbar-dropdown-nav">';
            foreach ($sectionItems as [$href, $label, $icon]) {
                echo SubmenuLinkRenderer::item($href, $label, $icon, $isActive($href));
            }
            echo '</ul></div>';
        }
        echo '</div></div></li>';
        }

        $toolsHref = \App\Tenancy\TenantNavigationFilter::parent('/system/tools/fuel-table', $navigation['tools']['sections']);
        if ($toolsHref !== null) {
        echo '<li' . ($toolsActive ? ' class="uk-active"' : '') . '>';
        echo '<a href="' . e($toolsHref) . '"><span class="w-nav-icon" uk-icon="grid"></span><span>Tools</span><span class="w-nav-parent-icon" uk-navbar-parent-icon></span></a>';
        echo '<div class="uk-navbar-dropdown w-navbar-dropdown wc-nav-panel wc-nav-panel--tools w-tools-navbar-dropdown">';
        echo '<div class="w-dropdown-intro"><strong>Tools</strong><span>Aktuelle Tabellen und Berechnungen</span></div>';
        $hasToolGroups = array_keys($navigation['tools']['sections']) !== [''];
        $toolColumns = !$hasToolGroups ? array_chunk($toolItems, max(1, (int)ceil(count($toolItems) / 3))) : $navigation['tools']['sections'];
        foreach ($toolColumns as $sectionLabel => $columnItems) {
            echo '<ul class="uk-nav uk-navbar-dropdown-nav wc-nav-tool-section">';
            if ($hasToolGroups && (string)$sectionLabel !== '') echo '<li class="uk-nav-header">'.e($sectionLabel).'</li>';
            foreach ($columnItems as [$href, $label, $icon]) {
                echo SubmenuLinkRenderer::item($href, $label, $icon, $isActive($href));
            }
            echo '</ul>';
        }
        echo '</div></li>';
        }

        echo '</ul>';

        $helpVisible = false;
        try { $helpVisible = HelpService::canOpenCenter($user); } catch (Throwable) { $helpVisible = false; }

        $userItems = [];
        $userActive = false;
        if ($user) {
            $userItems = [
                ['/system/profile', 'Meine Benutzerdaten', 'user'],
                ['/system/view-settings', 'Ansichtseinstellungen', 'settings'],
                ['/system/leads/mail-accounts', 'Microsoft-Mailkonten', 'mail'],
            ];
            if (Auth::can('customers.view')) { $userItems[] = ['/system/address-book-sync', 'Adressbuch-Synchronisierung', 'refresh']; }
            if ($helpVisible) { $userItems[] = ['/system/help', 'Hilfe & Handbuch', 'question']; }
            if ($isSysadmin && \App\Http\Controller\TenantDesignController::enabled()) { $userItems[] = ['/system/settings/tenant-design', 'Mandantendesign & Menüstruktur', 'paint-bucket']; }
            if ($isSuperadmin) { $userItems[] = ['/system/system/view-as-role', 'Ansicht als Funktion', 'eye']; }
            if ($isSysadmin) { $userItems[] = ['/system/system/test-500', '500-Fehlerseite testen', 'bolt']; }
            $userItems = \App\Tenancy\TenantNavigationFilter::items($userItems);
            foreach ($userItems as [$href]) {
                if ($isActive($href)) { $userActive = true; break; }
            }
        }

        if ($user) {
            $name = trim((string)($user['name'] ?? $user['username'] ?? 'A'));
            $nameParts = preg_split('/\s+/u', $name !== '' ? $name : 'A');
            $initial = mb_strtoupper(mb_substr($nameParts[0], 0, 1) . (count($nameParts) > 1 ? mb_substr($nameParts[count($nameParts) - 1], 0, 1) : ''));
            echo '<div class="wc-nav-actions">';
            if (\App\Tenancy\TenantNavigationFilter::allows('/system/workspace/search')) echo (new \App\Views\ViewRenderer())->render('workspace/search-trigger');
            if (Auth::can('customers.edit') && \App\Tenancy\TenantNavigationFilter::allows('/mail')) {
                echo '<a class="wc-nav-control wc-nav-mail" href="/mail" target="wenzel-wemail" title="WeMail öffnen" aria-label="WeMail öffnen"><span uk-icon="mail" aria-hidden="true"></span></a>';
            }
            echo \App\Views\TenantWorkspaceRenderer::render($user);
            if (Auth::can('offers.templates') && \App\Tenancy\TenantNavigationFilter::allows('/system/settings/offers')) {
                echo '<div class="wc-nav-settings">';
                echo '<button type="button" class="wc-nav-control' . ($settingsActive ? ' uk-active' : '') . '" title="Einstellungen" aria-label="Einstellungsmenü öffnen" aria-controls="wc-settings-menu" aria-haspopup="true"><span uk-icon="cog" aria-hidden="true"></span></button>';
                echo '<div id="wc-settings-menu" class="uk-navbar-dropdown w-navbar-dropdown w-settings-dropdown wc-nav-panel" uk-drop="mode: click; pos: bottom-right">';
                echo '<div class="w-dropdown-intro"><strong>Einstellungen</strong></div><ul class="uk-nav uk-navbar-dropdown-nav">';
                echo SubmenuLinkRenderer::item('/system/settings/offers', 'Einstellungen', 'settings', $settingsActive);
                echo '</ul><div class="w-settings-dropdown-grid">';
                echo (new \App\Views\ViewRenderer())->render('navigation/settings-sections', ['settingsSections'=>$settingsSections, 'mobile'=>false, 'isActive'=>$isActive]);
                echo '</div></div></div>';
            }
            echo '<details class="w-user-menu">';
            echo '<summary class="w-user-pill w-user-pill--initials" title="' . e($name) . '" aria-label="Benutzermenü öffnen: ' . e($name) . '">';
            echo '<span class="w-user-avatar" aria-hidden="true">' . e($initial) . '</span>';
            echo '</summary>';
            echo '<div class="w-user-dropdown">';
            echo '<div class="w-user-dropdown-head"><span class="w-user-avatar">' . e($initial) . '</span><div><strong>' . e($name) . '</strong><span>Angemeldeter Benutzer</span></div></div>';
            echo '<ul class="uk-nav uk-dropdown-nav">';
            foreach ($userItems as [$href, $label, $icon]) {
                echo SubmenuLinkRenderer::item($href, $label, $icon, $href !== '/system/settings/tenant-design' && $isActive($href));
            }
            echo '<li class="uk-nav-divider"></li><li><a class="w-user-logout" href="/system/logout"><span uk-icon="sign-out"></span><span>Abmelden</span></a></li>';
            echo '</ul>';
            echo '</div></details></div>';
        }

        echo '<a class="uk-navbar-toggle w-mobile-btn" uk-navbar-toggle-icon href="#w-offcanvas" uk-toggle aria-label="Hauptmenü öffnen" aria-controls="w-offcanvas"></a>';
        echo '</div></div></nav>';

        echo '<div id="w-offcanvas" uk-offcanvas="overlay:true; flip:true"><div class="uk-offcanvas-bar">';
        echo '<img src="' . e(self::assetUrl('main_logo_dark', '/asset/public-logo-dark')) . '" style="max-height:42px;display:block" alt="' . e(\App\Tenancy\TenantBackendDesign::name('Wenzel')) . '">';
        echo '<div class="wc-mobile-nav-actions"><div class="wc-nav-actions" data-mobile-nav-actions></div></div>';
        echo '<ul class="uk-nav uk-nav-default uk-margin-top">';
        $mobileGroups = $controllingItems !== [] ? ['controlling' => ['title'=>'Controlling', 'icon'=>'album', 'active'=>$controllingActive, 'sections'=>$controllingSections]] : [];
        $mobileGroups += [
            'customers' => ['title'=>'Kunden', 'icon'=>'users', 'active'=>$customerActive, 'sections'=>$navigation['customers']['sections']],
            'leads' => ['title'=>'Leads', 'icon'=>'comments', 'active'=>$leadActive, 'sections'=>$leadSections],
            'offers' => ['title'=>'Angebote', 'icon'=>'file-text', 'active'=>$offerActive, 'sections'=>$offerSections],
        ];
        if ($user && Auth::can('offers.templates') && \App\Tenancy\TenantNavigationFilter::allows('/system/settings/offers')) {
            $mobileGroups['settings'] = ['title'=>'Einstellungen', 'icon'=>'settings', 'active'=>$settingsActive, 'sections'=>$settingsSections];
        }
        $mobileGroups['tools'] = ['title'=>'Tools', 'icon'=>'grid', 'active'=>$toolsActive, 'sections'=>$navigation['tools']['sections']];
        if ($user) {
            $mobileGroups['user'] = ['title'=>'Benutzermenü', 'icon'=>'user', 'active'=>$userActive, 'sections'=>[''=>$userItems], 'userName'=>$name];
        }
        $mobileGroups = \App\Tenancy\TenantNavigationFilter::mobileGroups($mobileGroups);
        echo (new \App\Views\ViewRenderer())->render('navigation/mobile-groups', ['mainItems'=>$mainItems, 'groups'=>$mobileGroups, 'isActive'=>$isActive]);
        if (!$user) { echo '<li class="uk-nav-divider"></li><li><a href="/system/logout">Logout</a></li>'; }
        echo '</ul></div></div>';
    }

    /** @param array{src: string, alt?: string}|null $headerLogo */
    public static function pageStart(string $title, string $subtitle = '', ?array $user = null, ?string $kicker = null, bool $compact = false, ?array $subtitleBadge = null, bool $subtitleAsBadge = false, string $subtitleStatus = 'neutral', ?array $headerLogo = null): void
    {
        $kicker = PageHeaderContext::kicker((string)($_SERVER['REQUEST_URI'] ?? '/system'), $kicker);
        self::htmlStart($title);
        self::nav($user);
        $viewRole = null;
        $impersonatedUser = null;
        $originUser = null;
        try {
            if ($user && Auth::isSuperadmin((int)($user['id'] ?? 0)) && method_exists(Auth::class, 'viewAsRole')) {
                $viewRole = Auth::viewAsRole();
            }
            if (method_exists(Auth::class, 'impersonatingUser')) {
                $impersonatedUser = Auth::impersonatingUser();
                $originUser = Auth::impersonationOriginUser();
            }
        } catch (Throwable) {
            $viewRole = null;
            $impersonatedUser = null;
            $originUser = null;
        }
        if ($viewRole) {
            echo '<div class="uk-container w-container uk-margin-top"><div class="uk-alert-warning" uk-alert><strong>Prüfansicht aktiv:</strong> System wird angezeigt als <strong>' . e((string)($viewRole['name'] ?? 'Rolle')) . '</strong>. <a href="/system/system/view-as-role" class="uk-link-reset"><u>ändern/beenden</u></a></div></div>';
        }
        if ($impersonatedUser) {
            $originLabel = trim((string)($originUser['name'] ?? $originUser['username'] ?? '')) ?: 'Superadmin';
            $targetLabel = trim((string)($impersonatedUser['name'] ?? $impersonatedUser['username'] ?? '')) ?: 'dieser Nutzer';
            echo '<div class="uk-container w-container uk-margin-top"><div class="uk-alert-warning" uk-alert><strong>Impersonation aktiv:</strong> Sie arbeiten derzeit als <strong>' . e($targetLabel) . '</strong>. <a href="/system/system/impersonate/stop" class="uk-link-reset"><u>zurück zu ' . e($originLabel) . '</u></a></div></div>';
        }
        $headerAsideHtml = trim((string)($GLOBALS['wenzel_page_header_aside_html'] ?? ''));
        unset($GLOBALS['wenzel_page_header_aside_html']);
        $headerAsideHtml = trim(SettingsNavigation::backButton((string)($_SERVER['REQUEST_URI'] ?? '')) . ' ' . $headerAsideHtml);
        $helpVisible = false;
        try { $helpVisible = HelpService::canShowContext((string)($_SERVER['REQUEST_URI'] ?? '/system'), $user); } catch (Throwable) { $helpVisible = false; }
        if ($helpVisible && \App\Tenancy\TenantNavigationFilter::allows('/system/help/context')) {
            $helpPath = (string)($_SERVER['REQUEST_URI'] ?? '/system');
            $helpButton = '<a class="w-help-context-button wc-helper-icon" href="/system/help/context?path=' . rawurlencode($helpPath) . '" data-help-context-open aria-label="Hilfe zu dieser Seite öffnen" title="Hilfe zu dieser Seite"><span class="w-help-context-symbol wc-helper-icon__symbol" aria-hidden="true">?</span></a>';
            $headerAsideHtml = trim($headerAsideHtml . ' ' . $helpButton);
        }
        echo '<main class="uk-container w-container uk-margin-large-top uk-margin-large-bottom">';
        $hasHeaderLogo = trim((string)($headerLogo['src'] ?? '')) !== '';
        echo '<header class="w-page-hero wc-page-header'.($compact ? ' wc-page-header--compact' : '').($hasHeaderLogo ? ' wc-page-header--with-logo' : '').'"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">' . e($kicker) . '</div><h1 class="w-page-title wc-page-header__title">' . e($title) . '</h1>';
        if ($subtitle !== '' || $subtitleBadge !== null) {
            echo '<p class="w-page-subtitle wc-page-header__subtitle">' . ($subtitleAsBadge ? Ui::badge($subtitle, $subtitleStatus) : e($subtitle));
            if ($subtitleBadge !== null) {
                echo ($subtitle !== '' ? ' · ' : '').Ui::badge((string)($subtitleBadge['label'] ?? ''), (string)($subtitleBadge['status'] ?? 'neutral'), (string)($subtitleBadge['icon'] ?? ''));
            }
            echo '</p>';
        }
        echo '</div>';
        if ($hasHeaderLogo) {
            echo '<div class="w-page-header-logo wc-page-header__logo"><img src="'.e((string)$headerLogo['src']).'" alt="'.e((string)($headerLogo['alt'] ?? '')).'"></div>';
        }
        if ($headerAsideHtml !== '') {
            echo '<div class="wc-page-header__actions w-page-header-aside">'.$headerAsideHtml.'</div>';
        }
        echo '</header>';
        \App\Views\WorkspaceRenderer::render();
        // Grundmandant GM-1 (decision GM1-E2, 25.11.2026): shared catalogues apply to every tenant.
        if (\App\Tenancy\TenantBaseCatalog::isCatalog((string)($_SERVER['REQUEST_URI'] ?? ''))) {
            echo '<div class="uk-alert-primary w-base-catalog-notice" uk-alert role="note" data-w-toast-ignore="1"><strong>Gemeinsamer Katalog</strong> – Änderungen gelten für alle Mandanten.</div>';
        }
        if (isset($_GET['improvement_saved'])) {
            $sysadminMailFailed = isset($_GET['improvement_mail_failed']);
            $confirmationFailed = isset($_GET['improvement_confirmation_failed']);
            if ($sysadminMailFailed || $confirmationFailed) {
                $failedDeliveries = [];
                if ($sysadminMailFailed) { $failedDeliveries[] = 'die Sysadmin-Benachrichtigung'; }
                if ($confirmationFailed) { $failedDeliveries[] = 'Ihre Eingangsbestätigung'; }
                echo '<div class="uk-alert-warning" uk-alert><strong>Verbesserungsvorschlag gespeichert.</strong> '.e(ucfirst(implode(' und ', $failedDeliveries))).' konnte nicht zugestellt werden. Der Fehler ist in der Verwaltung protokolliert.</div>';
            } else {
                echo '<div class="uk-alert-success" uk-alert><strong>Verbesserungsvorschlag gesendet.</strong> Die Sysadmins wurden informiert und Sie erhalten eine Eingangsbestätigung per E-Mail.</div>';
            }
        }
    }

    private static function renderSysadminDebugPanel(array $user): void
    {
        $requestUri = (string)($_SERVER['REQUEST_URI'] ?? '/system');
        $route = (string)(parse_url($requestUri, PHP_URL_PATH) ?: '/system');
        $query = (string)(parse_url($requestUri, PHP_URL_QUERY) ?: '');
        $queryKeys = [];
        if ($query !== '') {
            parse_str($query, $queryValues);
            $queryKeys = array_map('strval', array_keys($queryValues));
        }
        $startedAt = (float)($GLOBALS['__wenzel_request_started'] ?? $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
        $durationMs = max(0, (microtime(true) - $startedAt) * 1000);
        $peakMemoryMb = memory_get_peak_usage(true) / 1024 / 1024;
        $databaseStatus = 'nicht geprüft';
        try {
            Database::pdo()->query('SELECT 1')->fetchColumn();
            $databaseStatus = 'erreichbar';
        } catch (Throwable) {
            $databaseStatus = 'nicht erreichbar';
        }
        $lastError = error_get_last();
        $lastErrorText = 'Kein PHP-Fehler in dieser Anfrage erfasst';
        if (is_array($lastError)) {
            $message = (string)($lastError['message'] ?? 'Unbekannter PHP-Fehler');
            foreach (array_filter([dirname(__DIR__, 2), (string)($_SERVER['DOCUMENT_ROOT'] ?? '')]) as $privatePath) {
                $message = str_replace($privatePath, '[APP]', $message);
            }
            $lastErrorText = 'Typ '.(int)($lastError['type'] ?? 0).' · '.$message;
        }
        $requestId = strtoupper(substr(hash('sha256', $route.'|'.$startedAt.'|'.(int)($user['id'] ?? 0)), 0, 12));
        $serverRows = [
            'Request-ID' => $requestId,
            'Route' => $route,
            'Methode / HTTP' => (string)($_SERVER['REQUEST_METHOD'] ?? 'GET').' / '.(string)(http_response_code() ?: 200),
            'Query-Felder' => $queryKeys ? implode(', ', $queryKeys) : 'keine',
            'Build-ID' => defined('WENZEL_BUILD_ID') ? (string)constant('WENZEL_BUILD_ID') : 'nicht definiert',
            'Seitenarchitektur' => PageRuntime::architectureLabel(),
            'PHP / SAPI' => PHP_VERSION.' / '.PHP_SAPI,
            'PDO-Treiber' => class_exists(\PDO::class) ? (implode(', ', \PDO::getAvailableDrivers()) ?: 'keine') : 'PDO fehlt',
            'OPcache' => function_exists('opcache_get_status') && (bool)((opcache_get_status(false)['opcache_enabled'] ?? false)) ? 'aktiv' : 'inaktiv / unbekannt',
            'Datenbank' => $databaseStatus,
            'Laufzeit bisher' => number_format($durationMs, 1, ',', '.').' ms',
            'Peak Memory' => number_format($peakMemoryMb, 1, ',', '.').' MB',
            'Serverzeit' => date('d.m.Y H:i:s T'),
            'Benutzer-ID' => (string)((int)($user['id'] ?? 0)),
        ];
        echo '<section class="w-debug-panel" id="sysadmin-debug" data-debug-panel><div class="w-debug-panel-head"><div><div class="w-debug-eyebrow">Nur für Sysadmins · Sitzung aktiv</div><h2>Debug-Modus</h2><p>Technische Diagnose ohne Passwörter, Tokens, Cookies und Parameterwerte.</p></div><div class="w-actions"><button class="uk-button uk-button-default uk-button-small" type="button" data-debug-refresh><span uk-icon="refresh"></span> Clientdaten aktualisieren</button><button class="uk-button uk-button-default uk-button-small" type="button" data-debug-copy><span uk-icon="copy"></span> Diagnose kopieren</button></div></div>';
        echo '<div class="uk-grid-small uk-child-width-1-2@l" uk-grid><div><div class="w-debug-card"><h3>Server & Anfrage</h3><dl class="w-debug-list">';
        foreach ($serverRows as $label=>$value) { echo '<div><dt>'.e($label).'</dt><dd>'.e($value).'</dd></div>'; }
        echo '</dl></div></div><div><div class="w-debug-card"><h3>Browser & Darstellung</h3><dl class="w-debug-list"><div><dt>Seite</dt><dd data-debug-client="page">wird ermittelt</dd></div><div><dt>Vorherige Seite</dt><dd data-debug-client="referrer">wird ermittelt</dd></div><div><dt>Viewport / Bildschirm</dt><dd data-debug-client="viewport">wird ermittelt</dd></div><div><dt>Browser</dt><dd data-debug-client="user_agent">wird ermittelt</dd></div><div><dt>Sprache / Zeitzone</dt><dd data-debug-client="locale">wird ermittelt</dd></div><div><dt>Netzwerkstatus</dt><dd data-debug-client="network">wird ermittelt</dd></div><div><dt>Navigation</dt><dd data-debug-client="navigation">wird ermittelt</dd></div><div><dt>DOM-Elemente</dt><dd data-debug-client="dom">wird ermittelt</dd></div></dl></div></div></div>';
        echo '<div class="w-debug-card uk-margin-small-top"><div class="uk-flex uk-flex-between uk-flex-middle"><h3>Erfasste Browserfehler</h3><span class="uk-label w-badge-inactive" data-debug-error-count>0</span></div><pre data-debug-errors>Keine JavaScript-, Promise- oder Ressourcenfehler seit Beginn dieser Seitenanfrage erfasst.</pre></div>';
        echo '<div class="w-debug-card uk-margin-small-top"><h3>Letzter PHP-Hinweis dieser Anfrage</h3><pre>'.e($lastErrorText).'</pre></div><textarea data-debug-copy-source hidden></textarea></section>';
    }

    private static function adminFooterTextHtml(array $settings, ?array $user): string
    {
        $company = trim((string)($settings['admin_footer_company_name'] ?? 'Wenzel Kalkulation')) ?: 'Wenzel Kalkulation';
        $template = trim((string)($settings['admin_footer_template'] ?? ''));
        if ($template === '') {
            $template = '{company} · Professioneller Admin-Bereich · {username} · {date} · {time}';
        }
        $username = trim((string)($user['username'] ?? '')) ?: '—';
        $timezone = defined('WENZEL_APP_TIMEZONE') ? (string)constant('WENZEL_APP_TIMEZONE') : 'Europe/Vienna';
        $aliases = [
            'company'=>'company', 'company_name'=>'company', 'firmenname'=>'company',
            'username'=>'username', 'user'=>'username', 'benutzername'=>'username',
            'date'=>'date', 'datum'=>'date', 'time'=>'time', 'uhrzeit'=>'time',
        ];
        $template = preg_replace_callback(
            '/\{\{\s*([a-z_]+)\s*\}\}|\{\s*([a-z_]+)\s*\}/i',
            static function (array $match) use ($aliases): string {
                $name = strtolower((string)(($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '')));
                return isset($aliases[$name]) ? '{'.$aliases[$name].'}' : (string)$match[0];
            },
            $template
        ) ?? $template;
        $parts = preg_split('/(\{(?:company|username|date|time)\})/i', $template, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$template];
        $html = '';
        foreach ($parts as $part) {
            $key = preg_match('/^\{(company|username|date|time)\}$/i', $part, $placeholderMatch)
                ? strtolower((string)$placeholderMatch[1])
                : '';
            $html .= match ($key) {
                'company' => e($company),
                'username' => e($username),
                'date' => '<time class="w-footer-live-clock" data-admin-footer-date data-timezone="'.e($timezone).'" datetime="'.e(date(DATE_ATOM)).'">'.e(date('d.m.Y')).'</time>',
                'time' => '<time class="w-footer-live-clock" data-admin-footer-clock data-timezone="'.e($timezone).'" datetime="'.e(date(DATE_ATOM)).'">'.e(date('H:i:s')).'</time>',
                default => e($part),
            };
        }
        return $html;
    }

    public static function pageEnd(): void
    {
        $isNewStructure = PageRuntime::isNewStructure();
        $architectureClass = $isNewStructure ? 'uk-label-success' : 'uk-label-warning';
        $architectureStatus = '';
        $user = null;
        $isSysadmin = false;
        try {
            $user = Auth::user();
            $isSysadmin = $user && Auth::isSysadmin((int)($user['id'] ?? 0));
            if ($isSysadmin) {
                $architectureStatus = ' · <span class="uk-label '.$architectureClass.'" title="Technische Seitenarchitektur">'.PageRuntime::architectureLabel().'</span>';
            }
        } catch (Throwable) {
            $architectureStatus = '';
            $user = null;
            $isSysadmin = false;
        }
        $debugActive = $isSysadmin && self::sysadminDebugModeActive();
        $footerTextHtml = self::adminFooterTextHtml(self::settings(), is_array($user) ? $user : null);
        $csrf = htmlspecialchars(\csrf_token(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $returnPath = htmlspecialchars((string)($_SERVER['REQUEST_URI'] ?? '/system'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        echo '<div class="uk-margin-large-top w-footer-note"><span>'.$footerTextHtml.$architectureStatus.(\App\Tenancy\TenantNavigationFilter::allows('/system/impressum') ? ' · <a href="/system/impressum">Impressum</a>' : '').'</span><div class="w-actions">';
        if ($isSysadmin) {
            echo '<form method="post" action="/system/system/debug-mode" class="uk-display-inline"><input type="hidden" name="_csrf" value="'.$csrf.'"><input type="hidden" name="enabled" value="'.($debugActive ? '0' : '1').'"><input type="hidden" name="return_path" value="'.$returnPath.'"><button class="uk-button uk-button-small '.($debugActive ? 'uk-button-danger' : 'uk-button-default').'" type="submit"><span uk-icon="'.($debugActive ? 'close' : 'bug').'"></span> Debug-Modus '.($debugActive ? 'beenden' : 'aktivieren').'</button></form>';
        }
        if (\App\Tenancy\TenantNavigationFilter::allows('/system/improvement-suggestions/create')) echo '<button class="uk-button uk-button-default uk-button-small w-improvement-open" type="button" data-improvement-open><span uk-icon="comment"></span> Verbesserung vorschlagen</button>';
        echo '</div></div>';
        if ($isSysadmin && Auth::viewAsRoleId() === null) {
            echo '<div class="w-actions uk-margin-small-top" data-page-screenshot-controls>' . Ui::button('Screenshot kopieren', '', 'secondary', 'camera', [
                'data-page-screenshot' => '1',
                'data-renderer-src' => '/vendor/html2canvas-pro/html2canvas-pro-2.5.2.min.js?v=' . self::staticAssetVersion('vendor/html2canvas-pro/html2canvas-pro-2.5.2.min.js', '2.5.2'),
                'title' => 'Ganze Seite als Bild in die Zwischenablage kopieren',
            ]) . '<span class="w-small w-muted" role="status" aria-live="polite" data-page-screenshot-status></span></div>';
            echo '<script defer src="/assets/admin/page-screenshot.js?v=' . self::staticAssetVersion('assets/admin/page-screenshot.js', '1') . '"></script>';
        }
        if ($debugActive && is_array($user)) { self::renderSysadminDebugPanel($user); }
        echo '</main>';
        $helpVisible = false;
        try { $helpVisible = HelpService::canOpenCenter(is_array($user) ? $user : null); } catch (Throwable) { $helpVisible = false; }
        if ($helpVisible) {
            echo '<div class="w-help-drawer-backdrop" data-help-drawer-backdrop hidden></div><aside class="w-help-drawer" data-help-drawer aria-hidden="true" aria-label="Kontextbezogene Hilfe"><div class="w-help-drawer__head"><div><span class="w-help-drawer__eyebrow">Hilfe zu dieser Seite</span><h2 data-help-drawer-title>Hilfe</h2></div><button class="uk-button uk-button-text" type="button" data-help-drawer-close aria-label="Hilfe schließen"><span uk-icon="close"></span></button></div><div class="w-help-drawer__body" data-help-drawer-body><div class="w-help-loading">Hilfe wird geladen …</div></div><div class="w-help-drawer__foot"><a class="uk-button w-primary" href="/system/help" data-help-full-article>Vollständigen Artikel öffnen</a><a class="uk-button uk-button-text" href="/system/help" data-help-edit hidden><span uk-icon="pencil"></span> Hilfe bearbeiten</a><button class="uk-button uk-button-text w-improvement-open" type="button" data-improvement-open>Problem melden</button></div></aside><script src="/assets/admin/helpdesk.js?v=' . self::staticAssetVersion('assets/admin/helpdesk.js', '1') . '"></script>';
        }
        echo '<div id="w-improvement-modal" class="uk-flex-top" uk-modal><div class="uk-modal-dialog uk-margin-auto-vertical w-improvement-dialog"><button class="uk-modal-close-default" type="button" uk-close aria-label="Schließen"></button><form id="w-improvement-form" method="post" action="/system/improvement-suggestions/create" enctype="multipart/form-data" data-improvement-form><input type="hidden" name="_csrf" value="'.$csrf.'"><input type="hidden" name="page_url" data-improvement-page-url><input type="hidden" name="page_path" data-improvement-page-path><input type="hidden" name="return_path" data-improvement-return-path><input type="hidden" name="client_metadata" data-improvement-metadata><input type="hidden" name="description_payload" data-improvement-description-payload><div class="uk-modal-header"><h2 class="uk-modal-title">Verbesserung vorschlagen</h2><p class="w-card-subtitle uk-margin-remove">Seitenlink und technische Browserdaten werden automatisch ergänzt.</p></div><div class="uk-modal-body" uk-overflow-auto><div class="uk-grid-small" uk-grid><div class="uk-width-1-3@m"><label>Kategorie</label><select class="uk-select" name="category"><option value="improvement">Verbesserung</option><option value="bug">Fehler</option><option value="usability">Bedienung</option><option value="other">Sonstiges</option></select></div><div class="uk-width-2-3@m"><label>Titel *</label><input class="uk-input" name="subject" maxlength="190" required placeholder="Kurze Zusammenfassung"></div><div class="uk-width-1-1"><label>Beschreibung *</label><textarea class="uk-textarea" name="description" rows="7" maxlength="10000" required data-editorjs="off" data-plain-text="1" data-improvement-description placeholder="Was soll verbessert werden? Wie sollte es funktionieren?"></textarea></div><div class="uk-width-1-1"><label>Aufgerufen von</label><input class="uk-input" readonly data-improvement-page-display></div><div class="uk-width-1-1"><div class="w-improvement-screenshot-head"><div><strong>Screenshot der gesamten Seite</strong><div class="w-small w-muted" data-improvement-capture-status>Beim Öffnen wird der aktuelle Tab vollständig von oben bis unten aufgenommen.</div></div><div class="w-actions"><button class="uk-button uk-button-default uk-button-small" type="button" data-improvement-recapture><span uk-icon="camera"></span> Neu aufnehmen</button><button class="uk-button uk-button-text uk-button-small" type="button" data-improvement-remove hidden>Entfernen</button></div></div><input class="uk-input uk-margin-small-top" type="file" name="screenshot" accept="image/png,image/jpeg,image/webp" data-improvement-file><div class="w-improvement-preview" data-improvement-preview-wrap hidden><img data-improvement-preview alt="Automatisch erstellter vollständiger Seitenscreenshot"><p class="w-small w-muted uk-margin-small-top">Bitte prüfen: Der Screenshot enthält die gesamte Webseite und damit möglicherweise sichtbare vertrauliche Daten.</p></div></div></div></div><div class="uk-modal-footer uk-text-right"><button class="uk-button uk-button-default uk-modal-close" type="button">Abbrechen</button><button class="uk-button w-primary" type="submit" form="w-improvement-form"><span uk-icon="check"></span> Vorschlag senden</button></div></form></div></div>';
        self::htmlEnd();
    }

    public static function authStart(string $title): void
    {
        self::htmlStart($title);
        echo '<main class="uk-section uk-flex uk-flex-center uk-flex-middle w-auth-shell">';
        echo '<div class="uk-card uk-card-default uk-card-body w-card w-auth-card">';
        self::authBrand();
    }

    public static function authBrand(): void
    {
        echo '<div class="w-auth-brand">';
        echo '<img class="w-login-logo" src="' . e(\App\Services\LoginBranding::assetUrl('main_logo', '/asset/login-logo?v=336')) . '" alt="' . e(\App\Services\LoginBranding::authPage($_SERVER) ? (self::settings()['admin_brand_title'] ?? 'Global Mind') : 'Wenzel') . '" style="height:var(--w-login-logo-height,92px) !important;max-height:none !important;width:auto !important;max-width:none !important;object-fit:contain;">';
        $brandSettings = self::settings();
        $brandTitle = trim((string)($brandSettings['admin_brand_title'] ?? 'Wenzel Admin')) ?: 'Wenzel Admin';
        $loginSubtitle = trim((string)($brandSettings['login_brand_subtitle'] ?? 'Einheitlicher Backend-Zugang')) ?: 'Einheitlicher Backend-Zugang';
        echo '<div><strong class="w-auth-brand-title">' . e($brandTitle) . '</strong><span class="w-auth-brand-subtitle">' . e($loginSubtitle) . '</span></div>';
        echo '</div>';
    }

    public static function authEnd(): void
    {
        echo '</div></main>';
        self::htmlEnd();
    }
}
