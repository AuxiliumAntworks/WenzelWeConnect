<?php
require __DIR__.'/mail_calendar_customer_bootstrap.php';
$pdo=packageFixture();
$pdo->exec("ALTER TABLE users ADD COLUMN status TEXT DEFAULT 'active'");
$pdo->exec('CREATE TABLE monthly_vat_check_runs (id INTEGER PRIMARY KEY,plan_key TEXT,plan_name TEXT,countries_json TEXT,report_user_ids_json TEXT,report_extra_emails TEXT)');
if(isset($argv[1])){
    parse_str($argv[1],$post);
    App\Services\MonthlyVatPlanService::save($pdo,$post['vat_plans'] ?? []);
}
$vatPlans=App\Services\MonthlyVatPlanService::resolved(App\Services\MonthlyVatPlanService::load($pdo));
$vatPlansReady=true;
$vatCountryPolicy=App\Services\MonthlyVatCountryPolicyService::pageData($pdo);
$users=$pdo->query('SELECT * FROM users')->fetchAll(PDO::FETCH_ASSOC);
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js" defer></script></head><body class="wc-design-system"><main class="uk-container uk-margin-top"><h1>UID-Prüfpläne</h1><form method="post" class="w-form-panel"><button class="uk-button w-primary">Speichern</button><?php require __DIR__.'/../../app/Views/system/monthly-vat-plans.php'; ?></form></main></body></html>
