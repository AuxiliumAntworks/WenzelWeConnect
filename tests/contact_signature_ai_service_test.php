<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\ContactSignatureAiService as Service;

function signatureCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function signatureFails(callable $call, int $code): void {
    try { $call(); } catch (InvalidArgumentException|RuntimeException $e) {
        signatureCheck($e->getCode() === $code, 'Unexpected failure: '.$e->getMessage()); return;
    }
    throw new RuntimeException('Expected failure');
}
$_ENV['CONTACT_SIGNATURE_AI_ENABLED'] = '0';
$_ENV['CONTACT_SIGNATURE_OPENAI_API_KEY'] = 'synthetic-test-key';
$calls = 0;
$fields = array_fill_keys(Service::FIELDS, '');
$fields = array_replace($fields, ['first_name'=>'Anna', 'last_name'=>'Muster', 'email'=>'anna@example.test', 'phone'=>'+43 1 123456']);
$reply = static fn(array $data): array => ['status'=>'completed', 'output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($data)]]]]];
$service = new Service(static function(array $payload, string $key) use (&$calls, $fields, $reply): array {
    $calls++;
    signatureCheck($key === 'synthetic-test-key', 'Server key missing');
    signatureCheck($payload['store'] === false, 'Response storage enabled');
    signatureCheck($payload['model'] === 'gpt-4.1-mini', 'Model setting not used');
    signatureCheck(count($payload['input']) === 1 && $payload['input'][0]['content'] === 'Anna Muster anna@example.test', 'Unexpected context sent');
    signatureCheck($payload['text']['format']['strict'] === true && $payload['text']['format']['schema']['additionalProperties'] === false, 'Strict schema missing');
    signatureCheck(!isset($payload['tools']), 'Extraction must not have tools');
    signatureCheck(str_contains($payload['instructions'], 'Anna = frau, Thomas = herr'), 'Automatic name-based salutation missing');
    signatureCheck(str_contains($payload['instructions'], 'ausdrücklich genannte Anrede hat Vorrang'), 'Explicit salutation must take precedence');
    signatureCheck(str_contains($payload['instructions'], 'Alex oder Sascha') && str_contains($payload['instructions'], 'bleibt die Anrede leer'), 'Ambiguous names must remain unresolved');
    signatureCheck(str_contains($payload['instructions'], 'Divers nur bei ausdrücklicher Angabe'), 'Unknown salutation must not become divers');
    return $reply($fields);
});
signatureFails(fn()=>$service->extract('Anna Muster anna@example.test'), 503);
signatureCheck($calls === 0, 'Disabled feature contacted API');
$_ENV['CONTACT_SIGNATURE_AI_ENABLED'] = '1';
$_ENV['CONTACT_SIGNATURE_OPENAI_MODEL'] = 'gpt-4.1-mini';
foreach (['', str_repeat('ä', 12001), "\xFF"] as $input) { signatureFails(fn()=>$service->extract($input), 0); }
signatureCheck($calls === 0, 'Invalid input contacted API');
signatureCheck($service->extract('Anna Muster anna@example.test') === $fields, 'Extraction mismatch');
signatureCheck($calls === 1, 'Unexpected retries');
foreach ([['status'=>'incomplete'], ['status'=>'completed','output'=>[]], $reply(['email'=>'bad']), $reply($fields+['customer_id'=>'99']), $reply(array_replace($fields,['phone'=>[]])), $reply(array_replace($fields,['first_name'=>str_repeat('x',256)]))] as $bad) {
    signatureFails(fn()=>(new Service(static fn()=>$bad))->extract('Text'), 502);
}
$refusal = ['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'refusal','refusal'=>'sensitive upstream body']]]]];
signatureFails(fn()=>(new Service(static fn()=>$refusal))->extract('Text'), 422);
$invalid = array_replace($fields, ['email'=>'not-an-email', 'salutation'=>'guess', 'title'=>" Dr.\n "]);
$clean = (new Service(static fn()=>$reply($invalid)))->extract('Text');
signatureCheck($clean['email'] === '' && $clean['salutation'] === '' && $clean['title'] === 'Dr.', 'Field validation failed');
signatureCheck((new Service(static fn()=>$reply(array_fill_keys(Service::FIELDS,''))))->extract('No contact') === array_fill_keys(Service::FIELDS,''), 'Unknown fields must remain empty');
foreach ([
    '+43(0)3882-2552-0' => '+43 3882 2552-0',
    '0043 (0) 3882 / 2552 - 0' => '+43 3882 2552-0',
    '+43-3882-2552-0' => '+43 3882 2552-0',
    '+43 (3882) 2552-0' => '+43 3882 2552-0',
    '+43 3882 2552-0' => '+43 3882 2552-0',
    '+43(0)660/1234567' => '+43 660 1234567',
    '+49(0)30-12345-67' => '+49 30 12345-67',
    '+41 (0)44 123 45 67' => '+41 44 123 45 67',
    '+39 06 123456-0' => '+39 06 123456-0',
    '+1 (212) 555-0100' => '+1 212 555-0100',
    '+4338822552-0' => '+43 38822552-0',
    '03882-2552-0' => '03882 2552-0',
    '03882 2552-0' => '03882 2552-0',
    '' => '',
] as $original => $expected) {
    $phoneFields = array_replace($fields, ['phone'=>$original, 'mobile'=>$original]);
    $result = (new Service(static fn()=>$reply($phoneFields)))->extract('Synthetic signature');
    signatureCheck($result['phone'] === $expected && $result['mobile'] === $expected, 'Phone formatting failed: '.$original);
    $again = (new Service(static fn()=>$reply($result)))->extract('Synthetic signature');
    signatureCheck($again === $result, 'Phone formatting must be idempotent: '.$original);
}
foreach (['frau','herr','divers',''] as $salutation) {
    $result = (new Service(static fn()=>$reply(array_replace($fields,['salutation'=>$salutation]))))->extract('Synthetic signature');
    signatureCheck($result['salutation'] === $salutation, 'Recognized salutation lost');
}
echo "Contact signature AI service tests passed.\n";
