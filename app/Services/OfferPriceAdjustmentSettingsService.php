<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use Throwable;

final class OfferPriceAdjustmentSettingsService
{
    public function handle(): void
    {
    require_login(); Auth::requirePermission('offers.price_adjustments'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Services\FreightMatrixCatalogService::requireReady(); $pdo=Database::pdo();
    $preview=[];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        csrf_check();
        $percent=(float)str_replace(',', '.', (string)($_POST['adjustment_percent'] ?? '0'));
        $decimals=max(0,min(4,(int)($_POST['round_to_decimals'] ?? 2)));
        $country=strtoupper(substr(trim((string)($_POST['country_code'] ?? '')),0,2));
        $setId=(int)($_POST['tariff_set_id'] ?? 0);
        $applyMatrices=isset($_POST['apply_to_matrices']); $applyBlocks=isset($_POST['apply_to_block_defaults']); $applyOfferBlocks=isset($_POST['apply_to_offer_blocks']); $applyFreight=isset($_POST['apply_to_offer_freight_lines']); $applySvs=isset($_POST['apply_to_svs']); $applyServices=isset($_POST['apply_to_service_options']);
        $where='1=1'; $params=[]; if($country!==''){ $where.=' AND s.country_code=:country'; $params[':country']=$country; } if($setId>0){ $where.=' AND s.id=:set_id'; $params[':set_id']=$setId; }
        $counts=['matrix_prices'=>0,'matrices'=>0,'block_defaults'=>0,'offer_blocks'=>0,'freight_lines'=>0,'svs_rows'=>0,'service_options'=>0];
        if($applyMatrices){ $st=$pdo->prepare('SELECT COUNT(*) FROM freight_tariff_prices p JOIN freight_tariff_sets s ON s.id=p.tariff_set_id WHERE '.$where); $st->execute($params); $counts['matrix_prices']=(int)$st->fetchColumn(); $st=$pdo->prepare('SELECT COUNT(DISTINCT s.id) FROM freight_tariff_prices p JOIN freight_tariff_sets s ON s.id=p.tariff_set_id WHERE '.$where); $st->execute($params); $counts['matrices']=(int)$st->fetchColumn(); }
        if($applyBlocks && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks','default_data_json')){ $counts['block_defaults']=(int)$pdo->query('SELECT COUNT(*) FROM offer_blocks WHERE default_data_json IS NOT NULL AND default_data_json<>""')->fetchColumn(); }
        if($applyOfferBlocks && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_instances','data_json')){ $counts['offer_blocks']=(int)$pdo->query('SELECT COUNT(*) FROM offer_block_instances WHERE data_json IS NOT NULL AND data_json<>""')->fetchColumn(); }
        if($applyFreight && \App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_freight_tariff_lines')){ $counts['freight_lines']=(int)$pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines')->fetchColumn(); }
        if($applySvs && \App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_svs_insurance_scale')){ $counts['svs_rows']=(int)$pdo->query('SELECT COUNT(*) FROM offer_svs_insurance_scale WHERE price_per_shipment IS NOT NULL')->fetchColumn(); }
        if($applyServices && \App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_service_options')){ if($country!==''){ $svcCount=$pdo->prepare('SELECT COUNT(*) FROM offer_service_options WHERE price_value IS NOT NULL AND price_mode<>"on_request" AND (countries_json IS NULL OR JSON_LENGTH(countries_json)=0 OR JSON_CONTAINS(countries_json, JSON_QUOTE(:country)))'); $svcCount->execute([':country'=>$country]); $counts['service_options']=(int)$svcCount->fetchColumn(); } else { $counts['service_options']=(int)$pdo->query('SELECT COUNT(*) FROM offer_service_options WHERE price_value IS NOT NULL AND price_mode<>"on_request"')->fetchColumn(); } }
        if (($_POST['mode'] ?? '') === 'apply' && abs($percent) > 0.0001) {
            $pdo->beginTransaction();
            try{
                $pdo->prepare('INSERT INTO price_adjustment_runs (title,adjustment_percent,scope,country_code,tariff_set_id,apply_to_matrices,apply_to_block_defaults,apply_to_offer_blocks,apply_to_offer_freight_lines,apply_to_svs,round_to_decimals,note,created_by,created_at) VALUES (:title,:percent,"all",:country,:set_id,:m,:b,:ob,:fl,:svs,:dec,:note,:uid,NOW())')->execute([':title'=>trim((string)($_POST['title'] ?? 'Preisanpassung')), ':percent'=>$percent, ':country'=>$country ?: null, ':set_id'=>$setId ?: null, ':m'=>$applyMatrices?1:0, ':b'=>$applyBlocks?1:0, ':ob'=>$applyOfferBlocks?1:0, ':fl'=>$applyFreight?1:0, ':svs'=>$applySvs?1:0, ':dec'=>$decimals, ':note'=>trim((string)($_POST['note'] ?? '')), ':uid'=>current_user_id()]);
                $runId=(int)$pdo->lastInsertIdForTable('price_adjustment_runs');
                if($applyMatrices){ $sql='UPDATE freight_tariff_prices p JOIN freight_tariff_sets s ON s.id=p.tariff_set_id SET p.net_price=ROUND(p.net_price*(1+(:pct/100)), '.$decimals.'), p.updated_at=NOW() WHERE '.$where; $st=$pdo->prepare($sql); $st->execute(array_merge([':pct'=>$percent],$params)); }
                if($applyBlocks && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_blocks','default_data_json')){ $rows=$pdo->query('SELECT id, default_data_json FROM offer_blocks WHERE default_data_json IS NOT NULL AND default_data_json<>""')->fetchAll(); $upd=$pdo->prepare('UPDATE offer_blocks SET default_data_json=:json, updated_by=:uid, updated_at=NOW() WHERE id=:id'); $changedRows=0; foreach($rows as $r){ $c=0; $json=\App\Services\PriceAdjustmentService::applyJson($r['default_data_json'],$percent,$decimals,$c); if($c>0){$upd->execute([':json'=>$json, ':uid'=>current_user_id(), ':id'=>$r['id']]); $changedRows++;}} $counts['block_defaults']=$changedRows; }
                if($applyOfferBlocks && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_block_instances','data_json')){ $rows=$pdo->query('SELECT id, data_json FROM offer_block_instances WHERE data_json IS NOT NULL AND data_json<>""')->fetchAll(); $upd=$pdo->prepare('UPDATE offer_block_instances SET data_json=:json, updated_by=:uid, updated_at=NOW() WHERE id=:id'); $changedRows=0; foreach($rows as $r){ $c=0; $json=\App\Services\PriceAdjustmentService::applyJson($r['data_json'],$percent,$decimals,$c); if($c>0){$upd->execute([':json'=>$json, ':uid'=>current_user_id(), ':id'=>$r['id']]); $changedRows++;}} $counts['offer_blocks']=$changedRows; }
                if($applyFreight){ $pdo->exec('UPDATE offer_freight_tariff_lines SET net_price=ROUND(net_price*(1+('.$percent.'/100)), '.$decimals.'), net_total=ROUND(net_total*(1+('.$percent.'/100)), '.$decimals.'), updated_by='.(int)current_user_id().', updated_at=NOW()'); }
                if($applySvs){ $pdo->exec('UPDATE offer_svs_insurance_scale SET price_per_shipment=ROUND(price_per_shipment*(1+('.$percent.'/100)), '.$decimals.'), updated_at=NOW() WHERE price_per_shipment IS NOT NULL'); }
                if($applyServices && \App\Core\DatabaseSchema::cachedTableExists($pdo,'offer_service_options')){ if($country!==''){ $svcUpd=$pdo->prepare('UPDATE offer_service_options SET price_value=ROUND(price_value*(1+(:pct/100)), '.$decimals.'), updated_at=NOW() WHERE price_value IS NOT NULL AND price_mode<>"on_request" AND (countries_json IS NULL OR JSON_LENGTH(countries_json)=0 OR JSON_CONTAINS(countries_json, JSON_QUOTE(:country)))'); $svcUpd->execute([':pct'=>$percent, ':country'=>$country]); } else { $svcUpd=$pdo->prepare('UPDATE offer_service_options SET price_value=ROUND(price_value*(1+(:pct/100)), '.$decimals.'), updated_at=NOW() WHERE price_value IS NOT NULL AND price_mode<>"on_request"'); $svcUpd->execute([':pct'=>$percent]); } }
                $pdo->prepare('UPDATE price_adjustment_runs SET affected_matrices=:matrices, affected_matrix_prices=:matrix_prices, affected_block_defaults=:block_defaults, affected_offer_blocks=:offer_blocks, affected_offer_freight_lines=:freight_lines, affected_svs_rows=:svs_rows WHERE id=:id')->execute([':matrices'=>$counts['matrices'], ':matrix_prices'=>$counts['matrix_prices'], ':block_defaults'=>$counts['block_defaults'], ':offer_blocks'=>$counts['offer_blocks'], ':freight_lines'=>$counts['freight_lines'], ':svs_rows'=>$counts['svs_rows'], ':id'=>$runId]);
                $pdo->commit(); redirect('/system/offers/price-adjustments?saved=1');
            } catch(Throwable $e){ if($pdo->inTransaction()){$pdo->rollBack();} redirect('/system/offers/price-adjustments?error=apply'); }
        }
        $preview=$counts;
    }
    $sets=$pdo->query('SELECT id,country_code,name,pallet_type_name,max_weight_from_kg,max_weight_to_kg,max_weight_kg FROM freight_tariff_sets ORDER BY country_code,name')->fetchAll();
    $runs=\App\Core\DatabaseSchema::cachedTableExists($pdo,'price_adjustment_runs') ? $pdo->query('SELECT r.*, u.name AS user_name FROM price_adjustment_runs r LEFT JOIN users u ON u.id=r.created_by ORDER BY r.created_at DESC LIMIT 20')->fetchAll() : [];
        $countryOptions = CountryCatalogService::options($pdo);
        echo (new \App\Views\ViewRenderer())->render('settings/price-adjustments', get_defined_vars());
    }
}

