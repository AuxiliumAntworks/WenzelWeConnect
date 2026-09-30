<?php
declare(strict_types=1);

function priceRequestSummaryData(string $scenario = 'standard'): array
{
    $pdo = new PDO('sqlite::memory:');
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $sender = ['name'=>'Muster Fliesen GmbH', 'street'=>'Grazer Straße 54a', 'country'=>'AT', 'zip'=>'8605', 'city'=>'Kapfenberg'];
    if ($scenario === 'long') $sender['name'] = str_repeat('LangerFirmenname', 25);
    $payload = ['type'=>'piecegut', 'relations'=>[['sender_stops'=>[$sender], 'recipient_stops'=>[['country'=>'AT']]]]];
    if ($scenario === 'multiple') $payload['relations'][] = ['sender_stops'=>[$sender], 'recipient_stops'=>[['country'=>'DE', 'zip'=>'80331', 'city'=>'München']]];
    if ($scenario === 'empty') $payload = ['type'=>'piecegut'];
    $title = App\Services\SpotPriceRequestService::titleFromPayload($payload);
    if ($scenario === 'custom') $title = 'Sonderauftrag <Palette> & Terminfixierung';
    $r = ['id'=>16, 'request_type'=>'piecegut', 'status_code'=>'in_progress', 'title'=>$title];
    $id = 16;
    $typeLabel = 'Stückgut';
    $statusLabel = 'In Bearbeitung';
    $routeLabel = App\Services\SpotPriceRequestService::routeLabel($payload);
    $responseCounts = ['answered'=>0, 'rejected'=>0, 'pending'=>1];
    $priceLabel = '0 Preisantworten';
    return compact('r', 'payload', 'id', 'typeLabel', 'statusLabel', 'routeLabel', 'responseCounts', 'priceLabel');
}
