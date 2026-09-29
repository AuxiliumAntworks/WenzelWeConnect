<?php
declare(strict_types=1);
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="fixture">'; }
function page_start(string $title, string $subtitle): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script></head><body class="wc-design-system"><main class="uk-container"><h1>'.e($title).'</h1>';
}
function page_end(): void { echo '</main></body></html>'; }
$templates = ($argv[1] ?? '') === 'empty' ? [] : [['id'=>7, 'name'=>'Firmenvorstellung <Test>']];
$flash = ($argv[1] ?? '') === 'error' ? ['message'=>'Fehler <script>alert(1)</script>'] : null;
require __DIR__.'/../../app/Views/leads/introduction.php';
