<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function page_start(string $title,string $subtitle=''):void { echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"></head><body><main class="uk-container"><h1>'.e($title).'</h1>'; }
function page_end():void { echo '</main></body></html>'; }
function alert_saved():void {}
$mailMode=$argv[1]??'internal';$id=476;
$offer=['offer_number'=>'ANG-476','customer_name'=>'Beispiel GmbH'];
$transportLabel='Test';$senderOptions=[];$senderSelected=null;
$toDefault='self@example.test';$ccDefault='';$archiveBcc='';$replyToDefault='reply@example.test';
$subjectDefault='Interne Prüfung';$bodyDefault='Bitte prüfen.';$userCopyEnabled=false;$userCopyPrefix='';$logs=[];
$internalRecipients=[['id'=>1,'name'=>'Berger, Eva','email'=>'eva@example.test'],['id'=>2,'name'=>'Müller, Jörg','email'=>'joerg@example.test'],['id'=>3,'name'=>'Test <b>, Anna','email'=>'anna@example.test']];
require __DIR__.'/../../app/Views/offers/send-mail.php';
