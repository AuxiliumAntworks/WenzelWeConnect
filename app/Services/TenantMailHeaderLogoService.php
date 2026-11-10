<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\{TenantDesignParameters,TenantDesignParameterAssets};
use DomainException;
use PDO;

/** Only explicitly selected raster logos are published; private branding files stay private. */
final class TenantMailHeaderLogoService
{
    private const LOGOS=['main_logo_mail_dark'=>'Logo für Mail – dunkler Balken','main_logo'=>'Logo','main_logo_mail'=>'Logo für Mail','main_logo_dark'=>'Logo dunkel'];
    public function __construct(private readonly PDO $pdo) {}
    public function ready(): bool
    {
        return TenantDesignParameters::enabled()
            && DatabaseSchema::tableExists($this->pdo,'tenant_design_parameter_profiles')
            && DatabaseSchema::tableExists($this->pdo,'tenant_brand_media')
            && DatabaseSchema::tableExists($this->pdo,'tenant_mail_header_logos')
            && DatabaseSchema::tableExists($this->pdo,'tenant_brand_media_legacy_assignment');
    }
    /**
     * Until the shared legacy branding is assigned (backfill marker), base-profile files still belong to Wenzel's
     * legacy stock. Nutzerentscheid 09.11.2026: offer only the tenant's own profile logos then, never inherited ones.
     */
    private function sharedBrandingAssigned(): bool
    {
        return (bool)$this->pdo->query('SELECT id FROM tenant_brand_media_legacy_assignment WHERE id=1')->fetchColumn();
    }
    public static function url(int $scope,string $sha): string
    {
        return substr(MailLogoService::url(),0,-strlen('/asset/mail-logo')).'/asset/mail-header-logo?'.http_build_query(['tenant'=>$scope,'v'=>$sha]);
    }
    public function choices(int $actor,int $scope,bool $lock=false): array
    {
        (new TenantMailConfigurationAdministration($this->pdo))->authorize($actor,$scope,$lock);
        if(!$this->ready())return [];
        $s=$this->pdo->prepare('SELECT scope_id,values_json FROM tenant_design_parameter_profiles WHERE scope_id IN (0,?) ORDER BY scope_id'.($lock?' FOR UPDATE':''));$s->execute([$scope]);
        $base=[];$own=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){$v=json_decode($row['values_json'],true,512,JSON_THROW_ON_ERROR);if((int)$row['scope_id']===0)$base=$v;else $own=$v;}
        $values=array_replace($base,$own);$result=[];$shared=$this->sharedBrandingAssigned();
        foreach(self::LOGOS as $key=>$label){
            $sha=$values['asset:'.$key]??'';if(!is_string($sha)||!preg_match('/^[a-f0-9]{64}$/D',$sha))continue;
            $owner=array_key_exists('asset:'.$key,$own)?$scope:0;
            if($owner===0&&!$shared)continue;
            try{$asset=(new TenantDesignParameterAssets($this->pdo,$owner))->read($sha);}catch(DomainException){continue;}
            if(!in_array($asset['mime_type'],['image/png','image/jpeg'],true))continue;
            $result[]=['url'=>self::url($scope,$sha),'sha256'=>$sha,'owner'=>$owner,'label'=>$label.' – '.$asset['file_name'].($scope>0&&$owner===0?' (Grundwert)':'')];
        }
        return $result;
    }
    /** Called after live authorization, inside the configuration transaction. */
    public function save(int $actor,int $scope,string $url,string $previous): string
    {
        $parts=parse_url($url);$path=is_array($parts)?($parts['path']??''):'';
        if($path!=='/asset/mail-header-logo')return $url; // Existing manually configured URLs remain supported.
        if(!$this->ready())throw new DomainException('Mandantengetrennte Logoablage ist noch nicht eingerichtet.');
        (new TenantMailConfigurationAdministration($this->pdo))->authorize($actor,$scope,true);
        $q=[];parse_str($parts['query']??'',$q);
        $sha=is_string($q['v']??null)?$q['v']:'';
        if(!preg_match('/^[a-f0-9]{64}$/D',$sha)||$url!==self::url($scope,$sha)) {
            // The current inherited base URL may be deliberately retained as an own value.
            if($url===$previous && $url===self::url(0,$sha) && $this->published(0,$sha))return $url;
            throw new DomainException('Das Mailkopf-Logo gehört zu einem anderen Mandanten.');
        }
        $s=$this->pdo->prepare('SELECT sha256 FROM tenant_mail_header_logos WHERE scope_id=? AND sha256=?');$s->execute([$scope,$sha]);
        if($s->fetchColumn())return $url;
        $choice=null;foreach($this->choices($actor,$scope,true) as $item)if($item['sha256']===$sha){$choice=$item;break;}
        if(!$choice)throw new DomainException('Das ausgewählte Logo ist nicht mehr im Mandantendesign vorhanden. Bitte neu auswählen.');
        $asset=(new TenantDesignParameterAssets($this->pdo,$choice['owner']))->read($sha);
        $s=$this->pdo->prepare('INSERT INTO tenant_mail_header_logos(scope_id,sha256,mime_type,file_name,contents) VALUES(?,?,?,?,?)');
        $s->execute([$scope,$sha,$asset['mime_type'],$asset['file_name'],$asset['contents']]);
        return $url;
    }
    public function published(int $scope,string $sha): ?array
    {
        if($scope<0||!preg_match('/^[a-f0-9]{64}$/D',$sha)||!DatabaseSchema::tableExists($this->pdo,'tenant_mail_header_logos'))return null;
        $s=$this->pdo->prepare('SELECT sha256,mime_type,file_name,contents FROM tenant_mail_header_logos WHERE scope_id=? AND sha256=?');$s->execute([$scope,$sha]);$asset=$s->fetch(PDO::FETCH_ASSOC);
        if(!$asset||!in_array($asset['mime_type'],['image/png','image/jpeg'],true)||!hash_equals($sha,hash('sha256',$asset['contents'])))return null;
        return $asset;
    }
}
