<?php
declare(strict_types=1);

namespace App\Core {
    // Isolate connection failures without attempting a real database connection.
    final class Database { public static function optionalPdo(): ?\PDO { try { return self::pdo(); } catch (\Throwable) { return null; } }
        public static int $calls = 0;
        public static function pdo(): \PDO {
            self::$calls++;
            throw new \RuntimeException('Fixture: PLZ database unavailable.');
        }
    }
}

namespace {
    require __DIR__.'/../app/Services/FreightMatrixFormatService.php';
    require __DIR__.'/../app/Services/FreightZoneLabelService.php';
    require __DIR__.'/../app/Services/FreightMatrixCatalogService.php';
    require __DIR__.'/../app/Services/OfferFreightPdfDataService.php';

    use App\Core\Database;
    use App\Services\OfferFreightPdfDataService as Data;

    if (Data::matrixGroups([]) !== [] || Database::$calls !== 0) {
        throw new \RuntimeException('An empty matrix must not open a PLZ connection.');
    }
    foreach ([801, 0] as $zoneId) {
        $groups = Data::matrixGroups([['tariff_set_id'=>50,'zone_id'=>$zoneId,'zone_number'=>1,
            'zone_name'=>'Größe & Süd','price_row_id'=>701,'customer_matrix_row_label'=>'1 EUP',
            'net_price'=>100.25,'currency'=>'EUR']]);
        $group = $groups['set_50'];
        $zone = reset($group['zones']);
        $cell = reset($group['cells'][701]);
        if ($zone['plz'] !== '' || $zone['label'] !== 'Größe & Süd' || $cell['price'] !== 100.25) {
            throw new \RuntimeException('A PLZ connection failure changed the stored matrix content.');
        }
    }
    if (Database::$calls !== 2) {
        throw new \RuntimeException('Missing PLZ resolution attempted additional connections.');
    }
    echo "offer freight PDF connection fallback test passed\n";
}
