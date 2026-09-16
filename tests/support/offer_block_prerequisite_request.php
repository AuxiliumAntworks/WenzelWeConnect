<?php
declare(strict_types=1);

namespace App\Core {
    // Replace only connection acquisition; the readiness service and views are real.
    final class Database { public static function optionalPdo(): ?\PDO { try { return self::pdo(); } catch (\Throwable) { return null; } }
        public static ?\PDO $connection = null;
        public static int $calls = 0;
        public static function pdo(): \PDO {
            self::$calls++;
            return self::$connection ?? throw new \RuntimeException('Connection unavailable');
        }
    }
}

namespace {
    require dirname(__DIR__,2).'/app/bootstrap.php';
    require __DIR__.'/offer_block_readiness_schema.php';

    function page_start(string $title, string $subtitle = ''): void {
        echo '<main><h1>'.htmlspecialchars($title,ENT_QUOTES,'UTF-8').'</h1><p>'.htmlspecialchars($subtitle,ENT_QUOTES,'UTF-8').'</p>';
    }
    function page_end(): void { echo '</main>'; }

    final class ReadinessHttpPdo extends \PDO {
        public bool $failMetadata = false;
        public function __construct() {
            parent::__construct('sqlite::memory:');
            $this->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
            $this->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
        }
        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
            if (str_starts_with($query,'SHOW ')) {
                if ($this->failMetadata) { throw new PDOException('Metadata unavailable'); }
                if (preg_match('/^SHOW TABLES LIKE (.+)$/',$query,$match)) {
                    $query = "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE ".$match[1];
                } elseif (preg_match('/^SHOW COLUMNS FROM (\w+) LIKE (.+)$/',$query,$match)) {
                    $query = 'SELECT name FROM pragma_table_info('.$this->quote($match[1]).') WHERE name LIKE '.$match[2];
                }
            }
            return $fetchMode === null ? parent::query($query) : parent::query($query,$fetchMode,...$fetchModeArgs);
        }
    }
    $kind = $argv[1]; $state = $argv[2]; $explicit = ($argv[3] ?? '') === 'explicit';
    $pdo = new ReadinessHttpPdo();
    if ($state === 'complete' || $state === 'metadata-error') { readinessTestSchema($pdo); }
    $pdo->failMetadata = $state === 'metadata-error';
    if ($state !== 'connection-error' && !$explicit) { App\Core\Database::$connection = $pdo; }
    $method = $kind === 'blocks' ? 'requireBlocks' : 'requireEditor';
    App\Http\OfferBlockPrerequisites::$method($explicit ? $pdo : null);
    echo 'CONTINUED;connections='.App\Core\Database::$calls;
}
