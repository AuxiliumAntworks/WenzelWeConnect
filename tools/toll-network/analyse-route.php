<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require $root.'/app/Services/RouteAreas/BoundaryIndex.php';
require $root.'/app/Services/TollNetwork/RoadIndex.php';
require $root.'/app/Services/TollNetwork/RouteAnalysis.php';
if ($argc !== 4) { fwrite(STDERR, "Usage: php analyse-route.php PRIVATE_ROUTE_JSON YYYY-MM-DD BOUNDARY_DIRECTORY\n"); exit(2); }
try {
    if (!is_file($argv[1]) || filesize($argv[1])>16777216) throw new RuntimeException('Route missing or too large');
    $route = json_decode(file_get_contents($argv[1]), true, 64, JSON_THROW_ON_ERROR);
    $result = \App\Services\TollNetwork\RouteAnalysis::analyse($route, $argv[2],
        new \App\Services\RouteAreas\BoundaryIndex($argv[3]),
        new \App\Services\TollNetwork\RoadIndex($root.'/data/toll-network/roads'));
    echo json_encode($result, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $error) { fwrite(STDERR, $error->getMessage()."\n"); exit(1); }
