<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\TenderWriteService as Write;
final class TenderCategoryPdo extends Pdo\Sqlite {
    public function lastInsertIdForTable(string $table): string|false { return $this->lastInsertId(); }
    public function query(string $query, ?int $fetchMode=null, mixed ...$args): PDOStatement|false {
        if (preg_match('/^SHOW TABLES LIKE (.+)$/',$query,$m)) { $query="SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$m[1]; }
        if (preg_match('/^SHOW COLUMNS FROM `([^`]+)`$/',$query,$m)) { $query='SELECT name AS Field FROM pragma_table_info('.$this->quote($m[1]).')'; }
        return $fetchMode===null ? parent::query($query) : parent::query($query,$fetchMode,...$args);
    }
}
$pdo=new TenderCategoryPdo('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$pdo->createFunction('NOW',static fn()=>'2026-09-17 12:00:00');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec('CREATE TABLE tenders(id INTEGER PRIMARY KEY,customer_id INTEGER,customer_contact_id INTEGER,title TEXT,tender_link TEXT,portal_username TEXT,portal_password_encrypted TEXT,price_request_mail_text TEXT,category_code TEXT,status_code TEXT,priority_code TEXT,submission_deadline TEXT,reminder_days_before INTEGER,owner_user_id INTEGER,processor_contact_id INTEGER,sales_contact_id INTEGER,description TEXT,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)');
$assert=static function(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$input=['customer_id'=>1,'title'=>'Test & Kategorie','status_code'=>'draft','category_code'=>'annual','submission_deadline'=>'2026-12-31T12:00'];
if (($argv[1] ?? '') === 'missing-schema') {
    $pdo->exec('ALTER TABLE tenders DROP COLUMN category_code');
    foreach (['create','update'] as $action) {
        try {
            if ($action === 'create') { Write::create($pdo,$input,7); }
            else { Write::update($pdo,$input,7,['id'=>1]); }
            throw new RuntimeException('Missing migration was ignored');
        } catch (InvalidArgumentException $error) {
            $assert(str_contains($error->getMessage(),'332'),'Actionable migration error');
        }
    }
    $assert((int)$pdo->query('SELECT COUNT(*) FROM tenders')->fetchColumn()===0,'Missing schema never writes data');
    echo "tender missing migration tests passed\n";
    exit;
}
$id=Write::create($pdo,$input,7);
$get=static fn()=> $pdo->query('SELECT * FROM tenders WHERE id='.$id)->fetch();
$row=$get();$assert($row['category_code']==='annual' && $row['created_by']===7 && $row['submission_deadline']==='2026-12-31 12:00:00','Create persists category and existing fields');
Write::update($pdo,array_replace($input,['category_code'=>'project','status_code'=>'won']),8,$row);
$row=$get();$assert($row['category_code']==='project' && $row['status_code']==='won' && $row['owner_user_id']===7 && $row['updated_by']===8,'Edit changes category and preserves owner');
Write::update($pdo,array_replace($input,['category_code'=>'spot']),8,$row);
$row=$get();$assert($row['category_code']==='spot','Spot category saved');
foreach (['invalid',[]] as $invalid) {
    try { Write::update($pdo,array_replace($input,['category_code'=>$invalid]),8,$row);throw new RuntimeException('Invalid category saved'); } catch (InvalidArgumentException) {}
    try { Write::create($pdo,array_replace($input,['category_code'=>$invalid]),8);throw new RuntimeException('Invalid category created'); } catch (InvalidArgumentException) {}
}
$assert($get()===$row && (int)$pdo->query('SELECT COUNT(*) FROM tenders')->fetchColumn()===1,'Invalid category never mutates records');
$without=$input;unset($without['category_code']);
Write::update($pdo,$without,8,$row);$assert($get()['category_code']==='spot','Omitted category preserves value');
Write::update($pdo,array_replace($input,['category_code'=>'']),8,$get());$assert($get()['category_code']===null,'Category can be explicitly cleared');
Write::create($pdo,$without,7);$assert($pdo->query('SELECT category_code FROM tenders ORDER BY id DESC LIMIT 1')->fetchColumn()===null,'New unassigned record stays unassigned');
require_once __DIR__.'/../app/Helpers/admin.php';
foreach (['annual','project','spot',''] as $category) {
    ob_start();App\Views\TenderRenderer::renderForm(['tender'=>['id'=>1,'category_code'=>$category], 'customers'=>[], 'customerContacts'=>[], 'wenzelContacts'=>[], 'users'=>[]]);$html=ob_get_clean();
    $assert(str_contains($html,'name="category_code"') && str_contains($html,'value="'.$category.'" selected'),'Form shows current category');
}
echo "tender category write tests passed\n";
