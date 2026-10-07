<?php
declare(strict_types=1);
namespace App\Services {
    // Intercept the actual client transport: these tests cannot open a network connection.
    function curl_init(string $url):object { $GLOBALS['sms_test_url']=$url;return new \stdClass(); }
    function curl_setopt_array(object $handle,array $options):bool { $GLOBALS['sms_test_options']=$options;return true; }
    function curl_exec(object $handle):bool {
        ($GLOBALS['sms_test_options'][CURLOPT_WRITEFUNCTION])($handle,'{"statusCode":2000,"transferId":"synthetic"}');return true;
    }
    function curl_getinfo(object $handle,int $option):int { return 200; }
}
namespace {
    require dirname(__DIR__).'/app/Services/LinkMobilitySmsClient.php';
    use App\Services\LinkMobilitySmsClient;
    function verify(bool $condition,string $message):void { if(!$condition)throw new RuntimeException($message); }
    $base=['endpoint'=>'https://api.linkmobility.eu','sender'=>'','sender_type'=>'alphanumeric','max_segments'=>3,'test_mode'=>1];
    foreach(['','   ','WeConnect','+436640000001'] as $sender){
        $settings=array_replace($base,['sender'=>$sender,'sender_type'=>str_starts_with($sender,'+')?'international':'alphanumeric']);
        $result=(new LinkMobilitySmsClient())->send($settings,'SYNTHETIC-TOKEN','+43 664 0000001','Synthetic message','synthetic-request');
        $options=$GLOBALS['sms_test_options'];$body=json_decode($options[CURLOPT_POSTFIELDS],true,512,JSON_THROW_ON_ERROR);
        verify($result['status']==='simulated','Response handling changed');
        verify($GLOBALS['sms_test_url']===$base['endpoint'].'/rest/smsmessaging/text','Endpoint changed');
        verify($body['recipientAddressList']===['436640000001']&&$body['messageContent']==='Synthetic message'&&$body['clientMessageId']==='synthetic-request','Message fields changed');
        verify($body['test']===true&&$body['maxSmsPerMessage']===3&&$body['sendAsFlashSms']===false,'Send mode changed');
        if(trim($sender)==='')verify(!array_key_exists('senderAddress',$body)&&!array_key_exists('senderAddressType',$body),'Dynamic sender must omit both optional parameters');
        else verify($body['senderAddress']===$sender&&$body['senderAddressType']===$settings['sender_type'],'Explicit sender changed');
        verify($options[CURLOPT_SSL_VERIFYPEER]===true&&$options[CURLOPT_SSL_VERIFYHOST]===2&&$options[CURLOPT_FOLLOWLOCATION]===false,'Transport protections changed');
    }
    echo "SMS sender payload: dynamic parameters omitted, explicit senders preserved; intercepted cURL, no network.\n";
}
