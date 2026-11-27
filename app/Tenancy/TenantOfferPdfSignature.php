<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferSignatureService;
use App\Services\SvgSanitizer;
use App\Views\OfferSignatureRenderer;
use App\Views\ViewRenderer;
use DomainException;

/** Explicit role signatures from captured contacts. Never assigns an author or reads live users. */
final class TenantOfferPdfSignature
{
    public function render(array $stand,string $role): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        if($role==='combined')return $this->combined($stand);
        if(!in_array($role,['processor','sales'],true))throw new DomainException('Unbekannte Signaturrolle.');
        $contact=$this->contact($stand,$role);
        if(!$contact&&$role==='sales')$contact=$this->contact($stand,'processor');
        if(!$contact)throw new DomainException('Explizite Kontaktzuordnung für PDF-Signatur fehlt.');
        $data=$this->parts($stand,$contact);
        return (new ViewRenderer())->render('offers/signature/role',['withGreeting'=>true]+$data);
    }

    private function parts(array $stand,array $contact,?float $reserved=null): array
    {
        if(!array_key_exists('signature_text',$contact))throw new DomainException('PDF-Signaturtext wurde nicht erfasst.');
        $typography=TenantOfferPdfSettings::typography($stand);
        if(!array_key_exists('signature_user',$contact))throw new DomainException('Verknüpfter Benutzer-Signaturstand fehlt.');
        $user=$contact['signature_user'];
        if($user!==null&&(!is_array($user)||(int)($user['tenant_id']??0)!==(int)$stand['tenant_id']||(int)($user['contact_id']??0)!==(int)$contact['id']||(int)($user['user_id']??0)<1||!is_string($user['text']??null)))throw new DomainException('Fremder Benutzer-Signaturstand.');
        $plain=$user!==null?OfferSignatureService::preserveLines($user['text']):'';
        if($plain==='')$plain=OfferSignatureService::preserveLines((string)$contact['signature_text']);
        $lines=$plain!==''?preg_split('/\R/u',$plain):array_filter([
            $contact['name']??'',$contact['function_title']??$contact['role_title']??'',
            $contact['email']??'',($contact['phone']??'')?:($contact['mobile']??'')]);
        if($lines&&preg_match('/^Mit\s+freundlichen\s+Gr(?:ü|ue)ßen\s*,?$/iu',trim((string)reset($lines))))array_shift($lines);
        if(!array_filter($lines,static fn($line)=>trim($line)!==''))throw new DomainException('PDF-Signaturtext ist leer.');
        // Angebotsweise PDF-Auswahl aus dem erfassten Stand; keine Live-Abfrage.
        if(!(\App\Services\OfferContactFunctionPdfService::fromJson($stand['content']['offer']['contact_pdf_roles_json']??null)??\App\Services\OfferContactFunctionPdfService::DEFAULTS)['signature'])$lines=\App\Services\OfferContactFunctionPdfService::stripFunctionLines($lines,$contact);
        $views=new ViewRenderer();$safe=array_map(static fn($line)=>htmlspecialchars($line,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),$lines);
        $textStyle='font-size:'.number_format($typography['base'],2,'.','').'pt;line-height:1.28;color:'.$typography['color'].';font-weight:normal;margin:0;padding:0;'.($typography['legacy']?'text-indent:0;':'');
        $textHtml=$views->render('offers/signature/text',compact('safe','textStyle'));
        $images=$stand['assets']['images']['contacts']??[];
        if(!array_key_exists($contact['id'],$images)||!array_key_exists('signature',$images[$contact['id']]))throw new DomainException('Signaturbildstand fehlt.');
        $asset=$images[$contact['id']]['signature'];$graphicHtml='';$graphicHeightMm=0.0;$reservedGraphicHeightMm=0.0;
        if($asset!==null){
            $src=$this->graphicSource($asset);
            $graphicHeightMm=OfferSignatureRenderer::graphicHeightMm($contact);$offsetMm=OfferSignatureRenderer::graphicOffsetMm($contact);
            if(!is_finite($graphicHeightMm)||!is_finite($offsetMm))throw new DomainException('Ungültige Signaturmaße.');
            $reservedGraphicHeightMm=max($reserved??0.0,$graphicHeightMm+$offsetMm);$topSpacerMm=$reservedGraphicHeightMm-$graphicHeightMm-$offsetMm;
            $graphicHtml=$views->render('offers/signature/graphic',compact('reservedGraphicHeightMm','topSpacerMm','src','graphicHeightMm','offsetMm'));
        }
        return compact('graphicHeightMm','reservedGraphicHeightMm','graphicHtml','textHtml');
    }

    /** Optional graphic from the captured sales assignment; no live contact or asset lookups. */
    public function salesGraphicSource(array $stand): string
    {
        return $this->roleGraphicSource($stand, 'sales');
    }

    /** Optional image using the same captured role as its name and contact variables. */
    public function roleGraphicSource(array $stand, string $role): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        if (!in_array($role, ['processor', 'sales'], true)) throw new DomainException('Unbekannte Signaturrolle.');
        $contact=$this->contact($stand,$role);
        if (!$contact && $role === 'sales') $contact=$this->contact($stand,'processor');
        if (!$contact) return '';
        if (isset($contact['tenant_id']) && (int)$contact['tenant_id'] !== (int)$stand['tenant_id']) throw new DomainException('Fremder Unterschriftskontakt.');
        foreach ($stand['content']['offer_contact_assignments'] ?? [] as $assignment) {
            if ((int)($assignment['contact_id'] ?? 0) === (int)$contact['id'] && isset($assignment['tenant_id'])
                && (int)$assignment['tenant_id'] !== (int)$stand['tenant_id']) throw new DomainException('Fremde Unterschriftszuordnung.');
        }
        $images=$stand['assets']['images']['contacts']??[];
        if (!array_key_exists($contact['id'],$images) || !array_key_exists('signature',$images[$contact['id']])) throw new DomainException('Signaturbildstand fehlt.');
        $asset=$images[$contact['id']]['signature'];
        return $asset === null ? '' : $this->graphicSource($asset);
    }

    private function graphicSource(array $asset): string
    {
        $encoded=$asset['content_base64']??null;
        if(!is_string($encoded)||strlen($encoded)>7*1024*1024)throw new DomainException('Ungültiger Signaturbildstand.');
        $bytes=base64_decode($encoded,true);
        if($bytes===false||strlen($bytes)>5*1024*1024||($asset['mime_type']??'')!=='image/svg+xml'
            ||strlen($bytes)!==($asset['size']??null)||!is_string($asset['sha256']??null)
            ||!hash_equals($asset['sha256'],hash('sha256',$bytes)))throw new DomainException('Veränderter Signaturbildstand.');
        try{$clean=SvgSanitizer::sanitize($bytes);}catch(\RuntimeException $error){throw new DomainException('Ungültige Signaturgrafik.',0,$error);}
        if($clean!==$bytes||preg_match('~(?:href|src)\s*=\s*["\'](?!#)|url\s*\(|@import~i',$clean))throw new DomainException('Signaturgrafik ist nicht bereinigt oder referenziert externe Inhalte.');
        return 'data:image/svg+xml;base64,'.base64_encode($bytes);
    }

    private function combined(array $stand): string
    {
        $contacts=[];
        foreach(['processor','sales'] as $role){
            $contact=$this->contact($stand,$role,true);
            if($contact)$contacts[$contact['id']]=$contact;
        }
        $contacts=array_values($contacts);$data=['contacts'=>$contacts];
        if(count($contacts)===1){
            $part=$this->parts($stand,$contacts[0]);
            $data+=['graphicHeightMm'=>$part['graphicHeightMm'],'reservedSingleGraphicHeightMm'=>$part['reservedGraphicHeightMm'],
                'singleGraphicHtml'=>$part['graphicHtml'],'singleTextHtml'=>$part['textHtml']];
        }elseif(count($contacts)===2){
            $left=$this->parts($stand,$contacts[0]);$right=$this->parts($stand,$contacts[1]);
            $reserved=max($left['reservedGraphicHeightMm'],$right['reservedGraphicHeightMm']);
            $left=$this->parts($stand,$contacts[0],$reserved);$right=$this->parts($stand,$contacts[1],$reserved);
            $data+=['reservedGraphicHeightMm'=>$reserved,'leftGraphicHtml'=>$left['graphicHtml']?:'&nbsp;',
                'rightGraphicHtml'=>$right['graphicHtml']?:'&nbsp;','leftTextHtml'=>$left['textHtml'],'rightTextHtml'=>$right['textHtml']];
        }
        return (new ViewRenderer())->render('offers/signature/combined',$data);
    }

    private function contact(array $stand,string $role,bool $visibleOnly=false): ?array
    {
        $candidates=[];
        foreach($stand['content']['offer_contact_assignments']??[] as $assignment){
            if(($assignment['assignment_role']??'')!==$role)continue;
            if($visibleOnly&&(int)($assignment['show_on_pdf']??$assignment['show_on_offer']??0)!==1)continue;
            if((int)($assignment['offer_id']??$stand['offer_id'])!==(int)$stand['offer_id'])throw new DomainException('Fremde Signaturzuordnung.');
            $id=(int)$assignment['contact_id'];$contact=$stand['parties']['internal_contacts'][$id]??null;
            if(!$contact||(int)$contact['id']!==$id)throw new DomainException('Signaturkontaktstand fehlt.');
            $candidates[$id]=$contact;
        }
        usort($candidates,static fn($a,$b)=>(int)($a['sort_order']??0)<=>(int)($b['sort_order']??0)
            ?:strcmp((string)($a['name']??''),(string)($b['name']??''))?:(int)$a['id']<=>(int)$b['id']);
        if($candidates===[]&&$role==='processor'&&!$visibleOnly&&isset($stand['signature_author_contact_id'])){
            // 27.11.2026: lesender Verfasser-Rückfall wie der bisherige Weg (erfasst in TenantOfferPdfPreparation::signatureAuthor).
            $id=(int)$stand['signature_author_contact_id'];$contact=$stand['parties']['internal_contacts'][$id]??null;
            if(!$contact||(int)$contact['id']!==$id)throw new DomainException('Signaturkontaktstand fehlt.');
            return $contact;
        }
        return $candidates[0]??null;
    }
}
