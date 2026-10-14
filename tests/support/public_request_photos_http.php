<?php
declare(strict_types=1);
if (getenv('WC_PHOTO_TEST_ISOLATED_ROOT') !== realpath(__DIR__.'/../..') || !is_file(__DIR__.'/../../.photo-test-isolated')) {
    http_response_code(500); exit('Isolated test copy required');
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/upload') {
    $asset = realpath(__DIR__.'/../../public'.$path);
    $public = realpath(__DIR__.'/../../public');
    if ($asset && is_file($asset) && str_starts_with($asset, $public.'/')) {
        header('Content-Type: '.($path==='/asset/portal-logo'?'image/svg+xml':(str_ends_with($asset,'.js')?'application/javascript':(str_ends_with($asset,'.css')?'text/css':'application/octet-stream'))));
        readfile($asset); return;
    }
    require __DIR__.'/public_request_photos_page.php'; return;
}
require __DIR__.'/internal_transport_request_bootstrap.php';
use App\Services\{PublicRequestDriverPhotoService as Photos, PublicRequestRepository as Repository};
$pdo = internalRequestFixture();
App\Services\LeadSchemaService::ensureDocuments($pdo);
$pdo->exec("INSERT INTO offer_settings VALUES ('public_request_default_user_id','1')");
$pdo->exec('CREATE TABLE lead_statuses (id INTEGER PRIMARY KEY, code TEXT, name TEXT, is_active INTEGER, sort_order INTEGER)');
if (isset($_GET['fail'])) $pdo->exec("CREATE TRIGGER fail_photo BEFORE INSERT ON lead_documents WHEN NEW.original_name LIKE '%fail%' BEGIN SELECT RAISE(ABORT,'synthetic storage failure'); END");
$created = null;
try {
    $photos = Photos::fromUploads($_FILES['driver_photos'] ?? []);
    $data = ['request_kind'=>'request','company_name'=>'Synthetischer Fototest','contact_name'=>'Test','email'=>'test@example.test','phone'=>'+43 123 456','service_type'=>'general_cargo','pickup_zip'=>'8010','pickup_city'=>'Graz','pickup_country'=>'AT','delivery_zip'=>'20095','delivery_city'=>'Hamburg','delivery_country'=>'DE','package_type'=>'euro_pallet','goods_return'=>($_POST['goods_return'] ?? '') === '1' ? 1 : 0,'driver_photo_names'=>array_column($photos,'name')];
    $created = Repository::create($pdo,$data,'request','Anfrage',1,11,null,driverPhotos:$photos);
    $request = Repository::detail($pdo,$created['lead_id']);
    $documents = $pdo->query('SELECT * FROM lead_documents')->fetchAll();
    $served = [];
    foreach ($documents as $document) {
        $full = App\Services\LeadDocumentStorageService::absolutePath($document);
        $bytes = (string)file_get_contents($full);
        $served[] = ['name'=>$document['original_name'],'mime'=>$document['mime_type'],'size'=>strlen($bytes),'width'=>getimagesize($full)[0],'safe'=>!str_contains($bytes,'PAYLOAD')];
    }
    $result = ['ok'=>true,'goods_return'=>(int)$request['goods_return'],'documents'=>$served,'description'=>$pdo->query('SELECT description FROM leads')->fetchColumn()];
} catch (Throwable $error) {
    $result = ['ok'=>false,'error'=>$error->getMessage(),'requests'=>(int)$pdo->query('SELECT COUNT(*) FROM public_lead_requests')->fetchColumn(),'documents'=>(int)$pdo->query('SELECT COUNT(*) FROM lead_documents')->fetchColumn()];
}
// Only isolated test root; no live config or mail transport is loaded.
$root = App\Services\LeadDocumentStorageService::root();
$paths = glob($root.'/1/*') ?: [];
$result['remaining_files'] = count($paths);
Photos::remove($paths);
if (is_dir($root.'/1')) rmdir($root.'/1');
header('Content-Type: application/json');
echo json_encode($result, JSON_THROW_ON_ERROR);
