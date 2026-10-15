<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferSettingStore;
use PDO;
use DomainException;
use InvalidArgumentException;
use Throwable;

/** Edits the effective counter store; the Wenzel legacy bridge never serves another tenant. */
final class TenantOfferNumberingSettings
{
    public const DEFAULTS=['default_validity_days'=>'14','default_currency'=>'EUR','default_wenzel_contact_id'=>'0'];
    private const STEMS=['offers'=>'offer','customers'=>'customer','cooperations'=>'cooperation'];
    public function __construct(private readonly PDO $pdo) {}
    public function contexts(int $actor): array { return (new TenantOperationSettings($this->pdo))->contexts($actor,'numbering'); }
    public function authorize(int $actor,int $tenant,bool $write=false,bool $lock=false): void {
        (new TenantOperationSettings($this->pdo))->authorize($actor,$tenant,'numbering',$write,$lock);
    }
    private function tenant(int $tenant): array {
        $s=$this->pdo->prepare('SELECT id,code,name FROM app_tenants WHERE id=?');$s->execute([$tenant]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: throw new DomainException('Mandant nicht gefunden.');
    }
    public function legacy(int $tenant): bool { return $this->tenant($tenant)['code']==='wenzel' && !OfferReadMode::enabled(); }
    private function legacyCompany(): array {
        $rows=$this->pdo->query("SELECT c.id,c.name,c.number_prefix FROM offer_companies c JOIN tenant_company_identity_assignments a ON a.company_id=c.id JOIN app_tenants t ON t.id=a.tenant_id AND t.code='wenzel' WHERE c.is_default=1")->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1)throw new DomainException('Der bisherige Standardabsender ist dem Wenzel-Mandanten nicht eindeutig zugeordnet.');
        return $rows[0];
    }
    public function contacts(int $tenant): array {
        $s=$this->pdo->prepare('SELECT wc.*, d.name AS department_name FROM wenzel_contacts wc JOIN tenant_internal_contacts tc ON tc.contact_id=wc.id AND tc.tenant_id=? LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id WHERE wc.is_active=1 ORDER BY COALESCE(d.sort_order,999),wc.sort_order,wc.name');
        $s->execute([$tenant]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function defaults(int $tenant): array {
        $legacy=$this->legacy($tenant);
        if($legacy){$out=[];foreach(self::DEFAULTS as $key=>$fallback)$out[$key]=OfferSettingStore::get($this->pdo,$key,$fallback);return $out;}
        if(!\App\Core\DatabaseSchema::tableExists($this->pdo,'tenant_offer_numbering_defaults'))return self::DEFAULTS;
        $s=$this->pdo->prepare('SELECT values_json FROM tenant_offer_numbering_defaults WHERE tenant_id=?');$s->execute([$tenant]);$raw=$s->fetchColumn();
        return $raw===false?self::DEFAULTS:array_replace(self::DEFAULTS,json_decode($raw,true,512,JSON_THROW_ON_ERROR));
    }
    public function load(int $actor,int $tenant,?\DateTimeInterface $date=null,bool $lock=false): array {
        $date=\App\Services\AnnualNumberSequence::date($date);
        $annual=\App\Services\AnnualNumberSequence::enabled($this->pdo);
        $this->authorize($actor,$tenant);$target=$this->tenant($tenant);$legacy=$this->legacy($tenant);$ranges=[];
        $s=$this->pdo->prepare('SELECT kind,prefix,format,next_value,revision FROM tenant_number_ranges WHERE tenant_id=? ORDER BY kind'.($lock?' FOR UPDATE':''));$s->execute([$tenant]);
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r)$ranges[$r['kind']]=$r;
        $company=$legacy?$this->legacyCompany():null;
        foreach(self::STEMS as $kind=>$stem){
            if($legacy){
                $prefix=$kind==='offers'?$company['number_prefix']:OfferSettingStore::get($this->pdo,$stem.'_number_prefix',$kind==='customers'?'K':'KV');
                $format=OfferSettingStore::get($this->pdo,$stem.'_number_format',$kind==='customers'?'K{number:5}':'KV{yy}-{number:5}');
                $digits=(int)OfferSettingStore::get($this->pdo,$stem.'_number_digits','5');
                $oldPrefix=OfferSettingStore::get($this->pdo,$stem.'_number_prefix',$kind==='offers'?'AN':$prefix);
                if(!str_contains($format,'{prefix}') && str_starts_with($format,$oldPrefix))$format='{prefix}'.substr($format,strlen($oldPrefix));
                $ranges[$kind]=['prefix'=>$prefix,'format'=>str_replace('{number}','{number:'.$digits.'}',$format),'next_value'=>$this->counter($stem,$lock),'revision'=>0,'digits'=>$digits];
            } elseif(!isset($ranges[$kind])) {
                $code=strtoupper(substr(preg_replace('/[^a-zA-Z0-9_-]/','',$target['code']),0,18));
                if(!preg_match('/^[A-Z]/',$code))$code='T-'.$code;
                $prefix=$code.'-'.(['offers'=>'AN','customers'=>'K','cooperations'=>'KV'][$kind]);
                $ranges[$kind]=['prefix'=>$prefix,'format'=>$kind==='customers'?'{prefix}{number:5}':'{prefix}{yy}-{number:5}','next_value'=>1,'revision'=>-1];
            }
        }
        if($annual)foreach($ranges as $kind=>&$r){$r['next_value']=\App\Services\AnnualNumberSequence::next($this->pdo,$legacy?null:$tenant,$kind,(int)$r['next_value'],$date,$lock);if(\App\Services\AnnualNumberSequence::annual($kind))$r['number_year']=(int)$date->format('Y');}unset($r);
        $defaults=$this->defaults($tenant);$revision=$this->pdo->prepare('SELECT revision FROM tenant_offer_numbering_defaults WHERE tenant_id=?');$revision->execute([$tenant]);$revision=(int)$revision->fetchColumn();
        $versionRanges=$ranges;foreach($versionRanges as &$r)unset($r['next_value']);unset($r);
        $version=hash('sha256',json_encode([$legacy,$versionRanges,$defaults,$revision,$company],JSON_THROW_ON_ERROR));
        $contexts=$this->contexts($actor);$canWrite=false;foreach($contexts as $c)if((int)$c['id']===$tenant)$canWrite=(bool)$c['can_write'];
        return compact('target','legacy','ranges','defaults','version','contexts','canWrite','date');
    }
    public function save(int $actor,int $tenant,string $version,array $seenCounters,array $input,?\DateTimeInterface $date=null): void {
        if($this->pdo->inTransaction())throw new \LogicException('Settings own their transaction.');
        $this->pdo->beginTransaction();
        try {
            $s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new DomainException('Mandant nicht gefunden.');
            $this->authorize($actor,$tenant,true,true);
            $this->pdo->prepare('SELECT kind FROM tenant_number_ranges WHERE tenant_id=? FOR UPDATE')->execute([$tenant]);
            if($this->legacy($tenant)){
                $this->pdo->query("SELECT setting_key FROM offer_settings WHERE setting_key IN ('offer_number_next','customer_number_next','cooperation_number_next') ORDER BY setting_key FOR UPDATE")->fetchAll();
                $this->pdo->query('SELECT id FROM offer_companies WHERE is_default=1 FOR UPDATE')->fetchAll();
            }
            $date=\App\Services\AnnualNumberSequence::date($date);
            $before=$this->load($actor,$tenant,$date,true);
            if(!hash_equals($before['version'],$version))throw new PermissionConflict('Einstellungen wurden inzwischen geändert. Bitte neu laden.');
            $after=[];
            foreach(self::STEMS as $kind=>$stem){
                $prefix=$this->text($input,$stem.'_number_prefix',$kind==='cooperations'?$before['ranges'][$kind]['prefix']:null);
                $format=$this->text($input,$stem.'_number_format');
                $digits=$this->integer($input[$stem.'_number_digits']??'5',1,10);
                if(!str_contains($format,'{prefix}')){
                    if($kind==='cooperations' && preg_match('/^([A-Za-z][A-Za-z0-9_-]*)(?=\{)/',$format,$m))$prefix=$m[1];
                    if(str_starts_with($format,$prefix))$format='{prefix}'.substr($format,strlen($prefix));
                }
                $format=str_replace('{number}','{number:'.$digits.'}',$format);
                [$prefix,$format]=TenantNumberService::validate($prefix,$format);
                if(\App\Services\AnnualNumberSequence::enabled($this->pdo))\App\Services\AnnualNumberSequence::assertFormat($kind,$format);
                if($before['legacy'] && $kind==='offers' && strlen($prefix)>20)throw new InvalidArgumentException('Das Angebotspräfix darf im bestehenden Wenzel-Ablauf höchstens 20 Zeichen enthalten.');
                $requested=$this->integer($input[$stem.'_number_next']??null,1,999999999999);
                $current=(int)$before['ranges'][$kind]['next_value'];
                $next=$requested===($seenCounters[$kind]??null)?$current:$requested;
                if($next<$current)throw new PermissionConflict('Der Nummernzähler ist inzwischen weitergelaufen oder würde zurückgesetzt. Bitte neu laden.');
                $after[$kind]=['prefix'=>$prefix,'format'=>$format,'next_value'=>$next];
            }
            $defaults=['default_validity_days'=>(string)$this->integer($input['default_validity_days']??null,0,3650),'default_currency'=>strtoupper($this->text($input,'default_currency')),'default_wenzel_contact_id'=>(string)$this->integer($input['default_wenzel_contact_id']??null,0,PHP_INT_MAX)];
            if(!preg_match('/^[A-Z]{3}$/D',$defaults['default_currency']))throw new InvalidArgumentException('Bitte eine dreistellige Währung angeben.');
            $contact=(int)$defaults['default_wenzel_contact_id'];
            if($contact){$lock=$this->pdo->prepare('SELECT wc.id FROM wenzel_contacts wc JOIN tenant_internal_contacts tc ON tc.contact_id=wc.id WHERE tc.tenant_id=? AND wc.id=? AND wc.is_active=1 FOR UPDATE');$lock->execute([$tenant,$contact]);if(!$lock->fetchColumn())throw new DomainException('Ansprechpartner gehört nicht zum Mandanten oder ist nicht aktiv.');}
            if($contact && !in_array($contact,array_map('intval',array_column($this->contacts($tenant),'id')),true))throw new DomainException('Ansprechpartner gehört nicht zum Mandanten oder ist nicht aktiv.');
            foreach($after as $kind=>$r){
                $stored=$this->pdo->prepare('SELECT next_value FROM tenant_number_ranges WHERE tenant_id=? AND kind=?');$stored->execute([$tenant,$kind]);if(\App\Services\AnnualNumberSequence::next($this->pdo,$tenant,$kind,(int)$stored->fetchColumn(),$date,true)>$r['next_value'])throw new PermissionConflict('Der vorbereitete Mandantenzähler ist bereits weitergelaufen. Bitte den Übergang prüfen.');
                $this->pdo->prepare('INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format,next_value,revision) VALUES(?,?,?,?,?,1) ON DUPLICATE KEY UPDATE prefix=VALUES(prefix),format=VALUES(format),next_value=VALUES(next_value),revision=revision+1')->execute([$tenant,$kind,$r['prefix'],$r['format'],$r['next_value']]);
                \App\Services\AnnualNumberSequence::save($this->pdo,$tenant,$kind,$r['next_value'],$date);
                if($before['legacy']){
                    \App\Services\AnnualNumberSequence::save($this->pdo,null,$kind,$r['next_value'],$date);
                    $stem=self::STEMS[$kind];
                    foreach(['prefix'=>$r['prefix'],'format'=>$kind==='cooperations'?str_replace('{prefix}',$r['prefix'],$r['format']):$r['format'],'next'=>(string)$r['next_value'],'digits'=>$this->text($input,$stem.'_number_digits','5')] as $field=>$value)OfferSettingStore::save($this->pdo,$stem.'_number_'.$field,$value);
                }
            }
            if($before['legacy']){
                $company=$this->legacyCompany();$this->pdo->prepare('UPDATE offer_companies SET number_prefix=? WHERE id=?')->execute([$after['offers']['prefix'],$company['id']]);
                foreach($defaults as $k=>$v)OfferSettingStore::save($this->pdo,$k,$v);
            }
            $this->pdo->prepare('INSERT INTO tenant_offer_numbering_defaults(tenant_id,values_json,revision) VALUES(?,?,1) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json),revision=revision+1')->execute([$tenant,json_encode($defaults,JSON_THROW_ON_ERROR)]);
            $this->pdo->prepare("INSERT INTO tenant_operation_audit(tenant_id,area,actor_id,before_values,after_values,reason) VALUES(?,'numbering',?,?,?,'Nummernkreise und Angebots-Grundwerte gespeichert')")->execute([$tenant,$actor,json_encode(['ranges'=>$before['ranges'],'defaults'=>$before['defaults']],JSON_THROW_ON_ERROR),json_encode(compact('after','defaults'),JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();if($e instanceof \PDOException && ($e->errorInfo[1]??null)===1062)throw new InvalidArgumentException('Dieses Präfix ist für den Nummernkreis bereits vergeben.');throw $e;}
    }
    /** Locking reads see a reservation committed while this save was waiting, also under REPEATABLE READ. */
    private function counter(string $stem,bool $lock): int {
        if(!$lock)return (int)OfferSettingStore::get($this->pdo,$stem.'_number_next','1');
        $s=$this->pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1 FOR UPDATE');
        $s->execute([$stem.'_number_next']);$value=$s->fetchColumn();
        return $value===false?1:(int)$value;
    }
    private function text(array $input,string $key,?string $fallback=null): string {
        $value=$input[$key]??$fallback;if(!is_string($value)||strlen($value)>100)throw new InvalidArgumentException('Ungültiges Feld: '.$key);return trim($value);
    }
    private function integer(mixed $value,int $min,int $max): int {
        if(!is_string($value)||!preg_match('/^\d+$/D',$value)||(float)$value>$max||(float)$value<$min)throw new InvalidArgumentException('Ungültiger Zahlenwert.');return (int)$value;
    }
    public function digits(string $format): int { return preg_match('/\{number:(\d+)\}/',$format,$m)?(int)$m[1]:5; }
}
