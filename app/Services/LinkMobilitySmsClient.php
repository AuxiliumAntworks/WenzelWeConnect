<?php
declare(strict_types=1);
namespace App\Services;

/** No retries. A timeout/invalid response is uncertain, never evidence of non-delivery. */
final class LinkMobilitySmsClient
{
    public const ENDPOINTS=['https://api.linkmobility.eu','https://api.websms.com'];
    public function send(array $settings,string $token,string $mobile,string $body,string $request):array
    {
        if(!in_array($settings['endpoint'],self::ENDPOINTS,true))throw new \InvalidArgumentException('Ungültiger SMS-Endpunkt.');
        if($token===''||preg_match('/[\x00-\x20\x7f]/',$token))throw new \InvalidArgumentException('Ungültiger SMS-Zugang.');
        $data=[
            'recipientAddressList'=>[str_replace(['+',' '],'',$mobile)],'messageContent'=>$body,
            'clientMessageId'=>$request,
            'maxSmsPerMessage'=>(int)$settings['max_segments'],'test'=>(bool)$settings['test_mode'],
            'messageType'=>'default','sendAsFlashSms'=>false,
        ];
        // An omitted sender uses the provider's configured default (dynamic sender).
        if(trim($settings['sender'])!==''){
            $data['senderAddress']=$settings['sender'];
            $data['senderAddressType']=$settings['sender_type'];
        }
        $payload=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $ch=curl_init($settings['endpoint'].'/rest/smsmessaging/text');
        $response='';
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,
            CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Content-Type: application/json','Accept: application/json'],
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_WRITEFUNCTION=>static function($curl,string $chunk)use(&$response):int{if(strlen($response)+strlen($chunk)>65536)return 0;$response.=$chunk;return strlen($chunk);},
        ]);
        $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        return self::result($ok!==false?$status:0,$response,(bool)$settings['test_mode']);
    }
    public static function result(int $http,string $body,bool $test):array
    {
        $unknown=['status'=>'uncertain','provider_code'=>null,'transfer_id'=>null];
        if($http!==200)return $unknown;
        try{$data=json_decode($body,true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){return $unknown;}
        if(!is_array($data)||!is_int($data['statusCode']??null))return $unknown;
        $code=$data['statusCode'];
        if(in_array($code,[2000,2001],true)){
            $id=$data['transferId']??null;
            if(!is_string($id)||$id===''||strlen($id)>190)return $unknown;
            return ['status'=>$test?'simulated':($code===2001?'queued':'accepted'),'provider_code'=>$code,'transfer_id'=>$id];
        }
        // Only documented pre-send validation errors are definite rejections.
        if(in_array($code,[4001,4002,4003,4004,4008,4009,4013,4014,4015,4016,4019,4021,4022,4023,4025,4026,4027,4029,4031,4035,4040,4041,4042,4043],true))
            return ['status'=>'rejected','provider_code'=>$code,'transfer_id'=>null];
        return $unknown+[];
    }
}
