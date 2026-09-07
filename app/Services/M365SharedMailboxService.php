<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use RuntimeException;

final class M365SharedMailboxService
{
    public static function filterString(string $value): string {
        return str_replace("'", "''", $value);
    }

    public static function resolve(string $access,string $address): array {
        $address=mb_strtolower(trim($address),'UTF-8');
        if(!filter_var($address,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Bitte eine gültige Shared-Mailbox-Adresse eingeben.');
        $select='id,displayName,mail,userPrincipalName';
        try{
            $direct=\App\Services\GraphClient::request('GET','https://graph.microsoft.com/v1.0/users/'.rawurlencode($address).'?%24select='.rawurlencode($select),$access);
            if(!empty($direct['id']))return $direct;
        }catch(Throwable $ignored){}
        $quoted=\App\Services\M365SharedMailboxService::filterString($address);
        $filter="mail eq '".$quoted."' or userPrincipalName eq '".$quoted."' or proxyAddresses/any(p:p eq 'SMTP:".$quoted."' or p eq 'smtp:".$quoted."')";
        try{
            $res=\App\Services\GraphClient::request('GET','https://graph.microsoft.com/v1.0/users?%24top=5&%24select='.rawurlencode($select).'&%24filter='.rawurlencode($filter),$access);
            $rows=is_array($res['value']??null)?$res['value']:[];
            foreach($rows as $row){if(!is_array($row)||empty($row['id']))continue;return $row;}
        }catch(Throwable $ignored){}
        return ['id'=>$address,'displayName'=>'','mail'=>$address,'userPrincipalName'=>$address];
    }

    public static function verifyRead(string $access,string $address): array {
        $resolved=\App\Services\M365SharedMailboxService::resolve($access,$address);
        $identifiers=[];
        foreach([(string)($resolved['id']??''),(string)($resolved['userPrincipalName']??''),(string)($resolved['mail']??''),$address] as $identifier){
            $identifier=trim($identifier);
            if($identifier!==''&&!in_array($identifier,$identifiers,true))$identifiers[]=$identifier;
        }
        if(!$identifiers)throw new RuntimeException('Microsoft Graph hat keine eindeutige ID für diese Shared Mailbox geliefert.');
        $errors=[];
        foreach($identifiers as $identifier){
            $base='https://graph.microsoft.com/v1.0/users/'.rawurlencode($identifier);
            foreach([
                $base.'/mailFolders/inbox?%24select=id,displayName,totalItemCount,unreadItemCount',
                $base.'/messages?%24top=1&%24select=id,subject,receivedDateTime',
                $base.'/mailFolders?%24top=1&%24select=id,displayName,totalItemCount,unreadItemCount',
            ] as $url){
                try{
                    \App\Services\GraphClient::request('GET',$url,$access);
                    $resolved['id']=$identifier;
                    return $resolved;
                }catch(Throwable $e){
                    $errors[]=$e->getMessage();
                }
            }
        }
        $message=implode(' | ',array_values(array_unique(array_filter($errors))));
        if($message==='')$message='Microsoft Graph hat den Mail-Store nicht geöffnet.';
        $profile='';
        foreach([(string)($resolved['displayName']??''),(string)($resolved['mail']??''),(string)($resolved['userPrincipalName']??''),$address] as $candidate){$candidate=trim($candidate);if($candidate!==''){$profile=$candidate;break;}}
        if($profile==='')$profile=$address;
        throw new RuntimeException('Shared Mailbox „'.$profile.'“ wurde in Graph gefunden, aber Exchange gibt den Mail-Store für das verbundene Microsoft-Konto nicht frei. Bitte prüfen Sie Full Access für genau dieses Konto, ob die Berechtigung bereits repliziert ist und ob die Mailbox in Exchange Online vollständig bereitgestellt ist. Graph-Meldung: '.$message);
    }
}
