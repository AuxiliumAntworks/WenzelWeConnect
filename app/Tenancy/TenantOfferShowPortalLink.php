<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Existing public link when valid; otherwise the authorized link-management entry. */
final class TenantOfferShowPortalLink
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array{offerPortalReady:bool,offerPortalUrl:string,offerPortalMode:string} */
    public function data(int $actor, int $tenant, array $offer, array $rights): array
    {
        if (!OfferReadMode::enabled() || !$this->pdo->inTransaction()) {
            throw new DomainException('Kundenlink benötigt die autorisierte Angebotsmomentaufnahme.');
        }
        $id = (int)($offer['id'] ?? 0);
        if ($id < 1 || (int)($offer['tenant_id'] ?? 0) !== $tenant) {
            throw new DomainException('Kundenlink gehört nicht zum gewählten Angebotsmandanten.');
        }
        (new TenantOfferAccess($this->pdo))->offer($actor, $tenant, $id, 'view');
        if (!empty($offer['hidden_at'])) {
            return ['offerPortalReady'=>false, 'offerPortalUrl'=>'', 'offerPortalMode'=>'unavailable'];
        }
        $permission = new OfferObjectPermission($this->pdo);
        $canOpen = !empty($rights['customer_link.open'])
            && $permission->permits($actor, $tenant, $id, 'action.offers.customer_link.open');
        $canManage = !empty($rights['link.send'])
            && $permission->permits($actor, $tenant, $id, 'action.offers.link.send');
        $offerPortalUrl = '';
        $offerPortalMode = 'unavailable';
        if ($canOpen) {
            $token = trim((string)($offer['public_access_token'] ?? ''));
            if (preg_match('/^[a-f0-9]{48}$/D', $token)) {
                $internal = TenantOfferUrl::internal($this->pdo, $id);
                $parts = $internal !== '' ? parse_url($internal) : false;
                if (is_array($parts) && isset($parts['scheme'], $parts['host'])) {
                    $host = (string)$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
                    $public = TenantPublicOfferAccess::find($this->pdo, $token, $host);
                    if ($public && (int)$public['id'] === $id && (int)$public['tenant_id'] === $tenant) {
                        $offerPortalUrl = $parts['scheme'].'://'.$host.'/angebot?token='.rawurlencode($token);
                        $offerPortalMode = 'existing';
                    }
                }
            }
        }
        if ($offerPortalUrl === '' && $canManage) {
            $offerPortalUrl = '/system/offers/send-link-mail?id='.$id;
            $offerPortalMode = 'manage';
        }
        return ['offerPortalReady'=>$offerPortalUrl !== '', 'offerPortalUrl'=>$offerPortalUrl,
            'offerPortalMode'=>$offerPortalMode];
    }
}
