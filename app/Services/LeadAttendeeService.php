<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;
use App\Core\DatabaseSchema;
use App\Tenancy\{LeadRecordAccess,LeadRequestContext,TenantScopeReadFilter};

final class LeadAttendeeService
{
    public static function load(PDO $pdo,int $leadId,?LeadRecordAccess $access=null): array {
        if($leadId<1) return [];
        $access ??= LeadRequestContext::access($pdo);
        $access?->requireRecord($leadId);
        if(!$pdo->inTransaction())\App\Services\LeadCalendarSchemaService::ensure($pdo);
        $st=$pdo->prepare('SELECT * FROM lead_attendees WHERE lead_id=:lead_id ORDER BY attendee_type,display_name,email');
        $st->execute([':lead_id'=>$leadId]);
        return $st->fetchAll() ?: [];
    }

    public static function parseExternal(string $line): ?array {
        // v1051: Externe Teilnehmer robust aus Excel/Browser/Outlook-kompatiblen
        // Schreibweisen übernehmen. Das Feld ist bewusst Klartext und kein Editor.js-Feld.
        $line=html_entity_decode($line,ENT_QUOTES|ENT_HTML5,'UTF-8');
        $line=str_replace(["\xC2\xA0","mailto:"],[' ',''],$line);
        $line=trim($line); if($line==='') return null;
        $name='';$email='';
        if(preg_match('/^(.*?)\s*[<（(]\s*([^>）)]+@[^>）)]+)\s*[>）)]$/u',$line,$m)){
            $name=trim($m[1]," \t\n\r\0\x0B\"'");
            $email=trim($m[2]);
        }elseif(preg_match('/([A-Z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[A-Z0-9.-]+\.[A-Z]{2,})/iu',$line,$m)){
            $email=trim($m[1]);
            $name=trim(str_replace($m[1],'',$line)," \t\n\r\0\x0B<>-–—,;:\"'");
        }else{
            $email=$line;
        }
        $email=trim($email," \t\n\r\0\x0B<>;,\"");
        $email=mb_strtolower($email,'UTF-8');
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)) return null;
        return ['name'=>$name,'email'=>$email];
    }

    public static function save(?int $actorId, PDO $pdo,int $leadId,array $post): array {
        if(!$pdo->inTransaction()){
            if(!$pdo->inTransaction())\App\Services\LeadCalendarSchemaService::ensure($pdo);
        }
        $rows=[];
        $userIds=array_values(array_unique(array_filter(array_map('intval',(array)($post['attendee_user_ids']??[])))));
        if($userIds){
            $marks=implode(',',array_fill(0,count($userIds),'?'));
            $st=$pdo->prepare('SELECT id,name,email FROM users WHERE id IN ('.$marks.')');$st->execute($userIds);
            foreach($st->fetchAll() as $r){$email=mb_strtolower(trim((string)($r['email']??'')),'UTF-8');if(filter_var($email,FILTER_VALIDATE_EMAIL))$rows[$email]=['type'=>'internal_user','ref'=>(int)$r['id'],'name'=>(string)($r['name']??''),'email'=>$email];}
        }
        $contactIds=array_values(array_unique(array_filter(array_map('intval',(array)($post['attendee_contact_ids']??[])))));
        if($contactIds && DatabaseSchema::tableExists($pdo,'customer_contacts')){
            $marks=implode(',',array_fill(0,count($contactIds),'?'));
            $st=$pdo->prepare('SELECT id,first_name,last_name,email FROM customer_contacts WHERE id IN ('.$marks.')');$st->execute($contactIds);
            foreach($st->fetchAll() as $r){$email=mb_strtolower(trim((string)($r['email']??'')),'UTF-8');$name=trim((string)($r['first_name']??'').' '.(string)($r['last_name']??''));if(filter_var($email,FILTER_VALIDATE_EMAIL))$rows[$email]=['type'=>'customer_contact','ref'=>(int)$r['id'],'name'=>$name,'email'=>$email];}
        }
        $externalRaw=(string)($post['external_attendees']??'');
        $externalRaw=str_replace(["\r\n","\r","\xC2\xA0"],["\n","\n",' '],$externalRaw);
        // Eine Adresse pro Zeile ist der Standard; Semikolon wird ebenfalls als
        // Trennzeichen akzeptiert. Kommas innerhalb eines Anzeigenamens bleiben erhalten.
        $externalParts=preg_split('/[;\n]+/u',$externalRaw,-1,PREG_SPLIT_NO_EMPTY) ?: [];
        $invalidExternal=[];
        foreach($externalParts as $line){
            $parsed=\App\Services\LeadAttendeeService::parseExternal($line);
            if($parsed){
                $rows[$parsed['email']]=['type'=>'external','ref'=>null,'name'=>$parsed['name'],'email'=>$parsed['email']];
            }elseif(trim($line)!==''){
                $invalidExternal[]=trim($line);
            }
        }
        if($invalidExternal){
            throw new RuntimeException('Ungültige externe Teilnehmeradresse: '.implode(', ',$invalidExternal));
        }
        $ownTransaction=!$pdo->inTransaction();
        if($ownTransaction)$pdo->beginTransaction();
        try{
            $access=LeadRecordAccess::forRecord($pdo,(int)$actorId,$leadId);
            if($access){
                $lead=$access->requireRecord($leadId,true);
                foreach($rows as $row){
                    if($row['type']==='internal_user' && !(new LeadRecordAccess($pdo,(int)$row['ref'],$access->tenant))->allowed())throw new RuntimeException('Interner Teilnehmer ist für diesen Mandanten nicht verfügbar.');
                    if($row['type']==='customer_contact'){
                        $check=$pdo->prepare('SELECT id FROM customer_contacts WHERE id=? AND customer_id=?');$check->execute([$row['ref'],$lead['customer_id']]);
                        if(!$check->fetchColumn())throw new RuntimeException('Teilnehmer gehört nicht zum Kunden des Leads.');
                    }
                }
            }
            $pdo->prepare('DELETE FROM lead_attendees WHERE lead_id=:lead_id')->execute([':lead_id'=>$leadId]);
            $ins=$pdo->prepare('INSERT INTO lead_attendees (lead_id,attendee_type,reference_id,display_name,email,response_status,source,created_at,updated_at) VALUES (:lead_id,:type,:ref,:name,:email,NULL,"wenzel",NOW(),NOW())');
            foreach($rows as $r)$ins->execute([':lead_id'=>$leadId,':type'=>$r['type'],':ref'=>$r['ref'],':name'=>$r['name'],':email'=>$r['email']]);
            $verify=$pdo->prepare('SELECT COUNT(*) FROM lead_attendees WHERE lead_id=:lead_id');
            $verify->execute([':lead_id'=>$leadId]);
            if((int)$verify->fetchColumn()!==count($rows)) throw new RuntimeException('Die Teilnehmer konnten nicht vollständig gespeichert werden.');
            if($ownTransaction&&$pdo->inTransaction())$pdo->commit();
        }catch(Throwable $e){
            if($ownTransaction&&$pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
        Audit::log('lead.attendees.saved',$actorId,'lead',(string)$leadId,['count'=>count($rows),'emails'=>array_keys($rows)]);
        return array_values($rows);
    }

    public static function graphPayload(PDO $pdo,int $leadId,string $organizerEmail='',?LeadRecordAccess $access=null): array {
        $organizerEmail=mb_strtolower(trim($organizerEmail),'UTF-8');$out=[];
        foreach(\App\Services\LeadAttendeeService::load($pdo,$leadId,$access) as $r){$email=mb_strtolower(trim((string)$r['email']),'UTF-8');if(!filter_var($email,FILTER_VALIDATE_EMAIL)||($organizerEmail!==''&&$email===$organizerEmail))continue;$out[]=['emailAddress'=>['address'=>$email,'name'=>trim((string)($r['display_name']??''))],'type'=>'required'];}
        return $out;
    }

    public static function syncFromGraph(PDO $pdo,int $leadId,array $attendees,?LeadRecordAccess $access=null): void {
        $access ??= LeadRequestContext::access($pdo);
        $lead=$access?->requireRecord($leadId,true);
        if(!$pdo->inTransaction())\App\Services\LeadCalendarSchemaService::ensure($pdo);$rows=[];
        foreach($attendees as $a){if(!is_array($a))continue;$ea=is_array($a['emailAddress']??null)?$a['emailAddress']:[];$email=mb_strtolower(trim((string)($ea['address']??'')),'UTF-8');if(!filter_var($email,FILTER_VALIDATE_EMAIL))continue;$name=trim((string)($ea['name']??''));$status='';if(is_array($a['status']??null))$status=trim((string)($a['status']['response']??''));$rows[$email]=['name'=>$name,'status'=>$status];}
        $pdo->prepare('DELETE FROM lead_attendees WHERE lead_id=:lead_id')->execute([':lead_id'=>$leadId]);
        $userFilter=['where'=>'1=1','params'=>[]];
        if($access){
            $userFilter=TenantScopeReadFilter::forUser(0,$access->tenant,'leads','attendee_');
            $userFilter['where']=str_replace(':attendee_actor','person.id',$userFilter['where']);unset($userFilter['params'][':attendee_actor']);
        }
        $userFind=$pdo->prepare('SELECT person.id,person.name FROM users person WHERE LOWER(person.email)=:email AND '.$userFilter['where'].' LIMIT 1');
        $contactWhere=$access?' AND customer_id='.(int)$lead['customer_id']:'';
        $contactFind=DatabaseSchema::tableExists($pdo,'customer_contacts')?$pdo->prepare('SELECT id,TRIM(CONCAT(COALESCE(first_name,"")," ",COALESCE(last_name,""))) name FROM customer_contacts WHERE LOWER(email)=:email'.$contactWhere.' LIMIT 1'):null;
        $ins=$pdo->prepare('INSERT INTO lead_attendees (lead_id,attendee_type,reference_id,display_name,email,response_status,source,created_at,updated_at) VALUES (:lead_id,:type,:ref,:name,:email,:status,"outlook",NOW(),NOW())');
        foreach($rows as $email=>$r){$type='external';$ref=null;$name=$r['name'];$userFind->execute([':email'=>$email]+$userFilter['params']);$u=$userFind->fetch();if($u){$type='internal_user';$ref=(int)$u['id'];if($name==='')$name=(string)$u['name'];}elseif($contactFind){$contactFind->execute([':email'=>$email]);$c=$contactFind->fetch();if($c){$type='customer_contact';$ref=(int)$c['id'];if($name==='')$name=(string)$c['name'];}}$ins->execute([':lead_id'=>$leadId,':type'=>$type,':ref'=>$ref,':name'=>$name,':email'=>$email,':status'=>$r['status']]);}
    }
}
