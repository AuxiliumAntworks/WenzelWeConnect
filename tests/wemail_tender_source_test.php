<?php
declare(strict_types=1);
namespace App\Services {
 final class M365ConnectionTokenService {public static function accessToken(\PDO $p,int $a,int $c): string{return 'synthetic-only';}}
 final class GraphClient {
  public static array $message=[];public static string $mime='';public static bool $change=false;public static array $calls=[];
  public static function request(string $method,string $url,string $token): array{self::$calls[]=$method.' '.$url;return str_contains($url,'mailFolders')?['id'=>'sent']:self::$message;}
  public static function raw(string $url,string $token,string $accept): string{self::$calls[]='GET '.$url;if(self::$change)self::$message['changeKey']='changed';return self::$mime;}
 }
}
namespace {
 spl_autoload_register(static function($c){if(str_starts_with($c,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
 function check($ok,$why){if(!$ok)throw new \RuntimeException($why);}
 function denied($f){try{$f();}catch(\DomainException|\InvalidArgumentException){return;}throw new \RuntimeException('Expected rejection');}
 use App\Services\{WeMailTenderSource as Source,GraphClient};
 $pdo=new PDO('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
 $pdo->exec('CREATE TABLE users(id INT,status TEXT); CREATE TABLE user_m365_connections(id INT,user_id INT,connection_status TEXT,granted_scopes TEXT); CREATE TABLE user_m365_mailboxes(id INT,connection_id INT,mailbox_type TEXT,is_enabled INT,can_read INT,can_read_attachments INT,mailbox_address TEXT)');
 $pdo->exec("INSERT INTO users VALUES(1,'active'); INSERT INTO user_m365_connections VALUES(2,1,'connected','Mail.Read'); INSERT INTO user_m365_mailboxes VALUES(3,2,'personal',1,1,1,'synthetic@example.invalid')");
 $source=['connection_id'=>2,'mailbox_id'=>3,'message_id'=>'chosen/id'];
 GraphClient::$message=['id'=>'chosen/id','parentFolderId'=>'sent','isDraft'=>false,'sentDateTime'=>'2026-10-05T10:00:00Z','changeKey'=>'v1'];
 GraphClient::$mime="From: synthetic@example.invalid\r\nDate: Mon, 05 Oct 2026 10:00:00 +0200\r\n\r\nResult";
 $export=Source::export($pdo,1,$source,'v1');check($export['bytes']===GraphClient::$mime,'MIME altered');
 check(count(array_filter(GraphClient::$calls,fn($c)=>!str_starts_with($c,'GET ')))===0,'Source has write request');
 check(count(array_filter(GraphClient::$calls,fn($c)=>str_contains($c,'chosen%2Fid/$value')))===1,'Wrong source selected');
 GraphClient::$change=true;denied(fn()=>Source::export($pdo,1,$source,'v1'));GraphClient::$change=false;GraphClient::$message['changeKey']='v1';
 foreach(['inbox','sentitems','archive','deleteditems','junkemail','outbox','custom/folder','drafts'] as $folder){
  GraphClient::$message['parentFolderId']=$folder;GraphClient::$message['isDraft']=$folder==='drafts';
  Source::metadata($pdo,1,array_replace($source,['folder_id'=>$folder]));
 }
 GraphClient::$message['isDraft']=true;unset(GraphClient::$message['sentDateTime']);
 GraphClient::$mime="MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nUnsent draft";
 check(Source::export($pdo,1,$source,'v1')['bytes']===GraphClient::$mime,'Draft without From/Date rejected');
 check(!array_filter(GraphClient::$calls,fn($c)=>str_contains($c,'mailFolders')),'Folder restriction remains');
 GraphClient::$message['changeKey']='';denied(fn()=>Source::metadata($pdo,1,$source));GraphClient::$message['changeKey']='v1';
 denied(fn()=>Source::metadata($pdo,2,$source));denied(fn()=>Source::metadata($pdo,1,array_replace($source,['mailbox_id'=>4])));
 $pdo->exec('UPDATE user_m365_mailboxes SET can_read_attachments=0');denied(fn()=>Source::metadata($pdo,1,$source));
 denied(fn()=>Source::validateMime('not a mail'));denied(fn()=>Source::validateMime(str_repeat('x',20*1024*1024+1)));
 echo "WeMail tender source: selected mailbox, all folders including drafts, no mailbox fallback, MIME integrity, concurrent message changes, size bounds and read-only Graph calls passed.\n";
}
