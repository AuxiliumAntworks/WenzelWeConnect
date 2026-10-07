<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function leadNavigationAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$access=new App\Tenancy\LeadRecordAccess(new PDO('sqlite::memory:'),1,2);
$url='/system/leads/show?id=17&tenant=1#lead-tab-history';
leadNavigationAssert(App\Tenancy\LeadRequestContext::urlFor($url,$access)==='/system/leads/show?id=17&tenant=2#lead-tab-history','Link lost record, original tenant or anchor');
leadNavigationAssert(App\Tenancy\LeadRequestContext::urlFor($url,null)===$url,'Legacy navigation changed');
foreach([false,true]as$bound){
    $html=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/lead_list_layout_page.php').' rows'.($bound?' 2':''));
    $doc=new DOMDocument();@$doc->loadHTML($html);$xpath=new DOMXPath($doc);
    $expected='/system/leads/show?id=1'.($bound?'&tenant=2':'');
    leadNavigationAssert($xpath->query('//*[@data-row-link]')->item(0)?->getAttribute('data-row-link')===$expected,'Lead row click lost source tenant');
    leadNavigationAssert($xpath->query('//a[contains(@href,"/system/leads/show")]')->item(0)?->getAttribute('href')===$expected,'Lead action lost source tenant');
    $html=shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/lead_list_filters_page.php').($bound?' 2':''));
    $doc=new DOMDocument();@$doc->loadHTML($html);$xpath=new DOMXPath($doc);
    leadNavigationAssert($xpath->query('//form[@id="leadFilterForm"]//input[@name="tenant" and @value="2"]')->length===($bound?1:0),'GET filters lost captured tenant');
}
// The actual detail template uses the same helper for all its existing local lead links.
$view=file_get_contents(dirname(__DIR__).'/app/Admin/lead_detail_view.php');
leadNavigationAssert(!preg_match('~href="/system/leads~',$view),'Unbound detail link remains');
echo "Lead navigation: record/anchor preserved, original tenant on row actions and GET filters, legacy URLs unchanged.\n";
