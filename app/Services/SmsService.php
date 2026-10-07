<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use DomainException;
use InvalidArgumentException;
use App\Auth\SysadminAccess;
use App\Tenancy\PermissionConflict;

final class SmsService
{
    public const LABELS=['uncertain'=>'Versandstatus unklar – nicht erneut senden','accepted'=>'Vom Anbieter angenommen','queued'=>'Beim Anbieter vorgemerkt','simulated'=>'Test erfolgreich · keine SMS versendet','rejected'=>'Vom Anbieter abgelehnt','cancelled'=>'Nicht versendet'];
    public function __construct(private readonly PDO $pdo,private readonly ?\Closure $transport=null){}
    public function history(int $actor,int $tenant,int $before=0):array
    {
        // Permission and data in one SQL statement; no stale cached read grant.
        $sql="SELECT sms.*,sender.name actor_name FROM tenant_sms_messages sms
            JOIN users u ON u.id=? AND u.status='active'
            JOIN app_tenants t ON t.id=sms.tenant_id AND t.access_enabled=1
            LEFT JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=t.id
            LEFT JOIN tenant_sms_permissions p ON p.user_id=u.id AND p.tenant_id=t.id
            LEFT JOIN users sender ON sender.id=sms.actor_id
            WHERE sms.tenant_id=? AND (".SysadminAccess::USER_SQL." OR m.status='active')
            AND (".SysadminAccess::USER_SQL." OR p.view_others=1 OR sms.actor_id=u.id)";
        $params=[$actor,$tenant];if($before>0){$sql.=' AND sms.id<?';$params[]=$before;}
        $s=$this->pdo->prepare($sql.' ORDER BY sms.id DESC LIMIT 31');$s->execute($params);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function send(int $actor,int $tenant,array $form,array $contact,string $body):int
    {
        if($this->pdo->inTransaction())throw new \LogicException('SMS-Versand benötigt eine eigene Transaktion.');
        if(!preg_match('/\A[a-f0-9]{32}\z/D',$form['request']??''))throw new InvalidArgumentException('Ungültiger Versandbezug.');
        if(!mb_check_encoding($body,'UTF-8')||trim($body)===''||mb_strlen($body)>2000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$body))throw new InvalidArgumentException('SMS-Text fehlt oder ist ungültig (maximal 2000 Zeichen).');
        $access=new SmsAccess($this->pdo);$admin=new SmsAdministration($this->pdo);$contacts=new SmsContacts($this->pdo);
        $this->pdo->beginTransaction();
        try{
            $access->requireSend($actor,$tenant,true);
            // Serialize double clicks before checking the unique request ID.
            $this->pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE')->execute([$actor]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_sms_messages WHERE tenant_id=? AND actor_id=? AND request_id=? FOR UPDATE');$s->execute([$tenant,$actor,$form['request']]);
            if($existing=$s->fetchColumn()){$this->pdo->commit();return (int)$existing;}
            $settings=$admin->settings($tenant,true);$this->checkSettings($settings,$form);
            $recipient=$contacts->requireContact($actor,$tenant,$contact['customer'],$contact['id'],$contact['identity'],true);
            // Validate/decrypt before creating a durable uncertain record.
            SmsSecret::decrypt($tenant,$settings['token_cipher']);
            $this->pdo->prepare("INSERT INTO tenant_sms_messages(tenant_id,actor_id,request_id,contact_kind,contact_id,customer_id,recipient_name,recipient_mobile,sender,body,test_mode)
                VALUES(?,?,?,'customer',?,?,?,?,?,?,?)")
                ->execute([$tenant,$actor,$form['request'],$contact['id'],$contact['customer'],$recipient['name'],$recipient['mobile'],$settings['sender'],$body,(int)$settings['test_mode']]);
            // Central auditing inserts its own rows on this connection. Resolve the
            // SMS by its unique request key, never by the connection's last insert ID.
            $s=$this->pdo->prepare('SELECT id FROM tenant_sms_messages WHERE tenant_id=? AND actor_id=? AND request_id=? FOR UPDATE');
            $s->execute([$tenant,$actor,$form['request']]);
            $id=(int)$s->fetchColumn();
            if($id<1)throw new \RuntimeException('SMS-Versandbezug konnte nicht ermittelt werden.');
            $admin->audit($actor,$tenant,'send_prepared',$id,['test_mode'=>(bool)$settings['test_mode']]);
            $this->pdo->commit();
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}

        // Durable intent precedes the network. A crash cannot result in an automatic resend.
        $attempted=false;$this->pdo->beginTransaction();
        try{
            $access->requireSend($actor,$tenant,true);
            $settings=$admin->settings($tenant,true);$this->checkSettings($settings,$form);
            $recipient=$contacts->requireContact($actor,$tenant,$contact['customer'],$contact['id'],$contact['identity'],true);
            $token=SmsSecret::decrypt($tenant,$settings['token_cipher']);
            $attempted=true;
            $result=$this->transport?($this->transport)($settings,$token,$recipient['mobile'],$body,$form['request']):(new LinkMobilitySmsClient())->send($settings,$token,$recipient['mobile'],$body,$form['request']);
            if(!isset(self::LABELS[$result['status']??'']))throw new \RuntimeException('Ungültige Versandantwort.');
            $this->pdo->prepare('UPDATE tenant_sms_messages SET status=?,provider_code=?,transfer_id=?,updated_at=NOW() WHERE id=? AND tenant_id=?')
                ->execute([$result['status'],$result['provider_code'],$result['transfer_id'],$id,$tenant]);
            $admin->audit($actor,$tenant,'send_result',$id,['status'=>$result['status'],'provider_code'=>$result['provider_code']]);
            $this->pdo->commit();
        }catch(\Throwable $e){
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            if(!$attempted){
                $this->pdo->prepare("UPDATE tenant_sms_messages SET status='cancelled',updated_at=NOW() WHERE id=? AND tenant_id=? AND status='uncertain'")->execute([$id,$tenant]);
                throw $e;
            }
            // Never expose provider responses, tokens or exception bodies; inspect provider portal.
        }
        return $id;
    }
    private function checkSettings(array $settings,array $form):void
    {
        if(!(int)$settings['enabled']||empty($settings['token_cipher']))throw new DomainException('SMS-Versand ist für diesen Mandanten nicht freigegeben.');
        if((int)$settings['revision']!==($form['revision']??null))throw new PermissionConflict('SMS-Einstellungen wurden inzwischen geändert. Bitte neu laden.');
    }
}
