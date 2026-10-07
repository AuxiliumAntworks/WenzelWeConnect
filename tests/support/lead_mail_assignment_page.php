<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="csrf_token" value="synthetic">';}
function page_start(string $title,string $subtitle):void{
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/company-picker.css']as$asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '<script src="/assets/admin/company-picker.js"></script></head><body class="wc-design-system"><main class="uk-container w-container"><h1>'.e($title).'</h1>';
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$content='mail';$target='lead';$messageId='synthetic-mail';$message=['subject'=>'Synthetische Nachricht – lange Betreffzeile für die Formularprüfung','hasAttachments'=>true];
$context=['selection'=>['connection_id'=>101,'mailbox_id'=>101,'folder_id'=>'inbox']];
$selectedCustomer=['id'=>1,'name'=>'Musterunternehmen GmbH'];$selectedTargetId=31;$selectedLead=['id'=>31,'name'=>'#31 · Bestehender Lead'];
$contactOptions=[['id'=>1,'name'=>'Änne Muster']];$contactAddresses=['anne@example.test'];$selectedContactId=1;
$matchLabel='';$contactMatchLabel='';$backUrl='/mail';
require dirname(__DIR__,2).'/app/Views/mail/assign.php';
