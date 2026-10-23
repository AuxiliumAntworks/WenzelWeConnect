<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;
use RuntimeException;

/** Session-bound temporary PDFs. Never resolve a client-supplied filesystem path. */
final class TransportOrderDraft
{
    public const MAX_PARTS=20;
    public const MAX_FILE_BYTES=12582912;
    public const MAX_TOTAL_BYTES=67108864;
    public const TTL=7200;
    public static function root(): string
    {
        $dir=dirname(__DIR__,2).'/storage/transport_order_drafts';
        if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Uploadablage nicht verfügbar.');
        return $dir;
    }
    public static function create(array &$session, array $access): string
    {
        foreach ($session['transport_orders']??[] as $id=>$draft) {
            if (($draft['created']??0)+self::TTL<time()) { self::removeFiles($id);unset($session['transport_orders'][$id]); }
        }
        if (count(array_filter($session['transport_orders']??[],static fn(array $draft): bool=>empty($draft['receipt'])))>=5) throw new DomainException('Es sind bereits fünf Transportaufträge geöffnet. Bitte einen Auftrag abschließen.');
        $id=bin2hex(random_bytes(24));
        $session['transport_orders'][$id]=['created'=>time(),'code'=>$access['code'],'access_id'=>(int)$access['id'],'customer_id'=>(int)$access['customer_id'],'binding'=>$access['token_hash'],'parts'=>[],'receipt'=>null,'attempts'=>0];
        return $id;
    }
    public static function &get(array &$session, string $id): array
    {
        if (!preg_match('/^[a-f0-9]{48}$/D',$id) || !isset($session['transport_orders'][$id]) || $session['transport_orders'][$id]['created']+self::TTL<time()) throw new DomainException('Der Formularzugang ist abgelaufen. Bitte den Bestelllink erneut öffnen.');
        return $session['transport_orders'][$id];
    }
    public static function assertAccess(array $draft,array $access): void
    {
        if ((int)$access['id']!==$draft['access_id'] || (int)$access['customer_id']!==$draft['customer_id'] || !hash_equals($draft['binding'],(string)$access['token_hash']) || !in_array($access['access_type'],['order','document_order'],true)) throw new DomainException('Der Bestellzugang ist nicht mehr gültig.');
    }
    public static function validatePdf(string $path,string $name): array
    {
        $size=is_file($path)?filesize($path):0;
        if (!$size || $size>self::MAX_FILE_BYTES) throw new DomainException('Jedes PDF muss zwischen 1 Byte und 12 MiB groß sein.');
        if (strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='pdf' || (new \finfo(FILEINFO_MIME_TYPE))->file($path)!=='application/pdf') throw new DomainException('Bitte eine gültige PDF-Datei hochladen.');
        $h=fopen($path,'rb');try {$header=fread($h,5);} finally {fclose($h);}
        if ($header!=='%PDF-') throw new DomainException('Die Datei ist kein gültiges PDF.');
        return ['name'=>UploadFilename::normalize($name,'Dokument.pdf',180),'size'=>$size,'sha256'=>hash_file('sha256',$path)];
    }
    public static function upload(array &$draft,string $form,array $files,?string $replace=null): array
    {
        if ($draft['receipt']) throw new DomainException('Dieser Transportauftrag wurde bereits abgesendet.');
        if (++$draft['attempts']>80) throw new DomainException('Das Uploadlimit für diesen Formularzugang wurde erreicht.');
        if ($replace!==null && !isset($draft['parts'][$replace])) throw new DomainException('Teilauftrag nicht gefunden.');
        if ($replace===null && count($draft['parts'])>=self::MAX_PARTS) throw new DomainException('Maximal 20 Teilaufträge je Transportauftrag.');
        TransportOrderUploadBudget::consume((string)$draft['binding']);
        if ($replace!==null && empty($files['order']['name']) && empty($files['delivery']['name'])
            && ($files['order']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE
            && ($files['delivery']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) {
            $draft['parts'][$replace]['extracted']=self::extractDocument(self::path($form,$replace,'order'));
            return ['id'=>$replace]+$draft['parts'][$replace];
        }
        $documents=[];
        foreach (['order','delivery'] as $kind) {
            $file=$files[$kind]??null;
            if (!is_array($file) || !is_string($file['tmp_name']??null) || !is_string($file['name']??null) || ($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) throw new DomainException(($kind==='order'?'CMR / Transportauftrag':'Lieferschein').': Bitte ein vollständig übertragenes PDF auswählen.');
            $documents[$kind]=self::validatePdf($file['tmp_name'],$file['name']);
        }
        $total=array_sum(array_column($documents,'size'));
        foreach ($draft['parts'] as $id=>$part) if ($id!==$replace) $total+=array_sum(array_column($part['documents'],'size'));
        if ($total>self::MAX_TOTAL_BYTES) throw new DomainException('Die Dokumente eines Transportauftrags dürfen zusammen höchstens 64 MiB groß sein.');
        $id=bin2hex(random_bytes(16));$dir=self::root().'/'.$form.'/'.$id;
        if (!mkdir($dir,0700,true)) throw new RuntimeException('Uploadablage nicht verfügbar.');
        try {
            foreach ($documents as $kind=>$doc) if (!move_uploaded_file($files[$kind]['tmp_name'],$dir.'/'.$kind.'.pdf') || !chmod($dir.'/'.$kind.'.pdf',0600)) throw new RuntimeException('Dokument konnte nicht gespeichert werden.');
            $extracted=self::extractDocument($dir.'/order.pdf');
            $part=['documents'=>$documents,'extracted'=>$extracted];
            $draft['parts'][$id]=$part;
            if ($replace!==null) self::removePart($draft,$form,$replace);
            return ['id'=>$id]+$part;
        } catch (\Throwable $e) {self::removeDirectory($dir);throw $e;}
    }
    private static function extractDocument(string $path): array
    {
        try {return TransportDocumentParser::parse((new TransportDocumentTextExtractor())->extract($path));}
        catch (RuntimeException $e) {
            $result=TransportDocumentParser::parse('');
            // No layout diagnosis is possible until text extraction actually succeeds.
            $result['warnings']=[$e->getMessage(),'Bitte alle Angaben mit dem Auftragsdokument vergleichen.'];
            return $result;
        }
    }
    public static function path(string $form,string $part,string $kind): string
    {
        if (!preg_match('/^[a-f0-9]{48}$/D',$form) || !preg_match('/^[a-f0-9]{32}$/D',$part) || !in_array($kind,['order','delivery'],true)) throw new DomainException('Ungültiger Dokumentbezug.');
        return self::root().'/'.$form.'/'.$part.'/'.$kind.'.pdf';
    }
    public static function removePart(array &$draft,string $form,string $part): void
    {
        if (!isset($draft['parts'][$part])) throw new DomainException('Teilauftrag nicht gefunden.');
        self::removeDirectory(dirname(self::path($form,$part,'order')));unset($draft['parts'][$part]);
    }
    public static function removeFiles(string $form): void
    {
        if (!preg_match('/^[a-f0-9]{48}$/D',$form)) return;
        $dir=self::root().'/'.$form;
        if (!is_dir($dir) || is_link($dir)) return;
        foreach (new \DirectoryIterator($dir) as $entry) if (!$entry->isDot() && $entry->isDir() && !$entry->isLink()) self::removeDirectory($entry->getPathname());
        @rmdir($dir);
    }
    private static function removeDirectory(string $dir): void
    {
        foreach (['order','delivery'] as $kind) if (is_file($dir.'/'.$kind.'.pdf')) @unlink($dir.'/'.$kind.'.pdf');
        @rmdir($dir);
    }
}
