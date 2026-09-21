<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Core\Database;
use App\Services\ShippingnetDecisionService;
use App\Services\ShippingnetAddressComparisonService;
use RuntimeException;
use Throwable;

final class ShippingnetDecisionController extends AbstractController
{
    public function handle(): string
    {
        \require_login();
        if (!\current_user_is_superadmin()) {http_response_code(403);return '';}
        \csrf_check();header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
        try {
            $service=new ShippingnetDecisionService(Database::pdo());
            foreach ($_SESSION['sn_decision_previews'] ?? [] as $key=>$value) if (($value['expires'] ?? 0)<time()) unset($_SESSION['sn_decision_previews'][$key]);
            if (($_POST['mode'] ?? '')==='preview') {
                $preview=$service->preview($_POST);$token=bin2hex(random_bytes(24));
                $_SESSION['sn_decision_previews'][$token]=$preview;
                if (count($_SESSION['sn_decision_previews'])>30) array_shift($_SESSION['sn_decision_previews']);
                return json_encode(['ok'=>true,'token'=>$token,'plan'=>$preview['plan']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            }
            if (($_POST['mode'] ?? '')!=='apply') throw new RuntimeException('Unbekannte Entscheidung.');
            $token=(string)($_POST['token'] ?? '');$preview=$_SESSION['sn_decision_previews'][$token] ?? null;
            if (!$preview) throw new RuntimeException('Bitte zuerst die Änderungen prüfen.');
            unset($_SESSION['sn_decision_previews'][$token]);
            $result=$service->apply($preview,(int)\current_user_id());
            \App\Core\Audit::log('shippingnet.decision_applied',(int)\current_user_id(),'customer',(string)$result['customer_id'],['decision'=>$result['decision'],'operations'=>$preview['plan']['operations']]);
            return json_encode(['ok'=>true,'result'=>$result,'comparison'=>(new ShippingnetAddressComparisonService(Database::pdo()))->customer($result['customer_id'])],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        } catch (RuntimeException $e) {
            http_response_code(409);return json_encode(['ok'=>false,'message'=>$e instanceof \PDOException ? 'Speichern fehlgeschlagen. Bitte erneut prüfen.' : $e->getMessage()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(500);\App\Core\ServerErrorMonitor::capture($e);
            return json_encode(['ok'=>false,'message'=>'Entscheidung konnte nicht verarbeitet werden. Bitte erneut prüfen.'],JSON_THROW_ON_ERROR);
        }
    }
}
