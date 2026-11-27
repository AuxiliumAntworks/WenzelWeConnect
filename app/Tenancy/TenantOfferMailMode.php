<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/**
 * Customer mail modes of the composed tenant delivery (existing form offers/send-mail).
 * Evidence keeps the established pdf.send.* audit codes; the mode is recorded in the prepared proof.
 */
final class TenantOfferMailMode
{
    /** Shown in the form instead of a link that only exists after sending (decision 25.11.2026). */
    public const PLACEHOLDER = '{offer.portal_url}';
    /** Rendering marker replaced by the created customer link; never delivered. */
    public const MARKER = 'https://kundenlink.weconnect.invalid/angebot';
    /** Fixed validity of a customer link created by the link mail (decision 25.11.2026). */
    public const LINK_VALID_DAYS = 90;

    public static function action(string $mode): string
    {
        return match ($mode) {
            'pdf'=>'pdf.send', 'link'=>'link.send',
            default=>throw new \DomainException('Unbekannte Versandart.'),
        };
    }

    /** Mode of a stored composed delivery; deliveries without explicit mode are customer PDF mails. */
    public static function forDelivery(PDO $pdo, int $tenant, int $offer, int $delivery): string
    {
        $s=$pdo->prepare('SELECT request_key FROM tenant_offer_deliveries WHERE id=? AND tenant_id=? AND offer_id=?');
        $s->execute([$delivery,$tenant,$offer]);$request=$s->fetchColumn();
        if(!is_string($request))return 'pdf';
        $s=$pdo->prepare("SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code='pdf.send.prepared' AND request_key=?");
        $s->execute([$tenant,$offer,substr(hash('sha256','pdf.send.prepared:'.$request),0,32)]);
        $proof=json_decode((string)($s->fetchColumn()?:'{}'),true);
        return is_array($proof)&&($proof['mail_mode']??'pdf')==='link'?'link':'pdf';
    }
}
