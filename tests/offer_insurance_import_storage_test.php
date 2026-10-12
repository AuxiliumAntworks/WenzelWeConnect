<?php
declare(strict_types=1);
// No production bootstrap, credentials, sessions or network: synthetic SQLite only.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $path = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($path)) require $path;
    }
});
use App\Services\OfferBlockTextParser as Parser;
use App\Services\OfferBlockDataService as Data;
use App\Tenancy\TenantOfferPdfScale;
use App\Views\OfferBlockRenderer;
$assert = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$cases = json_decode(file_get_contents($argv[1]), true, 32, JSON_THROW_ON_ERROR);
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE offer_block_instances (id INTEGER PRIMARY KEY, data_json TEXT)');
foreach ($cases as $case) {
    $import = $case['converted'];
    // These are exactly the existing form parsing calls in OfferBlockEditSaveService.
    $data = ['scale_rows'=>Parser::rowsFromText($import['text']),
        'scale_headers'=>Parser::headersFromText(implode(' | ', $import['headers'])),
        'scale_rows_touched'=>true];
    $assert($data['scale_rows'] === $case['expectedRows'], 'Form parse changed cells: '.$case['name']);
    $pdo->prepare('INSERT OR REPLACE INTO offer_block_instances VALUES (1,?)')->execute([json_encode($data, JSON_THROW_ON_ERROR)]);
    $json = $pdo->query('SELECT data_json FROM offer_block_instances WHERE id=1')->fetchColumn();
    foreach (['custom.text.lvs_versicherung','surcharge.svs'] as $code) {
        $block = ['block_code'=>$code,'config_json'=>'{"editor":"scale"}','content'=>'Einleitung','data_json'=>$json];
        $loaded = Data::instanceData($block);
        $assert($loaded['scale_rows'] === $data['scale_rows'] && $loaded['scale_headers'] === $data['scale_headers'], 'Save/reopen changed scale.');
        $assert(Parser::rowsToText($loaded['scale_rows']) === $import['text'], 'Editor round trip lost values.');
        $prohibition = $code === 'surcharge.svs' ? App\Services\OfferSvsProhibitedCustomerService::class : App\Services\OfferLvsProhibitedCustomerService::class;
        $flag = $code === 'surcharge.svs' ? 'svs_prohibited_customer' : 'lvs_prohibited_customer';
        [$text,$disabled] = $prohibition::forSave($block, $loaded, $loaded, [$flag.'_present'=>'1',$flag=>'1','content'=>'Einleitung']);
        $assert($disabled['scale_rows'] === [], 'Prohibition no longer hides imported rows.');
        [$editorBlock,$restored] = $prohibition::editorValues($block,$disabled);
        $assert($restored['scale_rows'] === $loaded['scale_rows'], 'Prohibition lost imported rows.');
        $pdf = new TenantOfferPdfScale();
        foreach ([$pdf->render($block,$pdf->prepare($block,$loaded)), OfferBlockRenderer::structuredHtml($block,$loaded)] as $rendererIndex=>$html) {
            $document = new DOMDocument(); @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
            $xpath = new DOMXPath($document);
            $assert($xpath->query('//th')->length === $import['columns'], 'PDF has wrong column count.');
            $rows = $xpath->query('//tbody/tr');
            $assert($rows->length === count($data['scale_rows']), 'PDF row count changed.');
            foreach ($rows as $index=>$row) {
                $values = array_map(static fn(DOMNode $cell): string => $cell->textContent, iterator_to_array($xpath->query('./td',$row)));
                $expected = ($case['name'] === 'html_as_text' && $rendererIndex === 1) ? ['', 'alert(1)'] : $data['scale_rows'][$index];
                $assert($values === $expected, 'PDF changed or dropped a cell: '.$case['name'].' '.json_encode([$values,$data['scale_rows'][$index]],JSON_UNESCAPED_UNICODE));
            }
            $assert(!str_contains($html,'<script>') && !str_contains($html,'<img '), 'HTML from Excel was executed.');
        }
    }
}
$assert(Parser::rowsFromText('') === [], 'Explicit clearing no longer clears.');
echo "PASS: existing form parser, SQLite save/reopen, 2/3-column LVS/SVS PDF HTML, empty cells, escaping and editor round trip.\n";
