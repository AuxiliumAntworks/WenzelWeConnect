<?php
declare(strict_types=1);
require __DIR__.'/support/tender_portal_bootstrap.php';

use App\Services\TenderWriteService as Write;
use App\Services\TenderCredentialService as Credentials;

$pdo = portalFixture();
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$pdo->exec('CREATE TABLE tenders(id INTEGER PRIMARY KEY,customer_id INTEGER,customer_contact_id INTEGER,title TEXT,tender_link TEXT,portal_username TEXT,portal_password_encrypted TEXT,price_request_mail_text TEXT,category_code TEXT,status_code TEXT,priority_code TEXT,submission_deadline TEXT,reminder_days_before INTEGER,owner_user_id INTEGER,processor_contact_id INTEGER,sales_contact_id INTEGER,description TEXT,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)');
$input = ['customer_id'=>1, 'title'=>'Portal-Ausschreibung', 'status_code'=>'draft', 'tender_link'=>'https://portal.example.test/tender/123', 'portal_username'=>'demo', 'portal_password'=>'test password'];
$get = static fn(int $id): array => $pdo->query('SELECT * FROM tenders WHERE id='.$id)->fetch();
$count = static fn(): int => (int)$pdo->query('SELECT COUNT(*) FROM tender_portals')->fetchColumn();
$id = Write::create($pdo, $input, 1);
$portal = $pdo->query('SELECT * FROM tender_portals')->fetch();
portalCheck($get($id)['title']===$input['title'] && $count()===1, 'Creation persists tender and portal');
portalCheck($portal['url']===$input['tender_link'] && $portal['name']==='portal.example.test' && $portal['customer_id']===1 && $portal['responsible_user_id']===1, 'Portal identity and responsibility');
portalCheck($portal['login_interval_days']===null && $portal['next_login_due']===null, 'No automatic reminder');
portalCheck($portal['password_encrypted']!==$input['portal_password'] && Credentials::portalPasswordDecrypt($portal['password_encrypted'], $pdo)===$input['portal_password'], 'Encrypted credentials copied');
$pdo->exec("UPDATE tender_portals SET name='Manuell gepflegt',is_active=0,login_interval_days=30,next_login_due='2026-12-01'");
$preserved = $pdo->query('SELECT * FROM tender_portals')->fetch();
Write::update($pdo, array_replace($input, ['tender_link'=>'https://PORTAL.example.test/tender/456', 'portal_password'=>'changed']), 2, $get($id));
portalCheck($count()===1 && $pdo->query('SELECT * FROM tender_portals')->fetch()===$preserved, 'Repeated use preserves existing portal including credentials, activation and reminders');
Write::create($pdo, array_replace($input, ['customer_id'=>2]), 1);
Write::create($pdo, array_replace($input, ['portal_username'=>'second-account']), 1);
portalCheck($count()===3, 'Different customers and accounts remain separate');
$noLink = array_replace($input, ['tender_link'=>'', 'portal_password'=>'']);
$without = Write::create($pdo, $noLink, 1);
portalCheck($count()===3, 'No link does not create a portal');
$pdo->exec('UPDATE tenders SET owner_user_id=3 WHERE id='.$without);
Write::update($pdo, array_replace($input, ['tender_link'=>'https://new.example.test', 'portal_username'=>'', 'portal_password'=>'']), 2, $get($without));
$new = $pdo->query('SELECT * FROM tender_portals ORDER BY id DESC LIMIT 1')->fetch();
portalCheck($count()===4 && $new['responsible_user_id']===2 && $new['username']==='', 'Edit adds a portal without credentials and falls back from inactive owner to actor');
$before = $get($id);
$tenderCount = (int)$pdo->query('SELECT COUNT(*) FROM tenders')->fetchColumn();
foreach (['javascript:alert(1)', 'https://user:password@example.test'] as $badUrl) {
    foreach (['create', 'update'] as $action) {
        try {
            $bad = array_replace($input, ['tender_link'=>$badUrl]);
            if ($action==='create') { Write::create($pdo, $bad, 1); }
            else { Write::update($pdo, $bad, 1, $before); }
            throw new RuntimeException('Invalid portal accepted');
        } catch (InvalidArgumentException) {}
        portalCheck($get($id)===$before && (int)$pdo->query('SELECT COUNT(*) FROM tenders')->fetchColumn()===$tenderCount && $count()===4, 'Invalid portal rolls back all writes');
    }
}
$pdo->exec('DROP TABLE tender_portals');
try { Write::update($pdo, $input, 1, $before); throw new RuntimeException('Missing portal schema ignored'); }
catch (InvalidArgumentException $error) { portalCheck(str_contains($error->getMessage(), '318'), 'Migration hint'); }
portalCheck($get($id)===$before, 'Missing schema rolls back tender changes');
Write::create($pdo, $noLink, 1);
echo "tender portal registration tests passed\n";
