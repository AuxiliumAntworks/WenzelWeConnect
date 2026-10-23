<?php
declare(strict_types=1);
namespace App\Services;

/** One bounded upload budget per order code, shared across PHP sessions/workers. */
final class TransportOrderUploadBudget
{
    public static function consume(string $binding): void
    {
        $path=TransportOrderDraft::root().'/budget-'.hash('sha256',$binding).'.json';
        $handle=fopen($path,'c+');
        if (!$handle) throw new \RuntimeException('Uploadprüfung nicht verfügbar.');
        try {
            if (!flock($handle,LOCK_EX) || !chmod($path,0600)) throw new \RuntimeException('Uploadprüfung nicht verfügbar.');
            $data=json_decode((string)stream_get_contents($handle,512),true);
            if (!is_array($data) || (int)($data['expires']??0)<=time()) $data=['expires'=>time()+TransportOrderDraft::TTL,'count'=>0];
            if ((int)$data['count']>=80) throw new \DomainException('Das Uploadlimit für diesen Bestellzugang ist vorübergehend erreicht. Bitte später erneut versuchen.');
            ++$data['count'];rewind($handle);
            if (!ftruncate($handle,0) || fwrite($handle,json_encode($data,JSON_THROW_ON_ERROR))===false || !fflush($handle)) throw new \RuntimeException('Uploadprüfung nicht verfügbar.');
        } finally {flock($handle,LOCK_UN);fclose($handle);}
    }
}
