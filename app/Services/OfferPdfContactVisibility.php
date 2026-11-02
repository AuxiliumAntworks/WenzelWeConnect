<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** PDF-only projection; persisted blocks and contact assignments are never changed. */
final class OfferPdfContactVisibility
{
    public const OPTIONS = ['show'=>'Anzeigen', 'hide'=>'Ausblenden'];

    public static function mode(array $template): string
    {
        $mode = $template['pdf_contact_blocks_mode'] ?? 'show';
        if (!is_string($mode) || !array_key_exists($mode, self::OPTIONS)) {
            throw new \DomainException('Ungültige PDF-Kontaktbausteineinstellung.');
        }
        return $mode;
    }

    public static function forOffer(PDO $pdo, array $offer): string
    {
        $id = (int)($offer['template_id'] ?? 0);
        if ($id < 1 || !DatabaseSchema::cachedHasColumn($pdo, 'offer_templates', 'pdf_contact_blocks_mode')) return 'show';
        $query = $pdo->prepare('SELECT pdf_contact_blocks_mode FROM offer_templates WHERE id=?');
        $query->execute([$id]);
        return self::mode($query->fetch(PDO::FETCH_ASSOC) ?: []);
    }

    public static function fromStand(array $stand): string
    {
        $id = (int)($stand['content']['offer']['template_id'] ?? 0);
        return self::mode($stand['catalogs']['template'][$id] ?? []);
    }

    public static function blocks(array $blocks, string $mode): array
    {
        self::mode(['pdf_contact_blocks_mode'=>$mode]);
        if ($mode === 'show') return $blocks;
        return array_values(array_filter($blocks, static function(array $block): bool {
            if (OfferContactBlockService::isGroup($block) || OfferBlockEditorRegistry::isContactPlaceholder($block)) return false;
            if (OfferBlockEditorRegistry::kind($block) !== 'acceptance_signature') return true;
            // Retain explicitly frozen placements from before the contact assignment.
            $area = trim((string)($block['_structure_area'] ?? $block['structure_fixed_area_key'] ?? $block['library_structure_area_key'] ?? $block['structure_area_key'] ?? ''));
            return $area !== '' && $area !== 'contact_acceptance';
        }));
    }
}
