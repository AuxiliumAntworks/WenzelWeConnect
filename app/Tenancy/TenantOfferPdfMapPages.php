<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\AddressMapSnapshotService;
use DomainException;

/** Validates captured attachments before any PDF output; performs no live reads. */
final class TenantOfferPdfMapPages
{
    public function prepare(array $stand): array
    {
        TenantOfferPdfLayout::assertStand($stand);
        $maps=$stand['assets']['maps']??[];
        if(!is_array($maps)||!array_is_list($maps)||count($maps)>100)throw new DomainException('Ungültige Lageplanliste.');
        // Wenzel keeps the existing shared map writer's geometry and colors.
        // Other tenants continue to use their captured design and bounded image height.
        $legacy=TenantOfferPdfSettings::legacyValues($stand)!==null;
        $design=TenantDesignCatalog::validate($stand['design']['values'],true);
        $colors=$legacy?['dark'=>'#111429','surface'=>'#ffffff']
            :['dark'=>$design['color_background_dark'],'surface'=>$design['color_surface']];
        $result=[];$seen=[];$total=0;
        foreach($maps as $map){
            if(!is_array($map)||(int)($map['id']??0)<1||isset($seen[$map['id']])
                ||(int)($map['tenant_id']??0)!==(int)$stand['tenant_id']
                ||(int)($map['customer_id']??0)!==(int)$stand['content']['offer']['customer_id'])throw new DomainException('Ungültige Lageplanzuordnung.');
            $seen[$map['id']]=true;
            if(!is_string($map['title']??null)||!is_array($map['rows']??null))throw new DomainException('Ungültige Lageplandaten.');
            $map['rows']=AddressMapSnapshotService::normalize($map['rows']);
            $asset=$map['image']??[];
            if(!is_array($asset)||!is_string($asset['content_base64']??null)||strlen($asset['content_base64'])>14*1024*1024)throw new DomainException('Ungültiges Lageplanbild.');
            $png=base64_decode($asset['content_base64'],true);
            if($png===false||strlen($png)>10*1024*1024||($asset['mime_type']??'')!=='image/png'
                ||strlen($png)!==($asset['size']??null)||!is_string($asset['sha256']??null)
                ||!hash_equals($asset['sha256'],hash('sha256',$png)))throw new DomainException('Veränderter Lageplanbildstand.');
            $size=@getimagesizefromstring($png);
            if(!str_starts_with($png,"\x89PNG\r\n\x1a\n")||!$size||$size[2]!==IMAGETYPE_PNG||$size[0]>4096||$size[1]>4096)throw new DomainException('Ungültiges Lageplanbild.');
            $decoded=@imagecreatefromstring($png);
            if($decoded===false)throw new DomainException('Lageplanbild kann nicht dekodiert werden.');
            unset($decoded);
            $total+=strlen($png);if($total>40*1024*1024)throw new DomainException('Lageplanbilder überschreiten die Gesamtgröße.');
            // The existing attachment labels its owning company, not a selected branch recipient.
            $customer=$stand['parties']['customer']??null;
            if($customer!==null){
                if(!is_array($customer)||(int)($customer['id']??0)!==(int)$map['customer_id']||!is_string($customer['name']??null))throw new DomainException('Ungültiger Lageplankunde.');
                $map['customer_name']=$customer['name'];
            }else{
                // Older internal fixtures without a separate company projection have no branch.
                if(!empty($stand['content']['offer']['customer_address_id']))throw new DomainException('Erfasster Lageplankunde fehlt.');
                $map['customer_name']=(string)$stand['parties']['recipient']['name'];
            }
            $result[]=['map'=>$map,'png'=>$png,'width_mm'=>$legacy?180.0:min(180,130*$size[0]/$size[1]),'colors'=>$colors];
        }
        return $result;
    }
}
