<?php
declare(strict_types=1);
require __DIR__.'/../app/Services/ContactDataCompletionService.php';
use App\Services\ContactDataCompletionService as Completion;
final class CompletionPdo extends \Pdo\Sqlite {
    public int $queries = 0;
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false {
        $this->queries++;
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }
}
function completionCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$pdo = new CompletionPdo('sqlite::memory:');
$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY, name TEXT); CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,email TEXT); CREATE TABLE customer_contacts(id INTEGER PRIMARY KEY,customer_id INTEGER,created_by INTEGER,salutation TEXT,title TEXT,first_name TEXT,last_name TEXT,email TEXT,phone TEXT,mobile TEXT,status TEXT)');
$pdo->exec("INSERT INTO customers VALUES(1,'Synthetic company'); INSERT INTO users VALUES(1,'Synthetic owner','owner@example.test')");
$insert=$pdo->prepare('INSERT INTO customer_contacts VALUES(:id,1,1,:salutation,"",:first,:last,:email,"","",:status)');
$id=0; $expected=[];
foreach ([null,'','   ','Erika'] as $first) {
    foreach (['complete','salutation','last','email','invalid_email','archived'] as $variant) {
        $id++;
        $insert->execute([':id'=>$id, ':salutation'=>$variant==='salutation'?'':'frau', ':first'=>$first, ':last'=>$variant==='last'?'':'Muster', ':email'=>$variant==='email'?'':($variant==='invalid_email'?'invalid':'contact@example.test'), ':status'=>$variant==='archived'?'archived':'active']);
        if (!in_array($variant,['complete','archived'],true)) $expected[]=$id;
    }
}
$method=new ReflectionMethod(Completion::class,'collectIncompleteContacts');
$before=$pdo->queries;$scan=$method->invoke(null,$pdo);
completionCheck($pdo->queries-$before===1,'Scan must still use one query');
completionCheck($scan['total_contacts']===20,'Archived contacts excluded');
$actual=array_column($scan['rows'],'id');sort($actual);sort($expected);
completionCheck($actual===$expected,'Only missing required fields produce findings');
completionCheck($scan['missing_first_name_count']===0,'Legacy counter stays zero for new scans');
completionCheck($scan['missing_salutation_count']===4 && $scan['missing_last_name_count']===4 && $scan['missing_email_count']===8,'Other required fields still counted');
foreach($scan['rows'] as $row) {
    completionCheck($row['missing_first_name']===0 && !str_contains($row['message'],'Vorname'),'No first-name warning, even when another required field is missing');
    completionCheck(!str_ends_with($row['contact_name'],','),'No dangling comma without first name');
}
$legacy="Eigener Text bleibt.\r\nAnrede, Vorname, Nachname und E-Mail sind Pflicht.\r\nFehlender Vorname: {missing.first_name}\r\nFehlender Nachname: {missing.last_name}\r\n{contact.list}";
$normalized=Completion::normalizeFirstNameRequirement($legacy);
completionCheck(!str_contains($normalized,'Vorname'),'Old standard template text normalized');
completionCheck(str_contains($normalized,'Eigener Text bleibt.') && str_contains($normalized,'{missing.last_name}') && str_contains($normalized,'{contact.list}'),'Custom text and other variables preserved');
completionCheck($normalized===Completion::normalizeFirstNameRequirement($normalized),'Template transformation is idempotent');
$runtimeTemplate=(new ReflectionMethod(Completion::class,'emailOnlyBodyTemplate'))->invoke(null,$legacy);
completionCheck($runtimeTemplate===$normalized,'Outgoing report templates use the same first-name normalization');
completionCheck(Completion::normalizeFirstNameRequirement('Eigene Zählung: {missing.first_name}; {missing.email}')==='Eigene Zählung: {missing.first_name}; {missing.email}','Custom variable lines are not removed');
completionCheck(!str_contains(Completion::defaultUserBody(),'Vorname') && !str_contains(Completion::defaultSuperadminBody(),'missing.first_name'),'Default texts match current requirements');
$pdo->exec("DELETE FROM customer_contacts WHERE salutation='' OR last_name='' OR email IN ('','invalid')");
$scan=$method->invoke(null,$pdo);
completionCheck($scan['rows']===[] && $scan['by_user']===[],'First-name-only omissions produce no follow-up list');
echo "24 scan fixtures, single-query scan and template compatibility passed\n";
