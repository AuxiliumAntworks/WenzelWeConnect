<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use PDO;

/** Wenzel-Umschaltung Angebote (Nutzerentscheidung W9, 26.11.2026); aufgerufen in TenantAreaReleases::change(). */
final class TenantLegacyNumberAlignment
{
    /**
     * W9: Angebots- und KV-Zähler des Bestandsmandanten (Grundzähler und Jahreszähler) auf mindestens den bisherigen
     * Zählerstand anheben. Sperrt die bisherigen Zählerzeilen, damit keine bisherige Vergabe dazwischen liegt; senkt nie.
     * @return array{0:array,1:array} Zählerstände vorher/nachher für das Freigabeprotokoll
     */
    public static function align(PDO $pdo, int $tenant): array
    {
        $before=[];$after=[];
        foreach(['offers'=>'offer_number_next','cooperations'=>'cooperation_number_next'] as $kind=>$key){
            $s=$pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? FOR UPDATE');$s->execute([$key]);
            $legacy=(int)($s->fetchColumn()?:0);
            $s=$pdo->prepare('SELECT next_value FROM tenant_number_ranges WHERE tenant_id=? AND kind=? FOR UPDATE');$s->execute([$tenant,$kind]);
            $own=$s->fetchColumn();
            if($own===false)continue;
            $before[$kind]=['legacy'=>$legacy,'tenant'=>(int)$own];
            if($legacy>(int)$own)$pdo->prepare('UPDATE tenant_number_ranges SET next_value=? WHERE tenant_id=? AND kind=?')->execute([$legacy,$tenant,$kind]);
            $after[$kind]=['tenant'=>max($legacy,(int)$own)];
        }
        if(DatabaseSchema::tableExists($pdo,'number_range_years')){
            $scope=\App\Services\AnnualNumberSequence::scope($tenant);
            $s=$pdo->prepare("SELECT kind,number_year,next_value FROM number_range_years WHERE scope_key='legacy' AND kind IN ('offers','cooperations') FOR UPDATE");$s->execute();
            foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){
                $q=$pdo->prepare('SELECT next_value FROM number_range_years WHERE scope_key=? AND kind=? AND number_year=? FOR UPDATE');$q->execute([$scope,$row['kind'],$row['number_year']]);
                $own=$q->fetchColumn();$legacy=(int)$row['next_value'];$label=$row['kind'].':'.$row['number_year'];
                $before['years'][$label]=['legacy'=>$legacy,'tenant'=>$own===false?null:(int)$own];
                if($own===false)$pdo->prepare('INSERT INTO number_range_years(scope_key,kind,number_year,initial_value,next_value) VALUES(?,?,?,?,?)')->execute([$scope,$row['kind'],$row['number_year'],$legacy,$legacy]);
                elseif($legacy>(int)$own)$pdo->prepare('UPDATE number_range_years SET next_value=? WHERE scope_key=? AND kind=? AND number_year=?')->execute([$legacy,$scope,$row['kind'],$row['number_year']]);
                $after['years'][$label]=['tenant'=>max($legacy,$own===false?0:(int)$own)];
            }
        }
        return [$before,$after];
    }
}
