<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferPdfDataService
{
    public static function recipientOffer(PDO $pdo, array $offer): array {
        try { return \App\Services\CustomerAddressService::applyOfferRecipient($pdo, $offer); } catch (Throwable) { return $offer; }
    }

    public static function coverContacts(array $offer): array {
        return OfferContactPdfDefaults::coverContacts(\App\Core\Database::pdo(),$offer);
    }

    public static function coverData(array $offer, ?array $processorContact, ?array $salesContact): array {
        $customerLogoPath = \App\Services\StoredAssetService::customerLogo(['customer_logo_path' => (string)($offer['customer_logo_path'] ?? '')]);
        $customerLines = OfferPdfDocumentService::coverCustomerLines($offer);
        $customerName = trim((string)($offer['customer_name'] ?? ''));
        $customerNameLineCount = OfferPdfDocumentService::coverCustomerNameLineCount($offer);
        $countryName = OfferPdfDocumentService::coverCountryName($offer['country_code'] ?? '');
        $addressParts = array_filter([
            trim((string)($offer['street'] ?? '')),
            trim((string)($offer['street_addition'] ?? '')),
            trim(trim((string)($offer['zip'] ?? '') . ' ' . (string)($offer['city'] ?? ''))),
            $countryName,
        ], static fn($v) => $v !== '');
        $coverAddress = implode(', ', $addressParts);
        $processorLines = OfferPdfDocumentService::coverContactLines($processorContact);
        $salesLines = OfferPdfDocumentService::coverContactLines($salesContact);
        $customerLogoLimits = OfferCustomerLogoService::forOffer($offer);
        $pdo=\App\Core\Database::optionalPdo();
        $salesOrderMailEmails=$pdo && !empty($offer['id'])?OfferSalesOrderMailService::coverEmails($pdo,(int)$offer['id']):[];
        $coverProcessorLabel=OfferContactPdfDefaults::coverProcessorLabel($pdo ? OfferContactPdfDefaults::forTemplate($pdo,(int)($offer['template_id']??0)) : []);
        return compact('coverProcessorLabel','salesOrderMailEmails','customerLogoLimits', 'customerLogoPath', 'customerLines', 'customerNameLineCount', 'customerName', 'addressParts', 'coverAddress', 'processorContact', 'salesContact', 'processorLines', 'salesLines');
    }

    public static function loadSecuringHtml(PDO $pdo, array $offer): string {
        try { return LoadSecuringService::offerPdfHtml($pdo, $offer); } catch (Throwable $e) {
            error_log('Offer load securing PDF rendering failed: '.$e->getMessage());
            return '';
        }
    }

    public static function rows(PDO $pdo, int $offerId, ?int $actorId): array {
        $result = ['blocks'=>[], 'freight'=>[]];
        $stageAt = microtime(true);

        // v1159: PDF-Erzeugung gegen unvollständige ältere Kontakt-Gesamtbausteine absichern.
        // Bei bestehenden Angeboten kann der Parent "Kontakt" vorhanden sein, während die
        // technischen Platzhalter für Ansprechpartner/Auftragskontakt noch fehlen. Dann würde
        // der PDF-Renderer diese Bereiche nicht andrucken. Die Sicherung erzeugt nur fehlende
        // Kontakt-Child-Instanzen zum bestehenden Kontakt-Parent; andere Angebotsbereiche bleiben
        // unverändert.
        try {
            if ($offerId > 0) {
                OfferContactBlockService::ensureChildren($pdo, $offerId, $actorId);
            }
        } catch (Throwable) {}
        $stageAt = OfferPdfGenerationService::debugStage($offerId, 'contact-children', $stageAt);

        try {
            // Wichtig: Die PDF-Ausgabe darf nicht nur auf die gespeicherte alte
            // display_number vertrauen. Seit die Hauptnummer aus der früheren Kategorienlogik
            // kommt, muss auch im PDF die Nummerierung aus offer_block_groups
            // abgeleitet werden. Sonst stimmen Ansicht/Admin und PDF auseinander.
            $order = is_callable('App\\Core\\DatabaseSchema::hasColumn') && \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_block_instances','document_sort_order')
                ? 'obi.document_sort_order, obi.sort_order, obi.id'
                : 'obi.sort_order, obi.id';
            $defaultTextAlignSelect = (is_callable('App\\Core\\DatabaseSchema::hasColumn') && \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'default_text_align'))
                ? ', ob.default_text_align AS default_text_align'
                : ', NULL AS default_text_align';
            $structureAreaSelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_blocks', 'structure_area_key')
                ? ', ob.structure_area_key AS library_structure_area_key'
                : ', NULL AS library_structure_area_key';
            $stmt = $pdo->prepare('SELECT
                    obi.*,
                    ob.name AS library_name,
                    ob.code AS library_code,
                    ob.block_type,
                    ob.config_json,
                    ob.default_data_json AS library_default_data_json,
                    ob.default_content AS library_default_content
                    '.$defaultTextAlignSelect.$structureAreaSelect.',
                    ob.group_code AS library_group_code,
                    ob.default_display_number AS library_default_display_number,
                    COALESCE(gi.default_number_prefix, gb.default_number_prefix) AS group_default_number_prefix,
                    COALESCE(gi.sort_order, gb.sort_order) AS group_sort_order,
                    COALESCE(gi.code, gb.code) AS resolved_group_code
                FROM offer_block_instances obi
                LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
                LEFT JOIN offer_block_groups gi ON gi.code = NULLIF(obi.group_code, "")
                LEFT JOIN offer_block_groups gb ON gb.code = NULLIF(ob.group_code, "")
                WHERE obi.offer_id=:id AND obi.is_enabled=1
                ORDER BY '.$order);
            $stmt->execute([':id'=>$offerId]);
            $blocks = $stmt->fetchAll();

            foreach ($blocks as &$block) {
                if (trim((string)($block['resolved_group_code'] ?? '')) !== '') {
                    $block['group_code'] = trim((string)$block['resolved_group_code']);
                } elseif (trim((string)($block['group_code'] ?? '')) === '' && trim((string)($block['library_group_code'] ?? '')) !== '') {
                    $block['group_code'] = $block['library_group_code'];
                }
                if (\App\Services\OfferBlockNumberingService::isUnnumbered($block)) {
                    $block['display_number'] = '';
                } elseif (trim((string)($block['display_number'] ?? '')) === '' && trim((string)($block['library_default_display_number'] ?? '')) !== '') {
                    $block['display_number'] = $block['library_default_display_number'];
                }
            }
            unset($block);

            if ($blocks) {
                // v572: PDF und Angebotsansicht verwenden dieselbe kanonische Struktur,
                // Nummerierung und Reihenfolge. Keine separate PDF-Sortierlogik mehr.
                $blocks = \App\Services\OfferBlockOrderingService::prepareInstances($blocks);
            }

            $result['blocks'] = $blocks;
        } catch (Throwable) {}
        $stageAt = OfferPdfGenerationService::debugStage($offerId, 'blocks', $stageAt);

        try {
            if (\App\Services\FreightMatrixCatalogService::tariffReady()) {
                $fl=$pdo->prepare('SELECT l.*, s.name AS tariff_name, s.country_code, s.country_scope, s.tariff_basis, s.pallet_type_code, s.pallet_type_name, s.loading_equipment_code, s.loading_equipment_name, s.pallet_height_cm, s.max_weight_from_kg, s.max_weight_to_kg, s.max_weight_kg, z.zone_name, z.zone_number, z.description AS zone_description, z.sort_order AS zone_sort_order, r.row_label, r.sort_order AS row_sort_order
                    FROM offer_freight_tariff_lines l
                    LEFT JOIN freight_tariff_sets s ON s.id=l.tariff_set_id
                    LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id
                    LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id
                    WHERE l.offer_id=:id ORDER BY l.sort_order,l.id');
                $fl->execute([':id'=>$offerId]);
                $result['freight'] = $fl->fetchAll();
            }
        } catch (Throwable) {}
        $stageAt = OfferPdfGenerationService::debugStage($offerId, 'freight', $stageAt);

        $result = OfferPdfPresentationService::prepareRows($pdo, $result, $offerId);
        OfferPdfGenerationService::debugStage($offerId, 'rows-presentation', $stageAt);
        return $result;
    }
}
