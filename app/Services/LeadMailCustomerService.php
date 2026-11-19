<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use App\Core\DatabaseSchema;

final class LeadMailCustomerService
{
    public static function internalRecipients(\PDO $pdo, ?int $tenant=null): array
    {
        if (!DatabaseSchema::tableExists($pdo, 'wenzel_contacts')) {
            return [];
        }
        try {
            $contactColumns = DatabaseSchema::columns($pdo, 'wenzel_contacts');
            $hasNameColumn = isset($contactColumns['name']);
            $hasFirstNameColumn = isset($contactColumns['first_name']);
            $hasLastNameColumn = isset($contactColumns['last_name']);
            $hasEmailColumn = isset($contactColumns['email']);
            $hasActiveColumn = isset($contactColumns['is_active']);
            $hasSortColumn = isset($contactColumns['sort_order']);

            $select = ['wc.id', PersonNameQueryService::columns($pdo,'wenzel_contacts','wc')];
            if ($hasNameColumn) {
                $select[] = 'wc.name';
            } elseif ($hasFirstNameColumn || $hasLastNameColumn) {
                $select[] = 'TRIM(CONCAT_WS(" ", COALESCE(wc.first_name, ""), COALESCE(wc.last_name, ""))) AS name';
            } else {
                $select[] = 'CAST(wc.id AS CHAR) AS name';
            }
            if ($hasEmailColumn) {
                $select[] = 'wc.email';
            } else {
                $select[] = 'NULL AS email';
            }

            $where = ['1=1'];
            if ($hasActiveColumn) {
                $where[] = 'wc.is_active=1';
            }
            if ($hasEmailColumn) {
                $where[] = 'TRIM(COALESCE(wc.email, "")) <> ""';
            }

            $order = [];
            if ($hasSortColumn) {
                $order[] = 'wc.sort_order';
            }
            $order[] = 'name';
            $order[] = 'wc.id';

            $sql = 'SELECT '.implode(', ', $select).' FROM wenzel_contacts wc';
            if ($where) {
                $sql .= ' WHERE '.implode(' AND ', $where);
            }
            $sql .= \App\Tenancy\TenantContactScope::optionPredicate($pdo,$tenant);
            $sql .= ' ORDER BY '.implode(', ', $order);

            $stmt = $pdo->query($sql);
            $rows = $stmt ? $stmt->fetchAll() ?: [] : [];
            $recipients = [];
            foreach ($rows as $row) {
                $name = PersonNameService::listLabel($row);
                $email = trim((string)($row['email'] ?? ''));
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    continue;
                }
                $recipients[] = ['id' => (int)($row['id'] ?? 0), 'name' => $name, 'email' => $email];
            }
            return $recipients;
        } catch (Throwable $e) {
            error_log('wenzel_internal_contact_recipients failed: '.$e->getMessage());
            return [];
        }
    }

    public static function matchSender(\PDO $pdo,string $senderEmail): array
    {
        $senderEmail=mb_strtolower(trim($senderEmail),'UTF-8');
        $result=['customer_id'=>0,'contact_id'=>0,'customer_name'=>'','contact_name'=>'','match_type'=>'none','label'=>'Keine eindeutige Zuordnung gefunden'];
        if(!filter_var($senderEmail,FILTER_VALIDATE_EMAIL))return $result;

        if(DatabaseSchema::tableExists($pdo,'customer_contacts') && DatabaseSchema::tableExists($pdo,'customers')){
            $ccCols=DatabaseSchema::columns($pdo,'customer_contacts');
            if(isset($ccCols['email'])){
                $statusSql=isset($ccCols['status'])?" AND cc.status='active'":'';
                // Funktionspostfächer werden nicht automatisch Ansprechpartner (Nutzerauftrag 19.11.2026).
                if(isset($ccCols['is_function_mailbox'])){$statusSql.=' AND COALESCE(cc.is_function_mailbox,0)=0';}
                $contactOrder=isset($ccCols['is_primary'])?'cc.is_primary DESC,cc.id ASC':'cc.id ASC';
                $st=$pdo->prepare("SELECT cc.id contact_id,cc.customer_id,CONCAT_WS(' ',cc.first_name,cc.last_name) contact_name,c.name customer_name FROM customer_contacts cc INNER JOIN customers c ON c.id=cc.customer_id WHERE LOWER(TRIM(cc.email))=:sender_email".$statusSql." ORDER BY ".$contactOrder." LIMIT 2");
                $st->execute([':sender_email'=>$senderEmail]);
                $rows=$st->fetchAll()?:[];
                if(count($rows)===1){
                    $row=$rows[0];
                    return ['customer_id'=>(int)$row['customer_id'],'contact_id'=>(int)$row['contact_id'],'customer_name'=>(string)$row['customer_name'],'contact_name'=>trim((string)$row['contact_name']),'match_type'=>'contact_email','label'=>'Ansprechpartner anhand der E-Mail-Adresse erkannt'];
                }
            }
        }

        if(DatabaseSchema::tableExists($pdo,'customers')){
            $cCols=DatabaseSchema::columns($pdo,'customers');
            if(isset($cCols['email'])){
                $statusSql=isset($cCols['status'])?" AND status<>'archived'":'';
                $st=$pdo->prepare("SELECT id,name FROM customers WHERE LOWER(TRIM(email))=:sender_email".$statusSql." ORDER BY id ASC LIMIT 2");
                $st->execute([':sender_email'=>$senderEmail]);
                $rows=$st->fetchAll()?:[];
                if(count($rows)===1){
                    return ['customer_id'=>(int)$rows[0]['id'],'contact_id'=>0,'customer_name'=>(string)$rows[0]['name'],'contact_name'=>'','match_type'=>'customer_email','label'=>'Unternehmen anhand der E-Mail-Adresse erkannt'];
                }
            }
        }

        $domain=substr(strrchr($senderEmail,'@')?:'',1);
        $publicDomains=['gmail.com','googlemail.com','gmx.at','gmx.de','gmx.net','outlook.com','hotmail.com','hotmail.de','live.com','icloud.com','aon.at','yahoo.com','yahoo.de','web.de','mail.com','proton.me','protonmail.com'];
        if($domain===''||in_array($domain,$publicDomains,true))return $result;
        $candidateMap=[];
        try{
            if(DatabaseSchema::tableExists($pdo,'customers')){
                $cCols=DatabaseSchema::columns($pdo,'customers');
                if(isset($cCols['email'])){
                    $statusSql=isset($cCols['status'])?" AND status<>'archived'":'';
                    $st=$pdo->prepare("SELECT id,name FROM customers WHERE LOWER(SUBSTRING_INDEX(email,'@',-1))=:sender_domain".$statusSql." LIMIT 10");
                    $st->execute([':sender_domain'=>$domain]);
                    foreach($st->fetchAll()?:[] as $row){$candidateMap[(int)$row['id']]=['id'=>(int)$row['id'],'name'=>(string)$row['name']];}
                }
            }
            if(DatabaseSchema::tableExists($pdo,'customer_contacts') && DatabaseSchema::tableExists($pdo,'customers')){
                $ccCols=DatabaseSchema::columns($pdo,'customer_contacts');
                if(isset($ccCols['email'])){
                    $statusSql=isset($ccCols['status'])?" AND cc.status='active'":'';
                    $st=$pdo->prepare("SELECT DISTINCT c.id,c.name FROM customer_contacts cc INNER JOIN customers c ON c.id=cc.customer_id WHERE LOWER(SUBSTRING_INDEX(cc.email,'@',-1))=:contact_domain".$statusSql." LIMIT 10");
                    $st->execute([':contact_domain'=>$domain]);
                    foreach($st->fetchAll()?:[] as $row){$candidateMap[(int)$row['id']]=['id'=>(int)$row['id'],'name'=>(string)$row['name']];}
                }
            }
        }catch(Throwable $ignored){$candidateMap=[];}
        if(count($candidateMap)===1){
            $row=array_values($candidateMap)[0];
            return ['customer_id'=>(int)$row['id'],'contact_id'=>0,'customer_name'=>(string)$row['name'],'contact_name'=>'','match_type'=>'unique_domain','label'=>'Unternehmen anhand der eindeutigen Absender-Domain vorgeschlagen'];
        }
        return $result;
    }

    public static function formData(\PDO $pdo): array
    {
        $customers=[];$contacts=[];$users=[];
        try{
            $cCols=DatabaseSchema::columns($pdo,'customers');
            $num=isset($cCols['main_customer_number'])?'main_customer_number':'NULL AS main_customer_number';
            $where=isset($cCols['status'])?" WHERE status<>'archived'":'';
            $customers=$pdo->query('SELECT id,name,'.$num.' FROM customers'.$where.' ORDER BY name,id')->fetchAll()?:[];
        }catch(Throwable $ignored){}
        try{
            if(DatabaseSchema::tableExists($pdo,'customer_contacts')){
                $ccCols=DatabaseSchema::columns($pdo,'customer_contacts');
                $where=isset($ccCols['status'])?" WHERE status='active'":'';
                $contacts=$pdo->query('SELECT id,customer_id,first_name,last_name,email FROM customer_contacts'.$where.' ORDER BY last_name,first_name,id')->fetchAll()?:[];
            }
        }catch(Throwable $ignored){}
        try{
            $uCols=DatabaseSchema::columns($pdo,'users');
            $name=isset($uCols['name'])?'name':(isset($uCols['username'])?'username AS name':"CONCAT('User #',id) AS name");
            $where=isset($uCols['status'])?" WHERE status='active'":'';
            $users=$pdo->query('SELECT id,'.$name.','.PersonNameQueryService::columns($pdo,'users').' FROM users'.$where.' ORDER BY name,id')->fetchAll()?:[];
        }catch(Throwable $ignored){}
        return [$customers,$contacts,$users];
    }
}
