<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use App\Core\Env;
use DomainException;
use PDO;

/** Catalog defaults are suggestions for new instances, never retroactive assignments. */
final class OfferServiceGroupPolicy
{
    public const KINDS = ['piece_goods'=>'Stückgut', 'warehouse'=>'Lagerlogistik', 'ltl'=>'Teilladung', 'ftl'=>'Komplettladung',
        'ltl_ftl'=>'Teil- und Komplettladung', 'spot'=>'Tagespreis', 'intermodal'=>'Intermodal', 'sea'=>'Seefracht', 'air'=>'Luftfracht',
        // Nutzerauftrag 26.11.2026: eigene Leistungsart; der Baustein „Projekt- u. Sondertransporte“ bleibt in jeder Gruppe zuordenbar.
        'special_transport'=>'Projekt- u. Sondertransporte', 'custom'=>'Weitere Leistung'];

    public static function ready(PDO $pdo): bool
    {
        return Env::get('OFFER_SERVICE_GROUPS', '0') === '1'
            && DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'service_group_deleted_token')
            && DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'service_group_kinds')
            && DatabaseSchema::hasColumn($pdo, 'offer_block_template_sets', 'service_groups_json')
            && DatabaseSchema::cachedTableExists($pdo, 'offer_service_group_events');
    }

    public static function offerHasGroups(PDO $pdo,int $offer): bool
    {
        if(!DatabaseSchema::hasColumn($pdo,'offer_block_instances','service_group_kind'))return false;
        $s=$pdo->prepare("SELECT 1 FROM offer_block_instances WHERE offer_id=? AND (service_group_kind IS NOT NULL OR service_group_id>0) LIMIT 1");
        $s->execute([$offer]);return (bool)$s->fetchColumn();
    }

    /** Keep pre-migration approval fingerprints stable for untouched legacy instances. */
    public static function snapshotRow(array $block): array
    {
        // Additive insertion metadata must not invalidate historical content fingerprints.
        if (($block['structure_fixed_area_key'] ?? null) === null) { unset($block['structure_fixed_area_key']); }
        if(!self::isGroup($block) && (int)($block['service_group_id']??0)===0 && (int)($block['service_group_order']??0)===0
            && empty($block['service_group_terms']) && empty($block['service_group_deleted_token'])) {
            foreach(['service_group_kind','service_group_id','service_group_order','service_group_terms','service_group_deleted_token'] as $key)unset($block[$key]);
        }
        return $block;
    }

    public static function isGroup(array $block): bool { return trim((string)($block['service_group_kind'] ?? '')) !== ''; }
    /** A legacy logistics heading remains legacy when accepting an explicit assignment. */
    public static function isLegacyGroup(array $block): bool
    {
        return !self::isGroup($block) && self::code($block)==='logistics.services';
    }

    public static function assertTargetAssignment(array $block, array $group): void
    {
        if (!self::isLegacyGroup($group)) {
            self::assertAssignment($block, (string)($group['service_group_kind']??''));
            return;
        }
        if (self::isBasis($block) || self::isGroup($block) || self::isLegacyGroup($block)) {
            throw new DomainException('Dieser Baustein kann dieser Logistikgruppe nicht zugeordnet werden.');
        }
    }

    public static function code(array $block): string { return (string)($block['block_code'] ?? $block['code'] ?? $block['library_code'] ?? ''); }
    public static function isGeneral(array $block): bool
    {
        // Historical method name: never infer offer-wide scope from the sector "general".
        return self::isBasis($block);
    }

    public static function isBasis(array $block): bool
    {
        return (string)($block['sector_code'] ?? '') === 'basis'
            || in_array('basis', (array)($block['sector_codes'] ?? []), true)
            || in_array(self::code($block), ['cover.customer','intro.signature','wenzel.contact_group','wenzel.contact_placeholder',
            'wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder'], true)
            || OfferPaymentTermsService::isPaymentTermsBlock($block)
            || OfferPdfDocumentService::isIntroBlock($block)
            || OfferContactBlockService::isGroup($block)
            || OfferBlockEditorRegistry::kind($block + ['config_json'=>$block['picker_config_json']??null]) === 'acceptance_signature'
            || OfferBlockEditorRegistry::isContactPlaceholder($block);
    }

    /** Empty means reusable in any service, not that the block is offer-wide. */
    public static function kinds(array $block): array
    {
        if (isset($block['service_group_kinds'])) {
            $values=json_decode((string)$block['service_group_kinds'], true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($values)) throw new DomainException('Ungültige Leistungsgruppenvorgabe.');
            return self::validateKinds($values);
        }
        return match (self::code($block)) {
            'custom.text.lvs_versicherung', 'warehouse.logistics', 'logistics.warehouse' => ['warehouse'],
            'freight.table' => ['piece_goods','ltl','ftl','ltl_ftl'],
            'freight.tl' => ['ltl','ftl','ltl_ftl'],
            'freight.spot', 'custom.text.offert_uebernahmebedingungen_tagespreise' => ['spot'],
            'sea.freight', 'custom.text.offert_und_uebernahmebedingungen_seefracht' => ['sea'],
            'intermodal.delivery' => ['intermodal'],
            default => [],
        };
    }

    public static function validateKinds(array $values): array
    {
        foreach ($values as $kind) if (!is_string($kind) || !isset(self::KINDS[$kind])) throw new DomainException('Unbekannte Leistungsart.');
        return array_values(array_unique($values));
    }

    public static function terms(array $block): bool
    {
        if (isset($block['service_group_terms'])) return (bool)$block['service_group_terms'];
        return in_array(self::code($block), ['terms.conditions','custom.text.offert_und_uebernahmebedingungen_seefracht',
            'custom.text.offert_uebernahmebedingungen_tagespreise'], true);
    }

    public static function assertAssignment(array $block, string $kind): void
    {
        if (!isset(self::KINDS[$kind]) || self::isGeneral($block) || self::isGroup($block)
            || self::code($block)==='logistics.services') throw new DomainException('Dieser Baustein kann dieser Leistungsgruppe nicht zugeordnet werden.');
        $allowed=self::kinds($block);
        if ($allowed && !in_array($kind,$allowed,true)) throw new DomainException('Der Baustein gehört zu: '.implode(', ',array_map(fn($v)=>self::KINDS[$v],$allowed)).'.');
    }
}
