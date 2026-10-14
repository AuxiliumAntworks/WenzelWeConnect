<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferPdfDocumentService;
use App\Views\ViewRenderer;
use DomainException;

/** Renders only the cover from an internal, authorized capture; never queries live contacts or files. */
final class TenantOfferPdfCover
{
    public function render(array $stand, string $introContentHtml = '', bool $introSeparate = false, bool $repeatPageHeading = false): string
    {
        // Reuse the layout contract rather than introducing a second stand validation rule.
        TenantOfferPdfLayout::assertStand($stand);
        $offer=$stand['content']['offer'];$parties=$stand['parties'];$recipient=$parties['recipient'];
        $customer=(int)$offer['customer_id'];
        $lines=[];
        foreach(['name','name_addition'] as $field)if(trim((string)($recipient[$field]??''))!=='')$lines[]=trim($recipient[$field]);
        $primary=(int)($offer['customer_contact_id']??0);$email='';
        foreach((new TenantOfferPdfCustomerContacts())->select($stand) as $contact){
            $id=(int)$contact['id'];
            $name=trim(implode(' ',array_filter(array_map(static fn($key)=>trim((string)($contact[$key]??'')),['title','first_name','last_name']),static fn($v)=>$v!=='')));
            if($name!=='')$lines[]=$name;
            if($id===$primary)$email=(string)($contact['email']??'');
        }
        $internal=[];
        foreach(['processor','sales'] as $role){
            $candidates=[];
            foreach($stand['content']['offer_contact_assignments']??[] as $assignment){
                if(($assignment['assignment_role']??'')!==$role || (int)($assignment['show_on_pdf']??$assignment['show_on_offer']??0)!==1)continue;
                $id=(int)$assignment['contact_id'];$contact=$parties['internal_contacts'][$id]??null;
                if(!$contact || (int)$contact['id']!==$id)throw new DomainException('PDF-Kontaktstand fehlt.');
                $candidates[$id]=$contact;
            }
            usort($candidates,static fn($a,$b)=>(int)($a['sort_order']??0)<=>(int)($b['sort_order']??0)
                ?: strcmp((string)($a['name']??''),(string)($b['name']??'')) ?: (int)$a['id']<=>(int)$b['id']);
            $internal[$role]=$candidates[0]??null;
        }
        $logo=$stand['assets']['images']['customer_logo']??null;$logoSource=null;
        if($logo!==null){
            $bytes=base64_decode((string)($logo['content_base64']??''),true);
            if($bytes===false || strlen($bytes)!==(int)($logo['size']??0) || !hash_equals((string)($logo['sha256']??''),hash('sha256',$bytes))
                || !in_array($logo['mime_type']??'', ['image/png','image/jpeg','image/webp','image/svg+xml'],true))throw new DomainException('Ungültiger PDF-Logostand.');
            $logoSource='data:'.$logo['mime_type'].';base64,'.base64_encode($bytes);
        }
        $addressParts=[trim((string)($recipient['street']??'')),trim((string)($recipient['street_addition']??'')),
            trim(($recipient['zip']??'').' '.($recipient['city']??'')),trim((string)($parties['recipient_country_name']??$recipient['country_code']??''))];
        $offer=array_replace(['title'=>'','project_name'=>'','offer_date'=>'','valid_until'=>'','offer_number'=>''],$offer,['contact_email'=>$email]);
        $combinedSignatureHtml = '';
        if (!$introSeparate && $introContentHtml !== '') {
            [$introContentHtml, $combinedSignatureHtml] = \App\Views\OfferSignatureRenderer::detachHtml($introContentHtml);
        }
        return (new ViewRenderer())->render('offers/pdf/cover',[
            'introLayout'=>\App\Services\OfferPdfIntroLayout::fromStand($stand),
            'introPageMargins'=>array_combine(['left','right','top','bottom'],array_map(static fn($key)=>(new TenantOfferPdfLayout())->build($stand)['settings']['margin_'.$key],['left','right','top','bottom'])),
            'coverLayout'=>\App\Services\OfferPdfCoverLayout::fromStand($stand),
            'coverRightMm'=>(float)((new TenantOfferPdfLayout())->build($stand)['settings']['margin_right']??15),
            'addressParts'=>$addressParts,
            'customerLogoLimits'=>\App\Services\OfferCustomerLogoService::captured($stand),
            'offer'=>$offer,'customerLogoPath'=>$logoSource,'customerLines'=>$lines,'customerName'=>trim((string)($recipient['name']??'')),'coverAddress'=>implode(', ',array_filter($addressParts,static fn($v)=>$v!=='')),
            'processorContact'=>$internal['processor'],'salesContact'=>$internal['sales'],
            'processorLines'=>OfferPdfDocumentService::coverContactLines($internal['processor']),
            'salesLines'=>OfferPdfDocumentService::coverContactLines($internal['sales']),
            'documentLabel'=>'Angebot','documentNumber'=>(string)$offer['offer_number'],'referenceOfferNumber'=>'',
            'introSeparate'=>$introSeparate,'introContentHtml'=>$introContentHtml,
            'combinedSignatureHtml'=>$combinedSignatureHtml,'pageBreak'=>\App\Views\OfferContentRenderer::pageBreakHtml(),
            'repeatPageHeading'=>$repeatPageHeading,
            'offerDateDisplay'=>$this->date((string)($offer['offer_date']?:($stand['date_fallback']??''))),
            'validUntilDisplay'=>$offer['valid_until']?$this->date((string)$offer['valid_until']):'-',
        ]);
    }

    private function date(string $value): string
    {
        if($value==='')return '';
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value);
        if(!$date || $date->format('Y-m-d')!==$value)throw new DomainException('Ungültiges PDF-Datum.');
        return $date->format('Y-m-d');
    }
}
