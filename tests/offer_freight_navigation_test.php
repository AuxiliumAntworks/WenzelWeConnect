<?php
declare(strict_types=1);

namespace App\Services {
    function redirect(string $url): never { throw new \NavigationRedirect($url); }
    function current_user_id(): int { return 42; }
    // Isolate successor lookup; saving and scoped SQL updates run unchanged.
    final class OfferStructureService {
        public static int $next = 7772;
        public static function previousBlockId(\PDO $pdo, int $offerId, int $blockId): int {
            if ($offerId !== 535 || $blockId !== 7771) throw new \RuntimeException('Wrong previous navigation scope');
            return self::$next;
        }
        public static function nextBlockId(\PDO $pdo, int $offerId, int $blockId): int {
            if ($offerId !== 535 || $blockId !== 7771) throw new \RuntimeException('Wrong navigation scope');
            return self::$next;
        }
    }
}
namespace {
    require __DIR__.'/../app/bootstrap.php';
    use App\Services\OfferBlockNavigationService as Navigation;
    use App\Services\OfferFreightSaveService;
    use App\Services\OfferStructureService;
    final class NavigationRedirect extends RuntimeException {}
    function navigationSame(mixed $expected, mixed $actual): void {
        if ($expected !== $actual) throw new RuntimeException(json_encode([$expected, $actual]));
    }

    foreach ([0, 7772] as $nextId) {
        navigationSame('/system/offers/freight?offer_id=535&block_instance_id=7771', Navigation::nextUrl(535,7771,$nextId,true));
        foreach ([false,true] as $completed) {
            navigationSame('/system/offers/freight?offer_id=535&block_instance_id=7771&saved=1', Navigation::nextUrl(535,7771,$nextId,true,true,$completed));
        }
    }
    navigationSame('/system/offers/block-edit/?offer_id=535&id=7772&saved=1&from_previous=1&previous_id=7771&previous_completed=1',Navigation::nextUrl(535,7771,7772,false,true,true));
    navigationSame('/system/offers/show?id=535&saved=1&last_block=1&block_completed=1',Navigation::nextUrl(535,7771,0,false,true,true));

    $pdo = method_exists(PDO::class, 'connect') ? PDO::connect('sqlite::memory:') : new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    if (method_exists($pdo, 'createFunction')) {
        $pdo->createFunction('NOW',fn()=>'2026-09-25 12:00:00');
    } else {
        $pdo->sqliteCreateFunction('NOW',fn()=>'2026-09-25 12:00:00');
    }
    $pdo->exec('CREATE TABLE offer_freight_tariff_lines (id INTEGER PRIMARY KEY, offer_id INTEGER, block_instance_id INTEGER, net_price REAL, net_total REAL, quantity REAL, note TEXT, updated_by INTEGER, updated_at TEXT)');
    $pdo->exec('INSERT INTO offer_freight_tariff_lines VALUES (1,535,7771,10,20,2,NULL,NULL,NULL),(2,535,8888,30,30,1,NULL,NULL,NULL),(3,536,7771,40,40,1,NULL,NULL,NULL)');
    foreach ([
        ['save_offer_matrix_and_previous',7770,'/system/offers/block-edit/?offer_id=535&id=7770&saved=1'],
        ['save_offer_matrix_and_previous',0,'/system/offers/show?id=535&saved=1'],
        ['save_offer_matrix_and_next',7772,'/system/offers/block-edit/?offer_id=535&id=7772&saved=1&from_previous=1&previous_id=7771'],
        ['save_offer_matrix_and_next',0,'/system/offers/show?id=535&saved=1&last_block=1'],
        ['save_offer_matrix_and_close',7772,'/system/offers/show?id=535&freight_matrix_saved=1'],
        ['save_offer_matrix',7772,'/system/offers/freight?offer_id=535&block_instance_id=7771&tariff_set_id=0&customer_matrix_saved=1#customer-matrix'],
    ] as [$action,$next,$url]) {
        OfferStructureService::$next=$next;
        $_POST=['action'=>'save_offer_matrix','matrix_submit_action'=>$action,'offer_line_price'=>[1=>'12,50',2=>'999',3=>'999']];
        try {
            (new OfferFreightSaveService())->handle($pdo,535,7771,0);
        } catch (NavigationRedirect $redirect) {
            navigationSame($url,$redirect->getMessage());
        }
        navigationSame(12.5,(float)$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id=1')->fetchColumn());
        navigationSame(25.0,(float)$pdo->query('SELECT net_total FROM offer_freight_tariff_lines WHERE id=1')->fetchColumn());
        navigationSame(30.0,(float)$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id=2')->fetchColumn());
        navigationSame(40.0,(float)$pdo->query('SELECT net_price FROM offer_freight_tariff_lines WHERE id=3')->fetchColumn());
    }
    echo "offer freight navigation test passed\n";
}
