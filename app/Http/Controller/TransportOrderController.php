<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Core\Database;
use App\Services\{TransportOrderService,TransportOrderDraft,TransportOrderSubmission,TransportOrderAccess,CountryCatalogService};
use App\Views\ViewRenderer;
use DomainException;

final class TransportOrderController
{
    private function guard(): void
    {
        header('Cache-Control: private, no-store');header('Referrer-Policy: no-referrer');header('X-Content-Type-Options: nosniff');
        if (!TransportOrderService::enabled()) {http_response_code(404);exit('Dieser Formularweg ist derzeit nicht verfügbar.');}
    }
    public function form(): void
    {
        $this->guard();$pdo=Database::pdo();
        try {
            if (isset($_GET['code'])) {
                if (!is_string($_GET['code'])) throw new DomainException('Ungültiger Bestelllink.');
                $access=TransportOrderAccess::resolve($pdo,$_GET['code']);
                if (!$access || !in_array($access['access_type'],['order','document_order'],true)) throw new DomainException('Der Bestelllink ist ungültig, deaktiviert oder abgelaufen.');
                if (!TransportOrderSubmission::ready($pdo)) throw new DomainException('Der neue Formularweg ist noch nicht eingerichtet.');
                $id=TransportOrderDraft::create($_SESSION,$access);
                header('Location: /transportauftrag?draft='.$id, true,303);return;
            }
            $form=is_string($_GET['draft']??null)?$_GET['draft']:'';
            $draft=&TransportOrderDraft::get($_SESSION,$form);
            $access=(new TransportOrderService())->context($pdo,$draft);
            $countries=CountryCatalogService::options($pdo,true);
            $design=\App\Admin\Layout::settings();
            $vars=['form'=>$form,'draft'=>$draft,'access'=>$access,'countries'=>$countries,'logoUrl'=>'/asset/portal-logo','requestLogoHeight'=>88,'requestLogoHeightMobile'=>58,'requestFont'=>preg_replace('/[^a-zA-Z0-9 _-]/','',(string)($design['font_family']??'Montserrat'))?:'Montserrat'];
            foreach (['requestPrimary'=>['color_primary','#82BC21'],'requestDark'=>['color_background_dark','#111429'],'requestLight'=>['color_background_light','#F5F5F5'],'requestText'=>['color_text','#000000']] as $key=>[$source,$fallback]) $vars[$key]=preg_match('/^#[0-9a-fA-F]{6}$/D',(string)($design[$source]??''))?$design[$source]:$fallback;
            $q=$pdo->query("SELECT setting_key,setting_value FROM design_settings WHERE setting_key IN ('public_request_logo_height','public_request_logo_height_mobile')");
            $logoSettings=$q->fetchAll(\PDO::FETCH_KEY_PAIR);
            foreach (['requestLogoHeight'=>['public_request_logo_height',48,180,88],'requestLogoHeightMobile'=>['public_request_logo_height_mobile',36,120,58]] as $key=>[$setting,$min,$max,$default]) $vars[$key]=isset($logoSettings[$setting])?max($min,min($max,(int)$logoSettings[$setting])):$default;
            echo (new ViewRenderer())->render('transport-orders/form',$vars);
        } catch (DomainException $e) {http_response_code(403);echo htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8');}
    }
    public function upload(): void {$this->action('upload');}
    public function remove(): void {$this->action('remove');}
    public function submit(): void {$this->action('submit');}
    private function action(string $action): void
    {
        $this->guard();header('Content-Type: application/json; charset=utf-8');
        try {
            \App\Security\Csrf::verifyRequest();
            $form=is_string($_POST['draft']??null)?$_POST['draft']:'';
            $draft=&TransportOrderDraft::get($_SESSION,$form);$pdo=Database::pdo();$service=new TransportOrderService();$service->context($pdo,$draft);
            if ($action==='upload') {
                $replace=is_string($_POST['replace']??null)&&$_POST['replace']!==''?$_POST['replace']:null;
                $result=['ok'=>true,'part'=>TransportOrderDraft::upload($draft,$form,$_FILES,$replace)];
            } elseif ($action==='remove') {
                if ($draft['receipt']) throw new DomainException('Dieser Auftrag wurde bereits abgesendet.');
                TransportOrderDraft::removePart($draft,$form,is_string($_POST['part']??null)?$_POST['part']:'');$result=['ok'=>true];
            } else {
                $raw=$_POST['payload']??'';
                if (!is_string($raw) || strlen($raw)>1048576) throw new DomainException('Die Formulardaten sind zu groß.');
                try {$input=json_decode($raw,true,24,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new DomainException('Ungültige Formulardaten.');}
                if (!is_array($input)) throw new DomainException('Ungültige Formulardaten.');
                $result=$service->submit($pdo,$form,$draft,$input,CountryCatalogService::options($pdo,true));
            }
            echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        } catch (DomainException $e) {http_response_code(422);echo json_encode(['ok'=>false,'message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);}
        catch (\Throwable $e) {http_response_code(500);error_log('transport order '.$action.' failed: '.get_class($e));echo json_encode(['ok'=>false,'message'=>'Der Vorgang konnte nicht abgeschlossen werden. Ihre bisherigen Uploads bleiben erhalten. Bitte erneut versuchen.']);}
    }
    public function document(): void
    {
        $this->guard();
        try {
            $form=is_string($_GET['draft']??null)?$_GET['draft']:'';$draft=&TransportOrderDraft::get($_SESSION,$form);
            (new TransportOrderService())->context(Database::pdo(),$draft);
            $part=is_string($_GET['part']??null)?$_GET['part']:'';$kind=is_string($_GET['kind']??null)?$_GET['kind']:'';
            if ($draft['receipt'] || !isset($draft['parts'][$part]['documents'][$kind])) throw new DomainException('Dokument nicht gefunden.');
            $path=TransportOrderDraft::path($form,$part,$kind);$stream=fopen($path,'rb');
            if (!$stream) throw new DomainException('Dokument nicht gefunden.');
            header('Content-Type: application/pdf');header('Content-Length: '.filesize($path));
            header("Content-Disposition: attachment; filename=Dokument.pdf; filename*=UTF-8''".rawurlencode($draft['parts'][$part]['documents'][$kind]['name']));
            session_write_close();fpassthru($stream);fclose($stream);
        } catch (DomainException $e) {http_response_code(404);echo 'Dokument nicht verfügbar.';}
    }
}
