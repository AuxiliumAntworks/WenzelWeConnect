<?php
declare(strict_types=1);
require __DIR__.'/support/customer_list_bootstrap.php';
use App\Services\CustomerListService as Listing;
$pdo = customerAddressListFixture();
$ids = static function(array $input, bool $all = false) use ($pdo): array {
    $ids = array_column(Listing::data($pdo, $input, $all)['customers'], 'id');
    sort($ids);
    return $ids;
};
mailSame([1,3,4,5], $ids(['zip'=>'80']), 'Postal code partial match');
mailSame([5], $ids(['zip'=>'080']), 'Postal code preserves leading zero');
mailSame([1,3,6], $ids(['city'=>'raz']), 'City partial match');
mailSame([4], $ids(['country_code'=>' de ']), 'Country uses normalized ISO code');
mailSame([1,3], $ids(['region_id'=>'1']), 'Region can be searched without country');
mailSame([], $ids(['country_code'=>'DE','region_id'=>'1']), 'Country and region are conjunctive');
mailSame([5], $ids(['city'=>'_100%']), 'Wildcard characters are literal city text');
$filters = ['zip'=>'80','city'=>'Graz','country_code'=>'AT','region_id'=>'1','status'=>'active','sales_contact_id'=>'11','created_since'=>'2026-09-09','tag_ids'=>[1,2]];
mailSame([1], $ids($filters), 'All address and existing filters combine');
mailSame([1], $ids($filters, true), 'Export uses the same address constraints');
mailSame([1], $ids($filters + ['initial'=>'Ä']), 'Alphabet retains address constraints');
mailSame(1, Listing::data($pdo, $filters)['pagination']['total'], 'Count matches filtered rows without duplicates');
foreach (['zip','city','country_code','region_id'] as $field) {
    mailThrows(fn()=>Listing::data($pdo, [$field=>['bad']]), 'gültigen Wert');
    mailCheck(in_array($field, App\Services\AdminFilterRouteService::routes()['/system/customers'], true), 'Filter memory includes '.$field);
}
mailThrows(fn()=>Listing::data($pdo, ['country_code'=>'Austria']), 'Land');
mailThrows(fn()=>Listing::data($pdo, ['region_id'=>'1 OR 1=1']), 'Bundesland');
mailSame([], $ids(['city'=>"' OR 1=1 --"]), 'SQL-like input is bound as a value');
mailSame([], $ids(['city'=>'Does not exist']), 'Empty results');
mailSame(6, count($ids([])), 'Clearing address filters restores all companies');
for ($id=100; $id<205; $id++) {
    $pdo->exec("INSERT INTO customers(id,name,zip,city,country_code,region_id,status) VALUES($id,'Firma $id','8010','Graz','AT',1,'active')");
}
$pageFilters = ['q'=>'Firma','zip'=>'801','city'=>'Graz','country_code'=>'AT','region_id'=>'1','per_page'=>100];
$first = Listing::data($pdo, $pageFilters);
$second = Listing::data($pdo, $pageFilters + ['page'=>2]);
$all = Listing::data($pdo, $pageFilters, true);
mailSame(100, count($first['customers']), 'Address search first page');
mailSame(5, count($second['customers']), 'Address search second page');
mailSame(array_merge(array_column($first['customers'],'id'), array_column($second['customers'],'id')), array_column($all['customers'],'id'), 'Address export includes all filtered pages');
echo "customer list address filter tests passed\n";
