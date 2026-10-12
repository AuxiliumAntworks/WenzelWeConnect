<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Core\Database;
use App\Core\PublicErrorReference;
use App\Services\DeviceRegistrationRequestService as Requests;
use DomainException;
use Throwable;

final class DeviceRegistrationRequestController extends AbstractController
{
    public function start(): void
    {
        header('Cache-Control: no-store');
        try {
            $target = Requests::loginTarget(Database::pdo(), $_SERVER);
            // A fixed internal destination survives the existing login/factor flow.
            \App\Auth\Auth::captureIntendedUrl('/system/device-requests/new');
            $this->redirect($target);
        } catch (Throwable $e) {
            $this->redirect('/system/login/?device_error='.rawurlencode($this->message($e)));
        }
    }

    public function create(): void
    {
        header('Cache-Control: no-store');
        $pdo = Database::pdo();
        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if ($post) { \csrf_check(); }
        try {
            if (!Requests::available($pdo)) { throw new DomainException('Geräteanträge sind noch nicht eingerichtet.'); }
            $user = Requests::applicant($pdo,$_SESSION,$_SERVER);
            if ($post) {
                $input = json_decode((string)file_get_contents('php://input'),true);
                if (!is_array($input)) { throw new DomainException('Ungültiger Geräteantrag.'); }
                if (($input['action'] ?? '') === 'options') {
                    $this->json(['ok'=>true,'options'=>Requests::options($pdo,$_SESSION,$_SERVER,(string)($input['label'] ?? ''))]);
                } else {
                    $credential = $input['credential'] ?? null;
                    if (!is_array($credential)) { throw new DomainException('Keine Gerätebestätigung empfangen.'); }
                    Requests::submit($pdo,$_SESSION,$_SERVER,$credential);
                    $this->json(['ok'=>true,'redirect'=>'/system/device-requests/new?requested=1']);
                }
                return;
            }
            echo $this->render('auth/device-request',['user'=>$user,'requests'=>Requests::ownRequests($pdo,(int)$user['id'])]);
        } catch (Throwable $e) {
            $message = $this->message($e);
            http_response_code($e instanceof DomainException ? 403 : 500);
            if ($post) { $this->json(['ok'=>false,'error'=>$message]); }
            else { echo $this->render('auth/device-request',['error'=>$message]); }
        }
    }

    public function index(): void
    {
        header('Cache-Control: no-store');
        $pdo = Database::pdo();
        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if ($post) { \csrf_check(); }
        if (!Requests::mayManage($pdo,$_SESSION)) { http_response_code(403); echo 'Nur ein aktiver Sysadmin darf Geräteanträge verwalten.'; return; }
        $error = '';
        $page = min(100000,max(1,(int)($_GET['page'] ?? 1)));
        try {
            if (!Requests::available($pdo)) { throw new DomainException('Geräteanträge sind noch nicht eingerichtet.'); }
            if ($post) {
                Requests::decide($pdo,$_SESSION,(int)($_POST['id'] ?? 0),(string)($_POST['decision'] ?? ''));
                $this->redirect('/system/users/device-requests?decided=1');
            }
            $requests = Requests::queue($pdo,$_SESSION,$page);
        } catch (Throwable $e) { $error=$this->message($e); $requests=[]; http_response_code($e instanceof DomainException ? 409 : 500); }
        echo $this->render('users/device-requests',compact('requests','error','page'));
    }

    private function json(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }

    private function message(Throwable $error): string
    {
        if ($error instanceof DomainException) { return $error->getMessage(); }
        return 'Der Geräteantrag konnte nicht verarbeitet werden. Fehlerreferenz: '.PublicErrorReference::record($error,'Device registration request');
    }
}
