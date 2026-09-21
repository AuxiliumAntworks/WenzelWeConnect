<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_catalog_category_bootstrap.php';

use App\Services\OfferBlockCatalogDataService;
use App\Services\OfferStructureService;
use App\Services\OfferBlockOrderingService;
use App\Services\OfferLogisticsContextService;
use App\Services\OfferContactBlockService;
use App\Views\ViewRenderer;

$pdo = categoryCatalogPdo();
$pdo->exec("UPDATE offer_blocks SET structure_area_key='terms', default_display_number='999' WHERE id=10");
$pdo->exec("UPDATE offer_blocks SET structure_area_key='road_destination' WHERE id=11");
$pdo->exec("UPDATE offer_blocks SET structure_area_key='road_freight' WHERE id=12");
$pdo->exec("UPDATE offer_structure_rules SET sort_order=5 WHERE area_key='terms'");
$pdo->exec("UPDATE offer_structure_rules SET sort_order=115 WHERE area_key='road_freight'");
$pdo->exec("UPDATE offer_structure_rules SET sort_order=125 WHERE area_key='road_destination'");
OfferStructureService::rules(true);
$_GET = [];
$data = (new OfferBlockCatalogDataService())->load($pdo);
categorySame([10,12,11],array_map('intval',array_column($data['blocks'],'id')),'Catalog ignored configured main/child ordering.');
categorySame('10',$data['blockStructureNumbers'][10],'Catalog displayed historical library number.');
$html = (new ViewRenderer())->render('settings/blocks',$data + ['blocksSupportDeletion'=>true]);
categorySame(true,str_contains($html,'w-block-chip green">10</span>'),'Structure number missing from catalog.');
$_GET = ['group_code'=>'terms'];
$filtered = (new OfferBlockCatalogDataService())->load($pdo);
foreach ($filtered['blocks'] as $block) {
    categorySame($data['blockStructureNumbers'][(int)$block['id']],$filtered['blockStructureNumbers'][(int)$block['id']],'Filtering renumbered a structure area.');
}

// The exact preparation consumed by PDF data and the logistics PDF renderer.
$blocks = [orderingTestBlock(1,'logistics.services',1),orderingTestBlock(2,'route.destinations',2,1),orderingTestBlock(3,'freight.table',3,1),orderingTestBlock(4,'terms.a',999)];
$blocks[1]['structure_manual_order'] = 1;
$prepared = OfferBlockOrderingService::prepareInstances($blocks);
categorySame([4,1,3,2],array_column($prepared,'id'),'PDF preparation let stored position override global structure.');
categorySame([3,2],array_column(OfferLogisticsContextService::pdfChildren($prepared,$prepared[1]),'id'),'PDF logistics output reverted child order.');
$pdo->exec("UPDATE offer_structure_rules SET sort_order=1 WHERE area_key='contact_booking'");
OfferStructureService::rules(true);
categorySame(['booking','company','persons'],array_keys(OfferContactBlockService::orderedSectionLabels()),'Contact PDF fallback kept a fixed order.');
echo "offer catalog and PDF structure order test passed\n";
