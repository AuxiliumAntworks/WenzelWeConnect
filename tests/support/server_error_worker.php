<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/app/Core/ServerErrorMonitor.php';
$_ENV['SYSTEM_ERROR_REPORT_DIR']=$argv[2] ?? getenv('SYSTEM_ERROR_REPORT_DIR');
$_SERVER['REQUEST_URI']='/system/settings/shippingnet-companies?id=7&token=hidden-value';
$_SERVER['REQUEST_METHOD']='GET';
ini_set('display_errors','0');
function wenzel_render_static_500_page(): void {
    readfile(dirname(__DIR__,2).'/_error/500.html');
}
App\Core\ServerErrorMonitor::register(dirname(__DIR__,2));
App\Core\ServerErrorMonitor::setNotifier(static function():void {
    $directory=App\Core\ServerErrorMonitor::directory();
    file_put_contents($directory.'/dispatch.txt', 'attempt', FILE_APPEND);
    if (getenv('TEST_ERROR_NOTIFIER_FAIL')==='1') { throw new RuntimeException('Delivery unavailable'); }
});
switch ($argv[1] ?? $_GET['mode'] ?? 'normal') {
    case 'exception': throw new TypeError('Failure with token=hidden-value');
    case 'fatal': trigger_error('Fatal fixture',E_USER_ERROR); break;
    case 'unavailable': http_response_code(503); echo 'Unavailable'; break;
    case 'gateway': http_response_code(502); echo 'Bad gateway'; break;
    case 'handled': http_response_code(500); echo 'Generic error'; break;
    default: http_response_code(200); echo 'OK';
}
