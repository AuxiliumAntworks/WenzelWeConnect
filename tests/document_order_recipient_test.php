<?php
declare(strict_types=1);
namespace App\Core {
    final class Database { public static function optionalPdo(): ?\PDO { return null; } }
}
namespace App\Services {
    final class SettingsReader {
        public static array $values=[];
        public static function offer(?\PDO $pdo,string $key,string $default=''): string { return self::$values[$key]??$default; }
    }
    final class MailCompanyVariableService { public static function values(?\PDO $pdo): array { return []; } }
    final class CustomerDocumentOrderFormSettings {
        public static function recipient(\PDO $pdo,int $customer): string { return PublicRequestSettingsService::internalRecipient('document_order'); }
    }
    final class PublicRequestMailService {
        public static array $sent=[];
        public static function internalHtml(...$args): string { return 'internal summary'; }
        public static function customerHtml(...$args): string { return 'customer summary'; }
        public static function sendNotification(...$args): bool { self::$sent[]=$args;return true; }
    }
}
namespace {
    require dirname(__DIR__).'/vendor/autoload.php';
    use App\Services\{PublicRequestSettingsService as Recipients,SettingsReader,MailTemplateSettingsService,PublicRequestMailService,TransportOrderService,MailAddressService};
    function check(bool $condition,string $message): void { if(!$condition)throw new RuntimeException($message); }
    $key='public_request_document_order_internal_to';
    foreach (['invalid','a@example.com,','a@example.com,,b@example.com','a@example.com;b@example.com',"a@example.com\r\nBcc: b@example.com", "a@example.com\0", ['a@example.com'], str_repeat('a@example.com,',50).'b@example.com',str_repeat('x',16001)] as $bad) {
        try { Recipients::validateDocumentRecipients($bad);throw new RuntimeException('Invalid input accepted'); }
        catch(InvalidArgumentException) {}
    }
    check(Recipients::validateDocumentRecipients(' ')==='','Empty field supported');
    check(Recipients::validateDocumentRecipients(' a@example.com, B@example.com, a@example.com ')==='a@example.com, B@example.com','Normalize and deduplicate');
    SettingsReader::$values=['public_request_order_internal_to'=>'orders@example.com','public_request_request_internal_to'=>'inquiries@example.com','public_request_internal_to'=>'legacy@example.com'];
    check(Recipients::internalRecipient('document_order')==='orders@example.com','Unconfigured documents retain existing recipient');
    SettingsReader::$values[$key]='docs@example.com, dispatch@example.com';
    check(Recipients::internalRecipient('document_order')==='docs@example.com, dispatch@example.com','Documents use own list');
    check(Recipients::internalRecipient('order')==='orders@example.com','Standard orders unchanged');
    check(Recipients::internalRecipient('request')==='inquiries@example.com','Inquiries unchanged');
    $values=[];foreach(MailTemplateSettingsService::fields() as $group)foreach($group['fields'] as $name=>$field)$values[$name]=$field['default'];
    $values[$key]=' docs@example.com, dispatch@example.com, docs@example.com ';
    check(MailTemplateSettingsService::validatedValues($values)[$key]==='docs@example.com, dispatch@example.com','Save validation normalizes list');
    unset($values[$key]);check(!array_key_exists($key,MailTemplateSettingsService::validatedValues($values)),'Old forms omit new setting');
    $pdo=new class extends PDO { public function __construct(){} };
    $notify=new ReflectionMethod(TransportOrderService::class,'notify');
    $request=['company_name'=>'Synthetic customer','contact_name'=>'Test','email'=>'customer@example.com','phone'=>'','service_type'=>'road'];
    $notify->invoke(new TransportOrderService(),$pdo,['lead_id'=>17,'token'=>'synthetic-token'],$request);
    check(count(PublicRequestMailService::$sent)===2,'Internal and customer messages remain separate');
    check(PublicRequestMailService::$sent[0][3]==='docs@example.com, dispatch@example.com','Actual notification path receives new list');
    check(PublicRequestMailService::$sent[0][7]==='customer@example.com','Reply-To unchanged');
    check(PublicRequestMailService::$sent[1][3]==='customer@example.com','Customer confirmation unchanged');
    check(count(MailAddressService::graphRecipients(PublicRequestMailService::$sent[0][3]))===2,'Graph transport parses both recipients');
    unset(SettingsReader::$values[$key],SettingsReader::$values['public_request_order_internal_to']);
    check(Recipients::internalRecipient('document_order')==='legacy@example.com','Legacy fallback unchanged');
    echo "Document recipients: validation, routing, old forms, actual notification path and customer confirmation passed; transport mocked, no messages sent.\n";
}
