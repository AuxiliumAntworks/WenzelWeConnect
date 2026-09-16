<?php
declare(strict_types=1);

namespace App\Services {
    // Exercise the real request construction/response processing without
    // consuming a public Overpass slot or relying on a reachable server.
    function curl_init(string $url): object { $GLOBALS['requestCount']++; return (object)['url'=>$url]; }
    function curl_setopt_array(object $handle, array $options): bool { $GLOBALS['requestOptions']=$options; return true; }
    function curl_exec(object $handle): bool {
        $write=$GLOBALS['requestOptions'][CURLOPT_WRITEFUNCTION];
        $body=json_encode($GLOBALS['responseBody']);
        return $write($handle,$body) === strlen($body);
    }
    function curl_getinfo(object $handle, int $key): int { return $GLOBALS['responseStatus']; }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
require_once __DIR__.'/support/settings_reader_stub.php';
    function offer_setting_value(string $key, mixed $default=null): mixed { return $default; }
    function check(bool $ok,string $message): void { if (!$ok) { throw new RuntimeException($message); } }
    $GLOBALS['requestCount']=0;
    $GLOBALS['responseStatus']=200;
    $element=['type'=>'way','id'=>123,'nodes'=>[1,2],'geometry'=>[['lat'=>51.5,'lon'=>19],['lat'=>51.51,'lon'=>19.01]]];
    $GLOBALS['responseBody']=['elements'=>[$element]];
    $result=App\Services\IntermodalMapService::pdfRailOverpassFetch([[51,18],[52,18],[52,19]],true,4500,[[51.5792461,19.0074081],[52.3707231,16.9818773]]);
    check($result === [$element], 'Successful bounded request returns the actual source geometry');
    parse_str($GLOBALS['requestOptions'][CURLOPT_POSTFIELDS],$post);
    check(str_contains($post['data'],'[maxsize:67108864]'), 'Request declares 64 MiB instead of the large default resource reservation');
    check(str_contains($post['data'],'[timeout:5]') && $GLOBALS['requestOptions'][CURLOPT_TIMEOUT_MS] === 4500, 'Remote declaration and actual HTTP deadline remain bounded');
    check(str_contains($post['data'],'(around:3000,52.370723,16.981877)'), 'The latest terminal coordinates are sent for rail access');
    $GLOBALS['responseBody']=['elements'=>[$element],'remark'=>'runtime error: Query ran out of memory'];
    App\Services\IntermodalMapService::$overpassUnreachable=false;
    check(App\Services\IntermodalMapService::pdfRailOverpassFetch([[51,18],[52,18],[52,19]],true) === [], 'Partial HTTP 200 result is discarded after server resource exhaustion');
    check(App\Services\IntermodalMapService::$overpassUnreachable, 'Interrupted source query is reported as provider failure');
    $GLOBALS['responseStatus']=504;
    $GLOBALS['responseBody']=[];
    check(App\Services\IntermodalMapService::pdfRailOverpassFetch([[51,18],[52,18],[52,19]],true) === [], 'HTTP resource rejection does not return a route');
    check($GLOBALS['requestCount'] === 3, 'Each invocation makes only one HTTP attempt');
    echo "intermodal Overpass request tests passed\n";
}
