<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Widerrufsvorbehalt „bis auf Widerruf“ innerhalb der Angebotsgültigkeit (Nutzerauftrag 06.11.2026).
 *
 * Das Datum „Gültig bis“ bleibt maßgeblich. Der Vorbehalt wird je Angebot gespeichert
 * (offers.valid_until_revocable) und je anbietendem Unternehmen freigeschaltet
 * (offer_companies.validity_revocable_*). Im PDF erscheint er ausschließlich bei der Jahresofferte.
 */
final class OfferValidityRevocation
{
    public const DEFAULT_LABEL = 'Gültigkeit';
    public const DEFAULT_TEXT = 'bis auf Widerruf';
    public const COMPANY_COLUMNS = ['validity_revocable_enabled','validity_revocable_default','validity_revocable_label','validity_revocable_text'];
    public const LABEL_MAX = 100;
    public const TEXT_MAX = 255;

    public static function offerReady(PDO $pdo): bool
    {
        return DatabaseSchema::hasColumn($pdo, 'offers', 'valid_until_revocable');
    }

    public static function companyReady(PDO $pdo): bool
    {
        $columns = DatabaseSchema::columns($pdo, 'offer_companies');
        foreach (self::COMPANY_COLUMNS as $column) if (!isset($columns[$column])) return false;
        return true;
    }

    public static function flagged(array $offer): bool
    {
        return !empty($offer['valid_until_revocable']);
    }

    /** Normalised company settings from an offer_companies row (missing columns = feature off). */
    public static function companySettings(?array $company): array
    {
        $label = trim((string)($company['validity_revocable_label'] ?? ''));
        $text = trim((string)($company['validity_revocable_text'] ?? ''));
        return [
            'enabled' => !empty($company['validity_revocable_enabled']),
            'default' => !empty($company['validity_revocable_default']),
            'label' => $label !== '' ? $label : self::DEFAULT_LABEL,
            'text' => $text !== '' ? $text : self::DEFAULT_TEXT,
            'label_raw' => $label,
            'text_raw' => $text,
        ];
    }

    /** Settings of the offering company of an offer; one targeted query, only when the offer is flagged. */
    public static function settingsForOffer(PDO $pdo, array $offer): array
    {
        $companyId = (int)($offer['offer_company_id'] ?? 0);
        if ($companyId < 1 || !self::companyReady($pdo)) return self::companySettings(null);
        $q = $pdo->prepare('SELECT '.implode(',', self::COMPANY_COLUMNS).' FROM offer_companies WHERE id=? LIMIT 1');
        $q->execute([$companyId]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        return self::companySettings($row ?: null);
    }

    /** Display text for lists, detail view and the text variable; empty when not flagged. */
    public static function text(PDO $pdo, array $offer): string
    {
        return self::flagged($offer) ? self::settingsForOffer($pdo, $offer)['text'] : '';
    }

    /**
     * Display texts for a list of offers: one query for the companies of flagged offers only (no N+1).
     * @return array<int,string> offer id => text
     */
    public static function listTexts(PDO $pdo, array $offers): array
    {
        $companies = [];
        foreach ($offers as $offer) if (self::flagged($offer)) $companies[(int)($offer['offer_company_id'] ?? 0)] = true;
        if (!$companies) return [];
        unset($companies[0]);
        $settings = [];
        if ($companies && self::companyReady($pdo)) {
            $ids = array_keys($companies);
            $q = $pdo->prepare('SELECT id,'.implode(',', self::COMPANY_COLUMNS).' FROM offer_companies WHERE id IN ('.implode(',', array_fill(0, count($ids), '?')).')');
            $q->execute($ids);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) $settings[(int)$row['id']] = self::companySettings($row);
        }
        $texts = [];
        foreach ($offers as $offer) {
            if (!self::flagged($offer)) continue;
            $texts[(int)($offer['id'] ?? 0)] = ($settings[(int)($offer['offer_company_id'] ?? 0)] ?? self::companySettings(null))['text'];
        }
        return $texts;
    }

    /** Separate PDF row [label, text] below „Gültig bis“; only for the annual offer template (Jahresofferte). */
    public static function pdfRow(PDO $pdo, array $offer, ?string $templateKind): ?array
    {
        if ($templateKind !== 'annual' || !self::flagged($offer)) return null;
        $settings = self::settingsForOffer($pdo, $offer);
        return [$settings['label'], $settings['text']];
    }

    /**
     * Same PDF row for the tenant PDF path, from the captured stand only (no live read):
     * offer flag from the offer snapshot, label/text from the captured offering company.
     */
    public static function pdfRowFromStand(array $stand): ?array
    {
        $offer = $stand['content']['offer'] ?? [];
        if (\App\Services\OfferPdfTemplateLayout::kindFromStand($stand) !== 'annual' || !self::flagged($offer)) return null;
        $company = $stand['parties']['company'] ?? null;
        if (!is_array($company) || (int)($company['id'] ?? 0) !== (int)($offer['offer_company_id'] ?? -1)) $company = null;
        $settings = self::companySettings($company);
        return [$settings['label'], $settings['text']];
    }

    /** Grouped PDF layouts already carry the heading „Gültigkeit“; repeat a different label only. */
    public static function groupedText(array $row): string
    {
        [$label, $text] = $row;
        return mb_strtolower(trim((string)$label), 'UTF-8') === mb_strtolower(self::DEFAULT_LABEL, 'UTF-8') ? (string)$text : $label.': '.$text;
    }

    /** Form value: only the offer form (marker field) changes the stored flag; other save paths keep it. */
    public static function postedValue(array $post, array $previousOffer, ?array $company): ?int
    {
        if (!isset($post['valid_until_revocable_present'])) return null;
        $requested = !empty($post['valid_until_revocable']);
        if (!$requested) return 0;
        // A disabled company keeps an already stored reservation, but cannot newly set one.
        return (self::companySettings($company)['enabled'] || self::flagged($previousOffer)) ? 1 : 0;
    }

    /**
     * Validated company settings from the settings form.
     * @return array<string,int|string|null>
     */
    public static function cleanCompanyInput(mixed $input): array
    {
        if (!is_array($input) || array_diff(array_keys($input), ['present','enabled','default','label','text'])) {
            throw new \InvalidArgumentException('Ungültige Gültigkeitseinstellungen.');
        }
        $string = static function(mixed $value, int $max): ?string {
            if ($value === null) return null;
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x1f\x7f]/u', $value) || mb_strlen(trim($value)) > $max) {
                throw new \InvalidArgumentException('Bezeichnung oder Text „bis auf Widerruf“ prüfen (Bezeichnung höchstens '.self::LABEL_MAX.', Text höchstens '.self::TEXT_MAX.' Zeichen).');
            }
            $value = trim($value);
            return $value === '' ? null : $value;
        };
        return [
            'validity_revocable_enabled' => !empty($input['enabled']) ? 1 : 0,
            'validity_revocable_default' => !empty($input['default']) ? 1 : 0,
            'validity_revocable_label' => $string($input['label'] ?? null, self::LABEL_MAX),
            'validity_revocable_text' => $string($input['text'] ?? null, self::TEXT_MAX),
        ];
    }
}
