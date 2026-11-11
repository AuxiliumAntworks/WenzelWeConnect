<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Auth\SysadminAccess;
use DomainException;
use PDO;

/** Offer-owned loading-unit labels. Quantities, prices and tariff catalogs are never changed. */
final class OfferFreightLoadingUnits
{
    public const DATA = 'freight_matrix_basis_loading_units';
    public const FIELD = 'matrix_basis_loading_units';

    public static function snapshot(array $data): ?array
    {
        $units = $data[self::DATA] ?? null;
        if ($units === null) return null;
        if (!is_array($units) || !array_is_list($units) || count($units) > 100) throw new DomainException('Ungültige gespeicherte Lademittelauswahl.');
        $seen = [];
        foreach ($units as $unit) {
            if (!is_array($unit) || !is_string($unit['code'] ?? null) || $unit['code'] === ''
                || !is_string($unit['name'] ?? null) || !is_string($unit['short_label'] ?? null)
                || isset($seen[$unit['code']])) throw new DomainException('Ungültige gespeicherte Lademittelauswahl.');
            $seen[$unit['code']] = true;
        }
        return $units;
    }

    public static function revision(int $offer, int $block, array $data): string
    {
        return hash('sha256', json_encode([$offer, $block, self::snapshot($data),
            $data['freight_matrix_basis_pallet_type_code'] ?? null], JSON_THROW_ON_ERROR));
    }

    public static function unit(array $row): array
    {
        $code = trim((string)($row['code'] ?? ''));
        return ['code'=>$code, 'name'=>trim((string)($row['name'] ?? $code)),
            'short_label'=>trim((string)($row['short_label'] ?? '')) ?: $code];
    }

    public static function selected(array $data, array $catalog, string $legacyCode, string $legacyName): array
    {
        $saved = self::snapshot($data);
        if ($saved !== null) return $saved;
        if ($legacyCode === '') return [];
        foreach ($catalog as $row) if ((string)$row['code'] === $legacyCode) return [self::unit($row)];
        return [self::unit(['code'=>$legacyCode, 'name'=>$legacyName ?: $legacyCode])];
    }

    public static function labels(array $units): string
    {
        return implode(', ', array_column($units, 'short_label'));
    }

    public static function scopeLabel(array $units): string
    {
        return implode(', ', array_map([OfferFreightBasisScope::class, 'loadUnitLabel'], $units));
    }

    public static function legend(array $units): array
    {
        return array_values(array_unique(array_map(static fn($u) => $u['short_label'].' = '.$u['name'], $units)));
    }

    public static function rowLabel(string $label, array $units, string $basis): string
    {
        if (!$units || in_array(strtoupper($basis), ['KG','LDM','SHIPMENT','PARCEL_COUNTRIES'], true)
            || OfferFreightRowLabelService::isLegacyWp($label) || OfferFreightRowLabelService::isFullLoad($label)) return $label;
        // „je Lademittel“ (Nutzerentscheidung 10.11.2026): Zusatz mit denselben Lademitteln wie die Menge.
        if (OfferFreightRowLabelService::isPerUnit($label)) {
            $core = OfferFreightRowLabelService::withoutPerUnit($label);
            $applied = self::rowLabel($core, $units, $basis);
            return $applied === $core ? $label : $applied.' je '.self::labels($units);
        }
        // Keep quantities, ranges and ab/bis; do not reinterpret weight tiers or free destination labels.
        if (!preg_match('/^((?:(?:ab|bis)\s+)?\d+(?:[.,]\d+)?(?:\s*[–-]\s*\d+(?:[.,]\d+)?)?)(?:\s+(.*))?$/iuD', trim($label), $m)) return $label;
        if (preg_match('/(?:^|\s)(?:kg|t|ldm|cbm|m³)(?:\s|$)/iu', $m[2] ?? '')) return $label;
        return $m[1].' '.self::labels($units);
    }

    public static function group(array $group, array $data): array
    {
        $units = self::snapshot($data);
        if ($units === null) return $group; // Historical/frozen documents retain their presentation.
        $basis = (string)($group['tariff_basis'] ?? '');
        if (in_array(strtoupper($basis), ['KG','LDM','SHIPMENT','PARCEL_COUNTRIES'], true)) return $group;
        $group['first_column_label'] = 'Lademittel';
        foreach ($group['rows'] as &$row) $row['label'] = self::rowLabel((string)$row['label'], $units, $basis);
        unset($row);
        $group['loading_unit_legend'] = self::legend($units);
        return $group;
    }

    /** Called inside the existing matrix save transaction; older forms cannot clear new selections. */
    public static function save(PDO $pdo, int $offer, int $block, array $post, int $actor): array
    {
        $present = ($post[self::FIELD.'_present'] ?? '') === '1';
        if (!$present) {
            $data = OfferBlockInstanceService::data($pdo, $block);
            return self::applyPost($post, self::snapshot($data));
        }
        if (!$pdo->inTransaction()) throw new \LogicException('Speichertransaktion erforderlich.');
        // Further tenants: the offer must belong to the workspace tenant (Paket C-I); previous path unchanged.
        \App\Tenancy\LegacyOfferTenantGate::requireOffer($offer);
        SysadminAccess::allows($pdo, $actor, true);
        if (!Auth::can('offers.edit') || (int)(Auth::user()['id'] ?? 0) !== $actor) throw new DomainException('Zugriff verweigert.');
        $q=$pdo->prepare('SELECT * FROM offers WHERE id=? FOR UPDATE'); $q->execute([$offer]);
        $owner=$q->fetch();
        if (!$owner || OfferEditLockService::isLocked($owner)) throw new DomainException('Das Angebot kann derzeit nicht bearbeitet werden.');
        $row=OfferFreightTextService::block($pdo,$offer,$block,true);
        if (!$row) throw new DomainException('Ungültiger Frachtbaustein.');
        $data=json_decode((string)($row['data_json'] ?: '{}'),true,512,JSON_THROW_ON_ERROR);
        if (!is_string($post[self::FIELD.'_revision'] ?? null)
            || !hash_equals(self::revision($offer,$block,$data),$post[self::FIELD.'_revision'])) {
            throw new DomainException('Die Lademittelauswahl wurde inzwischen geändert. Bitte den gespeicherten Stand mit deinen Eingaben vergleichen.');
        }
        $codes=$post[self::FIELD] ?? [];
        if (!is_array($codes) || count($codes)>100) throw new DomainException('Bitte gültige Lademittel auswählen.');
        foreach ($codes as $code) if (!is_string($code) || $code==='' || strlen($code)>80) throw new DomainException('Bitte gültige Lademittel auswählen.');
        $codes=array_values(array_unique($codes));
        $saved=self::snapshot($data) ?? [];
        $known=array_column($saved,null,'code');
        $missing=array_values(array_diff($codes,array_keys($known)));
        if ($missing) {
            $q=$pdo->prepare('SELECT code,name,short_label FROM freight_pallet_types WHERE is_active=1 AND code IN ('.implode(',',array_fill(0,count($missing),'?')).')');
            $q->execute($missing);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $item) $known[$item['code']]=self::unit($item);
        }
        $next=[];
        foreach ($codes as $code) {
            if (!isset($known[$code])) throw new DomainException('Ein gewähltes Lademittel ist nicht mehr verfügbar. Bitte die Auswahl prüfen.');
            $next[]=$known[$code];
        }
        if (self::snapshot($data) !== $next) {
            $data[self::DATA]=$next;
            $pdo->prepare('UPDATE offer_block_instances SET data_json=?,updated_by=?,updated_at=NOW() WHERE id=? AND offer_id=?')
                ->execute([json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$actor,$block,$offer]);
            $pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,?,?,?,?,NOW())')
                ->execute([$actor,'offer.freight_loading_units.changed','offer',(string)$offer,json_encode(['block_instance_id'=>$block,'before'=>$saved,'after'=>$next],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        }
        return self::applyPost($post,$next);
    }

    private static function applyPost(array $post, ?array $units): array
    {
        if ($units === null) return $post;
        $post['_loading_units_resolved']=true;
        $post['matrix_basis_pallet_type_code']=$units[0]['code'] ?? '';
        $post['matrix_basis_pallet_type_name']=$units[0]['name'] ?? '';
        if (($post['matrix_basis_scope_mode'] ?? '') === 'composed_v1') {
            $post['matrix_basis_country_scope']=OfferFreightBasisScope::compose($post,CountryDisplayService::name((string)($post['matrix_basis_country_code'] ?? '')),self::scopeLabel($units));
        }
        return $post;
    }
}
