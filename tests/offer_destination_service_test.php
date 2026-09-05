<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferDestinationService as Destination;

$assert = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$_POST = ['pickup_name'=>'Ambient request'];
$ambient = $_POST;
$post = ['pickup_name'=>'  Werk <Nord> ', 'pickup_zip'=>' 01234 ', 'pickup_city'=>' Graz ', 'pickup_country'=>' de ', 'pickup_unrelated'=>'ignored', 'delivery_name'=>'Ziel'];
$pickup = Destination::fromPost($post, 'pickup', 'pickup');
$assert($pickup['name'] === 'Werk <Nord>' && $pickup['zip'] === '01234' && $pickup['country'] === 'de', 'Explicit fields, leading zero or saved country spelling changed.');
$assert($pickup['label'] === 'Abholadresse' && !isset($pickup['unrelated']), 'Default label or allowed fields changed.');
$assert($_POST === $ambient && Destination::fromPost([], 'pickup', 'pickup')['name'] === '', 'Destination parsing read or mutated ambient request data.');
$assert(Destination::fromPost(['default_delivery_name'=>'Standardziel'], 'default_delivery', 'delivery')['name'] === 'Standardziel', 'Default-block form prefix is not supported.');
$blank = Destination::fromPost(['delivery_country'=>'', 'delivery_label'=>''], 'delivery', 'delivery');
$assert($blank['country'] === '' && $blank['label'] === '', 'Posted blanks must stay blank until stored data is normalized.');
$normalized = Destination::normalize(['destinations'=>['pickup'=>$pickup, 'delivery'=>$blank]]);
$assert($normalized['delivery']['country'] === 'AT' && $normalized['delivery']['label'] === 'Lieferadresse', 'Historical empty country/label defaults changed.');
$assert(Destination::normalizeRow(null, 'pickup') === Destination::emptyRow('pickup'), 'Invalid address no longer uses a complete empty row.');
$assert(Destination::normalize(['destinations'=>'invalid']) === Destination::normalize([]), 'Malformed legacy container no longer falls back to two addresses.');
$assert(Destination::normalize(json_decode(json_encode(['destinations'=>$normalized]), true)) === $normalized, 'Offer JSON round-trip lost address data.');
$assert(Destination::recipientCountryFromData(['destinations'=>['delivery'=>['country'=>' ch ']]]) === 'CH', 'Recipient filter country is not normalized.');
$assert(Destination::recipientCountryFromData(['destinations'=>['pickup'=>['country'=>'DE']]]) === 'AT', 'Legacy default delivery country changed to pickup country.');
echo "offer destination service test passed\n";
