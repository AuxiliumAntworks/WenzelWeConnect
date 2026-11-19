<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use PDO;
use RuntimeException;

final class OfferBlockTemplateService
{
    public static function currentLibrarySnapshot(array $block, array $post, ?int $userId, ?string $reloadedAt = null): array {
        // v1190: Aktuelle Bausteinvorlage einer bestehenden Angebotsinstanz laden.
        $libraryBlock = $block;
        if (array_key_exists('library_default_data_json', $block)) {
            $libraryBlock['default_data_json'] = (string)($block['library_default_data_json'] ?? '');
        }
        if (array_key_exists('library_default_content', $block)) {
            $libraryBlock['default_content'] = (string)($block['library_default_content'] ?? '');
        }
        if (array_key_exists('library_code', $block)) {
            $libraryBlock['code'] = (string)($block['library_code'] ?? ($block['block_code'] ?? ''));
            $libraryBlock['block_code'] = (string)($block['library_code'] ?? ($block['block_code'] ?? ''));
        }
        if (array_key_exists('library_default_title', $block)) {
            $libraryBlock['default_title'] = (string)($block['library_default_title'] ?? '');
        }
        if (array_key_exists('library_default_text_align', $block)) {
            $libraryBlock['default_text_align'] = (string)($block['library_default_text_align'] ?? 'left');
        } elseif (array_key_exists('default_text_align', $block)) {
            $libraryBlock['default_text_align'] = (string)($block['default_text_align'] ?? 'left');
        }
        if (array_key_exists('library_default_page_break_before', $block)) {
            $libraryBlock['default_page_break_before'] = (int)($block['library_default_page_break_before'] ?? 0);
        }
        if (array_key_exists('library_default_page_break_after', $block)) {
            $libraryBlock['default_page_break_after'] = (int)($block['library_default_page_break_after'] ?? 0);
        }

        $editor = \App\Services\OfferBlockEditorRegistry::kind($libraryBlock);
        $data = \App\Services\OfferBlockDataService::defaultDataWithEditor($libraryBlock, $editor, $post);
        $data['editor'] = $editor;
        $data['loaded_from_block'] = true;
        $data['template_reloaded_at'] = ($reloadedAt ?? date('c'));
        $data['template_reloaded_by'] = $userId;

        $before = !empty($libraryBlock['default_page_break_before']);
        $after = !empty($libraryBlock['default_page_break_after']);
        $data['page_break_before'] = $before;
        $data['page_break_after'] = $after;
        $data['page_break_mode'] = $before && $after ? 'before_after' : ($before ? 'before' : ($after ? 'after' : 'none'));
        $data['keep_together'] = \App\Services\OfferBlockPageFlowService::defaultKeepTogether($libraryBlock);
        $data['text_align'] = \App\Services\OfferTextAlignmentService::normalize($libraryBlock['default_text_align'] ?? 'left');

        return $data;
    }

    public static function reloadInstanceFromCurrentLibrary(PDO $pdo, int $offerId, int $blockInstanceId, array $block, array $post, ?int $userId): void {
        if ($offerId <= 0 || $blockInstanceId <= 0) {
            throw new RuntimeException('Bausteinvorlage konnte nicht geladen werden: Angebot oder Baustein fehlt.');
        }
        if (empty($block['block_id'])) {
            throw new RuntimeException('Dieser Angebotsbaustein ist mit keiner Bausteinvorlage verknüpft.');
        }

        $data = self::currentLibrarySnapshot($block, $post, $userId);
        // An explicit intro reload is the chosen content for the current profile.
        // Otherwise page maintenance treats the fresh snapshot as uninitialized
        // and immediately replaces it with the automatic text template.
        if (($block['library_code'] ?? $block['block_code'] ?? '') === 'intro.signature'
            || ($block['library_group_code'] ?? '') === 'intro'
            || ($block['block_type'] ?? '') === 'intro_text') {
            $data['auto_intro_template_profile'] = OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId)
                ? 'daily_price' : 'standard';
            $data['auto_intro_template_manually_edited'] = true;
        }
        $content = (string)($block['library_default_content'] ?? '');
        if (($block['library_code'] ?? $block['block_code'] ?? '') === 'intro.signature'
            || ($block['library_group_code'] ?? '') === 'intro'
            || ($block['block_type'] ?? '') === 'intro_text') {
            $content = OfferIntroTemplateContent::forOffer($pdo, $offerId) ?? $content;
        }
        if (\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) {
            $data = array_replace($data, [
                'editor'=>'free_text',
                'system_content'=>'customer_payment_terms',
                'content_mode'=>'variables',
                'default_edit_status'=>'complete',
                'loaded_from_block'=>true,
            ]);
            $content = \App\Services\OfferPaymentTermsService::contentTemplate();
        }
        [$data, $content] = OfferServiceSections::instanceDefaults($block, $data, $content, OfferServiceSections::separated($block));
        // Nutzerauftrag 11.11.2026: Bausteinstandard laden übernimmt den aktuellen Leistungskatalog ins Angebot.
        $data = OfferServiceCatalogSnapshot::withSnapshot($block, $data);
        $dataJson = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($dataJson === false) {
            throw new RuntimeException('Aktuelle Bausteinvorlage konnte nicht serialisiert werden: '.json_last_error_msg());
        }

        $title = trim((string)($block['library_default_title'] ?? ''));
        if ($title === '') { $title = trim((string)($block['library_name'] ?? $block['title'] ?? '')); }

        $set = ['title=:title', 'content=:content', 'data_json=:data_json', 'updated_by=:updated_by', 'updated_at=NOW()'];
        $params = [
            ':title' => $title,
            ':content' => $content,
            ':data_json' => $dataJson,
            ':updated_by' => $userId,
            ':id' => $blockInstanceId,
            ':offer_id' => $offerId,
        ];

        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'block_code') && trim((string)($block['library_code'] ?? '')) !== '') {
            $set[] = 'block_code=:block_code';
            $params[':block_code'] = (string)$block['library_code'];
        }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'group_code') && array_key_exists('library_group_code', $block)) {
            $set[] = 'group_code=:group_code';
            $params[':group_code'] = $block['library_group_code'] ?? null;
        }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'display_number') && trim((string)($block['library_default_display_number'] ?? '')) !== '') {
            $set[] = 'display_number=:display_number';
            $params[':display_number'] = (string)$block['library_default_display_number'];
        }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'document_sort_order') && array_key_exists('library_sort_order', $block)) {
            $set[] = 'document_sort_order=:document_sort_order';
            $params[':document_sort_order'] = (int)($block['library_sort_order'] ?? 100);
        }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'structure_area') && trim((string)($block['library_structure_area_key'] ?? '')) !== '') {
            $set[] = 'structure_area=:structure_area';
            $params[':structure_area'] = (string)$block['library_structure_area_key'];
        }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'page_break_before')) {
            $set[] = 'page_break_before=:page_break_before';
            $params[':page_break_before'] = !empty($block['library_default_page_break_before']) ? 1 : 0;
        }
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances', 'page_break_after')) {
            $set[] = 'page_break_after=:page_break_after';
            $params[':page_break_after'] = !empty($block['library_default_page_break_after']) ? 1 : 0;
        }

        $sql = 'UPDATE offer_block_instances SET '.implode(', ', $set).' WHERE id=:id AND offer_id=:offer_id LIMIT 1';
        $pdo->prepare($sql)->execute($params);

        Audit::log('offer.block.template.reloaded', $userId, 'offer_block', (string)$blockInstanceId, [
            'offer_id' => $offerId,
            'block_id' => (int)($block['block_id'] ?? 0),
            'block_code' => (string)($block['library_code'] ?? $block['block_code'] ?? ''),
        ]);
    }

    /** @return list<string> */
    public static function mandatoryCodes(): array {
        // Zahlungsbedingungen stammen direkt aus dem Kundenstamm und werden per
        // Variable in die Offertbedingungen eingebettet; ein eigener Baustein ist nicht nötig.
        return ['logistics.services'];
    }

    /** @param list<array<string,mixed>> $blocks @return list<array<string,mixed>> */
    public static function withMandatoryBlocks(PDO $pdo, array $blocks): array {
        $present = [];
        foreach ($blocks as $block) { $present[(string)($block['code'] ?? $block['library_code'] ?? '')] = true; }
        $missing = array_values(array_filter(self::mandatoryCodes(), static fn(string $code): bool => empty($present[$code])));
        if (!$missing || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_blocks')) { return $blocks; }
        $placeholders = implode(',', array_fill(0, count($missing), '?'));
        $stmt = $pdo->prepare('SELECT * FROM offer_blocks WHERE code IN ('.$placeholders.') AND is_active=1');
        $stmt->execute($missing);
        foreach ($stmt->fetchAll() ?: [] as $block) { $blocks[] = $block; }
        return $blocks;
    }
}
