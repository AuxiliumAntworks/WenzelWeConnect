<?php
declare(strict_types=1);
namespace App\Services;

/** Removes expired staging only. Does not read or delete committed lead documents. */
final class TransportOrderDraftCleanup
{
    public static function run(bool $apply=false,int $limit=200): array
    {
        $root=TransportOrderDraft::root();$result=['drafts'=>0,'applied'=>$apply];
        $cutoff=time()-TransportOrderDraft::TTL-3600;
        foreach (new \DirectoryIterator($root) as $entry) {
            if ($entry->isDot() || $entry->isLink()) continue;
            $name=$entry->getFilename();
            if ($entry->isDir() && preg_match('/^[a-f0-9]{48}$/D',$name) && $entry->getMTime()<$cutoff) {
                if ($apply) TransportOrderDraft::removeFiles($name);
                ++$result['drafts'];
            }
            if ($result['drafts']>=max(1,min(1000,$limit))) break;
        }
        return $result;
    }
}
