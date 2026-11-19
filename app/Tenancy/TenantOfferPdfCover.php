<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferPdfDocumentService;
use App\Views\ViewRenderer;
use DomainException;

/** Renders only the cover from an internal, authorized capture; never queries live contacts or files. */
final class TenantOfferPdfCover
{
    public function render(array $stand, string $introContentHtml = '', bool $introSeparate = false, bool $repeatPageHeading = false, bool $pageHeadingDeferred = false): string
    {
        // Reuse the layout contract rather than introducing a second stand validation rule.
        TenantOfferPdfLayout::assertStand($stand);
        $offer=$stand['content']['offer'];$parties=$stand['parties'];$recipient=$parties['recipient'];
        $cooperation=$stand['cooperation']['agreement']??null;
        if($cooperation!==null && (!is_array($cooperation)||(int)($cooperation['offer_id']??0)!==(int)$stand['offer_id'])){
            throw new DomainException('Fremder Kooperationsstand.');
        }
        $customer=(int)$offer['customer_id'];
        $lines=[];
        foreach(['name','name_addition'] as $field)if(trim((string)($recipient[$field]??''))!=='')$lines[]=trim($recipient[$field]);
        $nameLineCount=count($lines);
        $primary=(int)($offer['customer_contact_id']??0);$email='';
        foreach((new TenantOfferPdfCustomerContacts())->select($stand) as $contact){
            $id=(int)$contact['id'];
            $name=trim(implode(' ',array_filter(array_map(static fn($key)=>trim((string)($contact[$key]??'')),['title','first_name','last_name']),static fn($v)=>$v!=='')));
            if($name!=='')$lines[]=$name;
            if($id===$primary)$email=(string)($contact['email']??'');
        }
        $internal=[];
        $coverRoles=\App\Services\OfferContactPdfDefaults::capturedCoverRoles($stand);
        foreach(['processor','sales'] as $role){
            $candidates=[];
            foreach($stand['content']['offer_contact_assignments']??[] as $assignment){
                if(($assignment['assignment_role']??'')!==$role || (int)($coverRoles[$role]??$assignment['show_on_pdf']??$assignment['show_on_offer']??0)!==1)continue;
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
        $captured=$stand['contact_presentation']??null;
        $salesOrderMailEmails=[];
        if (isset($captured['cover_order_mails'])) {
            if (($captured['tenant_id']??null)!==(int)$stand['tenant_id'] || ($captured['offer_id']??null)!==(int)$stand['offer_id'] || !is_array($captured['cover_order_mails'])) throw new DomainException('Fremder Deckblatt-Auftragskontakt.');
            foreach ($captured['cover_order_mails'] as $address) {
                if (!is_string($address) || !filter_var($address,FILTER_VALIDATE_EMAIL)) throw new DomainException('Ungültige Deckblatt-Auftragsmail.');
                $salesOrderMailEmails[]=$address;
            }
        }
        return (new ViewRenderer())->render('offers/pdf/cover',[
            'coverProcessorLabel'=>\App\Services\OfferContactPdfDefaults::coverProcessorLabel(\App\Services\OfferContactPdfDefaults::values($stand['catalogs']['template'][(int)($offer['template_id']??0)]['pdf_contact_defaults_json']??null)),
            'salesOrderMailEmails'=>$salesOrderMailEmails,
            'introLayout'=>\App\Services\OfferPdfIntroLayout::fromStand($stand),
            'introPaymentTerms'=>\App\Services\OfferPdfIntroPayment::fromStand($stand),
            'pdfTemplateKind'=>\App\Services\OfferPdfTemplateLayout::kindFromStand($stand),
            // Widerrufsvorbehalt wie im Wenzel-PDF (nur Jahresofferte), aus dem erfassten Angebots- und Firmenstand.
            'validityRevocationRow'=>\App\Services\OfferValidityRevocation::pdfRowFromStand($stand),
            'introPageMargins'=>array_combine(['left','right','top','bottom'],array_map(static fn($key)=>(new TenantOfferPdfLayout())->build($stand)['settings']['margin_'.$key],['left','right','top','bottom'])),
            'coverLayout'=>\App\Services\OfferPdfCoverLayout::fromStand($stand),
            'coverRightMm'=>(float)((new TenantOfferPdfLayout())->build($stand)['settings']['margin_right']??15),
            'addressParts'=>$addressParts,
            'customerLogoLimits'=>\App\Services\OfferCustomerLogoService::captured($stand),
            'offer'=>$offer,'customerLogoPath'=>$logoSource,'customerLines'=>$lines,'customerNameLineCount'=>$nameLineCount,'customerName'=>trim((string)($recipient['name']??'')),'coverAddress'=>implode(', ',array_filter($addressParts,static fn($v)=>$v!=='')),
            'processorContact'=>$internal['processor'],'salesContact'=>$internal['sales'],
            'contactFunctionPdf'=>\App\Services\OfferContactFunctionPdfService::fromJson($offer['contact_pdf_roles_json']??null)??\App\Services\OfferContactFunctionPdfService::DEFAULTS,
            'processorLines'=>OfferPdfDocumentService::coverContactLines($internal['processor']),
            'salesLines'=>OfferPdfDocumentService::coverContactLines($internal['sales']),
            'documentLabel'=>$cooperation===null?'Angebot':'Kooperationsvereinbarung',
            'documentNumber'=>$cooperation===null?(string)$offer['offer_number']:(string)$cooperation['agreement_number'],
            'referenceOfferNumber'=>$cooperation===null?'':(string)$cooperation['original_offer_number'],
            'introSeparate'=>$introSeparate,'introContentHtml'=>$introContentHtml,
            'combinedSignatureHtml'=>$combinedSignatureHtml,'pageBreak'=>\App\Views\OfferContentRenderer::pageBreakHtml(),
            'repeatPageHeading'=>$repeatPageHeading,
            'pageHeadingDeferred'=>$pageHeadingDeferred,
            // Offering company from the captured stand only (no live read); used by the optional company column.
            'companyLines'=>\App\Services\OfferPdfCoverArrangement::companyLines(is_array($parties['company']??null)?$parties['company']:null),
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
