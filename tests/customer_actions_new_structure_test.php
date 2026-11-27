<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = file_get_contents($root . '/app/Http/routes.php');
$controller = file_get_contents($root . '/app/Http/Controller/CustomerController.php');
$service = file_get_contents($root . '/app/Services/CustomerActionService.php');
$legacy = file_get_contents($root . '/public/index.php');

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
};

$actions = [
    '/system/customers/check-vat' => 'checkVat',
    '/system/customers/default-offer-contacts' => 'saveDefaultOfferContacts',
    '/system/customers/request-access/generate' => 'generateRequestAccess',
    '/system/customers/request-access/update' => 'updateRequestAccess',
    '/system/customers/price-lists/generate' => 'generatePriceList',
    '/system/customers/price-lists/activate' => 'activatePriceList',
    '/system/customers/price-lists/configure-access' => 'configureFormPriceList',
];
foreach ($actions as $path => $method) {
    $assert(str_contains($routes, "\$router->post('".$path."', [CustomerController::class, '".$method."'], 'customers.edit');") || str_contains($routes, "\$router->post('".$path."', [CustomerController::class, '".$method."'], 'customers.edit', true);") || str_contains($routes, "\$router->post('".$path."', [CustomerController::class, '".$method."'], 'customers.edit', tenantReady: true);"), 'Deklarative POST-Route fehlt: '.$path);
    $assert(str_contains($controller, 'public function '.$method.'(): void'), 'Controller-Methode fehlt: '.$method);
    $assert(in_array($method, ['generateRequestAccess','updateRequestAccess'], true) ? str_contains($controller, 'CustomerAccessConfigurationService') : ($method === 'checkVat' ? str_contains($controller, 'CustomerVatCheckService::check') : ($method === 'saveDefaultOfferContacts' ? str_contains($controller, 'CustomerOfferContactService') : str_contains($service, 'public function '.$method.'(): void'))), 'Service-Methode fehlt: '.$method);
    $assert(!str_contains($legacy, "if (\$path === '".$path."')"), 'Legacy-Aktionsblock ist noch vorhanden: '.$path);
}
$assert(str_contains($service, "Auth::requirePermission('customers.edit')"), 'Berechtigungsprüfung fehlt im Kundenaktions-Service.');

foreach ($actions as $path=>$method) {
    foreach (['missing','invalid'] as $token) {
        $process=proc_open([PHP_BINARY,__DIR__.'/support/customer_action_csrf_worker.php',$method,$path,$token],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
        $assert(is_resource($process),'CSRF-Worker konnte nicht gestartet werden.');
        $output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);
        fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        $result=json_decode($output,true);
        $assert($exit===0 && is_array($result),'CSRF-Worker fehlgeschlagen: '.$method.' '.$errors.' '.$output);
        $assert($result['status']===419 && str_contains($result['body'],'Formularsitzung ist nicht mehr gültig'),'Kundenaktion weist ungültiges CSRF-Token nicht ab: '.$method.' '.$token);
        $assert($result['queries']===0,'Kundenaktion greift vor CSRF-Abweisung auf Daten zu: '.$method);
        $assert(in_array('customers.edit',$result['permissions'],true),'Kundenaktion überspringt Berechtigungsprüfung: '.$method);
    }
}

echo "customer actions new structure test passed\n";
