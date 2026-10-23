<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\TenantOfferAccess;
use PDO;
use Throwable;

/** Save PDF selection and initialize common blocks once for a new form offer; no service preset. */
final class OfferCreationTemplateWriter
{
    public function save(PDO $pdo,int $id,array $offer,array $post,int $actor,?int $tenant=null): array
    {
        $form=new OfferFormSaveService();
        if(!OfferCreationTemplateCatalog::enabled($pdo))return $form->save($pdo,$id,$offer,$post,$actor,$tenant,initializeCommonBlocks:true);
        \App\Tenancy\LegacyOfferAccess::requireContext($tenant);
        if($tenant===null&&!$pdo->inTransaction()){
            OfferCompanyService::ensureSchema($pdo);LoadSecuringService::ensureSchema($pdo);
        }
        $owns=!$pdo->inTransaction();if($owns)$pdo->beginTransaction();
        try{
            if($tenant!==null){
                $access=new TenantOfferAccess($pdo);
                if($id)$offer=$access->editable($actor,$tenant,$id,true);else $access->requireAction($actor,$tenant,'create');
                $access->customer($tenant,(int)($post['customer_id']??0));
                (new \App\Tenancy\TenantOfferResources($pdo))->require($tenant,'company',(int)($post['offer_company_id']??0));
            }else{
                $access=new OfferServiceGroupService($pdo);$access->authorizeActor($actor,true);
                if($id)$offer=$access->authorize($actor,$id,true);
            }
            $previous=(int)($offer['template_id']??0);
            $raw=$post['template_id']??($id?$previous:0);
            $selected=filter_var($raw===''?0:$raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
            if($selected===false||(!$id&&!$selected)||($id&&$selected!==$previous&&!$selected)){
                throw new OfferCreationTemplateException('Bitte eine PDF-Vorlage auswählen: Jahresofferte oder Tagespreisofferte. Ihre Eingaben bleiben erhalten.');
            }
            if($id&&array_key_exists('pdf_template_previous',$post)
                &&(!is_scalar($post['pdf_template_previous'])||(string)$post['pdf_template_previous']!==(string)$previous)){
                throw new OfferCreationTemplateException('Die PDF-Vorlage wurde inzwischen geändert. Bitte das Angebot neu laden; Ihre Eingaben bleiben hier erhalten.');
            }
            if(!$id||$selected!==$previous){
                try{OfferCreationTemplateCatalog::selection($pdo,$selected,$tenant);}
                catch(\DomainException $e){throw new OfferCreationTemplateException($e->getMessage().' Ihre Eingaben bleiben erhalten.');}
            }elseif($tenant!==null&&$selected){
                (new \App\Tenancy\TenantOfferResources($pdo))->require($tenant,'template',$selected);
            }
            $post['template_id']=$selected?:null;
            $saved=$form->save($pdo,$id,$offer,$post,$actor,$tenant,initializeCommonBlocks:true);$newId=(int)$saved['id'];
            if(!$id||$selected!==$previous){
                $pdo->prepare('INSERT INTO offer_pdf_template_events(offer_id,actor_id,previous_template_id,template_id,created_at) VALUES(?,?,?,?,NOW())')->execute([$newId,$actor,$previous?:null,$selected?:null]);
            }
            if(!$pdo->inTransaction())throw new \LogicException('Die Angebotstransaktion wurde unerwartet beendet.');
            if($owns)$pdo->commit();
        }catch(Throwable $e){if($owns&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
        if($owns&&!$id&&$tenant===null)CustomerActivityNotificationService::notify($pdo,'customer_offer_created',$newId,$actor);
        return $saved;
    }
}
