<?php
require __DIR__.'/improvement_creation_bootstrap.php';
$root=(string)getenv('WE_CONNECT_TEST_ROOT');
if ($root==='' || !is_dir($root)) { throw new RuntimeException('Test root missing'); }
$pdo=new ImprovementCreationTestPdo('sqlite:'.$root.'/test.sqlite');improvementCreationSchema($pdo);
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$files=new App\Services\ImprovementSuggestionScreenshotService($root);
$creation=new App\Services\ImprovementSuggestionCreateService($files,static function():array {
    if (($_GET['mode'] ?? '')==='mailfail') { throw new RuntimeException('controlled mail failure'); }
    return ['sent'=>true];
},static fn()=>null);
$controller=new App\Http\Controller\ImprovementSuggestionController($creation,$files);
switch(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)) {
    case '/health': echo 'ready';break;
    case '/system/improvement-suggestions/create': $controller->create();break;
    case '/system/settings/improvement-suggestions/screenshot': $controller->screenshot();break;
    default: http_response_code(404);
}
