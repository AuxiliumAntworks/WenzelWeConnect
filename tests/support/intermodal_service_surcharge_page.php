<?php
declare(strict_types=1);
/*
 * Browser-/Integrationsgerüst Intermodal-Zuschläge (05.11.2026): synthetische SQLite-Daten, echte Views.
 * Modi: settings [edit-id] (Einstellungen → Leistungen), settings-save (POST aus STDIN, Ausgabe JSON der Zeile),
 *       offer (Baustein „Zuschläge“ der Leistungsgruppe Intermodal als Angebotskopie), offer-save (POST aus STDIN).
 */
define('SERVICE_SEARCH_TEST_NO_RENDER',true);
require __DIR__.'/offer_service_search_page.php';

$mode=$argv[1] ?? 'settings';
$serviceOptionsPdo->query('ALTER TABLE offer_service_options ADD COLUMN relation_calculation TEXT');
$serviceOptionsPdo->exec('CREATE TABLE IF NOT EXISTS offer_service_categories (code TEXT PRIMARY KEY,name TEXT,description TEXT,sort_order INT,is_active INT,created_at TEXT,updated_at TEXT)');
$serviceOptionsPdo->exec("INSERT INTO offer_service_categories VALUES ('piece_goods','Stückgut','',10,1,NULL,NULL),('ltl','Teilladung','',20,1,NULL,NULL),('ftl','Komplettladung','',30,1,NULL,NULL),('warehouse','Lager','',40,1,NULL,NULL),('intermodal','Intermodal','',50,1,NULL,NULL)");
$insert=$serviceOptionsPdo->prepare("INSERT INTO offer_service_options (id,title,service_type,category_code,category_codes_json,countries_json,price_value,minimum_value,is_active,description,transit_time,price_mode,linked_service_option_id,price_note,scale_json,sort_order,relation_calculation) VALUES (?,?,'surcharge','intermodal','[\"intermodal\"]','[]',?,?,1,?,'',?,0,'','[]',?,?)");
$insert->execute([30,'Infrastrukturbeitrag','3.00','10.00','Beitrag zur Schieneninfrastruktur.','percent_freight',10,'per_relation']);
$insert->execute([31,'ADR-Zuschlag','45.00','','Gefahrgut gemäß ADR; ADR je Relation hat Vorrang.','absolute',20,null]);

if ($mode==='settings' || $mode==='settings-save') {
    if ($mode==='settings-save') {
        parse_str(stream_get_contents(STDIN),$_POST);$_SERVER['REQUEST_METHOD']='POST';
        try { (new \App\Services\OfferServicesSettingsService())->handle('/system/settings/services'); }
        catch (\LogicException $redirect) {
            $row=$serviceOptionsPdo->query('SELECT id,title,category_codes_json,price_mode,relation_calculation FROM offer_service_options WHERE title='.$serviceOptionsPdo->quote((string)($_POST['title'] ?? '')).' ORDER BY id DESC LIMIT 1')->fetch();
            echo json_encode(['redirect'=>$redirect->getMessage(),'row'=>$row],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        }
        return;
    }
    $_GET['edit']=(string)($argv[2] ?? '30');$_SERVER['REQUEST_METHOD']='GET';
    (new \App\Services\OfferServicesSettingsService())->handle('/system/settings/services');
    return;
}

// Leistungsgruppe Intermodal mit Intermodal-Baustein und Zuschlagsbaustein.
foreach (['service_group_kind TEXT','service_group_id INTEGER','block_id INTEGER','title TEXT','structure_parent_id INTEGER','structure_manual_order INTEGER','structure_area TEXT'] as $column) {
    try { $serviceOptionsPdo->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column); } catch (\PDOException) {}
}
$relations=[
    ['from_terminal'=>['name'=>'Terminal Wels'],'to_terminal'=>['name'=>'Terminal Duisburg Logport'],'vice_versa'=>'1',
     'prices'=>[['fixed_slot'=>'0','load_state'=>'loaded','price'=>'1.000,00'],['fixed_slot'=>'1','load_state'=>'empty','price'=>'200']]],
];
$blockInsert=$serviceOptionsPdo->prepare('INSERT INTO offer_block_instances (id,offer_id,block_code,data_json,structure_parent_id,service_group_id,service_group_kind,document_sort_order,sort_order,is_enabled) VALUES (?,?,?,?,?,?,?,?,?,1)');
$blockInsert->execute([200,1,'logistics.services','{}',0,null,'intermodal',1,1]);
$blockInsert->execute([201,1,'intermodal.delivery',json_encode(['intermodal'=>['entry_mode'=>'ftl_terminals','ftl_relations'=>$relations]],JSON_THROW_ON_ERROR),200,200,null,2,2]);
$blockInsert->execute([202,1,'surcharge.catalog','{}',200,200,null,3,3]);
$block=['id'=>202,'offer_id'=>1,'block_code'=>'surcharge.catalog','title'=>'Zuschläge'];
$data=['service_options_source'=>'offer_snapshot','service_options'=>\App\Services\OfferServiceOptionsService::additionalServicesSnapshotForBlock($block)];
if ($mode==='offer-save') {
    parse_str(stream_get_contents(STDIN),$post);
    echo json_encode(\App\Services\OfferServiceOptionsService::additionalOptionsFromPost($block,$data,$post),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    return;
}
$form=\App\Services\OfferServiceOptionsService::formData($data['service_options'],'service',$block,$data);
page_start('Baustein bearbeiten','Synthetisches Angebot · Leistungsgruppe Intermodal');
echo '<form method="post" action="/save"><div class="uk-grid-small" uk-grid>'.\App\Views\OfferServiceOptionsRenderer::optionsFormHtml($form).'</div><button class="uk-button w-primary uk-margin-top" type="submit">Baustein speichern</button></form>';
echo '<script src="/assets/admin/accordion-sort.js"></script>';
page_end();
