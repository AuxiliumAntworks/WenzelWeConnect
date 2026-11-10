<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\Auth;
use App\Auth\SysadminAccess;
use DomainException;
use PDO;

/** A label snapshot on one offer block; older forms never clear it. */
final class OfferFreightPriceUnit
{
    public const FIELD = 'matrix_basis_price_unit';
    public const DATA = 'freight_matrix_price_unit';
    /**
     * Nutzerentscheidung 09.11.2026: the import choice names the stored prices.
     * VP prices are divided by the tier quantity during import, so they are per loading unit.
     */
    public const IMPORT_BASIS_UNITS = ['FP'=>'load_unit','VP'=>'load_unit','PP'=>'package','GW'=>'shipment'];

    /** Nutzerentscheidung 09.11.2026: annual and daily offers; other layouts unchanged. */
    public static function pdfLabel(array $data, ?string $templateKind): string
    {
        if (!in_array($templateKind, ['annual', 'daily'], true)) return '';
        $label = self::snapshot($data)['label'];
        return $label !== '' ? 'Preis der Matrix: '.$label : '';
    }

    public static function snapshot(array $data): array
    {
        $row = $data[self::DATA] ?? null;
        return is_array($row) && is_string($row['code'] ?? null) && is_string($row['label'] ?? null)
            ? ['code'=>$row['code'],'label'=>$row['label']] : ['code'=>'','label'=>''];
    }

    public static function revision(int $offer, int $block, array $snapshot): string
    {
        return hash('sha256',json_encode([$offer,$block,$snapshot],JSON_THROW_ON_ERROR));
    }

    public static function form(int $offer, int $block, array $data, array $catalog, array $draft = []): array
    {
        $saved = self::snapshot($data);
        $options = FreightPriceUnitCatalog::options($catalog);
        $selected = $saved['code'];
        if ($saved['label'] !== '' && ($options[$selected] ?? null) !== $saved['label']) {
            $options = ['__saved'=>$saved['label'].' (gespeichert)'] + $options;
            $selected = '__saved';
        }
        return [
            'options'=>$options,'saved'=>$saved,
            'selected'=>is_string($draft[self::FIELD] ?? null) ? $draft[self::FIELD] : $selected,
            'revision'=>self::revision($offer,$block,$saved),
            'catalogRevision'=>FreightPriceUnitCatalog::revision($catalog),
        ];
    }

    /**
     * A new import replaces the matrix, so its explicit price basis replaces the label.
     * Runs inside the import transaction on the already validated block; prices stay untouched.
     */
    public static function applyImport(PDO $pdo, int $offer, int $block, ?string $basis, int $actor): void
    {
        if ($block <= 0) return;
        if (!$pdo->inTransaction()) throw new \LogicException('Speichertransaktion erforderlich.');
        $code = self::IMPORT_BASIS_UNITS[(string)$basis] ?? null;
        if ($code === null) return;
        // The import action already validated offer, block and edit lock; only the row is locked here.
        $q = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE id=? AND offer_id=? FOR UPDATE');
        $q->execute([$block,$offer]);
        $raw = $q->fetchColumn();
        if ($raw === false) return;
        $data = json_decode((string)($raw ?: '{}'),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($data)) $data = [];
        $saved = self::snapshot($data);
        $options = FreightPriceUnitCatalog::options(FreightPriceUnitCatalog::read($pdo));
        // An inactive or removed unit must not leave the label of the replaced matrix behind.
        $next = isset($options[$code]) ? ['code'=>$code,'label'=>$options[$code]] : ['code'=>'','label'=>''];
        if ($next === $saved) return;
        $data[self::DATA] = $next;
        $pdo->prepare('UPDATE offer_block_instances SET data_json=?,updated_by=?,updated_at=NOW() WHERE id=? AND offer_id=?')
            ->execute([json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$actor,$block,$offer]);
        $pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,?,?,?,?,NOW())')
            ->execute([$actor,'offer.freight_price_unit.changed','offer',(string)$offer,json_encode(['block_instance_id'=>$block,'source'=>'import','import_price_basis'=>$basis,'before'=>$saved,'after'=>$next],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    }

    public static function save(PDO $pdo, int $offer, int $block, array $post, int $actor): void
    {
        if (!array_key_exists(self::FIELD,$post)) return;
        if (!$pdo->inTransaction()) throw new \LogicException('Speichertransaktion erforderlich.');
        // Further tenants: the offer must belong to the workspace tenant (Paket C-I); previous path unchanged.
        \App\Tenancy\LegacyOfferTenantGate::requireOffer($offer);
        SysadminAccess::allows($pdo,$actor,true);
        if (!Auth::can('offers.edit') || (int)(Auth::user()['id'] ?? 0) !== $actor) throw new DomainException('Zugriff verweigert.');
        $q = $pdo->prepare('SELECT * FROM offers WHERE id=? FOR UPDATE'); $q->execute([$offer]);
        $owner = $q->fetch();
        if (!$owner || OfferEditLockService::isLocked($owner)) throw new DomainException('Das Angebot kann derzeit nicht bearbeitet werden.');
        $row = OfferFreightTextService::block($pdo,$offer,$block,true);
        if (!$row) throw new DomainException('Ungültiger Frachtbaustein.');
        $data = json_decode((string)($row['data_json'] ?: '{}'),true,512,JSON_THROW_ON_ERROR);
        $saved = self::snapshot($data);
        if (!is_string($post[self::FIELD.'_revision'] ?? null)
            || !hash_equals(self::revision($offer,$block,$saved),$post[self::FIELD.'_revision'])) {
            throw new DomainException('Die Preiseinheit wurde inzwischen geändert. Bitte den gespeicherten Stand mit deinen Eingaben vergleichen.');
        }
        $choice = $post[self::FIELD];
        if (!is_string($choice)) throw new DomainException('Bitte eine gültige Preiseinheit wählen.');
        // Keeping a saved choice does not reread the catalog or silently refresh its label.
        if ($choice === '__saved') return;
        $next = ['code'=>'','label'=>''];
        if ($choice !== '') {
            $catalog = FreightPriceUnitCatalog::read($pdo);
            if (!is_string($post[self::FIELD.'_catalog_revision'] ?? null)
                || !hash_equals(FreightPriceUnitCatalog::revision($catalog),$post[self::FIELD.'_catalog_revision'])) {
                throw new DomainException('Die Auswahl der Preiseinheiten wurde inzwischen geändert. Bitte erneut auswählen.');
            }
            $options = FreightPriceUnitCatalog::options($catalog);
            if (!isset($options[$choice])) throw new DomainException('Bitte eine aktive Preiseinheit wählen.');
            $next = ['code'=>$choice,'label'=>$options[$choice]];
        }
        if ($next === $saved) return;
        $data[self::DATA] = $next;
        $pdo->prepare('UPDATE offer_block_instances SET data_json=?,updated_by=?,updated_at=NOW() WHERE id=? AND offer_id=?')
            ->execute([json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$actor,$block,$offer]);
        $pdo->prepare('INSERT INTO audit_logs(user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES(?,?,?,?,?,NOW())')
            ->execute([$actor,'offer.freight_price_unit.changed','offer',(string)$offer,json_encode(['block_instance_id'=>$block,'before'=>$saved,'after'=>$next],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    }
}
