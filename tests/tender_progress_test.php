<?php
declare(strict_types=1);

namespace App\Core {
    final class Database {
        public static ?\PDO $connection = null;
        public static function pdo(): \PDO {
            return self::$connection ?? throw new \RuntimeException('Isolated test without database');
        }
    }
    final class DatabaseSchema {
        public static function cachedTableExists(\PDO $pdo, string $table): bool { return true; }
    }
}

namespace {
    require __DIR__.'/../app/Services/TenderCatalogService.php';
    require __DIR__.'/../app/Services/TenderRepository.php';

    use App\Services\TenderCatalogService;
    use App\Services\TenderRepository;

    $finalStatuses = ['done', 'submitted', 'won', 'lost', 'cancelled'];
    if (($argv[1] ?? '') === 'configured') {
        $pdo = new PDO('sqlite::memory:');
        $pdo->exec('CREATE TABLE tender_statuses (code TEXT, name TEXT, sort_order INTEGER, is_final INTEGER)');
        $insert = $pdo->prepare('INSERT INTO tender_statuses VALUES (?, ?, 10, ?)');
        foreach (TenderCatalogService::statusDefaults() as $code => $status) {
            $insert->execute([$code, $status['name'], $status['is_final']]);
        }
        $insert->execute(['custom_final', 'Archiviert', 1]);
        $insert->execute(['custom_open', 'Zusätzliche Prüfung', 0]);
        App\Core\Database::$connection = $pdo;
        $finalStatuses[] = 'custom_final';
    }

    $assertProgress = static function(int $expected, array $tender, array $counts): void {
        $actual = TenderRepository::progress($tender, $counts);
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode($tender).": expected $expected, got $actual");
        }
    };
    $base = ['customer_id'=>1, 'title'=>'Testausschreibung', 'submission_deadline'=>'2026-10-01'];
    $empty = ['docs'=>0, 'requests'=>0, 'open_requests'=>0];
    foreach ($finalStatuses as $status) {
        // Reproduces the former 40% result with complete base data but no documents/requests.
        $assertProgress(100, $base + ['status_code'=>$status], $empty);
        $assertProgress(100, ['status_code'=>$status], $empty);
        $assertProgress(100, $base + ['status_code'=>$status], ['docs'=>2, 'requests'=>3, 'open_requests'=>2]);
    }
    $assertProgress(0, ['status_code'=>'draft'], $empty);
    $assertProgress(20, $base + ['status_code'=>'review'], $empty);
    $assertProgress(40, $base + ['status_code'=>'custom_open'], ['docs'=>1, 'requests'=>0, 'open_requests'=>0]);
    $assertProgress(60, $base + ['status_code'=>'price_requests'], ['docs'=>1, 'requests'=>2, 'open_requests'=>1]);
    $assertProgress(80, $base + ['status_code'=>'approval'], ['docs'=>1, 'requests'=>2, 'open_requests'=>0]);
    // Reopening a submitted tender resumes the normal preparation progress.
    $assertProgress(20, $base + ['status_code'=>'calculation'], $empty);
    echo "tender progress test passed\n";
}
