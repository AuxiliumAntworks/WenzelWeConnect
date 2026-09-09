<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\{VatNumberService as Number,ViesVatService as Vies,VatComparisonService as Compare,VatCheckStore,HmrcVatCipher as Cipher,HmrcVatService as Hmrc,HmrcVatTokenService as Token,OfferSettingStore as Settings};
use App\Views\VatReportFormatter;
$pdo = mailFixture();
Settings::save($pdo, 'customer_request_access_crypto_secret', base64_encode(str_repeat('a',32)));
mailSame('ATU12345678', Number::normalize(' at u123 45678 ')['display'], 'Normalize VAT spacing.');
mailSame('GR', Number::countryCodeNormalize('EL'), 'Greek country alias.');
mailSame(false, Number::syntaxCheck('ATU123')['valid'], 'Reject invalid format.');
$http = static function (string $method, string $url, array $headers, string $body, int $timeout): array {
    mailSame('POST',$method,'VIES SOAP method');
    mailCheck(str_contains($body,'<urn:countryCode>AT</urn:countryCode>'), 'SOAP country missing');
    return ['ok'=>true,'http_code'=>200,'body'=>'<soap:Envelope><valid>true</valid><name>Müller &amp; Söhne</name><address>Hauptstraße 1&#10;8010 Graz</address><requestDate>2026-09-09+02:00</requestDate></soap:Envelope>'];
};
$result=Vies::check('ATU12345678','',$http);
mailSame(true,$result['valid'],'VIES valid');
mailSame('Müller & Söhne',$result['name'],'VIES UTF-8/XML entities');
mailSame('2026-09-09',$result['request_date'],'VIES date normalization');
$placeholder=Vies::check('ATU12345678','',static fn()=>['ok'=>true,'http_code'=>200,'body'=>'<valid>true</valid><name>---</name><address>---</address>']);
mailSame(false,$placeholder['company_data_available'],'Placeholder data must stay unavailable.');
$fault=Vies::check('ATU12345678','',static fn()=>['ok'=>true,'http_code'=>200,'body'=>'<soap:Fault><faultstring>SERVICE_UNAVAILABLE</faultstring></soap:Fault>']);
mailSame(false,$fault['ok'],'SOAP faults are not valid checks.');
foreach ([['ok'=>false,'http_code'=>0,'body'=>'','error'=>'timeout'],['ok'=>true,'http_code'=>503,'body'=>'busy']] as $reply) {
    mailSame(false,Vies::check('ATU12345678','',static fn()=>$reply)['ok'],'Network failure distinction');
}
mailSame(100,Compare::compareScore('Müller & Söhne','Müller & Söhne'),'Identical names');
mailSame('unknown',Compare::compareStatus(0,false,true),'Missing source is not a mismatch.');
mailCheck(str_contains(VatReportFormatter::reportFormatAddress(['AX'=>'Åland (AX)'],'Straße 1, 00100 Ort AX','AX'),'Åland'),'Report country Unicode');
VatCheckStore::store(7,$pdo,42,'ATU12345678',$result,[],'manual');
VatCheckStore::store(7,$pdo,42,'ATU12345678',$result,[],'manual');
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM customer_vat_checks')->fetchColumn(),'Repeated identical click is stored once.');
$row=$pdo->query('SELECT * FROM customer_vat_checks')->fetch();
mailSame('Müller & Söhne',$row['vies_name'],'Saved name');
mailSame(7,(int)$row['checked_by'],'Explicit actor');
$encrypted=Cipher::encrypt($pdo,'Geheimnis mit Umlauten äöü');
mailSame('Geheimnis mit Umlauten äöü',Cipher::decrypt($pdo,$encrypted),'Cipher roundtrip');
$other=mailFixture();Settings::save($other,'customer_request_access_crypto_secret',base64_encode(str_repeat('b',32)));
mailSame('',Cipher::decrypt($other,$encrypted),'Do not reuse another database key.');
mailSame('legacy',Cipher::decrypt($pdo,'legacy'),'Legacy plaintext remains readable.');
foreach ([$pdo,$other] as $db) {
    Settings::save($db,'hmrc_vat_check_enabled','1');Settings::save($db,'hmrc_vat_client_id','fixture-client');
    Settings::save($db,'hmrc_vat_client_secret_encrypted',Cipher::encrypt($db,'fixture-secret'));
}
$calls=[];$http=static function($method,$url) use (&$calls): array {
    $calls[]=$method;
    return ['ok'=>true,'http_code'=>200,'body'=>json_encode($method==='POST'?['access_token'=>'fixture-token','expires_in'=>3600]:['target'=>['name'=>'Müller UK','address'=>['line1'=>'1 Road','postcode'=>'SW1A 1AA','countryCode'=>'GB']],'processingDate'=>'2026-09-09T10:00:00Z'])];
};
$gb=Hmrc::check($pdo,'GB123456789','',$http);
mailSame(true,$gb['valid'],'HMRC result');mailSame(true,$gb['address_is_partial'],'HMRC partial address boundary');
Hmrc::check($pdo,'GB123456789','',$http);mailSame(['POST','GET','GET'],$calls,'Reuse saved token.');
Hmrc::check($other,'GB123456789','',$http);mailSame(['POST','GET','GET','POST','GET'],$calls,'Token belongs to supplied database.');
$unauthorized=Hmrc::check($pdo,'GB123456789','',static fn()=>['ok'=>true,'http_code'=>401,'body'=>'{}']);
mailSame('authentication',$unauthorized['error_type'],'HMRC authentication failure');
mailSame('',Settings::get($pdo,'hmrc_vat_access_token_encrypted',''),'401 clears the database token.');
$missing=Hmrc::check($other,'GB123456789','',static fn()=>['ok'=>true,'http_code'=>404,'body'=>'{}']);
mailSame(true,$missing['ok'],'404 is an authoritative negative');mailSame(false,$missing['valid'],'404 invalid');
echo "VAT services tests passed\n";
