<?php
require __DIR__.'/mail_calendar_customer_bootstrap.php';
$pdo = packageFixture();
$pdo->exec("UPDATE customers SET uid_number='ATU12345678',country_code='AT'");
\App\Services\MonthlyVatCountryPolicyService::save($pdo, ['GB']);
if (isset($argv[1])) {
    parse_str($argv[1], $post);
    \App\Services\MonthlyVatCountryPolicyService::save($pdo, $post['vat_excluded_countries'] ?? []);
}
$vatCountryPolicy = \App\Services\MonthlyVatCountryPolicyService::pageData($pdo);
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js" defer></script></head><body class="wc-design-system"><main class="uk-container uk-margin-top"><form method="post" class="w-form-panel"><button class="uk-button w-primary">Speichern</button><?php require __DIR__.'/../../app/Views/system/monthly-vat-country-blacklist.php'; ?></form></main></body></html>
