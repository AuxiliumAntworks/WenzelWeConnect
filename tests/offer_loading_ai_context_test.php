<?php
declare(strict_types=1);
namespace App\Services {
    final class SpotPriceRequestService {
        public static array $requested = [];
        public static function customerMasterAddresses(\PDO $pdo, int $id): array { self::$requested[]=$id; return [['name'=>'Kunde '.$id,'city'=>'Zeltweg','street'=>'Teststraße','zip'=>'8740','country'=>'AT','email'=>'private','secret'=>'private']]; }
    }
    final class LoadEquipmentCatalogService { public static function labels(\PDO $pdo): array { return ['EUR'=>'Europalette']; } }
}
namespace App\Tenancy {
    // Previous path: the tenant check (Paket C-II-b1) has no effect; its own behaviour is covered by the browser test.
    final class LegacyOfferTenantGate { public static array $checked = []; public static function requireBlock(int $offer, int $block): void { self::$checked[] = [$offer, $block]; } }
}
namespace {
    require __DIR__.'/../app/Services/OfferLoadingImportContextService.php';
    $pdo=new PDO('sqlite::memory:');
    $pdo->exec('CREATE TABLE offers (id INT,customer_id INT); CREATE TABLE offer_block_instances (id INT,offer_id INT,is_enabled INT); INSERT INTO offers VALUES (1,10),(2,20); INSERT INTO offer_block_instances VALUES (11,1,1),(12,1,0),(21,2,1),(13,1,NULL)');
    $service=new \App\Services\OfferLoadingImportContextService();
    foreach ([11,13] as $id) {
        $context=$service->load($pdo,1,$id);
        if ($context['addresses'][0]['name'] !== 'Kunde 10' || isset($context['addresses'][0]['email']) || isset($context['addresses'][0]['secret'])) throw new RuntimeException('Address context leak');
    }
    foreach ([[1,21],[1,12],[99,11],[1,999]] as [$offer,$block]) {
        try { $service->load($pdo,$offer,$block); throw new LogicException('Invalid context accepted'); }
        catch (RuntimeException $e) { if ($e->getCode() !== 404) throw $e; }
    }
    if (\App\Services\SpotPriceRequestService::$requested !== [10,10]) throw new RuntimeException('Unexpected customer queried');
    if (\App\Tenancy\LegacyOfferTenantGate::$checked[0] !== [1,11]) throw new RuntimeException('Tenant check must run before loading the context');
    echo "Loading AI context: offer/block binding, active blocks and minimal customer data passed.\n";
}
