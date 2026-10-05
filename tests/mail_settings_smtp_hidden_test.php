<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth { public static function requirePermission(string $permission): void {} }
}
namespace App\Core {
    final class Database {
        public static function pdo(): \PDO { return $GLOBALS['settingsPdo']; }
        public static function optionalPdo(): ?\PDO { return self::pdo(); }
    }
    final class DatabaseSchema { public static function tableExists(\PDO $pdo,string $table):bool{return false;} public static function cachedTableExists(\PDO $pdo,string $table): bool { return true; } }
    final class Audit { public static function log(mixed ...$args): void {} }
}
namespace App\Http {
    final class OfferModuleAccess { public static function requireReady(): void {} }
}
namespace {
    require __DIR__.'/../vendor/autoload.php';
    require __DIR__.'/support/settings_reader_stub.php';
    function require_login(): void {}
    function csrf_check(): void {}
    function current_user_id(): int { return 1; }
    function current_user_is_superadmin(): bool { return true; }
    function redirect(string $url): never { throw new RuntimeException('redirect:'.$url); }
    function offer_setting_value(string $key,string $default=''): string { return $GLOBALS['stored'][$key] ?? $default; }
    function smtpCheck(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
    $GLOBALS['settingsPdo']=new class extends PDO {
        public function __construct() {}
        public function prepare(string $query,array $options=[]): PDOStatement|false {
            return new class extends PDOStatement {
                public function execute(?array $params=null): bool { $GLOBALS['stored'][$params[':k']]=$params[':v']; $GLOBALS['written'][]=$params[':k']; return true; }
            };
        }
    };
    $smtp=['host'=>'smtp.example.test','port'=>'465','encryption'=>'ssl','username'=>'old-user','password'=>'fixture-only','helo'=>'mail.example.test','timeout'=>'42'];
    $original=[]; foreach($smtp as $key=>$value) $original['offer_mail_smtp_'.$key]=$value;
    foreach(['smtp','microsoft_graph_system','php_mail'] as $transport) {
        $GLOBALS['stored']=$original+['offer_mail_transport'=>$transport]; $GLOBALS['written']=[];
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=['offer_mail_transport'=>$transport,'offer_mail_from_name'=>'Neuer Absender'];
        try { (new App\Http\Controller\MailSettingsController())->index(); throw new RuntimeException('Missing redirect'); }
        catch(RuntimeException $e) { smtpCheck($e->getMessage()==='redirect:/system/settings/mail?saved=1',$e->getMessage()); }
        smtpCheck(array_intersect_key($GLOBALS['stored'],$original)===$original,'Hidden central SMTP settings were changed');
        smtpCheck(!array_filter($GLOBALS['written'],fn($key)=>str_starts_with($key,'offer_mail_smtp_')),'Hidden SMTP settings must not be written');
        smtpCheck($GLOBALS['stored']['offer_mail_transport']===$transport,'Transport changed unexpectedly');
        smtpCheck($GLOBALS['stored']['offer_mail_from_name']==='Neuer Absender','Visible setting was not saved');
    }
    $stored=array_replace(App\Tenancy\TenantMailCatalog::defaults(),['transport'=>'smtp','from_email'=>'mail@example.test','smtp_host'=>'smtp.example.test','smtp_port'=>'465','smtp_encryption'=>'ssl','smtp_username'=>'old-user']);
    $posted=array_filter($stored,fn($key)=>!str_starts_with($key,'smtp_'),ARRAY_FILTER_USE_KEY);
    $posted['from_name']='Neuer Mandantenabsender';
    $merged=App\Tenancy\TenantMailCatalog::withStoredSmtpValues($posted,$stored);
    smtpCheck(App\Tenancy\TenantMailCatalog::validate($merged)===App\Tenancy\TenantMailCatalog::validate(array_replace($stored,['from_name'=>'Neuer Mandantenabsender'])),'Tenant SMTP fields not preserved');
    unset($posted['from_email']);
    try { App\Tenancy\TenantMailCatalog::validate(App\Tenancy\TenantMailCatalog::withStoredSmtpValues($posted,$stored)); throw new RuntimeException('Missing visible field accepted'); }
    catch(InvalidArgumentException $e) { smtpCheck($e->getMessage()==='Unvollständige Maileinstellungen.','Unexpected validation error'); }
    smtpCheck(!isset(App\Tenancy\TenantMailCatalog::formTransports('disabled')['smtp']),'SMTP offered for new selection');
    smtpCheck(isset(App\Tenancy\TenantMailCatalog::formTransports('smtp')['smtp']),'Existing transport cannot be preserved');
    echo "SMTP hidden settings: central POST preservation and tenant form validation passed\n";
}
