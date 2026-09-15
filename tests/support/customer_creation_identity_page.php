<?php
require __DIR__.'/mail_calendar_customer_bootstrap.php';
$pdo = packageFixture();
$pdo->exec('DELETE FROM customers');
$pdo->exec("INSERT INTO customers (id,name,street,zip,city,country_code) VALUES (1,'Müller & Söhne GmbH','Grazerstraße 8/1','8010','Graz','AT')");
parse_str($argv[1] ?? '',$input);
if (isset($input['lookup'])) {
    $matches = \App\Services\CustomerAddressDuplicateService::search($pdo,$input);
    echo json_encode(['ok'=>true,'matches'=>$matches,'blocked'=>\App\Services\CustomerAddressDuplicateService::hasExact($matches)]);
    exit;
}
$id=0; $customer=[]; $addressDuplicates=[];
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container uk-margin-top"><form id="customerEditForm" data-customer-id="0"><input type="hidden" name="_csrf" value="fixture-csrf"><label>UID<input class="uk-input" id="customerUidNumber" name="uid_number" required></label><button type="button" id="customerVatCheckBtn">Prüfen</button><?php require __DIR__.'/../../app/Views/customers/uid-absence.php'; ?>
<?php foreach (['name'=>'Kundenname','legal_name'=>'Rechtlicher Name','name_addition'=>'Zusatz','street'=>'Straße','street_addition'=>'Straße Zusatz','zip'=>'PLZ','city'=>'Ort','country_code'=>'Land'] as $field=>$label): ?>
<label><?= e($label) ?><input class="uk-input" name="<?= e($field) ?>" value="<?= $field === 'country_code' ? 'AT' : '' ?>"></label>
<?php endforeach; require __DIR__.'/../../app/Views/customers/address-duplicates.php'; ?>
<button type="submit">Speichern</button></form></main></body></html>
