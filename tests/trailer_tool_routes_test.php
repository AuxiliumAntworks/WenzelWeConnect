<?php
declare(strict_types=1);
require __DIR__.'/support/trailer_tool_bootstrap.php';

use App\Auth\Auth;
use App\Core\Database;
use App\Services\TransportVehicleService;

$check=static function(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } };
Database::$connection=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
trailer_test_schema(Database::$connection);
$vehicle=['id'=>0,'name'=>'Test <script>alert(1)</script>','vehicle_type'=>'trailer','length_cm'=>1360,'width_cm'=>248,'height_cm'=>270,'payload_kg'=>24000,'rear_height_cm'=>260,'rear_width_cm'=>245,'side_height_cm'=>265,'side_width_cm'=>1300,'notes'=>'<script>alert(2)</script>','is_active'=>'1'];
(new TransportVehicleService(Database::$connection))->save($vehicle);
$_SESSION=['_csrf'=>'test-token'];
$router=require dirname(__DIR__).'/app/Http/routes.php';
$dispatch=static function(string $method,string $path,array $post=[]) use($router): string {
    $_SERVER['REQUEST_METHOD']=$method; $_POST=$post; $_GET=[];
    ob_start();
    try { $router->dispatch($method,$path); return (string)ob_get_clean(); }
    catch(Throwable $e) { ob_end_clean(); throw $e; }
};
foreach (['/system/tools/trailer-loading','/system/tools/transport-vehicles'] as $path) {
    foreach (['GET','POST'] as $method) {
        Auth::$loggedIn=false;
        try { $dispatch($method,$path); throw new RuntimeException('Unauthenticated access allowed.'); } catch(RuntimeException $e) { $check($e->getMessage()==='login-required','Login must run first.'); }
        Auth::$loggedIn=true; Auth::$manage=false;
        if (str_ends_with($path,'transport-vehicles')) {
            try { $dispatch($method,$path); throw new RuntimeException('Unauthorized management allowed.'); } catch(RuntimeException $e) { $check($e->getMessage()==='permission-required','Permission must run before controller.'); }
        }
    }
}
$html=$dispatch('GET','/system/tools/trailer-loading');
$check(str_contains($html,'Ladungspositionen') && !str_contains($html,'>Transportverwaltung</a>'),'Calculator available without management link.');
Auth::$manage=true;
$html=$dispatch('GET','/system/tools/transport-vehicles');
$check(str_contains($html,'Test &lt;script&gt;') && !str_contains($html,'<script>alert(1)</script>'),'Stored vehicle name must be escaped.');
foreach (['/system/tools/trailer-loading','/system/tools/transport-vehicles'] as $path) {
    try { $dispatch('POST',$path); throw new RuntimeException('CSRF accepted.'); } catch(RuntimeException $e) { $check($e->getMessage()==='csrf-rejected','CSRF enforcement.'); }
}
$post=['_csrf'=>'test-token','vehicle'=>$vehicle,'items'=>[['name'=>'<img src=x onerror=alert(1)>','quantity'=>2,'length_cm'=>120,'width_cm'=>80,'height_cm'=>120,'weight_kg'=>500,'support'=>'0','topload_kg'=>0,'rotate'=>'1']]];
$html=$dispatch('POST','/system/tools/trailer-loading',$post);
$check(str_contains($html,'Alle vorgegebenen Einheiten') && str_contains($html,'Ladeplan mit nummerierten Stellplätzen') && !str_contains($html,'<img src=x'),'Real controller, service and rendered result.');
$mixedPost = $post;
$mixedPost['vehicle'] = array_replace($vehicle, ['length_cm'=>120,'width_cm'=>80]);
$mixedPost['items'] = [
    ['name'=>'Base','quantity'=>1,'length_cm'=>120,'width_cm'=>80,'height_cm'=>100,'weight_kg'=>500,'support'=>'1','topload_kg'=>500,'rotate'=>'1'],
    ['name'=>'Upper <script>unsafe</script>','quantity'=>1,'length_cm'=>60,'width_cm'=>40,'height_cm'=>100,'weight_kg'=>200,'support'=>'0','topload_kg'=>0,'rotate'=>'1'],
];
$mixedHtml = $dispatch('POST','/system/tools/trailer-loading',$mixedPost);
$dom = new DOMDocument();
@$dom->loadHTML($mixedHtml);
$xpath = new DOMXPath($dom);
$overviewBands = $xpath->query('//*[@data-plan-layer="overview"]/*[local-name()="rect"]');
$upperFootprints = $xpath->query('//*[@data-plan-layer="1"]/*[local-name()="rect"]');
$check($overviewBands->length === 2 && $overviewBands->item(0)->getAttribute('fill') !== $overviewBands->item(1)->getAttribute('fill'), 'Both mixed stack positions must be visible as distinct bands in the default plan.');
$check($upperFootprints->length === 1 && $upperFootprints->item(0)->getAttribute('width') === '60' && $upperFootprints->item(0)->getAttribute('height') === '40', 'The upper layer must show its actual smaller footprint.');
$check($xpath->query('//select[@data-plan-layer-select]/option')->length === 3, 'Overview and both layers must be selectable.');
$check(str_contains($mixedHtml, 'P1 → P2') && !str_contains($mixedHtml,'<script>unsafe</script>'), 'Stack sequence must be visible and layer labels escaped.');
$check($xpath->query('//*[@data-stack-panel="0"]//*[@data-stack-box]')->length === 2, 'The spatial view must draw both stacked units.');
$check($xpath->query('//*[@data-stack-pick="0" and @role="button" and @tabindex="0"]')->length === 1, 'Floor positions must be selectable by keyboard.');
$check(str_contains($mixedHtml, 'Höhenbereich 100,00–200,00 cm') && str_contains($mixedHtml, '200,00 cm Gesamthöhe'), 'Stack details must display cumulative and total heights.');
$layerNames=$xpath->query('//*[@data-stack-panel="0"]//*[contains(concat(" ",normalize-space(@class)," ")," tl-stack-layer ")]//strong');
$check($layerNames->length===2 && $layerNames->item(0)->textContent==='Upper <script>unsafe</script>' && $layerNames->item(1)->textContent==='Base', 'Layer cards must follow physical top-to-bottom order and safely display names.');
$emptyPost=$mixedPost; $emptyPost['vehicle']['payload_kg']=0;
$emptyHtml=$dispatch('POST','/system/tools/trailer-loading',$emptyPost);
$check(!str_contains($emptyHtml,'data-stack-inspector'), 'An empty load must not display a phantom stack.');
$post['vehicle']['height_cm']=[];
$html=$dispatch('POST','/system/tools/trailer-loading',$post);
$check(http_response_code()===422 && str_contains($html,'Innenhöhe') && !str_contains($html,'Ladeplan mit nummerierten Stellplätzen'),'Invalid request preserves form and shows error without result.');
$html=$dispatch('POST','/system/tools/transport-vehicles',['_csrf'=>'test-token','id'=>0,'name'=>'Draft','vehicle_type'=>'trailer']);
$check(http_response_code()===422 && str_contains($html,'value="Draft"'),'Invalid save preserves user input.');
Database::$connection->exec('DROP TABLE transport_vehicles');
$html=$dispatch('GET','/system/tools/transport-vehicles');
$check(http_response_code()===503 && str_contains($html,'308_transport_vehicles.sql'),'Missing migration is actionable and does not create tables at runtime.');
echo "Trailer tool routes: OK (access, CSRF, rendering, validation, missing migration)\n";
