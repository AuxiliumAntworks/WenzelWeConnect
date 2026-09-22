<?php
declare(strict_types=1);

namespace App\Core {
    final class Audit {
        public static function log(string $event,mixed ...$args): void {}
    }
}

namespace App\Services {
    final class OfferMailTemplateService {
        public static function plain(string $template, array $offer, array $user): string {
            return strtr($template, ['{offer.number}'=>(string)($offer['offer_number']??''), '{offer.title}'=>(string)($offer['title']??''), '{customer.name}'=>(string)($offer['customer_name']??''), '{user.name}'=>(string)($user['name']??''), '{offer.admin_url}'=>'https://example.test/system/offers/show?id='.(int)($offer['id']??0)]);
        }
        public static function html(string $template, array $offer, array $user): string { return self::plain($template, $offer, $user); }
    }
    final class SystemMailTemplateService {
        public static function prepare(string $subject, string $body, bool $html, ?array $heading = null): array {
            if ($heading !== ['customer'=>'Testkunde', 'title'=>'Kontraktlogistik 2026']) {
                throw new \RuntimeException('Customer and offer title must be passed separately from the subject');
            }
            if (!str_starts_with($body, 'Neues Angebot: ')) {
                throw new \RuntimeException('New-offer badge missing');
            }
            return [$body, $html];
        }
    }
    final class MailBadgeService {
        public static function withBadge(string $body, string $eyebrow): string { return $eyebrow.': '.$body; }
        public static function value(string $key, string $fallback=''): string { return $fallback; }
    }
    final class MailDeliveryService {
        public static function text(string $to,mixed ...$args): bool {
        global $sentMails,$sentMailPayloads,$failingRecipient;
        $sentMails[]=$to;
        $sentMailPayloads[]=['to'=>$to,'subject'=>(string)($args[0]??''),'body'=>(string)($args[1]??'')];
        return strtolower($to)!==strtolower($failingRecipient);
    }

    }
}

namespace {
    use App\Services\OfferSalesNotificationService;

    $sentMails=[];
    $sentMailPayloads=[];
    $failingRecipient='';

    function db_table_exists(PDO $pdo,string $table): bool {
        $stmt=$pdo->prepare("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name=:name");
        $stmt->execute([':name'=>$table]);
        return (int)$stmt->fetchColumn()>0;
    }
    function offer_setting_value(string $key,string $fallback=''): string {return $fallback;}
    function e(mixed $value): string {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    function current_user_id(): int {return 17;}
    require_once dirname(__DIR__).'/app/Services/UserNotificationPreferenceService.php';
    require_once dirname(__DIR__).'/app/Services/OfferSalesNotificationService.php';
    require_once dirname(__DIR__).'/app/Core/DatabaseSchema.php';
    require_once dirname(__DIR__).'/app/Services/OfferSettingStore.php';

    $pdo=new class('sqlite::memory:') extends \Pdo\Sqlite {
        public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false {
            if(preg_match('/^SHOW TABLES LIKE (.+)$/',$query,$m)){$query="SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1];}
            return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);
        }
    };
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    if(method_exists($pdo,'createFunction')){$pdo->createFunction('NOW',static fn():string=>date('Y-m-d H:i:s'));}
    else{$pdo->sqliteCreateFunction('NOW',static fn():string=>date('Y-m-d H:i:s'));}
    $pdo->exec('CREATE TABLE wenzel_contacts (id INTEGER PRIMARY KEY,name TEXT,email TEXT,is_active INTEGER,sort_order INTEGER)');
    $pdo->exec('CREATE TABLE offer_contact_assignments (offer_id INTEGER,contact_id INTEGER,assignment_role TEXT)');
    $pdo->exec('CREATE TABLE offer_mail_log (offer_id INTEGER,sent_by INTEGER,to_email TEXT,cc_email TEXT,bcc_email TEXT,reply_to_email TEXT,subject TEXT,body TEXT,attachment_filename TEXT,status TEXT,error_message TEXT,sender_connection_id INTEGER,sender_mailbox_id INTEGER,from_email TEXT,created_at TEXT)');
    $pdo->exec("INSERT INTO wenzel_contacts VALUES (1,'Sales A','sales-a@example.test',1,10),(2,'Sales ohne Mail','',1,20),(3,'Sales bereits CC','sales-cc@example.test',1,30)");
    $pdo->exec("INSERT INTO offer_contact_assignments VALUES (183,1,'sales'),(183,2,'sales'),(183,3,'sales')");

    $service=new OfferSalesNotificationService();
    $method=new ReflectionMethod($service,'notify');
    $offer=['id'=>183,'offer_number'=>'AN-183','title'=>'Kontraktlogistik 2026','customer_name'=>'Testkunde'];
    $user=['name'=>'Versender'];
    $result=$method->invoke($service,$pdo,183,$offer,$user,'kunde@example.test','sales-cc@example.test','','Kundenbetreff','from@example.test','Wenzel','reply@example.test',null);

    if($result!==['assigned'=>3,'sent'=>1,'failed'=>0,'already_informed'=>1,'missing_email'=>1]){
        throw new RuntimeException('unexpected sales notification result: '.json_encode($result));
    }
    if($sentMails!==['sales-a@example.test']){
        throw new RuntimeException('sales recipients were not deduplicated correctly');
    }
    if(!str_contains((string)($sentMailPayloads[0]['subject']??''),'AN-183 · Kontraktlogistik 2026 · Testkunde')
        ||!str_contains((string)($sentMailPayloads[0]['body']??''),'Angebotstitel: Kontraktlogistik 2026')){
        throw new RuntimeException('offer title missing from delivered sales notification');
    }
    $log=$pdo->query('SELECT to_email,status FROM offer_mail_log')->fetch(PDO::FETCH_ASSOC);
    if(($log['to_email']??'')!=='sales-a@example.test'||($log['status']??'')!=='sent'){
        throw new RuntimeException('successful sales notification was not logged');
    }

    $pdo->exec('DELETE FROM offer_contact_assignments WHERE contact_id<>1');
    $pdo->exec('DELETE FROM offer_mail_log');
    $sentMails=[];
    $failingRecipient='sales-a@example.test';
    $failedResult=$method->invoke($service,$pdo,183,$offer,$user,'kunde@example.test','','','Kundenbetreff','from@example.test','Wenzel','reply@example.test',null);
    if($failedResult['failed']!==1||$failedResult['sent']!==0){
        throw new RuntimeException('failed sales notification affected the result incorrectly');
    }
    $failedLog=$pdo->query('SELECT status,error_message FROM offer_mail_log')->fetch(PDO::FETCH_ASSOC);
    if(($failedLog['status']??'')!=='failed'||trim((string)($failedLog['error_message']??''))===''){
        throw new RuntimeException('failed sales notification was not logged independently');
    }

    echo "offer sales sent notification delivery test passed\n";
}
