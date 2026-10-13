<?php
declare(strict_types=1);
require __DIR__.'/../app/Services/AdminFilterRouteService.php';
require __DIR__.'/../app/Services/AdminFilterMemoryService.php';
use App\Services\AdminFilterMemoryService as Memory;

function checkFilterMemory(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
function restoredFilters(array $decision): array {
    checkFilterMemory(($decision['status'] ?? null) === 303, 'Expected return redirect');
    parse_str((string)parse_url($decision['location'], PHP_URL_QUERY), $query);
    return $query;
}
$session = [];
$filters = ['q'=>'Transport Österreich','page'=>'2','per_page'=>'100','status'=>'sent',
    'offer_company_id'=>'7','processor_id'=>'contact:49','sales_id'=>'contact:2','dispatcher_id'=>'user:8'];
checkFilterMemory(Memory::resolve($filters, $session, 'GET', '/system/offers') === [], 'Filter request renders normally');
Memory::resolve(['q'=>'Andere Seite'], $session, 'GET', '/system/customers');
checkFilterMemory(restoredFilters(Memory::resolve([], $session, 'GET', '/system/offers')) === $filters, 'All filters survive another page');
checkFilterMemory(restoredFilters(Memory::resolve(['scope'=>'all'], $session, 'GET', '/system/offers')) === $filters + ['scope'=>'all'], 'Explicit all menu entry restores filters');

foreach (['mine','approvals'] as $scope) {
    Memory::resolve(['scope'=>$scope,'processor_id'=>'contact:3'], $session, 'GET', '/system/offers');
    $restored = restoredFilters(Memory::resolve(['scope'=>$scope], $session, 'GET', '/system/offers'));
    checkFilterMemory($restored === ['scope'=>$scope,'processor_id'=>'contact:3'], 'Scopes retain independent filters');
}
checkFilterMemory(restoredFilters(Memory::resolve([], $session, 'GET', '/system/offers')) === $filters, 'Other offer scopes leave all offers intact');
$url = '/system/offers?'.http_build_query($filters).'&unapproved=discard';
checkFilterMemory(Memory::returnUrl($session, $url, ['/system/offers'], '/system/offers') === '/system/offers?'.http_build_query($filters), 'Return links retain all filters but discard unapproved parameters');
$separateSession = [];
checkFilterMemory(Memory::resolve([], $separateSession, 'GET', '/system/offers') === [], 'Independent sessions do not inherit filters');
$before = $session;
Memory::resolve(['processor_id'=>'contact:9'], $session, 'POST', '/system/offers');
checkFilterMemory($session === $before, 'POST does not overwrite filters');

// Clearing a selected person must not restore the previous selection.
Memory::resolve(['processor_id'=>'','sales_id'=>'','dispatcher_id'=>''], $session, 'GET', '/system/offers');
checkFilterMemory(Memory::resolve([], $session, 'GET', '/system/offers') === [], 'Explicit empty selections clear the saved state');
checkFilterMemory(Memory::resolve($filters + ['_filter_state_only'=>'1'], $session, 'GET', '/system/offers') === ['status'=>204], 'Live search persists complete filter state');
checkFilterMemory(restoredFilters(Memory::resolve([], $session, 'GET', '/system/offers')) === $filters, 'Live state retains person selections');
$reset = Memory::resolve(['_filter_reset'=>'1'], $session, 'GET', '/system/offers');
checkFilterMemory($reset === ['status'=>303,'location'=>'/system/offers?scope=all'], 'Reset returns to all offers');
checkFilterMemory(Memory::resolve(['scope'=>'all'], $session, 'GET', '/system/offers') === [], 'Reset stays cleared on return');
checkFilterMemory(restoredFilters(Memory::resolve(['scope'=>'mine'], $session, 'GET', '/system/offers'))['processor_id'] === 'contact:3', 'Reset leaves other scopes intact');
checkFilterMemory(!in_array('processor_id', Memory::routes()['/system/customers'], true), 'Person filter extension is limited to offers');
echo "Offer filter memory: navigation, scopes, return links, session isolation, clearing, reset and live state passed.\n";
