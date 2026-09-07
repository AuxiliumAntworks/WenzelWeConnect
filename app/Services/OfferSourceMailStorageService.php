<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;
use RuntimeException;

final class OfferSourceMailStorageService
{
    public static function store(PDO $pdo,int $offerId,string $mime,string $subject='', ?int $actorId = null, ?string $projectRoot = null): array {
        if($offerId<1||$mime===''){throw new RuntimeException('Originalmail kann nicht gespeichert werden.');}
        if(!DatabaseSchema::tableExists($pdo,'offer_documents')){throw new RuntimeException('Tabelle offer_documents fehlt.');}
        $now=new \DateTimeImmutable('now',new \DateTimeZone('Europe/Vienna'));
        $safeSubject=preg_replace('/[^A-Za-z0-9ÄÖÜäöüß_-]+/u','-',trim($subject)) ?: 'Kundenmail';
        $safeSubject=trim(mb_substr($safeSubject,0,80,'UTF-8'),'-_');
        $hash=hash('sha256',$mime);$filename=$now->format('Ymd-His').'-'.$safeSubject.'-'.substr($hash,0,10).'-'.bin2hex(random_bytes(5)).'.eml';
        $relative='storage/offer_mail_originals/'.$now->format('Y/m').'/'.$offerId.'/'.$filename;
        $absolute=rtrim($projectRoot ?? dirname(__DIR__, 2), '/').'/'.$relative;$dir=dirname($absolute);
        if(!is_dir($dir)&&!@mkdir($dir,0770,true)&&!is_dir($dir)){throw new RuntimeException('Ablageordner für Originalmails konnte nicht erstellt werden.');}
        $stream=@fopen($absolute, 'xb');
        if ($stream === false) { throw new RuntimeException('Originalmail konnte nicht exklusiv angelegt werden.'); }
        try {
            $offset=0; $length=strlen($mime);
            while ($offset < $length) {
                $written=fwrite($stream, substr($mime, $offset));
                if ($written === false || $written === 0) { throw new RuntimeException('Originalmail konnte nicht vollständig geschrieben werden.'); }
                $offset += $written;
            }
            if (!fflush($stream)) { throw new RuntimeException('Originalmail konnte nicht finalisiert werden.'); }
        } catch (Throwable $error) {
            fclose($stream); @unlink($absolute); throw $error;
        }
        fclose($stream);
        try{
            $cols=DatabaseSchema::columns($pdo,'offer_documents');
            $data=['offer_id'=>$offerId,'document_type'=>'attachment','file_name'=>$filename,'file_path'=>$relative,'mime_type'=>'message/rfc822','file_size'=>strlen($mime),'sha256'=>$hash,'is_immutable'=>1,'created_by'=>$actorId];
            $keys=array_values(array_intersect(array_keys($data),array_keys($cols)));$sqlCols=[];$sqlVals=[];$params=[];
            foreach($keys as $key){$sqlCols[]='`'.$key.'`';$sqlVals[]=':'.$key;$params[':'.$key]=$data[$key];}
            if(isset($cols['created_at'])){$sqlCols[]='`created_at`';$sqlVals[]='NOW()';}
            $pdo->prepare('INSERT INTO offer_documents ('.implode(',',$sqlCols).') VALUES ('.implode(',',$sqlVals).')')->execute($params);
            $identity=$pdo->prepare('SELECT id FROM offer_documents WHERE offer_id=:offer_id AND file_path=:file_path ORDER BY id DESC LIMIT 1');
            $identity->execute([':offer_id'=>$offerId, ':file_path'=>$relative]);
            return ['id'=>(int)$identity->fetchColumn(),'file_name'=>$filename,'file_path'=>$relative,'sha256'=>$hash,'size'=>strlen($mime)];
        }catch(Throwable $e){@unlink($absolute);throw $e;}
    }
}
