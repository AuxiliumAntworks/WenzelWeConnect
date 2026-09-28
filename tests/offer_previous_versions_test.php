<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferPreviousVersionsService;

function same($expected, $actual, string $message): void {
    if ($expected !== $actual) { throw new RuntimeException($message); }
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE offers (id INTEGER PRIMARY KEY, version_root_id INTEGER, version_number INTEGER, offer_number TEXT, title TEXT, offer_date TEXT, hidden_at TEXT, tenant_id INTEGER)');
$insert = $pdo->prepare('INSERT INTO offers VALUES (?,?,?,?,?,?,?,?)');
foreach ([[10,10,1,null,1],[20,10,2,null,1],[30,10,3,null,1],[40,10,4,null,1],[50,10,5,null,1],[60,10,2,'hidden',1],[70,70,1,null,1],[80,10,2,null,2]] as [$id,$root,$version,$hidden,$tenant]) {
    $insert->execute([$id,$root,$version,'AN26-00001'.($version>1?'-V'.$version:''),'Titel <script> & Test','2026-09-28',$hidden,$tenant]);
}
$service = new OfferPreviousVersionsService();
$current = ['id'=>40,'version_root_id'=>10,'version_number'=>4,'tenant_id'=>1];
$before = $pdo->query('SELECT * FROM offers')->fetchAll(PDO::FETCH_ASSOC);
$rows = $service->forOffer($pdo,$current);
same([50,30,20,10],array_column($rows,'id'),'Other visible versions in the same family and tenant, newest first');
same([50,40,30,20], array_column($service->forOffer($pdo,['id'=>10,'version_root_id'=>10,'version_number'=>1,'tenant_id'=>1]),'id'), 'Root shows later versions');
same([50,40,30,20], array_column($service->forOffer($pdo,['id'=>10,'version_number'=>1,'tenant_id'=>1]),'id'), 'Root without explicit family points to its own ID');
same([], $service->forOffer($pdo,['id'=>70,'source_offer_id'=>10,'version_number'=>1]), 'Duplicate is a separate family');
same($before,$pdo->query('SELECT * FROM offers')->fetchAll(PDO::FETCH_ASSOC),'Reading versions does not change offers');
function e(string $value): string { return htmlspecialchars($value,ENT_QUOTES,'UTF-8'); }
$fmtDate = static fn($value): string => date('d.m.Y',strtotime($value));
function renderVersions(array $rows, bool $failed = false): string {
    global $fmtDate;
    $offerPreviousVersions = $rows;
    $offerPreviousVersionsError = $failed;
    ob_start(); require dirname(__DIR__).'/app/Views/offers/previous-versions.php'; return ob_get_clean();
}
$html = renderVersions($rows);
same(false,str_contains($html,'<script>'),'Titles are escaped');
same(true,str_contains($html,'Titel &lt;script&gt; &amp; Test'),'Escaped title is shown');
same(true,str_contains($html,'28.09.2026'),'Date is shown');
$dom = new DOMDocument(); @$dom->loadHTML($html); $xpath = new DOMXPath($dom);
same(4,$xpath->query('//a')->length,'Every earlier offer has a link');
same('/system/offers/show?id=50',$xpath->query('//a')->item(0)->getAttribute('href'),'Link opens the selected previous offer');
same(true,str_contains(renderVersions([]),'Keine vorigen Angebote vorhanden.'),'Empty state');
same(true,str_contains(renderVersions([],true),'konnten nicht geladen werden'),'Failure is not reported as empty');
$view = file_get_contents(dirname(__DIR__).'/app/Views/offers/show.php');
$start = strpos($view,'<span>Bearbeitung &amp; Freigabe</span>');
$end = strpos($view,'<span>Kundenversand</span>',$start);
$cluster = substr($view,$start,$end-$start);
same(true,str_contains($cluster,'uk-toggle="target: #offer-previous-versions"'),'Button is in editing and approval cluster');
same(1,substr_count($view,'Die vorigen Angebote zeigen'),'Exactly one button');
same(true,str_contains($cluster, 'if (!empty($offerPreviousVersions))'), 'Button is hidden without other versions');
echo "offer previous versions test passed\n";
