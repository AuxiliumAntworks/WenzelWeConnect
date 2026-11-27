<?php
// Linkversand im bestehenden Formular „Angebotslink per E-Mail senden“ (Nutzerentscheidungen 25.11.2026):
// gleicher zusammengesetzter Versand wie PDF-Mail, ohne Anhang; sicherer Kundenlink (V4, 90 Tage) für den Empfänger „An“.
use App\Tenancy\{TenantOfferDelivery,TenantOfferMailMode,TenantOfferLinkRecipientInvalid,TenantOfferPublicLink,TenantOfferMailForm,TenantOfferDispatchGuard,PermissionConflict};

$linkDomain=(string)$pdo->query("SELECT entry_domain FROM app_tenants WHERE id=$w")->fetchColumn();
if($linkDomain===''){$pdo->exec("UPDATE app_tenants SET entry_domain='kunden.example.invalid' WHERE id=$w");}
$linkContact=$pdo->query("SELECT o.customer_contact_id,cc.email FROM offers o JOIN customer_contacts cc ON cc.id=o.customer_contact_id WHERE o.id=1")->fetch();
repairAssert($linkContact&&filter_var($linkContact['email'],FILTER_VALIDATE_EMAIL),'Link mail fixture needs main contact with e-mail');
$linkInput=['to'=>strtoupper($linkContact['email']),'subject'=>'Ihr Angebotslink {offer.number}','body'=>'<p>Guten Tag {customer.name},</p><p>Angebot aufrufen unter {offer.portal_url}</p>','cc_email'=>'copy@example.invalid','bcc_email'=>'','reply_to_email'=>'reply@example.invalid'];
$linkRows=static fn():int=>(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_customer_links WHERE offer_id=1')->fetchColumn();
// Nutzerentscheidung 27.11.2026: only the token in the URL; the link is resolved from its hash.
$linkFrom=static function(string $body)use($pdo):array{
    repairAssert(preg_match('~https?://[^\s<>"\']+/angebot\?token=([a-f0-9]{64})(?![a-f0-9&#])~',$body,$m)===1,'Customer link missing in message');
    repairAssert(!str_contains($m[0],'link='),'Link number visible in customer URL');
    $grant=TenantOfferPublicLink::grantForToken($pdo,$m[1]);repairAssert($grant!==null,'Customer link token not resolvable');
    return [$grant->link,$m[1],$m[0]];
};

// 1) Ungültige Empfängeradresse: abgelehnt, kein Versuch, kein Link, kein Transport.
$resetDispatch();$before=$dispatchCount();$links=$linkRows();
$deliveries=(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_deliveries')->fetchColumn();
try{$dispatch->sendComposedLink(1,$w,1,$version(),bin2hex(random_bytes(16)),['to'=>'keine-adresse']+$linkInput);throw new RuntimeException('Invalid link recipient accepted');}
catch(InvalidArgumentException){}
repairAssert($dispatchCount()===$before&&$linkRows()===$links&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_deliveries')->fetchColumn()===$deliveries,'Rejected recipient left a trace');
try{TenantOfferDelivery::linkRecipient($pdo,$w,$pdo->query('SELECT * FROM offers WHERE id=1')->fetch(),'keine-adresse');throw new RuntimeException('Invalid address accepted');}
catch(TenantOfferLinkRecipientInvalid $error){repairAssert($error::FIELD==='to_email'&&$error->getMessage()==='Bitte eine gültige E-Mail-Adresse eingeben.','Recipient error not bound to field');}

// 2) Gültiger Versand: kein Anhang, Link statt Platzhalter, Bindung an Kontakt/Dokument/Auftrag, 90 Tage.
$resetDispatch();$expected=$version();$key=bin2hex(random_bytes(16));$before=$dispatchCount();
repairAssert($dispatch->sendComposedLink(1,$w,1,$expected,$key,$linkInput)==='sent','Link mail failed');
$sent=$dispatchTransport->messages[$before];
repairAssert($sent->attachments===[]&&$sent->format==='text'&&$sent->html,'Link mail must be HTML without attachment');
repairAssert(!str_contains($sent->body,TenantOfferMailMode::MARKER)&&!str_contains($sent->body,TenantOfferMailMode::PLACEHOLDER),'Placeholder or marker delivered');
repairAssert($sent->to===$linkInput['to']&&$sent->cc===$linkInput['cc_email']&&$sent->replyTo===$linkInput['reply_to_email'],'Link mail envelope changed');
[$linkId,$token,$linkUrl]=$linkFrom($sent->body);
$s=$pdo->prepare('SELECT * FROM tenant_offer_customer_links WHERE id=? AND tenant_id=? AND offer_id=1');$s->execute([$linkId,$w]);$link=$s->fetch();
$s=$pdo->prepare('SELECT id,document_id,status FROM tenant_offer_deliveries WHERE request_key=?');$s->execute([$key]);$delivery=$s->fetch();
repairAssert($link&&$link['request_key']===$key&&(int)$link['recipient_contact_id']===(int)$linkContact['customer_contact_id']&&hash_equals($link['token_hash'],hash('sha256',$token)),'Customer link not bound to recipient/request/token');
repairAssert($link['document_sha256']===hash('sha256',$dispatchPdf),'Customer link not bound to approved PDF');
$days=(new DateTimeImmutable($link['expires_at'],new DateTimeZone('UTC')))->diff(new DateTimeImmutable('now',new DateTimeZone('UTC')))->days;
repairAssert($days>=89&&$days<=90,'Customer link validity is not 90 days');
(new TenantOfferPublicLink($pdo,$dispatchRoot))->assertDeliverable($w,1,$linkId,$token);
repairAssert($delivery['status']==='sent'&&$pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='sent','Link mail did not complete like PDF mail');
repairAssert(TenantOfferMailMode::forDelivery($pdo,$w,1,(int)$delivery['id'])==='link','Delivery mode not recorded');
$s=$pdo->prepare("SELECT after_values FROM tenant_offer_workflow_audit WHERE action_code='pdf.send.prepared' AND request_key=?");$s->execute([substr(hash('sha256','pdf.send.prepared:'.$key),0,32)]);$proof=json_decode((string)$s->fetchColumn(),true);
repairAssert(($proof['mail_mode']??'')==='link'&&(int)($proof['link_id']??0)===$linkId&&$proof['message_sha256']===TenantOfferDispatchGuard::messageHash($sent)&&!str_contains(json_encode($proof),$token),'Link proof incorrect or token persisted');
$s=$pdo->prepare("SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE offer_id=1 AND action_code LIKE 'pdf.send.completion.%' AND JSON_EXTRACT(after_values,'$.delivery_id')=? AND JSON_UNQUOTE(JSON_EXTRACT(after_values,'$.status'))='done'");$s->execute([(int)$delivery['id']]);
repairAssert((int)$s->fetchColumn()>=3,'Link mail follow-ups (status/archive/audit) missing');
// Wiederholung: kein zweiter Versand, kein zweiter Link; geänderte Daten mit gleichem Auftrag abgelehnt.
$count=$dispatchCount();$links=$linkRows();
repairAssert($dispatch->sendComposedLink(1,$w,1,$expected,$key,$linkInput)==='sent'&&$dispatchCount()===$count&&$linkRows()===$links,'Link mail replay resent');
try{$dispatch->sendComposed(1,$w,1,$expected,$key,$linkInput);throw new RuntimeException('PDF path reused link request');}catch(PermissionConflict){}

// 3) Ohne Platzhalter: Link am Textende angehängt (Editor.js und HTML).
foreach(['html'=>'<p>Text ohne Link</p>','editor'=>json_encode(['time'=>1,'blocks'=>[['type'=>'paragraph','data'=>['text'=>'Text ohne Link']]],'version'=>'2.31.6'])] as $format=>$body){
    $resetDispatch();$before=$dispatchCount();
    repairAssert($dispatch->sendComposedLink(1,$w,1,$version(),bin2hex(random_bytes(16)),['body'=>$body]+$linkInput)==='sent','Link mail without placeholder failed: '.$format);
    $message=$dispatchTransport->messages[$before];[, , $url]=$linkFrom($message->body);
    repairAssert(str_contains($message->body,'Text ohne Link')&&strpos($message->body,'Angebot sicher öffnen:')<strpos($message->body,$url),'Link not appended after text: '.$format);
}

// 3b) Nutzerentscheidung 27.11.2026: jede gültige Adresse, auch ohne Ansprechpartner des Kunden.
$resetDispatch();$before=$dispatchCount();$foreign='Extern.Empfaenger@example.invalid';
repairAssert($dispatch->sendComposedLink(1,$w,1,$version(),bin2hex(random_bytes(16)),['to'=>$foreign]+$linkInput)==='sent','Free recipient address rejected');
$message=$dispatchTransport->messages[$before];[$freeLink]=$linkFrom($message->body);
$s=$pdo->prepare('SELECT recipient_contact_id,recipient_email,recipient_name FROM tenant_offer_customer_links WHERE id=?');$s->execute([$freeLink]);$free=$s->fetch();
repairAssert($message->to===$foreign&&(int)$free['recipient_contact_id']===0&&$free['recipient_email']===$foreign&&$free['recipient_name']===$foreign,'Free recipient not stored on the link');

// 4) Recht: Linkversand braucht link.send, nicht pdf.send.
$resetDispatch();$deny('pdf.send');
try{$before=$dispatchCount();repairAssert($dispatch->sendComposedLink(1,$w,1,$version(),bin2hex(random_bytes(16)),$linkInput)==='sent'&&$dispatchCount()>$before,'Link mail required PDF right');}
finally{$restore('pdf.send');}
$resetDispatch();$deny('link.send');$before=$dispatchCount();$links=$linkRows();
try{$dispatch->sendComposedLink(1,$w,1,$version(),bin2hex(random_bytes(16)),$linkInput);throw new RuntimeException('Link mail without link right');}
catch(DomainException){}finally{$restore('link.send');}
repairAssert($dispatchCount()===$before&&$linkRows()===$links,'Denied link mail left a trace');

// 5) Signiertes PDF-Formular berechtigt nicht zum Linkversand und umgekehrt.
$secret=bin2hex(random_bytes(32));$workspace='w';
$pdfForm=TenantOfferMailForm::sign(1,$w,1,$workspace,$version(),$secret);$linkForm=TenantOfferMailForm::sign(1,$w,1,$workspace,$version(),$secret,'link');
$post=static fn(array $form):array=>$form+['to_email'=>$linkInput['to'],'subject'=>'S','body'=>'B'];
try{TenantOfferMailForm::request(1,$w,1,$workspace,$secret,$post($pdfForm),'link');throw new RuntimeException('PDF form accepted for link mail');}catch(DomainException){}
try{TenantOfferMailForm::request(1,$w,1,$workspace,$secret,$post($linkForm),'pdf');throw new RuntimeException('Link form accepted for PDF mail');}catch(DomainException){}
repairAssert(TenantOfferMailForm::request(1,$w,1,$workspace,$secret,$post($linkForm),'link')['input']['to']===$linkInput['to'],'Link form rejected');

$resetDispatch();
if($linkDomain===''){$pdo->exec("UPDATE app_tenants SET entry_domain='' WHERE id=$w");}
echo "Link mail: existing form contract, invalid recipient without trace, any recipient address (27.11.2026), token-only URL, secure 90-day customer link, no attachment, placeholder/append in HTML and Editor.js, follow-ups, replay, link-vs-PDF rights and signed form separation passed.\n";
