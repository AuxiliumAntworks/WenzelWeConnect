<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\{CurlGraphHttpTransport, GraphClient};

$server = proc_open(['python3', __DIR__.'/support/graph_throttling_http_server.py'],
    [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes);
if (!is_resource($server)) throw new RuntimeException('Local HTTP fixture failed to start');
try {
    stream_set_timeout($pipes[1], 5);
    $port = (int)trim((string)fgets($pipes[1]));
    mailCheck($port > 0, 'Local server port available');
    $base = 'http://127.0.0.1:'.$port.'/echo/messages/id';
    GraphClient::usingTransport(new CurlGraphHttpTransport(), function () use ($base): void {
        foreach (['createReply', 'createReplyAll', 'createForward', 'send'] as $action) {
            $response = GraphClient::request('POST', $base.'/'.$action, 'fixture-token');
            mailSame('POST', $response['method'], $action.' method retained');
            mailSame('0', $response['length'], $action.' declares empty request length');
            mailSame('', $response['body'], $action.' has no payload');
            mailSame(null, $response['transfer_encoding'], $action.' needs no chunked encoding');
        }
        $payload = ['subject'=>'Grüße Österreich'];
        foreach (['POST', 'PATCH'] as $method) {
            $response = GraphClient::request($method, $base, 'fixture-token', $payload);
            mailSame($method, $response['method'], 'JSON method retained');
            mailSame($payload, json_decode($response['body'], true), 'Unicode JSON preserved');
            mailSame((string)strlen($response['body']), $response['length'], 'JSON length counts bytes');
            mailSame('application/json', $response['content_type'], 'JSON content type retained');
        }
        $response = GraphClient::request('POST', $base.'/send', 'fixture-token');
        mailSame('0', $response['length'], 'Reused handle clears previous JSON body');
        mailSame('', $response['body'], 'No previous payload sent');
        foreach (['GET', 'DELETE'] as $method) {
            $response = GraphClient::request($method, $base, 'fixture-token');
            mailSame($method, $response['method'], 'Reused handle retains '.$method);
            mailSame(null, $response['length'], $method.' remains bodyless');
            mailSame('', $response['body'], $method.' carries no previous body');
        }
    });
    echo "Graph empty POST HTTP regression passed\n";
} finally {
    proc_terminate($server);
    foreach ($pipes as $pipe) fclose($pipe);
    proc_close($server);
}
