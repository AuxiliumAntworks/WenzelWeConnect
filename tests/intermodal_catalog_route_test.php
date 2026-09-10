<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\IntermodalCatalogRouteService;

function catalogCheck(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
}
function catalogFixture(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE offer_intermodal_terminals (id INTEGER PRIMARY KEY,name TEXT,latitude REAL,longitude REAL,is_active INTEGER)');
    $pdo->exec('CREATE TABLE offer_intermodal_rail_segments (id INTEGER PRIMARY KEY,name TEXT,from_terminal_id INTEGER,to_terminal_id INTEGER,status TEXT,is_active INTEGER,geometry_json TEXT)');
    $pdo->exec("INSERT INTO offer_intermodal_terminals VALUES (1,'A',48,16,1),(2,'B',48.03,16,1),(3,'C',48.06,16,1),(4,'D',48.03,16.03,1),(5,'B',48.03,16,1)");
    return $pdo;
}
function catalogLine(array $from, array $to, int $points = 11): array
{
    $coords = [];
    for ($i = 0; $i < $points; $i++) {
        $ratio = $i / ($points - 1);
        $coords[] = [$from[0] + ($to[0] - $from[0]) * $ratio, $from[1] + ($to[1] - $from[1]) * $ratio];
    }
    return $coords;
}
function catalogSection(PDO $pdo, int $id, int $from, int $to, array $coords, string $status = 'functional', int $active = 1): void
{
    $stmt = $pdo->prepare('INSERT INTO offer_intermodal_rail_segments VALUES (?,?,?,?,?,?,?)');
    $stmt->execute([$id,'Abschnitt '.$id,$from,$to,$status,$active,json_encode($coords, JSON_THROW_ON_ERROR)]);
}
function catalogChain(): PDO
{
    $pdo = catalogFixture();
    catalogSection($pdo, 1, 1, 2, catalogLine([48,16], [48.03,16]));
    catalogSection($pdo, 2, 2, 3, catalogLine([48.03,16], [48.06,16]), 'verified');
    return $pdo;
}

$service = new IntermodalCatalogRouteService();
$pdo = catalogChain();
$before = $pdo->query('SELECT * FROM offer_intermodal_rail_segments')->fetchAll(PDO::FETCH_ASSOC);
$result = $service->find($pdo, 1, 3);
catalogCheck($result !== null && count($result['coords']) === 21, 'Two sections form one continuous three-terminal proposal');
catalogCheck($result['coords'][0] === [48.0,16.0] && $result['coords'][20] === [48.06,16.0], 'Requested direction and endpoint geometry retained');
catalogCheck(str_contains($result['label'], 'Abschnitt 1 → Abschnitt 2') && !isset($result['status']), 'Proposal identifies reused sections without transferring review status');
$reverse = $service->find($pdo, 3, 1);
catalogCheck($reverse !== null && $reverse['coords'] === array_reverse($result['coords']) && str_contains($reverse['label'], 'Gegenrichtung'), 'A complete chain can be proposed in reverse');
catalogCheck($before === $pdo->query('SELECT * FROM offer_intermodal_rail_segments')->fetchAll(PDO::FETCH_ASSOC), 'Catalog search does not mutate sections');
catalogCheck($service->find($pdo, 1, 3, 1) === null, 'Section being edited cannot contribute to its own proposal');
catalogCheck($service->find($pdo, 1, 1) === null && $service->find($pdo, 1, 99) === null, 'Same or absent destination has no route');

foreach (["UPDATE offer_intermodal_rail_segments SET status='unreviewed' WHERE id=1",
    'UPDATE offer_intermodal_rail_segments SET is_active=0 WHERE id=1',
    'UPDATE offer_intermodal_terminals SET is_active=0 WHERE id=2',
    'UPDATE offer_intermodal_terminals SET is_active=0 WHERE id=1'] as $sql) {
    $pdo = catalogChain(); $pdo->exec($sql);
    catalogCheck($service->find($pdo, 1, 3) === null, 'Only usable sections and active terminals participate: '.$sql);
}

$pdo = catalogChain();
$pdo->exec('UPDATE offer_intermodal_rail_segments SET from_terminal_id=5 WHERE id=2');
catalogCheck($service->find($pdo, 1, 3) === null, 'Identical names and coordinates do not join different terminal IDs');
$pdo = catalogFixture();
catalogSection($pdo, 1, 1, 2, catalogLine([48,16], [48.03,16]));
catalogSection($pdo, 2, 2, 3, catalogLine([48.031,16], [48.06,16]));
catalogCheck($service->find($pdo, 1, 3) === null, 'A shared terminal ID does not bridge different physical rail endpoints');
$pdo->exec('DELETE FROM offer_intermodal_rail_segments WHERE id=2');
catalogSection($pdo, 2, 2, 3, catalogLine([48.030001,16], [48.06,16]));
$rounded = $service->find($pdo, 1, 3);
catalogCheck($rounded !== null && count($rounded['coords']) === 21 && $rounded['coords'][10] === [48.03,16.0], 'Sub-metre endpoint rounding is merged without adding a connector');

$pdo = catalogChain();
$pdo->exec('UPDATE offer_intermodal_terminals SET latitude=48.1 WHERE id=1');
catalogCheck($service->find($pdo, 1, 3) === null, 'Stale geometries outside terminal tolerance are rejected');
foreach (['[[48,16],null,[48.03,16]]', '[[48,16],[48.6,16],[48.03,16]]', '{"start":[48,16],"end":[48.03,16]}'] as $bad) {
    $pdo = catalogChain();
    $pdo->prepare('UPDATE offer_intermodal_rail_segments SET geometry_json=? WHERE id=1')->execute([$bad]);
    catalogCheck($service->find($pdo, 1, 3) === null, 'Malformed, sparse or non-list geometry cannot contribute to a chain');
}

// A longer detour and a duplicate reverse edge must not displace the short route.
$pdo = catalogChain();
catalogSection($pdo, 3, 1, 4, catalogLine([48,16], [48.03,16.03]));
catalogSection($pdo, 4, 4, 3, catalogLine([48.03,16.03], [48.06,16]));
catalogSection($pdo, 5, 2, 1, catalogLine([48.03,16], [48,16]));
$short = $service->find($pdo, 1, 3);
catalogCheck($short !== null && str_contains($short['label'], 'Abschnitt 1 → Abschnitt 2'), 'Shortest valid chain wins without loops');

// Point budgets apply to the assembled line, after deduplicating shared endpoints.
$pdo = catalogFixture();
catalogSection($pdo, 1, 1, 2, catalogLine([48,16], [48.03,16], 25001));
catalogSection($pdo, 2, 2, 3, catalogLine([48.03,16], [48.06,16], 25001));
catalogCheck($service->find($pdo, 1, 3) === null, 'Combined route above 50,000 points is rejected');
catalogSection($pdo, 3, 1, 2, catalogLine([48,16], [48.03,16], 25000));
$limited = $service->find($pdo, 1, 3);
catalogCheck($limited !== null && count($limited['coords']) === 50000, 'Alternative with fewer points remains usable at the exact point limit');
$pdo->exec('DELETE FROM offer_intermodal_rail_segments');
catalogSection($pdo, 1, 1, 3, catalogLine([48,16], [48.06,16], 50001));
catalogCheck($service->find($pdo, 1, 3) === null, 'Oversized individual sections are rejected');

$pdo = catalogFixture();
$pdo->exec('DELETE FROM offer_intermodal_terminals');
$terminal = $pdo->prepare('INSERT INTO offer_intermodal_terminals VALUES (?,?,?,?,1)');
for ($id = 1; $id <= 32; $id++) {
    $terminal->execute([$id,'T'.$id,48 + $id * 0.001,16]);
    if ($id > 1) { catalogSection($pdo, $id - 1, $id - 1, $id, catalogLine([48 + ($id - 1) * 0.001,16], [48 + $id * 0.001,16], 2)); }
}
catalogCheck($service->find($pdo, 1, 31) !== null, 'Thirty sections may be combined');
catalogCheck($service->find($pdo, 1, 32) === null, 'Longer chains stop at the section limit');

echo "intermodal catalog route tests passed\n";
