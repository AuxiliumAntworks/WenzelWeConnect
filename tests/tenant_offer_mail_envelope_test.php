<?php
declare(strict_types=1);
require __DIR__.'/../app/Services/MailAddressService.php';
require __DIR__.'/../app/Tenancy/TenantOfferMailEnvelope.php';
use App\Tenancy\TenantOfferMailEnvelope as Envelope;
function envelopeAssert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$base=[1,82,str_repeat('a',64),'customer@example.invalid','Subject','Body'];
$empty=Envelope::fromInput([]);
envelopeAssert(Envelope::payload($base,$empty)===hash('sha256',json_encode($base,JSON_THROW_ON_ERROR)),'Old request replay hash changed');
$input=['cc_email'=>' One@example.invalid; two@example.invalid, one@example.invalid ', 'bcc_email'=>'private@example.invalid; malformed','reply_to_email'=>' reply@example.invalid '];
$e=Envelope::fromInput($input);
envelopeAssert($e===['cc'=>'one@example.invalid, two@example.invalid','bcc'=>'private@example.invalid','reply_to'=>'reply@example.invalid'],'Existing address parsing differs');
foreach(['cc_email','bcc_email','reply_to_email'] as $key){
 $changed=$input;$changed[$key]='different@example.invalid';
 envelopeAssert(Envelope::payload($base,Envelope::fromInput($changed))!==Envelope::payload($base,$e),'Changed recipient accepted as identical replay: '.$key);
 try{Envelope::fromInput([$key=>[]]);throw new RuntimeException('Array accepted');}catch(InvalidArgumentException){}
}
$bad=Envelope::fromInput(['cc_email'=>"good@example.invalid\r\nBcc: foreign@example.invalid",'bcc_email'=>"bad\0@example.invalid",'reply_to_email'=>"reply@example.invalid\nBcc: bad@example.invalid"]);
envelopeAssert($bad===$empty,'Invalid header address leaked');
envelopeAssert(Envelope::fromInput(['from_email'=>'foreign@example.invalid','tenant'=>2])===$empty,'Input can choose sender or tenant');
echo "Envelope: existing address rules, optional headers, immutable replay binding and legacy empty-request compatibility passed.\n";
