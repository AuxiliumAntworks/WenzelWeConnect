<?php
declare(strict_types=1);

namespace App\Core {
    final class Database { public static function optionalPdo(): ?\PDO { return null; } }
}
namespace {
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
    function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="fixture">'; }
    function alert_saved(): void {}
    function page_start(string $title, string $subtitle): void {
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><link rel="stylesheet" href="/assets/admin/editor-variables.css"><script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editor-variables.js"></script><script src="/assets/admin/editorjs-init.js"></script></head><body class="wc-design-system w-tabs-style-modern"><main class="uk-container"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';
    }
    function page_end(): void { echo '</main></body></html>'; }
    $pdo = new class extends \PDO { public function __construct() {} };
    $groups = \App\Services\MailTemplateSettingsService::pageData($pdo, $mailTemplateFixtureInput ?? []);
    if (($argv[1] ?? '') === 'error') { $error = 'Anfragen: Bitte eine gültige Empfänger-Adresse eingeben. <Test>'; }
    require dirname(__DIR__, 2).'/app/Views/settings/mail-templates.php';
}
