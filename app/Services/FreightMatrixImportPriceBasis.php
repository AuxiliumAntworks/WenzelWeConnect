<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\DatabaseSchema;
use PDO;
use RuntimeException;

/** Persist an explicit import choice without reinterpreting any existing tariff prices. */
final class FreightMatrixImportPriceBasis
{
    public static function record(PDO $pdo,int $setId,?string $basis): void
    {
        if(!in_array($basis,['FP','VP','PP','GW'],true))return;
        if(!DatabaseSchema::cachedHasColumn($pdo,'freight_tariff_sets','import_price_basis')){
            if($basis==='VP')throw new RuntimeException('Für unveränderte Sendungspreise bitte zuerst Migration 431 (Frachtmatrix-Preisbasis) ausführen. Es wurden keine Preise übernommen.');
            return;
        }
        $pdo->prepare('UPDATE freight_tariff_sets SET import_price_basis=? WHERE id=?')->execute([$basis,$setId]);
    }
    public static function snapshot(PDO $pdo,int $matrixId,array $set): void
    {
        $basis=$set['import_price_basis']??null;
        if(!in_array($basis,['FP','VP','PP','GW'],true))return;
        if(!DatabaseSchema::cachedHasColumn($pdo,'offer_freight_matrices','import_price_basis')){
            if($basis==='VP')throw new RuntimeException('Die Angebotskopie benötigt Migration 431 (Frachtmatrix-Preisbasis).');
            return;
        }
        $pdo->prepare('UPDATE offer_freight_matrices SET import_price_basis=? WHERE id=?')->execute([$basis,$matrixId]);
    }
    public static function label(?string $basis): string
    {
        return match($basis){'VP'=>'Sendungspreise','FP'=>'Palettenpreise','PP'=>'Paketpreise','GW'=>'Gewichtsabhängige Frachtmatrix',default=>''};
    }
}
