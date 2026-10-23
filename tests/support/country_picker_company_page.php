<?php
declare(strict_types=1);
// Render the real view with synthetic values; no session or database bootstrap.
require dirname(__DIR__, 2).'/app/Services/OfferBlockPageFlowService.php';
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function selected(mixed $a, mixed $b): string { return $a === $b ? ' selected' : ''; }
function editorjs_is_json(string $value): bool { return false; }
function alert_saved(): void {}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="synthetic">'; }
function page_start(string $title, string $subtitle): void {
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css">';
    echo '<script src="/vendor/uikit/uikit.min.js"></script><script src="/assets/admin/country-select.js?v=test"></script></head><body><main style="padding:24px"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';
}
function page_end(): void { echo '</main></body></html>'; }
$profile = ['name'=>'Synthetischer Mandant'];
$tenant = 1;
$tenants = [['id'=>1,'name'=>$profile['name']]];
$countryOptions = ['AT'=>'Österreich','DE'=>'Deutschland','CH'=>'Schweiz'];
$fields = [];
$offerCompanies = [];
$pdfSettings = [];
$central = ['company_name'=>'Synthetisches Unternehmen','country'=>'Österreich'];
$branches = [['name'=>'Niederlassung mit langem Namen','country'=>'Deutschland'],['name'=>'','country'=>'']];
require $argv[1] ?? dirname(__DIR__, 2).'/app/Views/settings/company-contact.php';
