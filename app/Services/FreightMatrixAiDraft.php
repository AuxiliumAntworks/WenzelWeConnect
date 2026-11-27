<?php
declare(strict_types=1);
namespace App\Services;
use App\Auth\Auth;
use App\Tenancy\LegacyOfferAccess;
use PDO;
use RuntimeException;

/** Session-local reviewed imports, bound to actor, role view, offer/block and its current data. */
final class FreightMatrixAiDraft
{
    public static function context(int $offer,int $block): array
    {
        return ['actor'=>(int)($_SESSION['user_id']??0),'role'=>Auth::viewAsRoleId(),
            'origin'=>Auth::impersonationOriginUserId(),'workspace'=>$_SESSION['tenant_workspace']??[],
            'offer'=>$offer,'block'=>$block];
    }
    public static function snapshot(PDO $pdo,int $offer,int $block,bool $lock=false): string
    {
        $suffix=$lock&&$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $q=$pdo->prepare('SELECT * FROM offers WHERE id=?'.$suffix);$q->execute([$offer]);$o=$q->fetch(PDO::FETCH_ASSOC);
        if(!$o||OfferEditLockService::isLocked($o))throw new RuntimeException('Das Angebot ist nicht mehr bearbeitbar.',422);
        $b=[];if($block>0){$q=$pdo->prepare('SELECT * FROM offer_block_instances WHERE id=? AND offer_id=?'.$suffix);$q->execute([$block,$offer]);$b=$q->fetch(PDO::FETCH_ASSOC);if(!$b)throw new RuntimeException('Der Baustein gehört nicht zum Angebot.',422);}
        $q=$pdo->prepare('SELECT * FROM offer_freight_tariff_lines WHERE offer_id=? AND '.($block>0?'block_instance_id=?':'block_instance_id IS NULL').' ORDER BY id'.$suffix);
        $q->execute($block>0?[$offer,$block]:[$offer]);
        return hash('sha256',json_encode([$o,$b,$q->fetchAll(PDO::FETCH_ASSOC)],JSON_THROW_ON_ERROR));
    }
    public static function remember(int $offer,int $block,array $draft): string
    {
        if(session_status()!==PHP_SESSION_ACTIVE)throw new RuntimeException('Die Sitzung ist abgelaufen.',422);
        $drafts=$_SESSION['freight_matrix_ai_drafts']??[];
        $drafts=array_filter($drafts,static fn($d)=>is_array($d)&&($d['expires']??0)>time());
        while(count($drafts)>=3)array_shift($drafts);
        $token=bin2hex(random_bytes(24));$drafts[$token]=$draft+['context'=>self::context($offer,$block),'expires'=>time()+1800];
        $_SESSION['freight_matrix_ai_drafts']=$drafts;return $token;
    }
    public static function get(mixed $token,int $offer,int $block): array
    {
        $d=is_string($token)?($_SESSION['freight_matrix_ai_drafts'][$token]??null):null;
        if(!is_array($d)||($d['expires']??0)<=time()||$d['context']!==self::context($offer,$block))throw new RuntimeException('Die KI-Vorschau ist abgelaufen oder gehört zu einem anderen Angebotskontext. Bitte erneut erkennen.',422);
        return $d;
    }
    public static function assertForWrite(PDO $pdo,int $offer,int $block,mixed $token): void
    {
        if(!$pdo->inTransaction())throw new \LogicException('KI-Importprüfung benötigt die Schreibtransaktion.');
        LegacyOfferAccess::requireLegacy();
        if(!Auth::can('offers.edit'))throw new RuntimeException('Die Bearbeitungsberechtigung besteht nicht mehr.',403);
        $d=self::get($token,$offer,$block);
        if(!hash_equals($d['snapshot'],self::snapshot($pdo,$offer,$block,true)))throw new RuntimeException('Das Angebot oder seine Matrix wurde seit der Vorschau geändert. Bitte erneut erkennen; parallele Änderungen bleiben erhalten.',422);
        if(($d['price_contract_version']??null)===3){
            // Neuer Importablauf: Lage erneut prüfen; das Ergebnis muss der bestätigten Vorschau entsprechen.
            $checked=(new FreightMatrixLayoutImport(new FreightMatrixAiGrid($d['source'])))->validate($d['layout'],$d['post']['matrix_import_price_basis'],$d['zone_kind']);
            if(empty($checked['ok'])||!hash_equals(self::fingerprint($d['preview']),self::fingerprint($checked)))throw new RuntimeException('Die Importdaten stimmen nicht mehr mit der Vorschau überein.',422);
            foreach($d['post'] as $key=>$value){if($key==='excel_matrix_data')continue;if(($_POST[$key]??null)!==$value)throw new RuntimeException('Der Importkontext wurde nach der Vorschau verändert.',422);}
            return;
        }
        if(($d['price_contract_version']??null)!==2)throw new RuntimeException('Die Preislogik wurde aktualisiert. Bitte die Matrix erneut erkennen und die unveränderten Quellpreise prüfen.',422);
        $checked=FreightMatrixPalletToll::recognized($d['source'],$d['post']['matrix_import_price_basis']) ?? (new FreightMatrixAiValidation(new FreightMatrixAiGrid($d['source'])))->validate($d['mapping'],$d['post']['matrix_import_price_basis']);
        if(!hash_equals($checked['canonical'],(string)($_POST['excel_matrix_data']??'')))throw new RuntimeException('Die Importdaten stimmen nicht mehr mit der Vorschau überein.',422);
        foreach($d['post'] as $key=>$value){if($key==='excel_matrix_data')continue;if(($_POST[$key]??null)!==$value)throw new RuntimeException('Der Importkontext wurde nach der Vorschau verändert.',422);}
    }
    public static function recordWrite(PDO $pdo,int $offer,int $block,int $set,string $token): void
    {
        if(!$pdo->inTransaction())throw new \LogicException('Importprotokoll benötigt die Schreibtransaktion.');
        $d=self::get($token,$offer,$block);
        $data=['offer_id'=>$offer,'block_instance_id'=>$block,'tariff_set_id'=>$set,'price_basis'=>$d['post']['matrix_import_price_basis'],'source_sha256'=>hash('sha256',$d['source'])];
        if(isset($d['source_image']['sha256'])){$data['source_type']='screenshot';$data['image_sha256']=$d['source_image']['sha256'];}
        if(($d['price_contract_version']??null)===3){$data['flow']='layout';$data['zone_kind']=$d['zone_kind'];}
        if(isset($d['mapping'])&&in_array($d['mapping']['matrix_type'],['pallet_quantity','loading_meter','destination_quantity'],true)){
            $prefixes=$perUnits=[];
            foreach($d['mapping']['tiers'] as $tier){
                $label=(string)($tier['label_cell']['t']??'');
                $prefixes[]=OfferFreightRowLabelService::isFrom($label)?'ab':(OfferFreightRowLabelService::isUntil($label)?'bis':'');
                $perUnits[]=OfferFreightRowLabelService::isPerUnit($label)?'1':'0';
            }
            // Nutzerentscheidung 26.11.2026: enthält die Quelle „je <Lademittel>“, gilt diese Kennzeichnung je Zeile.
            $explicitPerUnit=in_array('1',$perUnits,true);
            if(array_filter($prefixes)||$explicitPerUnit){
                $read=$pdo->prepare('SELECT price_row_id, MIN(sort_order) row_order FROM offer_freight_tariff_lines WHERE offer_id=? AND tariff_set_id=? AND '.($block>0?'block_instance_id=?':'block_instance_id IS NULL').' GROUP BY price_row_id ORDER BY row_order, price_row_id');
                $read->execute($block>0?[$offer,$set,$block]:[$offer,$set]);$ids=$read->fetchAll(PDO::FETCH_COLUMN);
                if(count($ids)!==count($prefixes))throw new RuntimeException('Die importierten Mengenstaffeln stimmen nicht mit der Vorschau überein.',422);
                $from=$until=$perUnit=[];
                foreach($ids as $i=>$id){$from[(int)$id]=$prefixes[$i]==='ab'?'1':'0';$until[(int)$id]=$prefixes[$i]==='bis'?'1':'0';$perUnit[(int)$id]=$perUnits[$i];}
                OfferFreightRowLabelService::save($pdo,$offer,$block,$set,$from,$d['context']['actor'],$until,$explicitPerUnit?$perUnit:null);
            }
        }
        // Do not use the best-effort Audit::log: an unrecorded AI import must roll back.
        $q=$pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,new_data,created_at) VALUES (?,?,?,?,?,CURRENT_TIMESTAMP)');
        $q->execute([$d['context']['actor'],'freight.matrix.ai.imported','offer',(string)$offer,json_encode($data,JSON_THROW_ON_ERROR)]);
    }
    /** Speicherrelevante Teile eines Importergebnisses (ohne Hinweise und Land, die nachträglich ergänzt werden). */
    public static function fingerprint(array $validation): string
    {
        return hash('sha256',json_encode([$validation['schema']??'',$validation['zone_numbers']??[],$validation['rows']??[],$validation['metadata']??[]],JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION));
    }
    public static function forget(string $token): void {unset($_SESSION['freight_matrix_ai_drafts'][$token]);}
}
