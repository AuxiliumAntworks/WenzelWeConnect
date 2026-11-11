<?php
declare(strict_types=1);
// Zwischenblatt im Mandanten-PDF-Weg (Nutzerauftrag 10.11.2026): erfasster Stand, Vorlagenwert aus dem Stand,
// Nummerierung ohne Zählung, eigene Seite und vertikale Mitte im echten TenantOfferPdfRenderer. Keine Live-Datenbank.
require dirname(__DIR__).'/vendor/autoload.php';
require_once dirname(__DIR__).'/app/Helpers/helpers.php';
require_once dirname(__DIR__).'/app/Helpers/admin.php';

use App\Views\OfferContentRenderer as Content;

$assert = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$marker = trim(Content::pageBreakHtml());
$guard = new class extends PDO { public int $calls = 0; public function __construct() {}
    public function prepare(string $q, array $options = []): PDOStatement|false { $this->calls++; throw new LogicException('Live database'); }
    public function query(string $q, ?int $fetchMode = null, mixed ...$args): PDOStatement|false { $this->calls++; throw new LogicException('Live database'); } };
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $guard);
$sign = static function(array $value): array { unset($value['sha256']); $value['sha256'] = hash('sha256', json_encode($value, JSON_THROW_ON_ERROR)); return $value; };
$text = static fn(string $value): string => json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$value]]]], JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);

$rules = App\Services\OfferStructureService::defaultRules();
$rules[] = ['area_key'=>'interleaf_terms','label'=>'Zwischenblatt Allgemein','parent_key'=>'','sort_order'=>500,'numbering_enabled'=>1,'is_superblock'=>0,'is_active'=>1];
$rules[] = ['area_key'=>'interleaf_end','label'=>'Zwischenblatt Ende','parent_key'=>'','sort_order'=>990,'numbering_enabled'=>1,'is_superblock'=>0,'is_active'=>1];
$catalogBlock = ['id'=>100,'name'=>'Zwischenblatt','code'=>'custom.interleaf.bedingungen','block_type'=>'content','config_json'=>'{"editor":"interleaf"}',
    'default_data_json'=>'{"page_break_mode":"before_after","text_align":"center"}','default_content'=>'','default_text_align'=>'center',
    'structure_area_key'=>'interleaf_terms','group_code'=>'terms','default_display_number'=>''];
// Bereiche: Mehrkosten (210) → Zwischenblatt (500) → Allgemein (700); bewusst ohne Bedingungsbereich (Zahlungsbedingungen-Variable).
$general = ['id'=>1,'offer_id'=>7,'block_code'=>'custom.text.mehrkosten','title'=>'Mehrkosten','content'=>$text('Allgemeiner Inhalt.'),'data_json'=>'{}','sort_order'=>1];
$terms = ['id'=>3,'offer_id'=>7,'block_code'=>'custom.text.allgemein','title'=>'Hinweise','content'=>$text('Hinweisinhalt.'),'data_json'=>'{}','sort_order'=>3];
$interleaf = ['id'=>2,'offer_id'=>7,'block_id'=>100,'title'=>'Vertragsteil','content'=>$text('Die folgenden Seiten regeln die Bedingungen.'),
    'data_json'=>'{"page_break_mode":"before_after","text_align":"center"}','sort_order'=>2];
$design = App\Tenancy\TenantDesignCatalog::defaults();
$stand = static function(array $blocks, ?string $titleSize) use ($design, $rules, $catalogBlock): array {
    $template = ['id'=>3,'name'=>'Jahresofferte','pdf_layout_key'=>'annual'];
    if ($titleSize !== null) { $template['pdf_interleaf_title_size_pt'] = $titleSize; }
    return ['tenant_id'=>1,'offer_id'=>7,'design'=>['tenant_id'=>1,'values'=>$design],'structure_rules'=>$rules,
        'catalogs'=>['block'=>[100=>$catalogBlock,101=>['id'=>101,'structure_area_key'=>'interleaf_end','code'=>'custom.interleaf.ende']+$catalogBlock],'template'=>[3=>$template]],
        'parties'=>['recipient'=>['id'=>9,'name'=>'Synthetischer Kunde','street'=>'Teststraße 1','zip'=>'1010','city'=>'Wien'],'customer_contacts'=>[],'internal_contacts'=>[]],
        'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
        'content'=>['offer'=>['id'=>7,'tenant_id'=>1,'customer_id'=>9,'template_id'=>3,'offer_number'=>'TEST-ZB','title'=>'Synthetisches Angebot','offer_date'=>'2026-11-10','valid_until'=>'2026-12-31'],
            'offer_block_instances'=>$blocks,'offer_freight_matrices'=>[],'offer_freight_matrix_rows'=>[],'offer_freight_matrix_cells'=>[]]];
};

// 1. Struktur: Reihenfolge und Nummern.
$structure = (new App\Tenancy\TenantOfferPdfStructure())->build($stand([$terms, $interleaf, $general], '32.0'));
$assert(array_column($structure['blocks'], 'id') === [1, 2, 3], 'Strukturreihenfolge: '.json_encode(array_column($structure['blocks'], 'id')));
$assert($structure['numbers'][1] === '1' && $structure['numbers'][2] === '' && $structure['numbers'][3] === '2', 'Nummern: '.json_encode($structure['numbers']));

// 1b. Mit Leistungsgruppen und per Pfeil gespeicherter Position (offer_manual_order) zwischen zwei Ladewegen.
$groupA = ['id'=>10,'offer_id'=>7,'block_code'=>'logistics.services','title'=>'Ladeweg Straße','content'=>'','data_json'=>'{"offer_manual_order":10}','service_group_kind'=>'ltl','service_group_order'=>10,'sort_order'=>10];
$groupB = ['id'=>20,'offer_id'=>7,'block_code'=>'logistics.services','title'=>'Ladeweg Schiene','content'=>'','data_json'=>'{"offer_manual_order":30}','service_group_kind'=>'intermodal','service_group_order'=>20,'sort_order'=>20];
$childA = ['id'=>11,'offer_id'=>7,'block_code'=>'custom.text.fracht','title'=>'Fracht','content'=>$text('Fracht.'),'data_json'=>'{}','service_group_id'=>10,'service_group_order'=>10,'structure_parent_id'=>10,'sort_order'=>11];
$movedInterleaf = array_replace($interleaf, ['data_json'=>'{"page_break_mode":"before_after","text_align":"center","offer_manual_order":20}']);
// Wie OfferManualOrder::save(): jede Pfeilaktion speichert den Rang aller Hauptpunkte.
$ranked = static fn(array $row, int $rank): array => array_replace($row, ['data_json'=>json_encode(['offer_manual_order'=>$rank] + (json_decode((string)$row['data_json'], true) ?: []), JSON_THROW_ON_ERROR)]);
$grouped = (new App\Tenancy\TenantOfferPdfStructure())->build($stand([$ranked($terms, 50), $groupB, $movedInterleaf, $childA, $groupA, $ranked($general, 40)], null));
$assert(array_column($grouped['blocks'], 'id') === [10, 11, 2, 20, 1, 3], 'Mandantenstruktur mit Leistungsgruppen: '.json_encode(array_column($grouped['blocks'], 'id')));
$assert($grouped['numbers'][2] === '' && $grouped['numbers'][10] === '1' && $grouped['numbers'][20] === '2', 'Nummern mit Leistungsgruppen: '.json_encode($grouped['numbers']));

// 2. Dokument: eigene Seite, Vorlagenwert, keine nummerierte Bausteinüberschrift.
$document = new App\Tenancy\TenantOfferPdfDocument();
$withBody = $document->compose($stand([$general, $interleaf, $terms], '32.0'))['body_html'];
$withoutBody = $document->compose($stand([$general, $terms], '32.0'))['body_html'];
$defaultBody = $document->compose($stand([$general, $interleaf, $terms], null))['body_html'];
$assert(substr_count($withBody, $marker) === substr_count($withoutBody, $marker) + 2, 'Umbruch vor und nach dem Zwischenblatt');
$assert(str_contains($withBody, 'font-size:32.00pt') && str_contains($defaultBody, 'font-size:28.00pt'), 'Überschriftgröße aus Vorlage bzw. Startwert 28 pt');
$assert(str_contains($withBody, '>Vertragsteil</div>') && !str_contains($withBody, 'pdf-block-title">Vertragsteil'), 'Große Überschrift ohne Nummer');
$assert(str_contains($withBody, 'pdf-block-title">1 Mehrkosten') && str_contains($withBody, 'pdf-block-title">2 Hinweise'), 'Übrige Nummern unverändert');
$lastInterleaf = array_replace($interleaf, ['id'=>4,'block_id'=>101,'title'=>'Schlussblatt']);
$lastBody = $document->compose($stand([$lastInterleaf, $general, $terms], null))['body_html'];
$assert(strpos($lastBody, 'Schlussblatt') > strpos($lastBody, 'Hinweisinhalt') && !str_ends_with(rtrim($lastBody), $marker), 'Zwischenblatt am Ende ohne abschließenden Umbruch');

// 3. Echter Renderer: Seitenzahl, Inhalt allein auf der Seite, vertikale/horizontale Mitte.
$tmp = sys_get_temp_dir().'/weconnect-tenant-interleaf-'.bin2hex(random_bytes(4));
mkdir($tmp);
try {
    $render = static function(array $value, string $name) use ($sign, $tmp): string {
        $bytes = (new App\Tenancy\TenantOfferPdfRenderer($tmp))->render($sign($value));
        file_put_contents($tmp.'/'.$name.'.pdf', $bytes);
        return $tmp.'/'.$name.'.pdf';
    };
    $pages = static function(string $file): array {
        exec('pdftotext -layout '.escapeshellarg($file).' -', $lines, $rc);
        if ($rc !== 0) { throw new RuntimeException('pdftotext fehlgeschlagen'); }
        return explode("\f", rtrim(implode("\n", $lines), "\f"));
    };
    $with = $render($stand([$general, $interleaf, $terms], '32.0'), 'with');
    $without = $render($stand([$general, $terms], '32.0'), 'without');
    $last = $render($stand([$lastInterleaf, $general, $terms], null), 'last');
    if (is_string(getenv('WECONNECT_TEST_PDF_COPY')) && getenv('WECONNECT_TEST_PDF_COPY') !== '') { copy($with, getenv('WECONNECT_TEST_PDF_COPY')); }
    $withPages = $pages($with);
    $assert(count($withPages) === count($pages($without)) + 2, 'Mandanten-PDF: zwei zusätzliche Seiten');
    $assert(count($pages($last)) === count($pages($without)) + 1, 'Mandanten-PDF Ende: genau eine zusätzliche Seite');
    exec('pdftotext -bbox '.escapeshellarg($with).' -', $bboxLines);
    preg_match_all('~<page width="([\d.]+)" height="([\d.]+)">(.*?)</page>~s', implode("\n", $bboxLines), $pdfPages, PREG_SET_ORDER);
    $found = null;
    foreach ($pdfPages as $index => $page) {
        if (preg_match('~<word xMin="([\d.]+)" yMin="([\d.]+)" xMax="([\d.]+)" yMax="([\d.]+)">Vertragsteil</word>~', $page[3], $m)) {
            $found = ['page'=>$index, 'y'=>((float)$m[2] + (float)$m[4]) / 2 / (float)$page[2], 'x'=>((float)$m[1] + (float)$m[3]) / 2 / (float)$page[1]];
        }
    }
    $assert($found !== null, 'Überschrift im Mandanten-PDF gefunden');
    $own = $withPages[$found['page']];
    $assert(str_contains($own, 'Die folgenden Seiten') && !str_contains($own, 'Allgemeiner Inhalt') && !str_contains($own, 'Hinweisinhalt'), 'Zwischenblatt allein auf der Seite');
    $assert($found['y'] > 0.38 && $found['y'] < 0.58 && $found['x'] > 0.42 && $found['x'] < 0.58, 'Überschrift mittig: '.json_encode($found));
    foreach ($withPages as $index => $page) { $assert(trim($page) !== '', 'Leere Seite '.($index + 1)); }
} finally {
    exec('rm -rf '.escapeshellarg($tmp));
}
$assert($guard->calls === 0, 'Keine Live-Datenbankabfragen');
echo "tenant offer pdf interleaf test passed\n";
