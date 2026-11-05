<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\AddressMapSnapshotService;
use DomainException;
use PDO;

/** Internal, read-only capture of explicitly attached maps; never loads tiles or global files. */
final class TenantOfferPdfMaps
{
    public function __construct(private readonly PDO $pdo, private readonly string $projectRoot) {}

    public function capture(int $actor, int $tenant, int $offerId, string $action='pdf.open'): array
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('PDF maps require snapshot transaction');
        if (!in_array($action,['pdf.open','pdf.download','pdf.send','link.send','approval.request','approval.approve','internal.send','cooperation.open'],true)) throw new \InvalidArgumentException('Ungültige PDF-Aktion.');
        $offer = (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $offerId, $action);
        // A map already contained in the existing KV PDF is part of that offer;
        // cooperation.open must not acquire an additional documents permission.
        return $this->forOffer($offer,$action==='cooperation.open'?null:$actor);
    }

    public function capturePublic(string|TenantOfferLinkGrant $token,string $host):array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Public PDF maps require snapshot transaction.');
        return $this->forOffer(TenantPublicOfferAccess::offer($this->pdo,$token,$host),null);
    }

    private function forOffer(array $offer,?int $actor):array
    {
        $tenant=(int)$offer['tenant_id'];$offerId=(int)$offer['id'];
        $query = $this->pdo->prepare('SELECT a.map_id,m.id,m.tenant_id,m.customer_id,m.title,m.rows_json,m.image_name
            FROM offer_address_maps a LEFT JOIN customer_address_maps m ON m.id=a.map_id
            WHERE a.offer_id=? ORDER BY a.created_at,a.map_id LIMIT 101 LOCK IN SHARE MODE');
        $query->execute([$offerId]);
        $maps = $query->fetchAll(PDO::FETCH_ASSOC);
        if (count($maps)>100) throw new DomainException('Zu viele Lagepläne im Angebot.');
        if (!$maps) return [];
        if($actor!==null){
        $permission = TenantScopeReadFilter::forUser($actor,$tenant,'documents');
        $check = $this->pdo->prepare('SELECT 1 WHERE '.$permission['where']);
        $check->execute($permission['params']);
        if (!$check->fetchColumn()) throw new DomainException('Keine Leseberechtigung für Lagepläne.');
        }
        // Keep the rows locked until the caller has captured all image bytes.
        // The writer only removes an old image after its row update commits.
        $files = new TenantAddressMapFiles($this->projectRoot);
        $result = []; $total = 0;
        foreach ($maps as $map) {
            if (!$map['id'] || (int)$map['tenant_id']!==$tenant || (int)$map['customer_id']!==(int)$offer['customer_id']) {
                throw new DomainException('Lageplan gehört nicht zum Mandanten und Angebotskunden.');
            }
            try { $stored=json_decode($map['rows_json'],true,32,JSON_THROW_ON_ERROR); }
            catch (\JsonException $error) { throw new DomainException('Ungültige Lageplandaten.',0,$error); }
            if (!is_array($stored)) throw new DomainException('Ungültige Lageplandaten.');
            $rows=$stored['rows']??$stored;
            if (!is_array($rows)) throw new DomainException('Ungültige Lageplandaten.');
            $rows=AddressMapSnapshotService::normalize($rows);
            $bytes=$files->read($tenant,(string)$map['image_name']);
            $size=@getimagesizefromstring($bytes);
            if (!str_starts_with($bytes,"\x89PNG\r\n\x1a\n") || !$size || $size[2]!==IMAGETYPE_PNG || $size[0]>4096 || $size[1]>4096) {
                throw new DomainException('Ungültiges Lageplanbild.');
            }
            $total+=strlen($bytes);
            if ($total>40*1024*1024) throw new DomainException('Lageplanbilder überschreiten die Gesamtgröße.');
            $result[]=['id'=>(int)$map['id'],'tenant_id'=>$tenant,'customer_id'=>(int)$map['customer_id'],
                'title'=>$map['title'],'rows'=>$rows,'image'=>['mime_type'=>'image/png','size'=>strlen($bytes),
                    'sha256'=>hash('sha256',$bytes),'content_base64'=>base64_encode($bytes)]];
        }
        return $result;
    }
}
