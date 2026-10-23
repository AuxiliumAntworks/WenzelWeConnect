<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Env;
use PDO;
use DomainException;

final class TransportOrderService
{
    public static function enabled(): bool {return filter_var(Env::get('TRANSPORT_DOCUMENT_ORDERS_ENABLED','0'),FILTER_VALIDATE_BOOLEAN);}
    public function context(PDO $pdo,array $draft): array
    {
        $access=TransportOrderAccess::resolve($pdo,$draft['code']);
        if (!$access) throw new DomainException('Der Bestellzugang ist nicht mehr gültig.');
        TransportOrderDraft::assertAccess($draft,$access);
        return $access;
    }
    public function submit(PDO $pdo,string $form,array &$draft,array $input,array $countries): array
    {
        $access=$this->context($pdo,$draft);
        if ($draft['receipt']) return ['ok'=>true,'receipt'=>$draft['receipt']];
        $data=TransportOrderFields::validate($input,$draft,$countries);
        $data['booking_link']=CustomerDocumentOrderFormSettings::bookingLink($pdo,(int)$access['customer_id']);
        if ($data['errors']) return ['ok'=>false,'errors'=>$data['errors']];
        if (!TransportOrderSubmission::ready($pdo)) throw new DomainException('Das Formular ist noch nicht freigeschaltet. Bitte die Administration kontaktieren.');
        $submission=new TransportOrderSubmission($form,$draft,$access,$data);
        if ($previous=$submission->previous($pdo)) {$draft['receipt']=$previous['token'];return ['ok'=>true,'receipt'=>$previous['token']];}
        // All legacy compatibility DDL runs before starting the order transaction.
        LeadSchemaService::ensure($pdo);LeadSchemaService::ensureDocuments($pdo);PublicRequestRepository::ensureSchema($pdo);
        $request=$submission->requestData();
        $submission->prepare();
        try {$created=PublicRequestRepository::create($pdo,$request,'order','Transportauftrag',(int)$access['customer_id'],0,null,documentOrder:$submission);}
        catch (\Throwable $e) {
            $submission->rollback();
            // A post-commit notification failure must never produce a duplicate order.
            if (!($created=$submission->previous($pdo))) throw $e;
        }
        $draft['receipt']=$created['token'];TransportOrderDraft::removeFiles($form);
        $request['transport_order_summary']=$submission->summary(false);
        $request['transport_order_parts']=$submission->data['parts'];
        $request['transport_order_notes']=$submission->data['notes'];
        $request['booking_link']=$data['booking_link'];
        $this->notify($pdo,$created,$request,$submission);
        return ['ok'=>true,'receipt'=>$created['token']];
    }
    private function notify(PDO $pdo,array $created,array $request,TransportOrderSubmission $submission): void
    {
        try {
            $base=rtrim((string)SettingsReader::offer($pdo,'app_base_url','https://weconnect.wenzel-logistics.com'),'/');
            $url=$base.'/system/leads/show?id='.(int)$created['lead_id'];
            $to=CustomerDocumentOrderFormSettings::recipient($pdo,(int)($request['customer_id']??0));
            $bcc=(string)SettingsReader::offer($pdo,'offer_mail_archive_bcc','');
            $map=['{request.token}'=>$created['token'],'{request.kind}'=>'Transportauftrag','{lead.url}'=>$url,'{customer.name}'=>$request['company_name'],'{customer.contact_name}'=>$request['contact_name'],'{customer.email}'=>$request['email'],'{customer.phone}'=>$request['phone'],'{request.service}'=>PublicRequestFormatter::serviceLabel($request['service_type'])];
            $map+=MailCompanyVariableService::values($pdo);
            $internalSubject=strtr((string)SettingsReader::offer($pdo,'public_request_internal_subject','Neue {request.kind}: {customer.name}'),$map);
            $customerSubject=strtr((string)SettingsReader::offer($pdo,'public_request_customer_subject','Ihre {request.kind} bei Wenzel Logistics – {request.token}'),$map);
            if ($to!=='') {
                try {
                    $attachments=$submission->mailAttachments();
                    PublicRequestMailService::sendNotification($pdo,(int)$created['lead_id'],'internal',$to,$internalSubject,PublicRequestMailService::internalHtml($request,$created['token'],$url),$bcc,$request['email'],$attachments);
                } catch (\Throwable $e) {error_log('transport order internal notification failed for lead '.(int)$created['lead_id'].': '.get_class($e));}
            }
            if (filter_var($request['email'],FILTER_VALIDATE_EMAIL)) PublicRequestMailService::sendNotification($pdo,(int)$created['lead_id'],'customer',$request['email'],$customerSubject,PublicRequestMailService::customerHtml($request,$created['token']),$bcc);
        } catch (\Throwable $e) {error_log('transport order notification failed for lead '.(int)$created['lead_id'].': '.get_class($e));}
    }
}
