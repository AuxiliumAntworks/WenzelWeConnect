<?php
declare(strict_types=1);
$root = dirname(__DIR__);
function searchDocument(string $query): DOMXPath {
    global $root;
    $html = shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/tests/support/customer_list_page.php').' '.escapeshellarg($query).' addresses');
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    return new DOMXPath($dom);
}
function verify(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
foreach (['', 'q=Äpfel', 'status=active', 'city=Graz', 'sales_contact_id=0', 'tag_ids[]=1'] as $query) {
    $x = searchDocument($query);
    $open = $x->query('//*[@id="customerSearchFilters"]/@open')->length === 1;
    verify($open === ($query !== '' && !str_starts_with($query, 'q=')), 'Only active advanced filters open the accordion: '.$query);
    foreach (['q','status','sales_contact_id','created_since','zip','city','country_code','region_id','initial','sort','direction','page','per_page','revenue_only'] as $name) {
        verify($x->query('//*[@id="customerLiveSearchForm"]//*[@name="'.$name.'"]')->length === 1, 'Form retains unique field '.$name);
    }
    verify($x->query('//*[@id="customerSearchFilters"]//*[@id="customerLiveSearchInput" or @id="customerLiveSearchReset"]')->length === 0, 'Quick search and reset remain outside hidden content');
    verify($x->query('//*[@id="customerSearchFilters"]//*[@data-customer-export and @form="customerLiveSearchForm" and @formaction="/system/customers/export"]')->length === 1, 'Export retains its form and destination');
    verify($x->query('//*[@id="customerLiveSearchForm"]//input[@disabled]')->length === 0, 'Collapsed filters remain submitted');
}
echo "customer search accordion tests passed\n";
