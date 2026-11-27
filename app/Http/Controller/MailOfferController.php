<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\{MailOfferAiService,MailOfferSourceService,MailOfferSessionService,MailOfferDraftService,OfferFormDataService,OfferFormValidationException,OfferSalesPotentialService,SalesAssignmentPolicy};

final class MailOfferController extends AbstractController
{
    /** @return array{0:\PDO,1:int,2:array{actor:int,tenant:int}|null} */
    private function access(): array
    {
        Auth::requireLogin();Auth::requirePermission('customers.edit');Auth::requirePermission('offers.edit');
        header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Im Ansichtswechsel nicht verfügbar.');
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST')\csrf_check();
        \App\Http\OfferModuleAccess::requireReady();
        $pdo=Database::pdo();$actor=(int)\current_user_id();$tenant=null;
        if(\App\Tenancy\OfferReadMode::enabled()){
            // Paket C-II-d d4 (decision D6, 25.11.2026): the new offer belongs to the working tenant; create right checked here
            // and again inside the write transaction (TenantOfferWriter).
            $context=\App\Tenancy\TenantCustomerRelation::context($pdo);
            if(!is_array($context)||(int)$context['actor']!==$actor)throw new \DomainException('Bitte den passenden Arbeitsmandanten wählen.');
            (new \App\Tenancy\TenantOfferAccess($pdo))->requireAction($actor,(int)$context['tenant'],'create');
            $tenant=['actor'=>$actor,'tenant'=>(int)$context['tenant']];
        }
        return [$pdo,$actor,$tenant];
    }
    /** Tenant review sessions carry their tenant and one write request key (idempotent creation). */
    private static function tenantReview(array $review,?array $tenant): array
    {
        if($tenant===null)return $review;
        if(isset($review['tenant_id'])&&(int)$review['tenant_id']!==$tenant['tenant'])throw new \DomainException('Arbeitsmandant hat sich geändert. Bitte die Mail erneut öffnen.');
        $review['tenant_id']=$tenant['tenant'];$review['tenant_request']??=bin2hex(random_bytes(16));
        return $review;
    }
    public function review(): string
    {
        try{
            [$pdo,$actor,$tenant]=$this->access();
            $token=(string)($_GET['token']??$_POST['token']??'');
            if($token===''){
                if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')throw new \DomainException('Bitte aus einer Mail starten.');
                $token=MailOfferSessionService::start($_SESSION,$actor,MailOfferSourceService::load($pdo,$actor,$_GET));
                $this->redirect('/mail/offer?token='.$token);
            }
            $review=self::tenantReview(MailOfferSessionService::get($_SESSION,$token,$actor),$tenant);$_SESSION['mail_offer_reviews'][$token]=$review;
            MailOfferSourceService::selection($pdo,$actor,$review['mail']);
            if($review['offer_id']>0)return $this->render('mail/offer-created',compact('review','token'));
            $catalog=MailOfferSourceService::catalog($pdo);$templates=\App\Services\MailOfferTemplateService::catalog($pdo,$tenant===null?null:(int)$tenant['tenant']);$error=isset($_GET['template_changed'])?'Die Vorlage ist nicht mehr unverändert verfügbar. Bitte erneut auswählen und bestätigen.':'';
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                try{
                    if(($_POST['action']??'')==='analyse'){
                        if(!array_filter($templates,static fn(array $t):bool=>!empty($t['available'])))throw new \InvalidArgumentException('Bitte zuerst eine vollständige aktive Angebotsvorlage anlegen.');
                        $answer=$_POST['clarification']??'';
                        if(!is_string($answer)||mb_strlen($answer)>6000)throw new \InvalidArgumentException('Bitte eine Klarstellung mit höchstens 6.000 Zeichen eingeben.');
                        $review['clarification']=$answer;$review['prepared']=false;$review['analysis']=null;$review['selected']=[];$review['block_template_id']=0;
                        $_SESSION['mail_offer_reviews'][$token]=$review;
                        $times=array_values(array_filter($_SESSION['mail_offer_attempts']??[],static fn($t)=>$t>time()-60));
                        if(count($times)>=5)throw new \RuntimeException('Bitte eine Minute warten, bevor Sie erneut analysieren.',429);
                        $times[]=time();$_SESSION['mail_offer_attempts']=$times;
                        $review['analysis']=(new MailOfferAiService())->analyse($review['mail']['text'],$answer,array_values($catalog),\App\Services\LoadEquipmentCatalogService::labels($pdo),$templates);
                        $review['selected']=array_values(array_unique(array_filter(array_column($review['analysis']['services'],'block_id'))));
                        $_SESSION['mail_offer_reviews'][$token]=$review;
                        $this->redirect('/mail/offer?token='.$token);
                    }
                    if(($_POST['action']??'')!=='prepare')throw new \InvalidArgumentException('Unbekannte Aktion.');
                    $review=MailOfferSessionService::confirm($review,$_POST,$templates);
                    $_SESSION['mail_offer_reviews'][$token]=$review;
                    $this->redirect('/system/offers/from-mail/create?token='.$token);
                }catch(\InvalidArgumentException|\RuntimeException $e){$error=$e->getMessage();http_response_code($e->getCode()===429?429:422);}
            }
            return $this->render('mail/offer-review',compact('review','catalog','templates','token','error'));
        }catch(\DomainException $e){http_response_code(403);return $this->render('mail/offer-error',['error'=>$e->getMessage()]);}
        catch(\Throwable $e){http_response_code(502);return $this->render('mail/offer-error',['error'=>'Die Mailbearbeitung konnte nicht geöffnet werden. '.$e->getMessage()]);}
    }
    public function create(): string
    {
        try{
            [$pdo,$actor,$tenant]=$this->access();$token=(string)($_GET['token']??$_POST['token']??'');
            $review=self::tenantReview(MailOfferSessionService::get($_SESSION,$token,$actor),$tenant);$_SESSION['mail_offer_reviews'][$token]=$review;
            MailOfferSourceService::selection($pdo,$actor,$review['mail']);
            if($review['offer_id']>0)$this->redirect('/mail/offer?token='.$token);
            if(!$review['prepared'])$this->redirect('/mail/offer?token='.$token);
            try{$mailOfferTemplate=\App\Services\MailOfferTemplateService::selected($pdo,$review,$tenant===null?null:(int)$tenant['tenant']);}
            catch(\InvalidArgumentException){$this->redirect('/mail/offer?token='.$token.'&template_changed=1');}
            MailOfferDraftService::prepareSchema($pdo);
            $offer=MailOfferDraftService::defaults($pdo,$review,$tenant===null?null:$tenant['tenant']);$offerMailImportError='';
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                try{
                    $id=(new MailOfferDraftService())->create($pdo,$review,$_POST,$actor,$tenant);
                    $review['offer_id']=$id;
                    // Mark consumed before optional integration work; a retry must never create a second offer.
                    $_SESSION['mail_offer_reviews'][$token]=$review;
                    try{
                        $mail=$review['mail'];
                        if($tenant!==null){
                            // Tenant path: the existing tenant original-mail boundary (own readable mailbox, action source_mail.attach).
                            $import=new \App\Tenancy\TenantOfferSourceMailImport($pdo,dirname(__DIR__,3));
                            $source=$import->source($actor,$tenant['tenant'],$id,(int)$mail['connection_id'],(int)$mail['mailbox_id']);
                            $import->attach($actor,$tenant['tenant'],$id,(int)$mail['connection_id'],(int)$mail['mailbox_id'],(string)$mail['message_id'],
                                \App\Tenancy\TenantOfferSourceMailImport::fingerprint($source,(string)$mail['message_id']),bin2hex(random_bytes(16)),
                                (string)($_SERVER['REMOTE_ADDR']??''),(string)($_SERVER['HTTP_USER_AGENT']??''));
                        }else{
                            (new \App\Services\OfferSourceMailService())->save($pdo,$id,$actor,$mail['message_id'],$mail['connection_id'],$mail['mailbox_id'],$mail['folder_id'],$mail['subject']);
                        }
                    }catch(\Throwable){$review['archive_warning']='Der Entwurf ist gespeichert. Die Originalmail konnte nicht als EML archiviert werden; ihr Text bleibt in der KI-Auswertung erhalten.';}
                    $_SESSION['mail_offer_reviews'][$token]=$review;
                    try { \App\Core\Audit::log('offer.created_from_mail',$actor,'offer',(string)$id,['block_ids'=>$review['selected'],'block_template_id'=>$review['block_template_id']]); }
                    catch(\Throwable) { error_log('Mail offer audit unavailable for offer '.$id); }
                    // The existing creation notifier deliberately skips active transactions. Tenant path: like the tenant offer
                    // form (TenantOfferWriter has no notification side effects).
                    if($tenant===null)\App\Services\CustomerActivityNotificationService::notify($pdo,'customer_offer_created',$id,$actor);
                    $this->redirect('/mail/offer?token='.$token);
                }catch(OfferFormValidationException $e){$_GET['error']=$e->errorCode;http_response_code(422);}
                catch(\InvalidArgumentException|\RuntimeException $e){$offerMailImportError=$e->getMessage();http_response_code(422);}
                foreach(array_keys($offer) as $key)if(isset($_POST[$key])&&is_scalar($_POST[$key]))$offer[$key]=$_POST[$key];
                $offer['status']='draft';
            }
            $data=(new OfferFormDataService())->load($pdo,0,$offer,SalesAssignmentPolicy::canManage(),$tenant===null?null:$tenant['tenant']);
            if($tenant!==null&&!(new \App\Tenancy\OfferActionPermissionResolver($pdo))->resolve($actor,$tenant['tenant'],'action.offers.customer_note.view')->permissionGranted){foreach($data['customers'] as &$customer)$customer['internal_note']='';unset($customer);}
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                foreach(['processor','sales','dispatcher','warehouse'] as $role){
                    if(!isset($data['wenzelOfferContactRoles'][$role]))continue;
                    $ids=(array)($_POST['wenzel_contacts'][$role]??[]);
                    if(isset($_POST['wenzel_'.$role.'_contact_id']))$ids[]=$_POST['wenzel_'.$role.'_contact_id'];
                    $data['assignedWenzelContacts'][$role]=array_intersect(array_map('intval',$ids),array_column($data['wenzelOfferContactRoles'][$role]['contacts'],'id'));
                }
            }
            return $this->render('offers/form',$data+[
                'id'=>0,'offer'=>$offer,'offerMailImportError'=>$offerMailImportError,
                'offerMailImportNotice'=>'KI-Auswertung geprüft. Die vollständige Angebotsvorlage „'.$mailOfferTemplate['name'].'“ wird übernommen. Preise bleiben zur Bearbeitung offen.',
                'mailOfferTemplateName'=>$mailOfferTemplate['name'],
                'offerReturnTo'=>'/mail/offer?token='.$token,'tenantFormFields'=>['token'=>$token],'tenantId'=>$tenant===null?null:$tenant['tenant'],
                'offerMailMessageId'=>'','offerMailConnectionId'=>0,'offerMailMailboxId'=>0,'offerMailFolderId'=>'','offerMailSubject'=>'',
                'offerFormStatusOptions'=>['draft'=>'Entwurf'],'offerFormStatusKey'=>'draft',
                'customerReminderDefaultDays'=>$offer['customer_reminder_days'],'salesReminderDefaultDays'=>$offer['sales_reminder_days'],
                'dispatcherDerivations'=>[],'hasCustomerAddress'=>true,'offerSalesPotential'=>OfferSalesPotentialService::formData($pdo,$offer),
            ]);
        }catch(\DomainException $e){http_response_code(403);return $this->render('mail/offer-error',['error'=>$e->getMessage()]);}
        catch(\Throwable $e){http_response_code(500);return $this->render('mail/offer-error',['error'=>'Der Angebotsentwurf konnte nicht verarbeitet werden. '.$e->getMessage()]);}
    }
}
