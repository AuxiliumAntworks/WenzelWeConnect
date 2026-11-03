<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use App\Services\{ContactDepartmentService,CustomerContactImageService,OfferContactAreaService,PersonNameService,WenzelContactEmailService};
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Writes the existing complete contact record, scoped and audited atomically. */
final class TenantContactEditor
{
    public function __construct(private readonly PDO $pdo) {}

    public function save(int $actor,int $tenant,int $id,int $expected,array $post,array $files=[]): int
    {
        $this->pdo->beginTransaction();
        $uploaded=[];
        try {
            (new TenantContactAuthority($this->pdo))->require($actor,$tenant,true);
            $before=$id>0?TenantContactScope::requireContact($this->pdo,$tenant,$id,false,true):null;
            if(($before===null&&$expected!==0)||($before!==null&&(int)$before['revision']!==$expected))throw new PermissionConflict('Der Ansprechpartner wurde zwischenzeitlich geändert. Bitte neu laden.');
            if(!empty($before['deleted_at'])&&!$this->mayDelete($actor))throw new DomainException('Gelöschter Ansprechpartner ist nicht bearbeitbar.');
            $data=$this->values($post,$before);
            $departments=ContactDepartmentService::validate($this->pdo,$post);
            foreach(['department_id'=>'wenzel_contact_departments','area_id'=>'wenzel_contact_areas','role_id'=>'wenzel_contact_roles'] as $key=>$table){
                if(!$data[$key])continue;$s=$this->pdo->prepare('SELECT id FROM '.$table.' WHERE id=?');$s->execute([$data[$key]]);
                if(!$s->fetchColumn())throw new InvalidArgumentException('Die gewählte Abteilung, der Bereich oder die Rolle ist nicht mehr verfügbar.');
            }
            if($data['role_id']){$s=$this->pdo->prepare('SELECT code FROM wenzel_contact_roles WHERE id=?');$s->execute([$data['role_id']]);$role=$s->fetchColumn();if($role==='processor')$data['is_processor']=1;if($role==='sales')$data['is_sales']=1;}
            foreach(['photo_file'=>['photo','photo_path'],'signature_svg_file'=>['signature','signature_svg_path']] as $key=>[$kind,$column]){
                $data[$column]=(string)($before[$column]??'');
                if(isset($files[$key])){$path=(new CustomerContactImageService())->store($files[$key],$kind);if($path!==null){$uploaded[]=$path;$data[$column]=$path;}}
            }
            $signature=$data['signature_text'];
            $write=function(PDO $connection)use(&$id,$data):void{
                if($id>0){$sql='UPDATE wenzel_contacts SET '.implode(',',array_map(static fn($key)=>$key.'=?',array_keys($data))).',updated_at=NOW() WHERE id=?';$connection->prepare($sql)->execute([...array_values($data),$id]);}
                else{$sql='INSERT INTO wenzel_contacts('.implode(',',array_keys($data)).',created_at,updated_at) VALUES('.implode(',',array_fill(0,count($data),'?')).',NOW(),NOW())';$connection->prepare($sql)->execute(array_values($data));$id=(int)$connection->lastInsertId();}
            };
            if(method_exists($this->pdo,'withoutAudit'))$this->pdo->withoutAudit($write);else $write($this->pdo);
            if(!$before){
                $this->pdo->prepare('INSERT INTO tenant_internal_contacts(tenant_id,contact_id) VALUES(?,?)')->execute([$tenant,$id]);
                $this->pdo->prepare('INSERT INTO tenant_contact_settings(tenant_id,contact_id,revision,signature_text) VALUES(?,?,1,?)')->execute([$tenant,$id,$signature]);
            }else $this->pdo->prepare('UPDATE tenant_contact_settings SET revision=revision+1,signature_text=? WHERE tenant_id=? AND contact_id=?')->execute([$signature,$tenant,$id]);
            if(empty($before['deleted_at']))OfferContactAreaService::syncPrimary($this->pdo,$id,(int)$data['area_id'],(int)$data['role_id']);
            ContactDepartmentService::save($this->pdo,$id,$departments);
            $after=TenantContactScope::requireContact($this->pdo,$tenant,$id,false);
            TenantContactScope::audit($this->pdo,$actor,$tenant,$before?'contact.updated':'contact.created',$id,$before,$after);
            $this->pdo->commit();return $id;
        }catch(Throwable $e){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            foreach($uploaded as $path)@unlink(dirname(__DIR__,2).'/'.$path);
            throw $e;
        }
    }

    public function delete(int $actor,int $tenant,int $id,int $expected): void
    {
        $this->pdo->beginTransaction();
        try{
            (new TenantContactAuthority($this->pdo))->require($actor,$tenant,true);
            if(!$this->mayDelete($actor,true))throw new DomainException('Nur Superadmins dürfen Ansprechpartner löschen.');
            $before=TenantContactScope::requireContact($this->pdo,$tenant,$id,false,true);
            if((int)$before['revision']!==$expected||!empty($before['deleted_at']))throw new PermissionConflict('Der Ansprechpartner wurde zwischenzeitlich geändert.');
            $this->pdo->prepare('UPDATE wenzel_contacts SET is_active=0,deleted_at=NOW(),deleted_by=?,updated_at=NOW() WHERE id=?')->execute([$actor,$id]);
            $this->pdo->prepare('UPDATE tenant_contact_settings SET revision=revision+1 WHERE tenant_id=? AND contact_id=?')->execute([$tenant,$id]);
            $this->pdo->prepare('UPDATE wenzel_contact_area_roles SET is_active=0,updated_at=NOW() WHERE contact_id=?')->execute([$id]);
            $this->pdo->prepare('UPDATE tenant_department_contact_settings SET order_mail_contact_id=NULL,revision=revision+1 WHERE tenant_id=? AND order_mail_contact_id=?')->execute([$tenant,$id]);
            $this->pdo->prepare('DELETE FROM tenant_department_contact_leads WHERE tenant_id=? AND contact_id=?')->execute([$tenant,$id]);
            if(DatabaseSchema::cachedTableExists($this->pdo,'customers'))foreach(['default_processor_contact_id','default_sales_contact_id'] as $column) {
                if(DatabaseSchema::hasColumn($this->pdo,'customers',$column))$this->pdo->prepare('UPDATE customers SET '.$column.'=NULL WHERE '.$column.'=?')->execute([$id]);
            }
            self::clearCustomerDefaults($this->pdo,$id);
            $this->pdo->prepare('UPDATE wenzel_contact_departments SET order_mail_contact_id=NULL,updated_at=NOW() WHERE order_mail_contact_id=?')->execute([$id]);
            // No historical offer assignment or PDF is removed.
            TenantContactScope::audit($this->pdo,$actor,$tenant,'contact.deleted',$id,$before,TenantContactScope::requireContact($this->pdo,$tenant,$id,false));
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function responsibilities(int $actor,int $tenant,int $id,int $expected,array $post): void
    {
        $this->pdo->beginTransaction();
        try {
            (new TenantContactAuthority($this->pdo))->require($actor,$tenant,true);
            $before=TenantContactScope::requireContact($this->pdo,$tenant,$id,true,true);
            if((int)$before['revision']!==$expected)throw new PermissionConflict('Der Ansprechpartner wurde zwischenzeitlich geändert.');
            OfferContactAreaService::saveResponsibilities($this->pdo,$id,
                is_array($post['responsibility_area_leads']??null)?$post['responsibility_area_leads']:[],
                is_array($post['responsibility_dispatchers']??null)?$post['responsibility_dispatchers']:[],true);
            $this->pdo->prepare('UPDATE tenant_contact_settings SET revision=revision+1 WHERE tenant_id=? AND contact_id=?')->execute([$tenant,$id]);
            TenantContactScope::audit($this->pdo,$actor,$tenant,'contact.responsibilities',$id,$before,['areas'=>$post['responsibility_area_leads']??[],'dispatchers'=>$post['responsibility_dispatchers']??[]]);
            $this->pdo->commit();
        } catch(Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e; }
    }

    public function mayDelete(int $actor,bool $lock=false): bool
    {
        if(SysadminAccess::allows($this->pdo,$actor,$lock))return true;
        $s=$this->pdo->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE u.id=? AND u.status='active' AND (LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin')".($lock?' FOR UPDATE':''));$s->execute([$actor]);return (bool)$s->fetchColumn();
    }

    private function values(array $post,?array $before): array
    {
        $data=[];
        foreach(['first_name'=>120,'last_name'=>120,'salutation'=>40,'role_title'=>180,'function_title'=>180,'signature_text'=>100000] as $key=>$limit){$v=$post[$key]??'';if(!is_string($v)||mb_strlen($v)>$limit||!mb_check_encoding($v,'UTF-8')||str_contains($v,"\0"))throw new InvalidArgumentException('Ungültiger Kontaktwert: '.$key);$data[$key]=trim($v);}
        $data['name']=PersonNameService::display($data['first_name'],$data['last_name'],is_string($post['name']??null)?trim($post['name']):'');
        if($data['name']==='')throw new InvalidArgumentException('Name fehlt. Der Ansprechpartner wurde nicht gespeichert.');
        $data+=WenzelContactEmailService::normalize($post);
        foreach(['phone','mobile'] as $key){
            $v=$post[$key]??'';if(!is_string($v)||strlen($v)>100)throw new InvalidArgumentException('Ungültige Telefonnummer.');
            $v=trim(str_replace(["\u{00a0}","–","—"],[' ','-','-'],$v));$v=preg_replace('/\s+/u',' ',$v);$v=preg_replace('/^00/','+',$v);$v=preg_replace('/\s*-\s*/','-',$v);
            if($before!==null&&trim((string)($post[$key]??''))===trim((string)($before[$key]??''))){$data[$key]=(string)$before[$key];continue;}
            if($v!==''&&!preg_match('/^\+[1-9][0-9 ]*(?:-[0-9]+)?$/D',$v))throw new InvalidArgumentException('Bitte Telefonnummer mit + und eindeutiger Landesvorwahl eingeben.');
            $data[$key]=$v;
        }
        foreach(['department_id','area_id','role_id'] as $key){$v=$post[$key]??'';if(!is_scalar($v)||($v!==''&&!ctype_digit((string)$v)))throw new InvalidArgumentException('Ungültige Kontaktzuordnung.');$data[$key]=(int)$v?:null;}
        foreach(['is_sales','is_processor','is_active','show_on_pdf_default'] as $key)$data[$key]=isset($post[$key])?1:0;
        if(!empty($before['deleted_at']))$data['is_active']=0;
        $data['sort_order']=max(0,(int)($post['sort_order']??100));
        $data['signature_height_mm']=max(4,min(50,(float)str_replace(',','.',(string)($post['signature_height_mm']??8))));
        $data['signature_offset_y_mm']=max(0,min(30,(float)str_replace(',','.',(string)($post['signature_offset_y_mm']??0))));
        return $data;
    }
    /** A globally deleted internal contact is no customer default in any tenant relation; revision stays (payment form guard). */
    public static function clearCustomerDefaults(PDO $pdo,int $contact): void
    {
        if(!DatabaseSchema::tableExists($pdo,'customer_tenant_relations'))return;
        foreach(['default_processor_contact_id','default_sales_contact_id'] as $column)$pdo->prepare('UPDATE customer_tenant_relations SET '.$column.'=NULL WHERE '.$column.'=?')->execute([$contact]);
    }
}
