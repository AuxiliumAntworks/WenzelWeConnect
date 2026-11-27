<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Core\Database;
use App\Services\ShippingnetAddressImportService;
use App\Services\ShippingnetAddressRepository;
use App\Services\ShippingnetAddressSettings;
use App\Services\ShippingnetAddressQueue;
use App\Services\ShippingnetAddressResultService;
use App\Services\ShippingnetAddressComparisonService;
use RuntimeException;
use Throwable;

final class ShippingnetAddressController extends AbstractController
{
    public function index(): string
    {
        $this->authorize();
        $error=''; $message=''; $plan=null; $run=null; $runs=[]; $files=[]; $latestRunId=0;
        $jobs=[]; $job=null; $queueAvailable=true; $visibleRows=[]; $page=1; $pages=1; $tenants=[];
        $config=['cron_enabled'=>false,'sales_volume_only'=>true,'recipients'=>[],'excluded_prefixes'=>['WENZEL ILV'],'name_threshold'=>82,'score_threshold'=>80];
        try {
            $pdo=Database::pdo(); $service=new ShippingnetAddressImportService($pdo); $repo=new ShippingnetAddressRepository($pdo);
            $queue=new ShippingnetAddressQueue($pdo);
            $config=ShippingnetAddressSettings::load($pdo);
            if (\App\Core\DatabaseSchema::tableExists($pdo,'app_tenants')) $tenants=$pdo->query('SELECT id, name FROM app_tenants ORDER BY id')->fetchAll(\PDO::FETCH_KEY_PAIR);
            $category=ShippingnetAddressResultService::category((string)($_POST['category'] ?? $_POST['current_category'] ?? $_GET['category'] ?? ''));
            $categoryQuery='&category='.rawurlencode($category);
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                \csrf_check();
                $action=(string)($_POST['action'] ?? (array_key_exists('category',$_POST) ? 'page' : ''));
                if ($action === 'settings') {
                    ShippingnetAddressSettings::save($pdo,$_POST);
                    $this->redirect('/system/settings/shippingnet-companies?saved=1');
                } elseif ($action === 'acknowledge') {
                    $repo->acknowledge((int)($_POST['mapping_id'] ?? 0));
                    $this->redirect('/system/settings/shippingnet-companies?run='.(int)($_POST['run_id'] ?? 0));
                } elseif ($action === 'resolve') {
                    $runId=(int)($_POST['run_id'] ?? 0);
                    $service->resolve($runId,(int)($_POST['line'] ?? 0),(array)($_POST['choice'] ?? []),\current_user_id());
                    $this->redirect('/system/settings/shippingnet-companies?run='.$runId.'&saved=1'.$categoryQuery.'&page='.max(1,(int)($_POST['page'] ?? 1)));
                } elseif ($action === 'retry') {
                    $queued=$queue->retry((string)($_POST['job_id'] ?? ''));
                    $this->redirect('/system/settings/shippingnet-companies?job='.$queued['id'].$categoryQuery);
                } elseif (in_array($action,['preview','run','page'],true)) {
                    $filename=(string)($_POST['filename'] ?? '');
                    $previous=json_decode((string)($_POST['previous_decisions'] ?? '{}'),true,512,JSON_THROW_ON_ERROR);
                    if (!is_array($previous)) throw new RuntimeException('Ungültige Testauswahl.');
                    $decisions=ShippingnetAddressQueue::decisions(array_replace($previous,(array)($_POST['decision'] ?? [])));
                    $hash=(string)($_POST['sha256'] ?? '');
                    if ($action === 'page') {
                        $id=(string)($_POST['job_id'] ?? '');$parent=$queue->job($id);
                        if ($parent['kind'] !== 'preview' || $parent['status'] !== 'completed') throw new RuntimeException('Vorschau ist nicht verfügbar.');
                        $_SESSION['sn_address_draft'][$id]=$decisions;
                        $this->redirect('/system/settings/shippingnet-companies?job='.$id.$categoryQuery.'&page='.(isset($_POST['category']) ? 1 : max(1,(int)($_POST['page'] ?? 1))));
                    }
                    if ($action === 'run' && !preg_match('/^[a-f0-9]{64}$/D',$hash)) throw new RuntimeException('Zuerst einen Testlauf ansehen.');
                    $queued=$queue->enqueue($action === 'run' ? 'import' : 'preview',$filename,\current_user_id(),$hash,$decisions);
                    $this->redirect('/system/settings/shippingnet-companies?job='.$queued['id'].$categoryQuery);
                } else throw new RuntimeException('Unbekannte Aktion.');
            }
            $page=max(1,(int)($_GET['page'] ?? 1));
            $jobId=(string)($_GET['job'] ?? '');$runId=(int)($_GET['run'] ?? 0);
            if ($jobId !== '') {
                $job=$queue->job($jobId);
                if ($job['status']==='completed') {
                    if ($job['kind']==='preview') {
                        $plan=$queue->previewPage($jobId,$page,$category);
                        $plan['decisions']=$_SESSION['sn_address_draft'][$jobId] ?? $plan['decisions'];
                        foreach ($plan['rows'] as &$row) if (in_array($row['status'],['manual','branch'],true)) {
                            $choice=$plan['decisions'][$row['line']] ?? ['action'=>'','customer_id'=>null,'customer_address_id'=>null];
                            $row=array_replace($row,$choice);
                            if ($row['action'] !== '') $row['message']='Vorbereitete Auswahl. Vor dem Speichern wird sie im Worker erneut geprüft.';
                        }
                        unset($row);
                    } else $runId=(int)$job['run_id'];
                }
            }
            if ($runId) {
                $report=$repo->runPage($runId,$page,$category);$run=$report['run'];$plan=$report['plan'];
            }
            if ($plan) { $visibleRows=(new ShippingnetAddressComparisonService($pdo))->prepare($plan['rows']);$page=$plan['page'];$pages=$plan['pages']; }
            $runs=$repo->runs();$latestRunId=$repo->latestRunId();
            $jobs=$queue->recent();
            $files=$service->files(newestFirst: true);
        } catch (Throwable $e) {
            $reference='SNADDR-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
            if ($e instanceof \PDOException || $e instanceof \Error || $e instanceof \UnexpectedValueException) {
                http_response_code(500);
                $reference=\App\Core\ServerErrorMonitor::capture($e) ?: $reference;
            }
            error_log($reference.' '.get_class($e).': '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
            $error=$e->getMessage().' (Referenz: '.$reference.')';
            $queueAvailable=false;
        }
        return $this->render('shippingnet-addresses/index',compact('error','message','plan','run','runs','files','latestRunId','jobs','job','queueAvailable','visibleRows','page','pages','config','tenants'));
    }
    public function status(): string
    {
        $this->authorize();
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
        try { $status=(new ShippingnetAddressQueue(Database::pdo()))->status((string)($_GET['id'] ?? '')); }
        catch (Throwable $e) { http_response_code(404);$status=['status'=>'unavailable','message'=>$e->getMessage()]; }
        return json_encode($status,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
    public function comparison(): string
    {
        $this->authorize();
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
        try { $data=(new ShippingnetAddressComparisonService(Database::pdo()))->customer((int)($_GET['customer_id'] ?? 0)); }
        catch (RuntimeException $error) { http_response_code(404);$data=['error'=>'Unternehmen nicht verfügbar.']; }
        return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
    public function vies(): string
    {
        $this->authorize();\csrf_check();
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        try {
            $data=(new \App\Services\ShippingnetViesService(Database::pdo()))->check($_POST);
        } catch (RuntimeException $e) {
            http_response_code(422);$data=['ok'=>false,'message'=>'Importzeile konnte nicht geprüft werden. Bitte die Seite neu laden.'];
        }
        return json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
    public function adoptField(): string
    {
        $this->authorize();\csrf_check();
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
        try {
            $result=(new \App\Services\ShippingnetAddressFieldService(Database::pdo()))->apply($_POST,(int)\current_user_id());
            \App\Core\Audit::change('customer',(string)$result['customer_id'],$result['before'],$result['after'],(int)\current_user_id(),'shippingnet.field_adopted',['table_name'=>$result['table'],'record_id'=>$result['record_id'],'field'=>$result['field'],'customer_address_id'=>$result['address_id'],'source_line'=>(int)$_POST['line']]);
            return json_encode(['ok'=>true,'message'=>'Wert gespeichert.','comparison'=>(new ShippingnetAddressComparisonService(Database::pdo()))->customer($result['customer_id'])],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        } catch (\PDOException|\Error $e) {
            http_response_code(500);$reference=\App\Core\ServerErrorMonitor::capture($e);
            return json_encode(['ok'=>false,'message'=>'Übernahme nicht bestätigt. Vergleich neu laden und prüfen. Fehlerreferenz: '.$reference],JSON_THROW_ON_ERROR);
        } catch (RuntimeException $e) {
            http_response_code(409);return json_encode(['ok'=>false,'message'=>$e->getMessage()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        }
    }
    public function search(): string
    {
        $this->authorize();
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        $repo=new ShippingnetAddressRepository(Database::pdo());
        $id=(int)($_GET['customer_id'] ?? 0);
        return json_encode(['results'=>$id ? $repo->addresses($id) : $repo->search(mb_substr((string)($_GET['q'] ?? ''),0,200))],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
    private function authorize(): void
    {
        \require_login();
        if (!\current_user_is_superadmin()) { http_response_code(403); exit('Nur Superadmins und Sysadmins dürfen den Unternehmensabgleich verwalten.'); }
    }
}
