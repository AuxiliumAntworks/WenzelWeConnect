<?php
declare(strict_types=1);
require __DIR__.'/offer_block_catalog_category_bootstrap.php';
$pdo=categoryCatalogPdo();
$pdo->exec("INSERT INTO offer_structure_rules(area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active,created_at,updated_at) SELECT 'contact_acceptance','Schriftliche Angebotsannahme','contact_container',MAX(sort_order)+10,1,0,1,'2026-11-02','2026-11-02' FROM offer_structure_rules WHERE parent_key='contact_container'");
$pdo->exec("INSERT INTO offer_block_groups VALUES(5,'acceptance_signature','Schriftliche Angebotsannahme','',264,1)");
foreach([
 [20,'wenzel.contact_group','Kontakt','contact_group','contact_container'],
 [21,'wenzel.contact_placeholder','Unternehmen','contact_placeholder','contact_company'],
 [22,'wenzel.contact_persons_placeholder','Ansprechpartner','contact_placeholder','contact_persons'],
 [23,'wenzel.booking_contact_placeholder','Auftragskontakt','contact_placeholder','contact_booking'],
 [24,'custom.acceptance_signature.annahme','Schriftliche Angebotsannahme','acceptance_signature','contact_acceptance'],
] as [$id,$code,$name,$editor,$area])categoryTestBlock($pdo,['id'=>$id,'code'=>$code,'name'=>$name,'group_code'=>$editor==='acceptance_signature'?'acceptance_signature':'company_contact','config_json'=>json_encode(['editor'=>$editor]),'structure_area_key'=>$area]);
$_GET=[];$data=(new App\Services\OfferBlockCatalogDataService())->load($pdo);
ob_start();extract($data);$blocksSupportDeletion=false;
$baseline=getenv('WECONNECT_ACCEPTANCE_BASELINE_VIEW');
require ($baseline ?: dirname(__DIR__,2).'/app/Views/settings/blocks.php');
$html=ob_get_clean();
if (($GLOBALS['fixture_back']??null)!==['/system/settings/offers','Zurück zu den Einstellungen'])throw new RuntimeException('Header back action changed');
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
echo '<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system">'.$html.'</body></html>';
