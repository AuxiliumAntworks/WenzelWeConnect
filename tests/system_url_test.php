<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Http\SystemUrl;
use App\Http\Router;
function systemCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
foreach ([
    '/admin'=>'/system',
    '/admin/offers/?scope=mine'=>'/system/offers/?scope=mine',
    '/admin/offers/show/index.php?id=17&tenant=2'=>'/system/offers/show/?id=17&tenant=2',
    '/system/login/index.php'=>'/system/login/',
    '/admin?next=/admin/index.php&value=%2B%26'=>'/system?next=/admin/index.php&value=%2B%26',
    '/admin/login/microsoft/callback?code=a%2Fb&state=x%2By'=>'/system/login/microsoft/callback?code=a%2Fb&state=x%2By',
    '/assets/admin/company-picker.js'=>'/assets/admin/company-picker.js',
    '/administrator'=>'/administrator', '//example.test/admin'=>'//example.test/admin',
    '/angebot/abc'=>'/angebot/abc', '/admin\\evil'=>'/admin\\evil',
] as $uri=>$expected) systemCheck(SystemUrl::canonical($uri)===$expected, 'Canonical URL: '.$uri);
$router=require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach ($routes as $method=>$entries) foreach ($entries as $path=>$route) {
    systemCheck(!preg_match('~^/admin(?:/|$)~',$path),'Old route still registered: '.$path);
    systemCheck(!empty($route['access']),'Missing access: '.$path);
}
foreach (['login','login/password','2fa','device-verify','browser-test-access'] as $path) foreach (['GET','POST'] as $method) {
    $route=$routes[$method]['/system/'.$path]??[];
    systemCheck(($route['access']??null)===Router::PUBLIC && ($route['handler'][0]??null)===App\Http\Controller\DirectAuthenticationController::class,'Authentication adapter: '.$method.' '.$path);
    systemCheck(!App\Security\Csrf::valid([],[],['REQUEST_METHOD'=>'POST','REQUEST_URI'=>'/system/'.$path]),'Authentication must require CSRF: '.$path);
}
$guard=new ReflectionMethod(App\Auth\Auth::class,'safeIntendedUrl');
systemCheck($guard->invoke(null,'/admin/offers?scope=mine')==='/system/offers?scope=mine','Saved legacy intended URL');
systemCheck($guard->invoke(null,'/admin/login/')===null,'Do not return to authentication');
systemCheck($guard->invoke(null,'https://external.test/admin/offers')===null,'External intended URL rejected');
$image=App\Services\TenderNoteService::noteSanitizeHtml('<img src="/admin/tenders/note-image?id=17">',[17]);
systemCheck(str_contains($image,'src="/system/tenders/note-image?id=17"'),'Stored note image keeps allowed attachment');
systemCheck(App\Services\TenderNoteService::noteSanitizeHtml('<img src="/admin/tenders/note-image?id=18">',[17])==='','Legacy image still needs authorization');
echo "System URL canonicalization, routes and authentication guards passed\n";
