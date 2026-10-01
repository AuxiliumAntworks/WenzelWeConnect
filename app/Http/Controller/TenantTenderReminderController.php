<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantCustomerRelation,TenantTenderReminderRules,PermissionFormContext,PermissionConflict};

final class TenantTenderReminderController extends AbstractController
{
    public function save(): string {return $this->write(false);}
    public function delete(): string {return $this->write(true);}
    private function write(bool $delete): string
    {
        if(!\App\Tenancy\TenantTenderMode::enabled()){
            $legacy=new TenderController();if($delete)$legacy->reminderDelete();else $legacy->reminderSave();return '';
        }
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');Auth::requirePermission('tenders.edit');\csrf_check();
            if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Bearbeitung im Ansichtswechsel gesperrt.');
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace]=TenantCustomerRelation::tenderContext(Database::pdo());
            $signed=PermissionFormContext::verify((string)($_POST['context']??''),(string)($_POST['signature']??''),$_SESSION['tenant_permission_form_key']??'',$actor);
            if(($signed['type']??null)!=='tender_reminder'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==(int)($_POST['tender_id']??0)||($signed['reminder']??null)!==(int)($_POST['reminder_id']??0))throw new \DomainException('Falscher Formularbezug.');
            if(($signed['workspace']??null)!==$workspace)throw new PermissionConflict('Arbeitsmandant wurde gewechselt.');
            (new TenantTenderReminderRules(Database::pdo()))->save($actor,$tenant,$signed['subject'],$signed['reminder'],$signed['expected'],$signed['request'],$_POST,$delete);
            $returnStep=isset($_POST['step'])?['step'=>\App\Views\TenderGuide::selectedStep($_POST),'tab'=>'overview','section'=>'reminders']:[];
            $this->redirect('/system/tenders/show?'.http_build_query(['tenant'=>$tenant,'id'=>$signed['subject'],$delete?'reminder_deleted':'reminder_saved'=>1]+$returnStep).'#tender-general-reminders',303);
        }catch(\Throwable $e){$status=$e instanceof PermissionConflict?409:($e instanceof \DomainException||$e->getCode()===403?403:($e instanceof \InvalidArgumentException?422:0));if(!$status)throw $e;http_response_code($status);return \e($e->getMessage());}
    }
    public static function fields(int $actor,int $tenant,string $workspace,int $tender,array $rule=[]): string
    {
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
        $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace,'type'=>'tender_reminder','subject'=>$tender,'reminder'=>(int)($rule['id']??0),'expected'=>$rule?TenantTenderReminderRules::version($rule):'','request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
        $html='';foreach($fields as $key=>$value)$html.='<input type="hidden" name="'.\e($key).'" value="'.\e($value).'">';return $html;
    }
}
