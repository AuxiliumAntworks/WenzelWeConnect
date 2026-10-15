<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\{Database,DatabaseSchema};
use App\Tenancy\{TenantOfferNumberingSettings,PermissionFormContext,PermissionConflict};

final class OfferNumberingController extends AbstractController
{
    public function index(): string {
        Auth::requireLogin();Auth::requirePermission('offers.templates');\App\Http\OfferModuleAccess::requireReady();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Mandanteneinstellungen sind im Ansichtswechsel gesperrt.';}
        $pdo=Database::pdo();
        if(!DatabaseSchema::tableExists($pdo,'tenant_offer_numbering_defaults')){
            http_response_code(503);return $this->render('settings/migration-required',['title'=>'Nummernkreise & Angebots-Grundwerte','subtitle'=>'Die Mandanteneinstellungen benötigen ein Datenbankupdate.','migration'=>'379_tenant_offer_numbering_defaults.sql']);
        }
        $actor=(int)Auth::user()['id'];$service=new TenantOfferNumberingSettings($pdo);
        try {
            $contexts=$service->contexts($actor);if(!$contexts)throw new \DomainException('Keine Berechtigung für Nummernkreise.');
            $tenant=filter_var($_GET['tenant']??$contexts[0]['id'],FILTER_VALIDATE_INT);
            if(!$tenant)throw new \InvalidArgumentException('Ungültiger Mandant.');
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();
                if(!is_string($_POST['context']??null)||!is_string($_POST['signature']??null))throw new PermissionConflict('Das alte Formular ist nicht mehr gültig. Bitte die Einstellungen neu öffnen.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($c['type']??null)!=='offer_numbering'||($c['tenant']??null)!==$tenant||!is_string($c['expected']??null)||!is_array($c['counters']??null))throw new PermissionConflict('Mandant oder Formularbezug hat sich geändert.');
                if(isset($_POST['settings_action']))throw new PermissionConflict('Anbietende Unternehmen werden durch Mandanten ersetzt. Bitte neu laden.');
                $service->save($actor,$tenant,$c['expected'],$c['counters'],$_POST);
                $this->redirect('/system/settings/offer-numbering?tenant='.$tenant.'&saved=1',303);
            }
            $panel=$service->load($actor,$tenant);$settings=[];
            foreach(['offers'=>'offer','customers'=>'customer','cooperations'=>'cooperation'] as $kind=>$stem){$r=$panel['ranges'][$kind];foreach(['prefix'=>$r['prefix'],'format'=>$r['format'],'next'=>$r['next_value'],'digits'=>($r['digits']??$service->digits($r['format']))] as $key=>$value)$settings[$stem.'_number_'.$key]=['setting_value'=>(string)$value];}
            foreach($panel['defaults'] as $key=>$value)$settings[$key]=['setting_value'=>$value];
            $numberFormat=$settings['offer_number_format']['setting_value'];$customerNumberFormat=$settings['customer_number_format']['setting_value'];
            $cooperationNumberFormat=str_replace('{prefix}',$panel['ranges']['cooperations']['prefix'],$settings['cooperation_number_format']['setting_value']);
            $preview=static fn($r)=>\App\Tenancy\TenantNumberService::preview($r['prefix'],$r['format'],(int)$r['next_value'],$panel['date']);
            $numberPreview=$preview($panel['ranges']['offers']);$customerNumberPreview=$preview($panel['ranges']['customers']);$cooperationNumberPreview=$preview($panel['ranges']['cooperations']);
            $wenzelContacts=$service->contacts($tenant);
            $counters=[];foreach($panel['ranges'] as $kind=>$r)$counters[$kind]=(int)$r['next_value'];
            $fields=PermissionFormContext::sign(['type'=>'offer_numbering','actor'=>$actor,'tenant'=>$tenant,'expected'=>$panel['version'],'counters'=>$counters],$secret);
            return $this->render('settings/tenant-offer-numbering',compact('tenant','panel','fields','settings','wenzelContacts','numberFormat','customerNumberFormat','cooperationNumberFormat','numberPreview','customerNumberPreview','cooperationNumberPreview'));
        }catch(PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(\DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(\InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
}
