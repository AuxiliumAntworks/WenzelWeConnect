<?php

use App\Auth\Auth;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Core\Database;

// Shared technical request and presentation API. Domain logic belongs in services.

if (!function_exists('csrf_check')) {
function csrf_check(): void {
        verify_csrf();
    }
}

if (!function_exists('val')) {
function val(array $row, string $key, mixed $default = ''): mixed { return $row[$key] ?? $default; }
}

if (!function_exists('checked')) {
function checked(bool $state): string { return $state ? ' checked' : ''; }
}

if (!function_exists('selected')) {
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
}

if (!function_exists('current_user_id')) {
function current_user_id(): ?int { return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null; }
}

if (!function_exists('current_user_is_admin')) {
function current_user_is_admin(): bool {
    $uid = (int)(current_user_id() ?? 0);
    if ($uid <= 0) { return false; }
    try { return \App\Auth\UserAdministrationAccess::isAdmin(Database::pdo(), $uid); }
    catch (Throwable) { return false; }
}
}

if (!function_exists('current_user_is_superadmin')) {
function current_user_is_superadmin(): bool {
    $uid = (int)(current_user_id() ?? 0);
    return $uid > 0 && Auth::isSuperadmin($uid);
}
}

if (!function_exists('current_user_is_sysadmin')) {
function current_user_is_sysadmin(): bool {
    $uid = (int)(current_user_id() ?? 0);
    return $uid > 0 && Auth::isSysadmin($uid);
}
}

if (!function_exists('view_header')) {
function view_header(string $title = 'Wenzel Kalkulation'): void { Layout::htmlStart($title); }
}

if (!function_exists('view_footer')) {
function view_footer(): void { Layout::htmlEnd(); }
}

if (!function_exists('page_start')) {
function page_start(string $title, string $subtitle = '', bool $compact = false, ?string $kicker = null, ?array $subtitleBadge = null, bool $subtitleAsBadge = false, string $subtitleStatus = 'neutral'): void { Layout::pageStart($title, $subtitle, Auth::user(), $kicker, $compact, $subtitleBadge, $subtitleAsBadge, $subtitleStatus); }
}

if (!function_exists('page_end')) {
function page_end(): void { Layout::pageEnd(); }
}

if (!function_exists('page_back_action')) {
function page_back_action(string $href, string $label = 'Zurück', array $attributes = []): void {
    $existing = trim((string)($GLOBALS['wenzel_page_header_aside_html'] ?? ''));
    $button = Ui::button($label, $href, 'secondary', 'arrow-left', array_merge($attributes, ['class'=>'wc-page-header__back']));
    $GLOBALS['wenzel_page_header_aside_html'] = trim($button.' '.$existing);
}
}

if (!function_exists('alert_saved')) {
function alert_saved(): void { Ui::alertSaved(); }
}

if (!function_exists('status_label')) {
function status_label(string $status): string { return Ui::statusLabel($status); }
}

if (!function_exists('require_login')) {
function require_login(): void { Auth::requireLogin(); }
}

if (!function_exists('wenzel_last_response_headers')) {
function wenzel_last_response_headers(): array
    {
        if (function_exists('http_get_last_response_headers')) {
            $headers = http_get_last_response_headers();
            return is_array($headers) ? $headers : [];
        }

        return [];
    }
}
