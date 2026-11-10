<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Database;
use DomainException;

/**
 * Paket C-I (user decision C1, 2026-11-03): the existing offer calculation and block paths serve further tenants
 * unchanged, guarded here. Without offer mode (legacy owner, previous path) nothing happens. In offer mode the
 * offer must belong to the current workspace tenant and the actor needs the offer action there, rechecked live on
 * every request; the existing lock/unlock handling of the legacy paths stays in charge of sent offers.
 */
final class LegacyOfferTenantGate
{
    public static function active(): bool
    {
        return OfferReadMode::enabled();
    }

    /** @return array<string,mixed>|null the tenant offer row, null on the previous path */
    public static function offer(int $offerId, string $action = 'edit'): ?array
    {
        if (!self::active()) return null;
        return self::guard(static function (TenantOfferAccess $access, array $context) use ($offerId, $action): array {
            if ($offerId < 1) throw new DomainException('Angebot nicht verfügbar.');
            return $access->offer((int)$context['actor'], (int)$context['tenant'], $offerId, $action);
        });
    }

    /** Service-level variant inside a writer's transaction: throws instead of answering, the caller rolls back. */
    public static function requireOffer(int $offerId, string $action = 'edit'): void
    {
        if (!self::active()) return;
        $pdo = Database::pdo();
        $context = TenantCustomerRelation::context($pdo);
        if (!is_array($context)) throw new DomainException('Bitte den passenden Arbeitsmandanten wählen.');
        (new TenantOfferAccess($pdo))->offer((int)$context['actor'], (int)$context['tenant'], $offerId, $action);
    }

    /** Block instance of the guarded offer; @return array<string,mixed>|null */
    public static function block(int $offerId, int $blockId, string $action = 'edit'): ?array
    {
        if (!self::active()) return null;
        return self::guard(static function (TenantOfferAccess $access, array $context) use ($offerId, $blockId, $action): array {
            return $access->child((int)$context['actor'], (int)$context['tenant'], $offerId, 'block', $blockId, $action);
        });
    }

    /**
     * Service variant of block() for JSON endpoints (Paket C-II-b, AI suggestions): offer of the current tenant, offer
     * action and block of that offer; throws RuntimeException 403 instead of answering. Previous path: no effect.
     */
    public static function requireBlock(int $offerId, int $blockId, string $action = 'edit'): void
    {
        if (!self::active()) return;
        if (!isset($_SESSION) || !is_array($_SESSION)) throw new \RuntimeException('Bitte den passenden Arbeitsmandanten wählen.', 403);
        $pdo = Database::pdo();
        try {
            $context = TenantCustomerRelation::context($pdo);
            if (!is_array($context)) throw new DomainException('Bitte den passenden Arbeitsmandanten wählen.');
            (new TenantOfferAccess($pdo))->child((int)$context['actor'], (int)$context['tenant'], $offerId, 'block', $blockId, $action);
        } catch (DomainException $error) {
            throw new \RuntimeException($error->getMessage(), 403, $error);
        }
    }

    /** Current workspace tenant in offer mode, null on the previous path. */
    public static function tenant(): ?int
    {
        if (!self::active()) return null;
        return (int)self::guard(static fn (TenantOfferAccess $access, array $context): array => $context)['tenant'];
    }

    /**
     * Tariff set of a calculation (decision C5): in offer mode it must be owned by or granted to the tenant; writing
     * its rows or prices requires ownership, shared (granted) catalogs stay read-only for further tenants.
     */
    public static function tariff(int $setId, bool $write): void
    {
        if (!self::active() || $setId < 1) return;
        self::guard(static function (TenantOfferAccess $access, array $context) use ($setId, $write): array {
            $pdo = Database::pdo();
            (new TenantOfferResources($pdo))->require((int)$context['tenant'], 'tariff', $setId);
            if ($write) {
                $s = $pdo->prepare("SELECT 1 FROM tenant_offer_resources WHERE resource_kind='tariff' AND resource_id=? AND owner_tenant_id=?");
                $s->execute([$setId, (int)$context['tenant']]);
                if (!$s->fetchColumn()) throw new DomainException('Gemeinsame Tarifmatrizen sind im aktuellen Mandanten nur lesbar.');
            }
            return [];
        });
    }

    /**
     * Decision W3 (C-II-b, 05.11.2026): a customer contact created from an offer needs the tenant customer right
     * "Ansprechpartner bearbeiten" and a customer selectable in the tenant's offers. Request variant: 403 and stop.
     */
    public static function customerContact(int $customerId): void
    {
        if (!self::active()) return;
        self::guard(static function (TenantOfferAccess $access, array $context) use ($customerId): array {
            self::checkCustomerContact($access, $context, $customerId);
            return [];
        });
    }

    /** Service variant of customerContact(): throws instead of answering. */
    public static function requireCustomerContact(int $customerId): void
    {
        if (!self::active()) return;
        $pdo = Database::pdo();
        $context = TenantCustomerRelation::context($pdo);
        if (!is_array($context)) throw new DomainException('Bitte den passenden Arbeitsmandanten wählen.');
        self::checkCustomerContact(new TenantOfferAccess($pdo), $context, $customerId);
    }

    /** Display variant (button state) of the same rule without a customer; true on the previous path. */
    public static function customerContactAllowed(): bool
    {
        if (!self::active()) return true;
        try {
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            if (!is_array($context)) return false;
            self::checkCustomerContact(new TenantOfferAccess($pdo), $context, null);
            return true;
        } catch (DomainException|\RuntimeException) {
            return false;
        }
    }

    private static function checkCustomerContact(TenantOfferAccess $access, array $context, ?int $customerId): void
    {
        (new CustomerActionPermissionResolver(Database::pdo()))->require((int)$context['actor'], (int)$context['tenant'], 'action.customers.contacts.edit');
        if ($customerId !== null) $access->customer((int)$context['tenant'], $customerId);
    }

    /** Functions further tenants may not use yet (decisions C5/C7): 403 in offer mode, nothing on the previous path. */
    public static function denyInTenantMode(string $function): void
    {
        if (!self::active()) return;
        self::deny($function.' ist im aktuellen Mandanten noch nicht freigegeben.');
    }

    private static function guard(callable $check): array
    {
        $pdo = Database::pdo();
        try {
            $context = TenantCustomerRelation::context($pdo);
            if (!is_array($context)) throw new DomainException('Bitte den passenden Arbeitsmandanten wählen.');
            return $check(new TenantOfferAccess($pdo), $context);
        } catch (DomainException $error) {
            self::deny($error->getMessage());
        } catch (\RuntimeException $error) {
            if (!in_array((int)$error->getCode(), [403, 404, 409], true)) throw $error;
            self::deny($error->getMessage());
        }
    }

    private static function deny(string $message): never
    {
        http_response_code(403);
        header('Cache-Control: no-store');
        exit(\e($message));
    }
}
