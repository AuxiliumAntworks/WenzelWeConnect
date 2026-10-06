<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Recheck rendered, literal customer links; never creates, replaces or silently removes a link. */
final class TenantOfferMailLinks
{
    public static function assertInSnapshot(PDO $pdo, int $actor, int $tenant, int $offer, string $mode, string ...$contents): void
    {
        $action=match($mode){'pdf'=>'pdf.send','link'=>'link.send','internal'=>'internal.send',default=>throw new DomainException('Unbekannte Versandart.')};
        TenantOfferMailReadSnapshot::assertCurrent($pdo,$actor,$tenant,$offer,$action);
        $access=new TenantOfferAccess($pdo);
        $checked=[];
        foreach ($contents as $content) {
            // Inspect the final HTML, including hrefs, entities and plain URLs. Editor rendering happened already.
            $content=html_entity_decode($content,ENT_QUOTES|ENT_HTML5,'UTF-8');
            preg_match_all('~(?:https?://|//|/angebot(?:/[^\s?<>"\']*)?\?)[^\s<>"\']+~iu',$content,$matches);
            foreach ($matches[0] as $url) {
                $parts=parse_url(rtrim($url, '.,;:!?)]}'));
                if (!$parts || !preg_match('~^/angebot(?:/|$)~i',rawurldecode($parts['path']??''))) { continue; }
                parse_str($parts['query']??'',$query);
                $token=$query['token']??null;
                if (!is_string($token) || !preg_match('/^[a-f0-9]{48}$/D',$token)) { continue; }
                $host=$parts['host']??(parse_url(TenantOfferUrl::internal($pdo,$offer),PHP_URL_HOST)?:'');
                $port=$parts['port']??(isset($parts['host'])?null:parse_url(TenantOfferUrl::internal($pdo,$offer),PHP_URL_PORT));
                if ($port!==null) { $host.=':'.$port; }
                $key=$host.'/'.$token;
                if (isset($checked[$key])) { continue; }
                $linked=TenantPublicOfferAccess::find($pdo,$token,$host);
                if (!$linked || (int)$linked['tenant_id']!==$tenant) {
                    throw new DomainException('Ein Kundenlink in der Nachricht ist nicht mehr aktiv oder gehört nicht zum Mandanten. Bitte den Nachrichtentext prüfen.');
                }
                $access->offer($actor,$tenant,(int)$linked['id'],'customer_link.open');
                $checked[$key]=true;
            }
        }
    }
}
