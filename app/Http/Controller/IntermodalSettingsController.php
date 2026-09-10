<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Core\Audit;
use App\Services\IntermodalConnectionService;
use DomainException;

final class IntermodalSettingsController extends AbstractController
{
    public function template(): void
    {
        \require_login(); Auth::requirePermission('offers.templates');
        $template=IntermodalConnectionService::templates()[(string)($_GET['key'] ?? '')] ?? null;
        header('Content-Type: application/json; charset=utf-8');
        if (!$template) { http_response_code(404); echo '{"error":"Vorlage fehlt"}'; return; }
        echo json_encode(['coords'=>$template['path']], JSON_THROW_ON_ERROR);
    }

    public function proposal(): void
    {
        \require_login(); Auth::requirePermission('offers.templates');
        header('Content-Type: application/json; charset=utf-8');
        try {
            $coords=(new IntermodalConnectionService())->proposal(Database::pdo(),(int)($_GET['from'] ?? 0),(int)($_GET['to'] ?? 0));
            echo json_encode(['coords'=>$coords],JSON_THROW_ON_ERROR);
        } catch (DomainException $error) {
            http_response_code(422); echo json_encode(['error'=>$error->getMessage()],JSON_UNESCAPED_UNICODE);
        }
    }

    public function index(): void
    {
        \require_login(); Auth::requirePermission('offers.templates'); \require_offers_ready();
        $pdo=Database::pdo(); $service=new IntermodalConnectionService();
        if (!$service->ready($pdo)) {
            echo $this->render('settings/migration-required',['title'=>'Intermodal-Verbindungen einrichten','subtitle'=>'Die Streckenverwaltung benötigt ein Datenbankupdate.','migration'=>'314_intermodal_fixed_connections.sql']); return;
        }
        $error=''; $post=[];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST') {
            \csrf_check(); $post=$_POST;
            try {
                if (($post['action'] ?? '')==='segment') {
                    $upload='';$file=$_FILES['geometry_file'] ?? null;
                    if ($file && (int)$file['error'] !== UPLOAD_ERR_NO_FILE) {
                        if ((int)$file['error'] !== UPLOAD_ERR_OK || (int)$file['size']>5_000_000 || !is_uploaded_file($file['tmp_name'])) { throw new DomainException('Die GeoJSON-Datei konnte nicht hochgeladen werden (maximal 5 MB).'); }
                        $upload=(string)file_get_contents($file['tmp_name']);
                    }
                    $id=$service->saveSegment($pdo,$post,$upload,(int)\current_user_id());$kind='segment';
                } elseif (($post['action'] ?? '')==='connection') {
                    $id=$service->saveConnection($pdo,$post,(int)\current_user_id());$kind='connection';
                } else { throw new DomainException('Unbekannte Aktion.'); }
                Audit::log('intermodal.'.$kind.'.saved',\current_user_id(),'intermodal_'.$kind,(string)$id);
                $this->redirect('/admin/settings/intermodal?'.$kind.'='.$id.'&saved=1#'.$kind.'-editor');
            } catch (DomainException $exception) { $error=$exception->getMessage();http_response_code(422); }
        }
        $segments=$service->segments($pdo);$connections=$service->connections($pdo);$terminals=$service->terminals($pdo);
        $segment=null;$connection=null;
        foreach ($segments as $row) { if ((int)$row['id']===(int)($_GET['segment'] ?? 0)) { $segment=$row; } }
        foreach ($connections as $row) { if ((int)$row['id']===(int)($_GET['connection'] ?? 0)) { $connection=$row; } }
        if ($error!=='') {
            if (($post['action'] ?? '')==='segment') { $segment=$post+['is_active'=>0,'is_verified'=>0]; }
            else { $connection=$post+['is_active'=>0];$connection['segment_ids_json']=json_encode($post['segment_ids'] ?? []); }
        }
        $templates=IntermodalConnectionService::templates();
        $availableConnectionIds=array_column($service->options($pdo),'id');
        echo $this->render('settings/intermodal',get_defined_vars());
    }
}
