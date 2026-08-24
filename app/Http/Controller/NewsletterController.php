<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\NewsletterService;
use RuntimeException;
use Throwable;

final class NewsletterController extends AbstractController
{
    public function index(): string
    {
        $this->authorize();
        $service = $this->service();
        return $this->render('newsletters/index', $service->dashboard() + [
            'queue' => $service->queueOverview(),
            'flash' => $this->flash(),
        ]);
    }

    public function createList(): string
    {
        $this->authorize();
        $service = $this->service();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \verify_csrf();
            try {
                $source = (string)($_POST['source_type'] ?? 'customers');
                $list = $source === 'excel'
                    ? $service->createExcelList($_FILES['workbook'] ?? [], (string)($_POST['name'] ?? ''), $this->userId())
                    : $service->createCustomerList($_POST, $this->userId());
                Audit::log('newsletter.list_created', $this->userId(), 'newsletter_recipient_list', (string)$list['id'], ['source_type'=>$source,'recipient_count'=>(int)$list['recipient_count']]);
                $this->setFlash('success', 'Empfängerliste mit '.number_format((int)$list['recipient_count'], 0, ',', '.').' eindeutigen Adressen erstellt.');
                $this->redirect('/admin/newsletters/lists/show?id='.(int)$list['id']);
            } catch (Throwable $exception) {
                $this->setFlash('danger', $exception->getMessage());
                $this->redirect('/admin/newsletters/lists/create');
            }
        }
        return $this->render('newsletters/list-create', $service->filterOptions() + ['flash'=>$this->flash()]);
    }

    public function showList(): string
    {
        $this->authorize();
        $list = $this->service()->findList((int)($_GET['id'] ?? 0), true);
        if (!$list) { throw new RuntimeException('Die Empfängerliste wurde nicht gefunden.'); }
        return $this->render('newsletters/list-show', ['list'=>$list,'flash'=>$this->flash()]);
    }

    public function editList(): string
    {
        $this->authorize();
        $service=$this->service();
        $id=max(0,(int)($_GET['id'] ?? $_POST['id'] ?? 0));
        $list=$service->findList($id);
        if (!$list) { throw new RuntimeException('Die Empfängerliste wurde nicht gefunden.'); }
        if ((string)$list['source_type'] !== 'excel') { throw new RuntimeException('Nur importierte Excel-Listen können hier bearbeitet werden.'); }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \verify_csrf();
            try {
                $updated=$service->updateExcelList($id,(string)($_POST['name'] ?? ''),$_FILES['workbook'] ?? []);
                Audit::log('newsletter.list_updated',$this->userId(),'newsletter_recipient_list',(string)$id,['recipient_count'=>(int)$updated['recipient_count'],'source_filename'=>(string)($updated['source_filename'] ?? '')]);
                $this->setFlash('success','Excel-Empfängerliste gespeichert. Sie enthält '.number_format((int)$updated['recipient_count'],0,',','.').' eindeutige Adressen.');
                $this->redirect('/admin/newsletters/lists/show?id='.$id);
            } catch (Throwable $exception) {
                $this->setFlash('danger',$exception->getMessage());
                $this->redirect('/admin/newsletters/lists/edit?id='.$id);
            }
        }
        return $this->render('newsletters/list-edit',['list'=>$list,'flash'=>$this->flash()]);
    }

    public function deleteList(): never
    {
        $this->authorize();
        \verify_csrf();
        $id=max(0,(int)($_POST['id'] ?? 0));
        try {
            $deleted=$this->service()->deleteExcelList($id);
            $archived=!empty($deleted['archived']);
            Audit::log($archived?'newsletter.list_archived':'newsletter.list_deleted',$this->userId(),'newsletter_recipient_list',(string)$id,['name'=>$deleted['name'],'campaigns'=>(int)$deleted['campaign_count']]);
            $message=$archived
                ? 'Die verwendete Excel-Empfängerliste „'.$deleted['name'].'“ wurde ausgeblendet. Bestehende Kampagnen und Empfänger bleiben vollständig erhalten.'
                : 'Die unbenutzte Excel-Empfängerliste „'.$deleted['name'].'“ wurde dauerhaft gelöscht.';
            $this->setFlash('success',$message);
        } catch (Throwable $exception) {
            $this->setFlash('danger',$exception->getMessage());
        }
        $this->redirect('/admin/newsletters');
    }

    public function editCampaign(): string
    {
        $this->authorize();
        $service = $this->service();
        $id = max(0, (int)($_GET['id'] ?? $_POST['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \verify_csrf();
            try {
                $campaign = $service->saveCampaign($_POST, $this->userId());
                $service->saveAttachments((int)$campaign['id'], $_FILES['attachments'] ?? [], (array)($_POST['remove_attachment_ids'] ?? []), $this->userId());
                Audit::log('newsletter.campaign_saved', $this->userId(), 'newsletter_campaign', (string)$campaign['id']);
                $this->setFlash('success', 'Kampagnenentwurf gespeichert.');
                $this->redirect('/admin/newsletters/campaigns/edit?id='.(int)$campaign['id']);
            } catch (Throwable $exception) {
                $this->setFlash('danger', $exception->getMessage());
                $this->redirect('/admin/newsletters/campaigns/edit'.($id > 0 ? '?id='.$id : ''));
            }
        }
        $campaign = $id > 0 ? $service->findCampaign($id) : null;
        if ($id > 0 && !$campaign) { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
        $editorWarnings=[];
        $senderOptions=[
            'senderUser'=>['id'=>$this->userId(),'name'=>'Angemeldeter Benutzer','email'=>'','phone'=>'','mobile'=>'','signature_text'=>''],
            'senderContacts'=>[],
            'weconnectSender'=>['name'=>'WeConnect','email'=>'','phone'=>'','signature'=>''],
        ];
        try { $senderOptions=$service->senderOptions($this->userId()); }
        catch (Throwable $exception) {
            error_log('Newsletter campaign editor sender options failed: '.$exception->getMessage());
            $editorWarnings[]='Die Absenderauswahl ist derzeit nur eingeschränkt verfügbar.';
        }
        try { $lists=$service->lists(((int)($campaign['list_id'] ?? 0)) ?: null); }
        catch (Throwable $exception) {
            error_log('Newsletter campaign editor recipient lists failed: '.$exception->getMessage());
            $lists=[]; $editorWarnings[]='Die Empfängerlisten konnten nicht geladen werden.';
        }
        try { $images=$service->images(false); }
        catch (Throwable $exception) {
            error_log('Newsletter campaign editor images failed: '.$exception->getMessage());
            $images=[]; $editorWarnings[]='Die Bildverwaltung ist noch nicht verfügbar.';
        }
        try { $previewHtml=$campaign ? $service->previewHtml($campaign) : ''; }
        catch (Throwable $exception) {
            error_log('Newsletter campaign editor preview failed: '.$exception->getMessage());
            $previewHtml=''; $editorWarnings[]='Die Vorschau konnte nicht vorbereitet werden.';
        }
        return $this->render('newsletters/campaign-edit', $senderOptions + [
            'campaign'=>$campaign,
            'lists'=>$lists,
            'images'=>$images,
            'previewHtml'=>$previewHtml,
            'editorWarning'=>$editorWarnings ? implode(' ',array_unique($editorWarnings)) : '',
            'preset'=>(string)($_GET['preset'] ?? ''),
            'flash'=>$this->flash(),
        ]);
    }

    public function previewCampaign(): never
    {
        $this->authorize();
        $campaign = $this->service()->findCampaign((int)($_GET['id'] ?? 0));
        if (!$campaign) { throw new RuntimeException('Die Kampagne wurde nicht gefunden.'); }
        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: SAMEORIGIN');
        echo $this->service()->previewHtml($campaign);
        exit;
    }

    public function testCampaign(): never
    {
        $this->authorize(); \verify_csrf();
        $id = (int)($_POST['id'] ?? 0);
        try {
            $this->service()->testCampaign($id, (string)($_POST['email'] ?? ''));
            Audit::log('newsletter.test_sent', $this->userId(), 'newsletter_campaign', (string)$id);
            $this->setFlash('success', 'Testmail wurde versendet.');
        } catch (Throwable $exception) { $this->setFlash('danger', $exception->getMessage()); }
        $this->redirect('/admin/newsletters/campaigns/edit?id='.$id);
    }

    public function duplicateCancelledCampaign(): never
    {
        $this->authorize(); \verify_csrf();
        $id=(int)($_POST['id'] ?? 0);
        try {
            $draft=$this->service()->duplicateCancelledCampaign($id,$this->userId());
            Audit::log('newsletter.campaign_duplicated',$this->userId(),'newsletter_campaign',(string)$draft['id'],['source_campaign_id'=>$id]);
            $this->setFlash('success','Die abgebrochene Kampagne wurde als neuer, bearbeitbarer Entwurf übernommen. Die Versandhistorie bleibt unverändert erhalten.');
            $this->redirect('/admin/newsletters/campaigns/edit?id='.(int)$draft['id']);
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/admin/newsletters/campaigns/edit?id='.$id);
    }

    public function queueCampaign(): never
    {
        $this->authorize(); \verify_csrf();
        $id = (int)($_POST['id'] ?? 0);
        try {
            $campaign = $this->service()->queueCampaign($id,(string)($_POST['scheduled_at'] ?? ''));
            $scheduledAt=trim((string)($campaign['scheduled_at'] ?? ''));
            Audit::log('newsletter.campaign_queued', $this->userId(), 'newsletter_campaign', (string)$id, ['recipient_count'=>(int)$campaign['recipient_count'],'scheduled_at'=>$scheduledAt ?: null]);
            $message=$scheduledAt !== '' && strtotime($scheduledAt)>time()
                ? 'Die Kampagne wurde für den '.date('d.m.Y \u\m H:i',strtotime($scheduledAt)).' Uhr eingeplant.'
                : 'Die Kampagne wurde zur sofortigen Verarbeitung in die Versandwarteschlange gestellt.';
            $this->setFlash('success', $message);
        } catch (Throwable $exception) { $this->setFlash('danger', $exception->getMessage()); }
        $this->redirect('/admin/newsletters/campaigns/edit?id='.$id);
    }

    public function cancelCampaignQueue(): never
    {
        $this->authorize(); \verify_csrf();
        $id=(int)($_POST['id'] ?? 0);
        try {
            $result=$this->service()->cancelCampaignQueue($id,$this->userId());
            Audit::log('newsletter.campaign_cancelled',$this->userId(),'newsletter_campaign',(string)$id,['cancelled_deliveries'=>(int)$result['cancelled_deliveries']]);
            $this->setFlash('success','Die Versandqueue wurde abgebrochen. '.number_format((int)$result['cancelled_deliveries'],0,',','.').' offene Zustellungen wurden gestoppt; bereits versendete E-Mails bleiben protokolliert.');
        } catch (Throwable $exception) { $this->setFlash('danger',$exception->getMessage()); }
        $this->redirect('/admin/newsletters');
    }

    public function processQueue(): never
    {
        $this->authorize(); \verify_csrf();
        header('Content-Type: application/json; charset=utf-8');
        try { echo json_encode(['ok'=>true,'queue'=>$this->service()->processQueue()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
        catch (Throwable $exception) { http_response_code(422); echo json_encode(['ok'=>false,'error'=>$exception->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
        exit;
    }

    public function uploadImage(): never
    {
        $this->authorize(); \verify_csrf();
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        try {
            $image = $this->service()->saveImage($_FILES['image'] ?? [],(string)($_POST['alt_text'] ?? ''),$this->userId());
            Audit::log('newsletter.image_uploaded',$this->userId(),'newsletter_image',(string)$image['id'],['mime_type'=>$image['mime_type'],'size_bytes'=>(int)$image['size_bytes']]);
            echo json_encode(['ok'=>true,'image'=>$image],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            http_response_code(422); echo json_encode(['ok'=>false,'error'=>$exception->getMessage()],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function archiveImage(): never
    {
        $this->authorize(); \verify_csrf();
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        $id=max(0,(int)($_POST['id'] ?? 0));
        try {
            $this->service()->archiveImage($id);
            Audit::log('newsletter.image_archived',$this->userId(),'newsletter_image',(string)$id);
            echo json_encode(['ok'=>true],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            http_response_code(422); echo json_encode(['ok'=>false,'error'=>$exception->getMessage()],JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function image(): never
    {
        $image=$this->service()->publicImage((string)($_GET['token'] ?? ''));
        if (!$image) { http_response_code(404); exit('Bild nicht gefunden'); }
        $path=(string)$image['absolute_path'];
        header('Content-Type: '.(string)$image['mime_type']);
        header('Content-Length: '.(string)filesize($path));
        header('Cache-Control: public, max-age=31536000, immutable');
        header('X-Content-Type-Options: nosniff');
        readfile($path); exit;
    }

    public function cron(): never
    {
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        $expected = \wenzel_system_cron_key(); $provided = \wenzel_cron_provided_key();
        if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
            http_response_code($expected === '' ? 503 : 403);
            echo json_encode(['ok'=>false,'error'=>$expected === '' ? 'cron_key_not_configured' : 'forbidden']); exit;
        }
        try {
            $queue = $this->service()->processQueue();
            \wenzel_cron_status_record('newsletter_queue', ['status'=>'ok'] + $queue);
            echo json_encode(['ok'=>true,'queue'=>$queue,'time'=>date('c')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            http_response_code(500); \wenzel_cron_status_record('newsletter_queue', ['status'=>'error','error'=>mb_substr($exception->getMessage(),0,500)]);
            echo json_encode(['ok'=>false,'error'=>'queue_failed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function settings(): string
    {
        $this->authorize();
        $service = $this->service();
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \verify_csrf();
            $settings = $service->saveSettings($_POST);
            Audit::log('newsletter.settings_saved', $this->userId(), 'newsletter_settings', 'delivery', $settings);
            $this->setFlash('success', 'Versandeinstellungen wurden gespeichert.');
            $this->redirect('/admin/settings/newsletters');
        }
        return $this->render('newsletters/settings', ['settings'=>$service->settings(),'queue'=>$service->queueOverview(),'cronKeyConfigured'=>\wenzel_system_cron_key() !== '','flash'=>$this->flash()]);
    }

    public function unsubscribe(): string
    {
        $success = $this->service()->unsubscribe((string)($_GET['token'] ?? ''), max(0, (int)($_GET['campaign'] ?? 0)));
        return $this->render('newsletters/unsubscribe', ['success'=>$success]);
    }

    private function authorize(): void { \require_login(); Auth::requirePermission('newsletters.manage'); }
    private function service(): NewsletterService { return new NewsletterService(Database::pdo()); }
    private function userId(): int { return (int)($_SESSION['user_id'] ?? 0); }
    private function setFlash(string $type, string $message): void { $_SESSION['newsletter_flash']=['type'=>$type,'message'=>$message]; }
    private function flash(): ?array { $flash=$_SESSION['newsletter_flash'] ?? null; unset($_SESSION['newsletter_flash']); return is_array($flash) ? $flash : null; }
}
