<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\MailFooterCatalog;
use App\Tenancy\PermissionConflict;
use App\Tenancy\PermissionFormContext;

final class MailFooterSettingsController extends AbstractController
{
    public function index(): string
    {
        \require_login(); Auth::requirePermission('settings.mail'); \App\Http\OfferModuleAccess::requireReady();
        header('Cache-Control: no-store');
        $pdo=Database::pdo(); $actor=(int)\current_user_id(); $catalog=new MailFooterCatalog($pdo);
        try { $catalog->authorize($actor); } catch (\DomainException $e) { http_response_code(403); return \e($e->getMessage()); }
        if (!$catalog->ready()) { http_response_code(503); return $this->render('settings/mail-footers', ['ready'=>false]); }
        $id=filter_var($_GET['id'] ?? '0', FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
        if ($id === false) { http_response_code(400); return 'Ungültiger Fußzeilenbezug.'; }
        try { $row=$id>0?$catalog->find($id):['id'=>0,'revision'=>0,'name'=>'','body'=>'']; }
        catch (\InvalidArgumentException $e) { http_response_code(404); return \e($e->getMessage()); }
        $expected=(int)$row['revision']; $error='';
        $_SESSION['tenant_permission_form_key'] ??= bin2hex(random_bytes(32)); $secret=$_SESSION['tenant_permission_form_key'];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $row['name']=is_string($_POST['name'] ?? null)?$_POST['name']:'';
            $row['body']=is_string($_POST['body'] ?? null)?$_POST['body']:'';
            try {
                if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new \DomainException('Speichern im Ansichtswechsel gesperrt.');
                $expected=-1;
                if (!is_string($_POST['context'] ?? null) || !is_string($_POST['signature'] ?? null)) throw new PermissionConflict('Formularbezug fehlt. Bitte den aktuellen Stand in einem weiteren Tab öffnen.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if (($c['type'] ?? null)!=='mail_footer' || ($c['id'] ?? null)!==$id || !is_int($c['expected'] ?? null)) throw new PermissionConflict('Falscher Fußzeilenbezug.');
                $expected=$c['expected'];
                $saved=$catalog->save($actor,$id,$expected,$row['name'],$row['body']);
                $this->redirect('/system/settings/mail-footers?id='.$saved.'&saved=1',303);
            } catch (PermissionConflict|\DomainException|\InvalidArgumentException $e) {
                http_response_code($e instanceof PermissionConflict?409:($e instanceof \DomainException?403:422)); $error=$e->getMessage();
            }
        }
        $fields=PermissionFormContext::sign(['actor'=>$actor,'type'=>'mail_footer','id'=>$id,'expected'=>$expected],$secret);
        return $this->render('settings/mail-footers', ['ready'=>true,'footers'=>$catalog->all()] + compact('row','fields','error'));
    }
}
