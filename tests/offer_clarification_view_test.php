<?php
declare(strict_types=1);
require __DIR__.'/support/offer_clarification_preview.php';
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$normalize=static fn(string $s):string=>preg_replace('/>\s+</','><',trim($s));
foreach(['success','failed','empty','review']as$state)check($normalize(clarificationPreview($state))===$normalize(clarificationPreview($state,true)),'Existing markup changed: '.$state);
$archive=clarificationPreview('archive');$follow=clarificationPreview('followup');$forged=clarificationPreview('forged');
check(str_contains($archive,'Der Versand wurde als versendet bestätigt.')&&str_contains($archive,'Ein nachgelagerter Verarbeitungsschritt')&&str_contains($archive,'PDF-Originalstand konnte jedoch nicht archiviert werden'),'Confirmed result warnings missing');
check(!str_contains($follow,'PDF-Originalstand konnte jedoch nicht archiviert werden')&&str_contains($follow,'Ein nachgelagerter Verarbeitungsschritt'),'Independent archive warning invented');
check(str_contains($forged,'Der Versand wurde als versendet bestätigt.')&&!str_contains($forged,'Ein nachgelagerter Verarbeitungsschritt')&&!str_contains($forged,'als nicht versendet geklärt'),'Untrusted URL flags override persisted result');
$legacy=file_get_contents(dirname(__DIR__).'/app/Views/offers/show.php');
foreach(['uk-alert-warning','uk-alert-danger']as$class){preg_match_all('~<div class="'.$class.'" uk-alert>.*?</div>~s',$archive,$matches);foreach($matches[0]as$html)check(str_contains($legacy,$html),'Warning text/markup differs from existing offer detail');}
echo "PASS: four existing clarification states markup-identical; confirmed result with independent archive/followup warnings; persisted outcome overrides URL; exact existing detail warning markup.\n";
