<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Presentation values of an already authorized template, never inferred from its name. */
final class OfferPdfTemplateLayout
{
    public const OPTIONS = ['inherit'=>'Einstellung des Einleitungsbausteins', 'separate'=>'Immer auf getrennten Seiten', 'combined'=>'Immer gemeinsam auf einer Seite'];

    public static function mode(array $template): string
    {
        $mode = $template['pdf_cover_intro_mode'] ?? 'inherit';
        if (!is_string($mode) || !array_key_exists($mode, self::OPTIONS)) throw new \DomainException('Ungültige PDF-Vorlageneinstellung.');
        return $mode;
    }

    public static function forOffer(PDO $pdo, array $offer): string
    {
        $id = (int)($offer['template_id'] ?? 0);
        if ($id < 1 || !DatabaseSchema::cachedHasColumn($pdo, 'offer_templates', 'pdf_cover_intro_mode')) return 'inherit';
        $q = $pdo->prepare('SELECT pdf_cover_intro_mode FROM offer_templates WHERE id=?');
        $q->execute([$id]);
        return self::mode($q->fetch(PDO::FETCH_ASSOC) ?: []);
    }

    public static function fromStand(array $stand): string
    {
        $id = (int)($stand['content']['offer']['template_id'] ?? 0);
        return self::mode($stand['catalogs']['template'][$id] ?? []);
    }

    public static function kindForOffer(PDO $pdo, array $offer): ?string
    {
        $id = (int)($offer['template_id'] ?? 0);
        if ($id < 1 || !DatabaseSchema::cachedHasColumn($pdo, 'offer_templates', 'pdf_layout_key')) return null;
        $q = $pdo->prepare('SELECT pdf_layout_key FROM offer_templates WHERE id=?');
        $q->execute([$id]);
        $kind = $q->fetchColumn();
        return in_array($kind, ['annual', 'daily'], true) ? $kind : null;
    }

    public static function kindFromStand(array $stand): ?string
    {
        $id = (int)($stand['content']['offer']['template_id'] ?? 0);
        $kind = $stand['catalogs']['template'][$id]['pdf_layout_key'] ?? null;
        return in_array($kind, ['annual', 'daily'], true) ? $kind : null;
    }

    public static function separate(string $mode, bool $blockSeparate): bool
    {
        return match ($mode) {
            'inherit' => $blockSeparate,
            'separate' => true,
            'combined' => false,
            default => throw new \DomainException('Ungültige PDF-Vorlageneinstellung.'),
        };
    }
}
