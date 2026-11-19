<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferContactBlockService;
use App\Services\OfferContactDataService;
use App\Services\OfferContactPdfService;
use App\Views\ViewRenderer;
use DomainException;

/** Explicit offer contacts only. Never expands global/default contact lists. */
final class TenantOfferPdfPersons
{
    public function render(array $stand,array $block,array $data): string
    {
        TenantOfferPdfLayout::assertStand($stand);
        if(OfferContactBlockService::placeholderSource($block,$data)!=='contact_persons')throw new DomainException('Firmen-/Buchungskontakte sind noch nicht angeschlossen.');
        if(trim((string)($block['content']??''))!=='')throw new DomainException('Zusätzlicher Inhalt im Ansprechpartner-Platzhalter ist noch nicht angeschlossen.');
        $raw=$stand['content']['offer']['contact_pdf_roles_json']??null;$roles=null;
        if($raw!==null&&$raw!==''){
            try{$roles=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültige PDF-Kontaktrollen.',0,$error);}
            if(!is_array($roles))throw new DomainException('Ungültige PDF-Kontaktrollen.');
        }
        if($roles===null&&array_key_exists('contact_output_roles',$data)){
            if(!is_array($data['contact_output_roles']))throw new DomainException('Ungültige PDF-Kontaktrollen.');
            $roles=$data['contact_output_roles']+array_fill_keys(array_keys(OfferContactPdfService::LABELS),0);
        }
        $roles??=[];
        // Mail visibility is a separate output preference, not a person role.
        unset($roles[\App\Services\OfferOrderMailPdfService::KEY],$roles[\App\Services\OfferSalesOrderMailService::KEY],$roles[\App\Services\OfferContactFunctionPdfService::KEY]);
        foreach($roles as $role=>$value)if(!isset(OfferContactPdfService::LABELS[$role])||!in_array($value,[0,1,'0','1',false,true],true))throw new DomainException('Ungültige PDF-Kontaktrolle.');
        $rows=[];
        foreach($stand['content']['offer_contact_assignments']??[] as $assignment){
            if((int)($assignment['offer_id']??$stand['offer_id'])!==(int)$stand['offer_id'])throw new DomainException('Fremde PDF-Kontaktzuordnung.');
            $role=$assignment['assignment_role']??'';
            if(!isset(OfferContactPdfService::LABELS[$role]))throw new DomainException('Unbekannte PDF-Kontaktrolle.');
            $visible=$roles[$role]??$assignment['show_on_pdf']??$assignment['show_on_offer']??null;
            if(!in_array($visible,[0,1,'0','1',false,true],true))throw new DomainException('PDF-Kontaktsichtbarkeit fehlt.');
            if(!(bool)$visible)continue;
            $id=(int)$assignment['contact_id'];$contact=$stand['parties']['internal_contacts'][$id]??null;
            if(!$contact||(int)$contact['id']!==$id)throw new DomainException('Erfasster PDF-Ansprechpartner fehlt.');
            if(!array_key_exists('area_name',$contact)||!array_key_exists('department_name',$contact))throw new DomainException('PDF-Kontaktgruppierung wurde nicht erfasst.');
            if (isset(\App\Services\ContactDepartmentService::ROLES[$role]) && isset($assignment['department_id'])) {
                $department=$stand['parties']['internal_contact_departments'][$role][$id]??null;
                if (!$department || (int)$department['department_id']!==(int)$assignment['department_id']) throw new DomainException('Erfasste Angebotsabteilung fehlt.');
                $contact=array_replace($contact,$department);
            }
            $contact['assignment_role']=$role;$rows[]=$contact;
        }
        if(!$rows)return '';
        // Kundenbetreuer unter dem erfassten Bereich „Vertrieb“; ältere Stände ohne Erfassung bleiben unverändert.
        $rows=\App\Services\OfferContactSalesArea::apply($rows,\App\Services\OfferContactSalesArea::validCaptured($stand['parties']['sales_area']??null));
        $groups=OfferContactDataService::groupPersons($rows, \App\Services\OfferContactPdfDefaults::processorLabelFromStand($stand));
        $capturedContactFontSize=TenantOfferPdfSettings::typography($stand)['base'];
        return (new ViewRenderer())->render('offers/contact/persons-pdf',compact('groups','capturedContactFontSize'));
    }
}
