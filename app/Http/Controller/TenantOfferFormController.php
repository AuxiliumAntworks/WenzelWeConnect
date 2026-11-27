<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantCustomerRelation,TenantOfferAccess,TenantOfferWriter,PermissionFormContext,PermissionConflict};
use App\Services\{OfferFormDataService,OfferStatusService,OfferSalesPotentialService,SalesAssignmentPolicy};

final class TenantOfferFormController extends AbstractController
{
    public function create(): ?string { return $this->form(false); }
    public function edit(): ?string { return $this->form(true); }
    private function form(bool $editing): ?string
    {
        if(!OfferReadMode::enabled()){ $legacy=new OfferController();if($editing)$legacy->edit();else $legacy->create();return null; }
        Auth::requireLogin();Auth::requirePermission('offers.edit');header('Cache-Control: no-store');
        try{
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel nicht verfügbar.');
            $pdo=Database::pdo();$context=TenantCustomerRelation::context($pdo);
            $actor=$context['actor'];$tenant=$context['tenant'];$id=$editing?(filter_var($_GET['id']??0,FILTER_VALIDATE_INT)?:0):0;
            if($editing && !$id)throw new \DomainException('Angebot fehlt.');
            $access=new TenantOfferAccess($pdo);if(!$id)$access->requireAction($actor,$tenant,'create');
            $numberingDefaults=(new \App\Tenancy\TenantOfferNumberingSettings($pdo))->defaults($tenant);
            $offer=$id?$access->editable($actor,$tenant,$id):[
                'offer_number'=>'','customer_id'=>filter_var($_GET['customer_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0,'customer_address_id'=>0,'customer_contact_id'=>0,'template_id'=>0,
                'offer_company_id'=>0,'title'=>'','project_name'=>'','status'=>'draft','offer_date'=>date('Y-m-d'),
                'valid_until'=>date('Y-m-d',strtotime('+'.(int)$numberingDefaults['default_validity_days'].' days')),'currency'=>$numberingDefaults['default_currency'],'internal_note'=>'','customer_note'=>'',
                'load_securing_mode'=>'customer','load_securing_requirements'=>'','show_load_securing'=>0,'customer_reminder_days'=>0,'sales_reminder_days'=>0,
            ];
            $writer=new TenantOfferWriter($pdo);$canManageSales=SalesAssignmentPolicy::canManage();
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                if(!is_string($_SESSION['tenant_permission_form_key']??null)||strlen($_SESSION['tenant_permission_form_key'])<64)throw new \DomainException('Bitte Formular neu öffnen.');
                if(!is_string($_POST['tenant_context']??null)||!is_string($_POST['tenant_signature']??null))throw new \DomainException('Bitte Formular neu öffnen.');
                $signed=PermissionFormContext::verify($_POST['tenant_context'],$_POST['tenant_signature'],$_SESSION['tenant_permission_form_key']??'',$actor);
                if(($signed['type']??null)!=='offer_form'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||($signed['workspace']??null)!==$context['workspace'])throw new PermissionConflict('Arbeitsmandant oder Angebot hat sich geändert.');
                try {
                    $newId=$writer->save($actor,$tenant,$id,$signed['expected'],$signed['request'],$_POST,$canManageSales);
                    $this->redirect('/system/offers/show?id='.$newId.'&tenant='.$tenant.'&saved=1');
                } catch (\App\Services\OfferCreationTemplateException $error) {
                    $offerFormMessage=$error->getMessage();http_response_code(422);
                    $creationTemplatePrevious=(int)($offer['template_id']??0);
                    $offer=\App\Services\OfferCreationTemplatePostback::values($offer,$_POST);
                }
            }
            // Version precedes form reads: a concurrent change yields a conflict, never a stale overwrite.
            $expected=$writer->version($tenant,$id);
            $data=(new OfferFormDataService())->load($pdo,$id,$offer,$canManageSales,$tenant);
            if(isset($offerFormMessage))$data=\App\Services\OfferCreationTemplatePostback::data($pdo,$data,$offer,$_POST,$canManageSales);
            if(!(new \App\Tenancy\OfferActionPermissionResolver($pdo))->resolve($actor,$tenant,'action.offers.customer_note.view')->permissionGranted){foreach($data['customers'] as &$customer)$customer['internal_note']='';unset($customer);}
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $fields=PermissionFormContext::sign(['type'=>'offer_form','actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'workspace'=>$context['workspace'],'expected'=>$expected,'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
            return $this->render('offers/form',$data+[
                'offerFormMessage'=>$offerFormMessage??'','creationTemplatePrevious'=>$creationTemplatePrevious??(int)($offer['template_id']??0),'id'=>$id,'offer'=>$offer,'tenantId'=>$tenant,'tenantFormFields'=>['tenant_context'=>$fields['context'],'tenant_signature'=>$fields['signature']],
                'offerMailImportNotice'=>'','offerMailImportError'=>'','offerReturnTo'=>'/system/offers?tenant='.$tenant,
                'offerMailMessageId'=>'','offerMailConnectionId'=>0,'offerMailMailboxId'=>0,'offerMailFolderId'=>'','offerMailSubject'=>'',
                'offerFormStatusOptions'=>[$offer['status']=>OfferStatusService::label($offer['status'])],'offerFormStatusKey'=>$offer['status'],
                'customerReminderDefaultDays'=>0,'salesReminderDefaultDays'=>0,'dispatcherDerivations'=>[],
                'hasCustomerAddress'=>true,'offerSalesPotential'=>OfferSalesPotentialService::tenantFormData($pdo,$offer,$actor,$tenant),
            ]);
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(\DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(\App\Services\OfferFormValidationException $e){http_response_code(422);return \e('Angebot nicht gespeichert: '.$e->errorCode);}
        catch(\RuntimeException $e){if($e->getCode()!==403)throw $e;http_response_code(403);return \e($e->getMessage());}
    }
}
