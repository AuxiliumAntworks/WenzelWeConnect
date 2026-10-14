<?php
declare(strict_types=1);
namespace App\Services;
use PDO;

/** Seed missing defaults without duplicating renamed contact areas during deployment. */
final class ContactAreaSeedService
{
    public static function ensureDefaults(PDO $pdo): void
    {
        $insert=$pdo->prepare('INSERT IGNORE INTO wenzel_contact_areas (name,sort_order,is_active,created_at,updated_at)
            SELECT :name,:sort,1,NOW(),NOW() FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM wenzel_contact_areas WHERE name IN (:current,:legacy))');
        foreach ([
            ['Stückgut',10,null],
            ['Teil- und Komplettladung national',20,'LTL/FTL national'],
            ['Teil- und Komplettladung international',30,'LTL/FTL international'],
            ['Intermodal / Schiene',40,null],['Seefracht',50,null],['Luftfracht',60,null],
            ['Sondertransporte',70,null],['Lager',80,null],
        ] as [$name,$sort,$legacy]) {
            $insert->execute([':name'=>$name,':sort'=>$sort,':current'=>$name,':legacy'=>$legacy??$name]);
        }
    }
}
