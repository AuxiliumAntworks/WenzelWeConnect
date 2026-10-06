<?php
declare(strict_types=1);
function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function renderCustomerMasterData(array $c): string {
    $customerOverviewNameAddition = trim((string)($c['name_addition'] ?? ''));
    $customerOverviewAddressHtml = 'Teststraße 1<br>1010 Wien';
    $customerUidDisplay = 'ATU12345678';
    $customerCompanyRegisterNumber = '';
    $customerOpenFirmenbuchUrl = '';
    $customerZvrNumber = '';
    $customerZvrSearchUrl = 'https://citizen.bmi.gv.at/at.gv.bmi.fnsweb-p/zvn/public/Registerauszug';
    ob_start();
    require __DIR__.'/../app/Views/customers/master-data.php';
    return (string)ob_get_clean();
}
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    foreach ([[], ['name'=>'Handelsname & Partner', 'legal_name'=>'Andere Firma <GmbH>', 'name_addition'=>'Zweigstelle "Nord"']] as $customer) {
        $html = renderCustomerMasterData($customer);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($dom);
        foreach (['name'=>['name', 1], 'legal_name'=>['legal-name', 1], 'name_addition'=>['legal-name', 2]] as $key=>[$class, $position]) {
            $nodes = $xpath->query('//div[@class="w-customer-fact-'.$class.'"]/strong['.$position.']');
            if ($nodes->length !== 1 || $nodes->item(0)->textContent !== ($customer[$key] ?? '—')) throw new RuntimeException('Name lost, replaced or unescaped: '.$key);
            if ($nodes->item(0)->childNodes->length !== 1) throw new RuntimeException('Name interpreted as markup');
        }
        if ($xpath->query('//div[@class="w-customer-fact-legal-name"]/strong')->length !== 2
            || $xpath->query('//div[@class="w-customer-fact-name-addition"]')->length !== 0) {
            throw new RuntimeException('Legal name and addition must share one block');
        }
        foreach (['Teststraße 1', '1010 Wien', 'ATU12345678', 'Vereinsregister öffnen'] as $expected) {
            if (!str_contains($html, $expected)) throw new RuntimeException('Existing detail lost: '.$expected);
        }
    }
    echo "Customer master data names: values, empty states, escaping and existing details passed.\n";
}
