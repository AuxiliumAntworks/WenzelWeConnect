<?php
declare(strict_types=1);
function doc(string $kind, string $query=''): DOMXPath {
    $fixture=__DIR__.'/support/'.($kind==='offers'?'offer_list_filters_page.php':'list_search_leads_page.php');
    $html=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($fixture).' '.escapeshellarg($query));
    $dom=new DOMDocument();@$dom->loadHTML($html);return new DOMXPath($dom);
}
function check(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
foreach (['offers','leads'] as $kind) {
    $form=$kind==='offers'?'offersFilterForm':'leadFilterForm';
    $input=$kind==='offers'?'offersLiveSearch':'leadLiveSearch';
    $accordion=$kind.'SearchFilters';
    foreach (['','q=Test','status=open','tenant=5&scope=mine&status=open'] as $query) {
        $x=doc($kind,$query);
        check($x->query('//*[@id="'.$accordion.'"]/@open')->length===(str_contains($query,'status=')?1:0),'Start state '.$kind.' '.$query);
        check($x->query('//*[@id="'.$input.'" and @form="'.$form.'" and @name="q"]')->length===1,'Quick search associated with original GET form');
        check($x->query('//*[@id="'.$accordion.'"]//*[@id="'.$input.'"]')->length===0,'Quick search stays outside collapsed content');
        check($x->query('//button[@form="'.$form.'" and @type="submit"]')->length===1,'External submit associated with original GET form');
        check($x->query('//*[@id="'.$form.'"]//form')->length===0,'No nested forms');
        foreach ($kind==='offers'?['status','offer_company_id','processor_id','sales_id','dispatcher_id','page','per_page']:['type','status','completion','responsible_user_id','page','per_page'] as $name) {
            check($x->query('//*[@id="'.$form.'"]//*[@name="'.$name.'"]')->length===1,'Preserved unique filter '.$kind.' '.$name);
        }
        if (str_contains($query,'tenant=')) {
            check($x->query('//*[@id="'.$form.'"]//input[@name="tenant" and @value="5"]')->length===1,'Tenant retained');
            check($x->query('//*[@id="'.$form.'"]//input[@name="scope" and @value="mine"]')->length===1,'Scope retained');
        }
    }
}
$x=doc('offers');
check($x->query('//form[@action="/system/offers/assign-default-sales" and @method="post"]//input[@name="_csrf"]')->length===1,'Bulk action retains CSRF');
check($x->query('//form[@action="/system/offers/assign-default-sales"]/ancestor::form')->length===0,'Bulk POST is separate from GET search');
$x=doc('offers','no_manage=1');check($x->query('//form[@action="/system/offers/assign-default-sales"]')->length===0,'Management permission retained');
$x=doc('offers','tenant=5&no_create=1');check($x->query('//a[contains(@href,"/system/offers/create")]')->length===0,'Create permission retained');
$x=doc('leads','no_mail=1');check($x->query('//a[contains(@href,"send-external") or contains(@href,"transport-requests/create")]')->length===0,'Lead mail permissions retained');
$x=doc('leads','completion=active');check($x->query('//*[@id="leadsSearchFilters"]/@open')->length===0,'Default completion remains compact');
$x=doc('leads','completion=all');check($x->query('//*[@id="leadsSearchFilters"]/@open')->length===1,'Explicit completion opens filters');
echo "list search accordion tests passed\n";
