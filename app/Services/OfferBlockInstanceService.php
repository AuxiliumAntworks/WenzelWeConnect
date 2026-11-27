<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

/** Reads and writes stored instance data and creates instances from block templates. */
final class OfferBlockInstanceService
{
    public static function setValue(PDO $pdo, int $blockInstanceId, string $key, mixed $value): void {
        if ($blockInstanceId <= 0 || $key === '') { return; }
        try {
            $stmt = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$blockInstanceId]);
            $raw = (string)($stmt->fetchColumn() ?: '');
            $data = [];
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) { $data = $decoded; }
            }
            $data[$key] = $value;
            $upd = $pdo->prepare('UPDATE offer_block_instances SET data_json=:data, updated_at=NOW() WHERE id=:id');
            $upd->execute([':data'=>json_encode($data, JSON_UNESCAPED_UNICODE), ':id'=>$blockInstanceId]);
        } catch (Throwable) {}
    }

    public static function data(PDO $pdo, int $blockInstanceId): array {
        if ($blockInstanceId <= 0) { return []; }
        try {
            $stmt = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$blockInstanceId]);
            $raw = (string)($stmt->fetchColumn() ?: '');
            if ($raw === '') { return []; }
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) { return []; }
    }

    public static function create(PDO $pdo, array $block, int $offerId, int $sort, ?int $actorId, ?string $pageHint = null, ?string $structureArea = null): void {
        $insertArea = OfferStructureBlockSettings::insertionArea($pdo, (int)$block['id']);
        $baseColumns = [
            'offer_id' => ':offer_id',
            'block_id' => ':block_id',
            'block_code' => ':block_code',
            'title' => ':title',
            'content' => ':content',
            'data_json' => ':data_json',
            'page_hint' => ':page_hint',
            'sort_order' => ':sort_order',
            'is_enabled' => '1',
            'created_by' => ':created_by',
            'updated_by' => ':updated_by',
            'created_at' => 'NOW()',
            'updated_at' => 'NOW()',
        ];

        $instanceDefaultData = \App\Services\OfferBlockDataService::defaultData($block);
        // Nutzerentscheidung 23.11.2026: Frachtmatrix nur im Angebot – keine Matrix aus der Bibliothek übernehmen.
        if (is_array($instanceDefaultData) && !empty($instanceDefaultData['freight_tariff_set_id'])) { $instanceDefaultData['freight_tariff_set_id'] = 0; }
        $instanceContent = $block['default_content'] ?? null;
        if (OfferServiceOptionsService::isTransitTimeBlock($block) || OfferServiceOptionsService::isAdditionalServicesBlock($block)) {
            $separated = OfferServiceSections::forOffer($pdo, $offerId);
            [$instanceDefaultData, $instanceContent] = OfferServiceSections::instanceDefaults($block, $instanceDefaultData, $instanceContent, $separated);
        }

        if (OfferPdfDocumentService::isIntroBlock($block + ['block_code'=>$block['code'] ?? ''])) {
            $instanceContent = OfferIntroTemplateContent::forOffer($pdo, $offerId) ?? $instanceContent;
        }
        if (OfferServiceOptionsService::isAdditionalServicesBlock($block)) {
            $instanceDefaultData['service_parameter_texts'] = OfferServiceParameterTexts::current($pdo);
        }
        if (\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) {
            $instanceContent = \App\Services\OfferPaymentTermsService::contentTemplate();
            $instanceDefaultData = array_replace($instanceDefaultData, [
                'editor'=>'free_text',
                'system_content'=>'customer_payment_terms',
                'content_mode'=>'variables',
                'default_edit_status'=>'complete',
                'loaded_from_block'=>true,
            ]);
        }
        if (\App\Services\OfferContactBlockService::isGroup($block)) {
            $instanceDefaultData['editor'] = 'contact_group';
            $instanceDefaultData['loaded_from_block'] = true;
            $instanceDefaultData['contact_child_ids'] = $instanceDefaultData['contact_child_ids'] ?? [];
            $instanceDefaultData['contact_child_ids_touched'] = !empty($instanceDefaultData['contact_child_ids_touched']);
        }
        if (\App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block)) {
            $instanceDefaultData['editor'] = 'contact_placeholder';
            $instanceDefaultData['is_locked'] = true;
            $instanceDefaultData['placeholder_source'] = $instanceDefaultData['placeholder_source'] ?? \App\Services\OfferBlockEditorRegistry::contactPlaceholderDefaultSource($block);
            $instanceDefaultData['loaded_from_block'] = true;
        }
        if (CustomerInsuranceStatusService::forOffer($pdo, $offerId, (string)$block['code'])) {
            $insuranceBlock = $block + ['block_code' => (string)$block['code']];
            $post = ['content' => (string)($instanceContent ?? '')];
            if ((string)$block['code'] === 'surcharge.svs') {
                $post['svs_prohibited_customer_present'] = '1';
                $post['svs_prohibited_customer'] = '1';
                [$instanceContent, $instanceDefaultData] = OfferSvsProhibitedCustomerService::forSave($insuranceBlock, [], $instanceDefaultData, $post);
            } else {
                $post['lvs_prohibited_customer_present'] = '1';
                $post['lvs_prohibited_customer'] = '1';
                [$instanceContent, $instanceDefaultData] = OfferLvsProhibitedCustomerService::forSave($insuranceBlock, [], $instanceDefaultData, $post);
            }
        }
        // Nutzerauftrag 11.11.2026: Leistungskatalog beim Anlegen ins Angebot übernehmen (Laufzeiten, Zusatzleistungen, Zuschläge).
        $instanceDefaultData = OfferServiceCatalogSnapshot::withSnapshot(['block_code' => (string)($block['code'] ?? '')], $instanceDefaultData);
        if (!isset($instanceDefaultData['text_align'])) {
            $instanceDefaultData['text_align'] = \App\Services\OfferTextAlignmentService::normalize($block['default_text_align'] ?? 'left');
        }
        if (!isset($instanceDefaultData['page_break_mode'])) {
            $before = !empty($block['default_page_break_before']);
            $after = !empty($block['default_page_break_after']);
            $instanceDefaultData['page_break_mode'] = $before && $after ? 'before_after' : ($before ? 'before' : ($after ? 'after' : 'none'));
        }
        if (!isset($instanceDefaultData['keep_together'])) {
            $instanceDefaultData['keep_together'] = \App\Services\OfferBlockPageFlowService::defaultKeepTogether($block);
        }
        $params = [
            ':offer_id' => $offerId,
            ':block_id' => (int)$block['id'],
            ':block_code' => (string)$block['code'],
            ':title' => ($block['default_title'] ?: $block['name']),
            ':content' => $instanceContent,
            ':data_json' => json_encode($instanceDefaultData, JSON_UNESCAPED_UNICODE),
            ':page_hint' => $pageHint,
            ':sort_order' => $sort,
            ':created_by' => $actorId,
            ':updated_by' => $actorId,
        ];

        $instanceColumns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'offer_block_instances');
        if (isset($instanceColumns['structure_area'])) {
            $baseColumns['structure_area'] = ':structure_area';
            $params[':structure_area'] = $insertArea ?? $structureArea ?? \App\Services\OfferStructureService::area($block);
        }
        if ($insertArea !== null && isset($instanceColumns['structure_fixed_area_key'])) {
            $baseColumns['structure_fixed_area_key'] = ':structure_fixed_area_key';
            $params[':structure_fixed_area_key'] = $insertArea;
        }
        if (isset($instanceColumns['group_code'])) {
            $baseColumns['group_code'] = ':group_code';
            $params[':group_code'] = $block['group_code'] ?? null;
        }
        if (isset($instanceColumns['sector_code'])) {
            $baseColumns['sector_code'] = ':sector_code';
            $params[':sector_code'] = $block['sector_code'] ?? 'general';
        }
        if (isset($instanceColumns['display_number'])) {
            $baseColumns['display_number'] = ':display_number';
            $params[':display_number'] = $block['default_display_number'] ?? null;
        }
        if (isset($instanceColumns['document_sort_order'])) {
            $baseColumns['document_sort_order'] = ':document_sort_order';
            $params[':document_sort_order'] = (int)($block['sort_order'] ?? $sort);
        }
        if (isset($instanceColumns['edit_status'])) {
            $baseColumns['edit_status'] = ':edit_status';
            $params[':edit_status'] = \App\Services\OfferBlockEditStatusService::defaultForBlock($block);
        }
        if (isset($instanceColumns['page_break_before'])) {
            $baseColumns['page_break_before'] = ':page_break_before';
            $params[':page_break_before'] = (int)($block['default_page_break_before'] ?? 0);
        }
        if (isset($instanceColumns['page_break_after'])) {
            $baseColumns['page_break_after'] = ':page_break_after';
            $params[':page_break_after'] = (int)($block['default_page_break_after'] ?? 0);
        }

        $columns = array_keys($baseColumns);
        $values = array_values($baseColumns);
        $sql = 'INSERT INTO offer_block_instances (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ')';
        $pdo->prepare($sql)->execute($params);
    }

    public static function ensureDefaults(PDO $pdo, int $offerId, ?int $actorId): void {
        if (!OfferBlockReadinessService::blocks($pdo)) {
            return;
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=:id');
        $stmt->execute([':id'=>$offerId]);
        if ((int)$stmt->fetchColumn() > 0) {
            return;
        }

        if (OfferServiceGroupPolicy::ready($pdo)) {
            $blocks=$pdo->query("SELECT * FROM offer_blocks WHERE is_active=1 AND code IN ('cover.customer','intro.signature','wenzel.contact_group','wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder') ORDER BY sort_order,id")->fetchAll();
        } else {
        $blocks = $pdo->query('SELECT * FROM offer_blocks WHERE is_required=1 AND is_active=1 ORDER BY sort_order')->fetchAll();
        }
        $sort = 10;
        foreach ($blocks as $block) {
            $config = \App\Services\OfferBlockDataService::config($block);
            $pageHint = isset($config['page']) ? 'Seite '.$config['page'] : (isset($config['page_from']) ? 'ab Seite '.$config['page_from'] : null);
            self::create($pdo, $block, $offerId, $sort, $actorId, $pageHint, OfferServiceGroupPolicy::ready($pdo) ? (new OfferStructureLayout(OfferStructureService::defaultRules()))->area($block) : null);
            $sort += 10;
        }
    }
}
