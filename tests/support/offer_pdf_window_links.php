<?php
declare(strict_types=1);
// Render the actual PDF anchors in isolation; no database or production requests.
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$id=$offerId=702;
$o=$offer=$offerRow=['id'=>$id];
$approvalUrls=['pdf'=>'/system/offers/pdf?id=702&tenant=7'];
$files=['offers/show','offers/index','offers/block-edit','offers/approval','offers/download-log','offers/pdf-archives','offers/freight-pdf-check','customers/show','offers/freight/texts'];
$links=[];
foreach($files as $file) {
    $source=file_get_contents(dirname(__DIR__,2).'/app/Views/'.$file.'.php');
    preg_match_all('~<a\b.*?</a>~s',$source,$matches);
    foreach($matches[0] as $anchor) {
        if(!str_contains($anchor,'href="/system/offers/pdf?') && !str_contains($anchor,'e($approvalUrls[\'pdf\'])'))continue;
        ob_start();
        if(str_contains($anchor,'<?='))eval('?>'.$anchor);
        else eval("echo '".$anchor."';");
        $links[]=['source'=>$file,'html'=>ob_get_clean()];
    }
}
echo json_encode($links,JSON_THROW_ON_ERROR);
