<?php
declare(strict_types=1);
namespace App\Services {
    // No external notifications or runtime schema expansion in synthetic integration tests.
    final class CustomerActivityNotificationService {public static function notify(mixed ...$args): void {}}
    final class LeadSchemaService {public static function ensure(\PDO $pdo): void {} public static function ensureDocuments(\PDO $pdo): void {}}
    final class PublicRequestMailService {
        public static array $sent=[];
        public static function sendNotification(mixed ...$args): bool {self::$sent[]=$args;return true;}
        public static function internalHtml(mixed ...$args): string {return 'synthetic';}
        public static function customerHtml(mixed ...$args): string {return 'synthetic';}
    }
}
namespace {
    if (!str_starts_with(realpath(__DIR__.'/../..'),'/private/tmp/')) throw new RuntimeException('Run transport tests in an isolated /private/tmp copy');
    require __DIR__.'/../../vendor/autoload.php';
    require __DIR__.'/../../app/Helpers/helpers.php';
    function transportCheck(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
    function transportPdo(): PDO {
        $runtime=getenv('WC_TRANSPORT_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.posix_geteuid().'-transport-orders';
        transportCheck((str_starts_with($runtime,'/private/tmp/weconnect-mariadb-'.posix_geteuid()) || $runtime==='/private/tmp/weconnect-doc-recipients-mariadb-'.posix_geteuid()) && !is_link($runtime),'Unsafe runtime');
        transportCheck(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Missing local marker');
        $pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        $server=$pdo->query('SELECT @@datadir dir,@@skip_networking isolated,@@event_scheduler events')->fetch();
        transportCheck(realpath($server['dir'])===realpath($runtime.'/data') && (int)$server['isolated']===1 && $server['events']==='OFF','Not a synthetic local instance');
        (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
        $_ENV['APP_KEY']='synthetic-transport-order-test-key-000000000000';
        $_ENV['TRANSPORT_DOCUMENT_ORDERS_ENABLED']='1';$_ENV['TRANSPORT_PDFTOTEXT_BIN']='/opt/homebrew/bin/pdftotext';
        return $pdo;
    }
    function transportSchema(PDO $pdo): void {
        $pdo->exec("CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(255),email VARCHAR(255),phone VARCHAR(120),street VARCHAR(255),zip VARCHAR(30),city VARCHAR(120),country_code VARCHAR(5),uid_number VARCHAR(60),status VARCHAR(20));
        INSERT INTO customers VALUES(1,'Synthetischer Kunde GmbH','kunde@example.test','+43 123 45','Testweg 1','8010','Graz','AT','','active'),(2,'Anderer Kunde','other@example.test','','','','','AT','','active');
        CREATE TABLE customer_request_access_tokens(id BIGINT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,token_hash CHAR(64) UNIQUE,access_type VARCHAR(20),is_active TINYINT,expires_at DATETIME);
        CREATE TABLE offer_settings(setting_key VARCHAR(255) PRIMARY KEY,setting_value LONGTEXT,is_active TINYINT DEFAULT 1);
        INSERT INTO offer_settings VALUES('public_request_default_user_id','1',1);
        CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20));INSERT INTO users VALUES(1,'active');
        CREATE TABLE leads(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED,customer_contact_id INT UNSIGNED,responsible_user_id INT UNSIGNED,created_by INT UNSIGNED,updated_by INT UNSIGNED,lead_type_code VARCHAR(50),status_code VARCHAR(50),subject VARCHAR(255),description LONGTEXT,source VARCHAR(80),source_reference VARCHAR(80),metadata_json LONGTEXT,created_at DATETIME,updated_at DATETIME);
        CREATE TABLE lead_statuses(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,code VARCHAR(80) UNIQUE,name VARCHAR(255),sort_order INT,is_active TINYINT,is_closed TINYINT,created_at DATETIME,updated_at DATETIME);
        CREATE TABLE lead_types(code VARCHAR(80) PRIMARY KEY,name VARCHAR(255),icon VARCHAR(80),sort_order INT,is_active TINYINT,created_at DATETIME,updated_at DATETIME);
        CREATE TABLE lead_entries(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,lead_id BIGINT UNSIGNED,user_id INT UNSIGNED,entry_text LONGTEXT,result_code VARCHAR(80),created_at DATETIME,updated_at DATETIME);
        CREATE TABLE lead_documents(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,lead_id BIGINT UNSIGNED,uploaded_by INT UNSIGNED,original_name VARCHAR(255),stored_name VARCHAR(255),mime_type VARCHAR(150),file_size BIGINT UNSIGNED,storage_path VARCHAR(500),created_at DATETIME);
        CREATE TABLE design_settings(setting_key VARCHAR(255) PRIMARY KEY,setting_value TEXT);
        CREATE TABLE freight_countries(country_code VARCHAR(5) PRIMARY KEY,name VARCHAR(255),sort_order INT,is_active TINYINT);INSERT INTO freight_countries VALUES('AT','Österreich',1,1),('DE','Deutschland',2,1),('IT','Italien',3,1);");
        App\Services\PublicRequestRepository::ensureSchema($pdo);
        $sql=file_get_contents(__DIR__.'/../../_database/migrations/464_public_transport_orders.sql');$pdo->exec($sql);$pdo->exec($sql);
        foreach ([1=>'WZL-AAAA-BBBB-CCCC-DDDD',2=>'WZL-EEEE-FFFF-GGGG-HHHH'] as $id=>$code) {
            $hash=hash_hmac('sha256',App\Services\CustomerAccessCodeService::normalize($code),App\Services\CustomerAccessCipher::key($pdo));
            $pdo->prepare("INSERT INTO customer_request_access_tokens VALUES(?,?,?,'order',1,NULL)")->execute([$id,$id,$hash]);
        }
    }
    function transportPdf(string $path): void {
        $pdf=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/wc-transport-mpdf']);
        $pdf->WriteHTML('<h1>Transportauftrag</h1><p>Belegnummer/Datum: TEST-1 / 22.10.2026</p><table width="100%"><tr><td>Lieferantenadresse:</td><td>Lieferadresse:</td><td>Rechnungsadresse:</td></tr><tr><td>Lieferant GmbH</td><td>Empfaenger GmbH</td><td>Kunde</td></tr><tr><td>Testweg 1</td><td>Testweg 2</td><td>Testweg 3</td></tr><tr><td>AT 8010 Graz</td><td>DE 20095 Hamburg</td><td>AT 1010 Wien</td></tr></table><p>Liefertermin: 27.10.2026</p>');$pdf->Output($path,'F');
    }
    function transportInput(string $id): array {return ['id'=>$id,'reference'=>'TEST-1','pickup_company'=>'Lieferant GmbH','pickup_street'=>'Testweg 1','pickup_zip'=>'8010','pickup_city'=>'Graz','pickup_country'=>'AT','delivery_company'=>'Empfänger GmbH','delivery_street'=>'Testweg 2','delivery_zip'=>'20095','delivery_city'=>'Hamburg','delivery_country'=>'DE','delivery_date'=>'2026-10-27','goods'=>'2 Paletten','notes'=>'{"blocks":[{"type":"paragraph","data":{"text":"Hinweis für {order.reference}"}}]}','reviewed'=>true];}
}
