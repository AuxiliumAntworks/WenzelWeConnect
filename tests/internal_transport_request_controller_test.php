<?php
declare(strict_types=1);
require __DIR__.'/support/internal_transport_request_bootstrap.php';
use App\Http\Controller\InternalTransportRequestController as Controller;
$pdo=internalRequestFixture();$_SESSION=[];$_GET=[];$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
$router=require __DIR__.'/../app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach ([['GET','/system/transport-requests/create','create'],['POST','/system/transport-requests/create','create'],['GET','/system/transport-requests/customers','customers']] as [$method,$path,$action]) {
    internalCheck(($routes[$method][$path]['handler']??null)===[Controller::class,$action],'New route uses named controller');
    internalCheck(($routes[$method][$path]['access']??null)===['customers.view','customers.edit','offers.mail'],'New route declares all access requirements');
}
$mode=$argv[1]??'default';
if (in_array($mode,['create','duplicate'],true)) {
    $_SERVER['REQUEST_METHOD']='POST';$_POST=internalRequestInput()+['_csrf'=>'fixture','form_token'=>'fixture-token'];
    $_SESSION['internal_request_forms']=['fixture-token'=>null];
    if ($mode==='duplicate') { $_SESSION['internal_request_forms']['fixture-token']=['lead_id'=>99,'request_id'=>99,'token'=>'already-saved','mail_sent'=>true]; }
    register_shutdown_function(static function() use($pdo,$mode): void {
        internalCheck((int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn()===($mode==='create'?1:0),'Successful submit once; replay never inserts');
        internalCheck(is_array($_SESSION['internal_request_forms']['fixture-token']),'Result retained for redirect');
        echo "internal request submit test passed ($mode)\n";
    });
    (new Controller())->create();
    throw new RuntimeException('Expected redirect');
}
foreach (['customers.view','customers.edit','offers.mail'] as $denied) {
    App\Auth\Auth::$allowed=array_values(array_diff(['customers.view','customers.edit','offers.mail'],[$denied]));
    foreach (['create','customers'] as $action) { try { (new Controller())->$action();throw new RuntimeException('Missing permission check'); } catch(RuntimeException $error) { internalCheck($error->getCode()===403,'Permission enforced'); } }
}
App\Auth\Auth::$allowed=['customers.view','customers.edit','offers.mail'];
$html=(new Controller())->create();internalCheck(str_contains($html,'Interner Empfänger') && str_contains($html,'form_token') && str_contains($html,'name="_csrf"'),'Internal form rendered');
$_GET=['id'=>1];$json=json_decode((new Controller())->customers(),true);internalCheck($json['data']['contacts'][0]['id']===11,'Customer endpoint returns only its contacts');
$_GET=['q'=>'Muster'];$json=json_decode((new Controller())->customers(),true);internalCheck(count($json['data'])===1,'Customer search works');
$_SERVER['REQUEST_METHOD']='POST';$_POST=internalRequestInput();
try { (new Controller())->create();throw new RuntimeException('Missing CSRF check'); } catch(RuntimeException $error) { internalCheck($error->getCode()===419,'CSRF enforced'); }
$_POST['_csrf']='fixture';$_POST['form_token']='invalid';$html=(new Controller())->create();internalCheck(http_response_code()===422 && str_contains($html,'abgelaufen'),'Expired form retains input with error');
$token=array_key_last($_SESSION['internal_request_forms']);$_POST['form_token']=$token;$_POST['recipient_id']='999';$html=(new Controller())->create();internalCheck(http_response_code()===422 && str_contains($html,'role="alert"') && str_contains($html,'Gleisdorf'),'Validation retains input');
internalCheck((int)$pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn()===0,'Rejected forms create nothing');
echo "internal transport request controller tests passed\n";
