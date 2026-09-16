<?php
declare(strict_types=1);
$root=dirname(__DIR__);
function completionAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$front=file_get_contents($root.'/public/index.php');
completionAssert(count(explode("\n",$front))<=160,'Frontcontroller may contain technical bootstrap only');
completionAssert(!preg_match('/->(?:query|prepare|exec)\s*\(/',$front),'SQL belongs outside the frontcontroller');
$tokens=token_get_all($front);$functions=[];
foreach($tokens as $i=>$token){
    if(!is_array($token)||$token[0]!==T_FUNCTION)continue;
    for($j=$i+1;$j<count($tokens);$j++){
        if($tokens[$j]==='(')break;
        if(is_array($tokens[$j])&&$tokens[$j][0]===T_STRING){$functions[]=$tokens[$j][1];break;}
    }
}
completionAssert($functions===['wenzel_render_static_500_page'],'Domain globals must not return to the frontcontroller');
completionAssert(!is_file($root.'/app/Services/RouteHandlerService.php') && !(glob($root.'/app/Services/RouteHandlers/*.php')?:[]),'Transitional route dispatcher and handlers must stay removed');
completionAssert(!is_file($root.'/app/Admin/RevenueModule.php'),'Revenue must use named controller actions');
foreach(['help/index','help/article','system/build-check','system/customer-data-compare','system/mssql-contacts','system/monthly-vat-check','system/improvement-suggestions','settings/tariff-matrix','settings/blocks','settings/mail','offers/block-edit','offers/show','offers/form','offers/freight','revenue/overview','revenue/bookings','revenue/customer-mappings'] as $view){
    $source=file_get_contents($root.'/app/Views/'.$view.'.php');
    completionAssert(!preg_match('/Database::|->(?:query|prepare|execute|exec)\s*\(/',$source),'Prepare database values before rendering '.$view);
}
foreach(['RevenuePageService','RevenueFileComparisonService','TenderPageService','TenderPublicRequestActionService','OfferBlockEditSupplementService','FreightMatrixPageDataService','AdminFilterMemoryService','PaginationService','SettingsReader','CronAccessService','MssqlContactsPageService'] as $service){
    $source=file_get_contents($root.'/app/Services/'.$service.'.php');
    completionAssert(!preg_match('/\$_(?:GET|POST|REQUEST|SERVER|SESSION|FILES)\b|Database::pdo\s*\(|\b(?:header|redirect|http_response_code)\s*\(/',$source),'Explicit inputs and connection required: '.$service);
}
require $root.'/app/bootstrap.php';
$build=App\Services\BuildInspectionService::inspect($root);
completionAssert(count($build['files'])>=5,'Build diagnostics must cover extracted modules');
foreach($build['files'] as $file){completionAssert($file['exists'] && preg_match('/^[a-f0-9]{64}$/',$file['sha256']),'Missing or unverified build module '.$file['path']);}
completionAssert(strpos($front,'Audit::request(')<strpos($front,'->dispatch('),'Audit compatibility hook must precede controller dispatch');
echo "monolith completion boundaries passed\n";
