<?php
declare(strict_types=1);
// Nutzerauftrag 10.11.2026: Eine im Angebotsbaustein bewusst geleerte Tabelle (z. B. Zoll) darf
// in PDF/Vorschau nicht wieder mit den Standardzeilen der Bausteinvorlage aufgefüllt werden.
namespace App\Services {
    function redirect(string $url): never { throw new \TableClearedRedirect($url); }
    function current_user_id(): int { return 104; }
    // Company policy is an existing independent boundary; exercise the actual save service.
    final class OfferCompanyService {
        public static function assertOfferBlocksAllowed(\PDO $pdo, int $offerId, ?array $candidate = null): void {}
    }
}
namespace {
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\OfferBlockDataService as Data;
use App\Tenancy\TenantOfferPdfTable;
final class TableClearedRedirect extends RuntimeException {}
$p=$serviceOptionsPdo;
foreach (['group_code','default_display_number','default_data_json'] as $column) {
    $columns=array_column($p->query("PRAGMA table_info('offer_blocks')")->fetchAll(),'name');
    if (!in_array($column,$columns,true)) $p->query('ALTER TABLE offer_blocks ADD COLUMN '.$column.' TEXT');
}
$columns=array_column($p->query("PRAGMA table_info('offer_block_instances')")->fetchAll(),'name');
foreach (['group_code','display_number','title','content','page_hint','edit_status','required_hint','updated_by','updated_at'] as $column) {
    if (!in_array($column,$columns,true)) $p->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column.' TEXT');
}
function tableClearedCheck(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
$templateRows=[['Exportzollabfertigung inkl. 3 HS-Codes','85,-'],['Verrechnung von Auslagen','zzgl. 3 % Fee']];
$templateData=json_encode(['table_headers'=>['Zoll-Dienstleistung','Hinweis'],'table_rows'=>$templateRows],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
$p->exec('DELETE FROM offer_block_instances');
logisticsTestBlock(301,'customs.services',[],0,1,20);
logisticsTestBlock(302,'customs.services',[],0,1,21);
$insert=$p->prepare("INSERT INTO offer_blocks (id,name,code,block_type,config_json,structure_area_key,default_data_json) VALUES (301,'Zoll','customs.services','text','{\"editor\":\"table\",\"customs_block\":true}','general',?)");
$insert->execute([$templateData]);
$p->exec('UPDATE offer_block_instances SET block_id=301, data_json=NULL');
$load=static function(int $id) use ($p,$templateData): array {
    $row=$p->query('SELECT i.*, b.config_json FROM offer_block_instances i JOIN offer_blocks b ON b.id=i.block_id WHERE i.id='.$id)->fetch();
    $row['library_default_data_json']=$templateData;
    return $row;
};
$save=static function(int $id,array $post) use ($p,$load): array {
    $_POST=$post+['save_action'=>'save','edit_status'=>'complete','title'=>'Zoll','content'=>''];
    $redirected=false;
    try { (new App\Services\OfferBlockEditSaveService())->handle($p,1,$id,$load($id),0); }
    catch (TableClearedRedirect) { $redirected=true; }
    tableClearedCheck($redirected,'Speicherweg nicht abgeschlossen');
    return $load($id);
};

// 1. Tabelle im Angebot geleert gespeichert: bleibt in Wenzel- und Mandanten-PDF leer.
$cleared=$save(301,['table_headers_text'=>'','table_rows_text'=>'']);
$raw=json_decode((string)$cleared['data_json'],true);
tableClearedCheck(($raw['table_rows'] ?? null)===[] && ($raw['table_rows_touched'] ?? null)===true,'Geleerte Tabelle nicht als bewusst gespeichert markiert');
tableClearedCheck(Data::instanceData($cleared)['table_rows_touched']===true,'Merker geht beim Laden verloren');
tableClearedCheck(Data::effectiveInstanceData($cleared)['table_rows']===[],'Wenzel-PDF füllt geleerte Tabelle aus der Vorlage auf');
$tenantHtml=(new TenantOfferPdfTable())->render($cleared,$raw);
tableClearedCheck(!str_contains($tenantHtml,'Exportzollabfertigung'),'Mandanten-PDF füllt geleerte Tabelle aus der Vorlage auf');

// 2. Erneutes Speichern ohne Tabellenfeld (anderer Speicherweg) erhält den Merker.
$p->exec("UPDATE offer_block_instances SET title='Zoll' WHERE id=301");
$again=$save(301,[]);
tableClearedCheck(json_decode((string)$again['data_json'],true)['table_rows_touched']===true && Data::effectiveInstanceData($again)['table_rows']===[],'Merker bei Speichern ohne Tabellenfeld verloren');

// 3. Eigene Zeilen werden gespeichert und ausgegeben.
$own=$save(301,['table_headers_text'=>'Leistung | Preis','table_rows_text'=>"Importzoll | 90,-"]);
tableClearedCheck(Data::effectiveInstanceData($own)['table_rows']===[['Importzoll','90,-']],'Eigene Zeilen nicht übernommen');

// 4. Nie im Angebot bearbeitete Tabelle behält den bisherigen Vorlagen-Rückgriff.
$untouched=$load(302);
tableClearedCheck(Data::effectiveInstanceData($untouched)['table_rows']===$templateRows,'Unbearbeitete Tabelle verliert Vorlagenzeilen');
tableClearedCheck(str_contains((new TenantOfferPdfTable())->render($untouched,[]),'Exportzollabfertigung'),'Mandanten-PDF verliert Vorlagenzeilen unbearbeiteter Tabelle');
$legacy=$untouched; $legacy['data_json']=json_encode(['table_headers'=>[''],'table_rows'=>[]]);
tableClearedCheck(Data::effectiveInstanceData($legacy)['table_rows']===$templateRows,'Bestandsdaten ohne Merker verhalten sich anders als bisher');
echo "offer table rows cleared test passed\n";
}
