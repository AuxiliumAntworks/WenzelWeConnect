<?php
declare(strict_types=1);

require_once __DIR__.'/offer_logistics_context_bootstrap.php';

// Only the remaining global block classifiers come from
// the front controller. Numbering, ordering, block data and structure run intact.
(static function(): void {
    $source = (string)file_get_contents(__DIR__.'/../../public/index.php');
    foreach (['offer_is_additional_services_pdf_block', 'offer_is_transit_time_pdf_block'] as $name) {
        if (!preg_match('/^function '.preg_quote($name, '/').'\([^\n]*\n.*?^}\n/ms', $source, $match)) {
            throw new RuntimeException('Remaining ordering dependency missing: '.$name);
        }
        eval($match[0]);
    }
})();

function orderingTestBlock(int $id, string $code, int $order, int $parent = 0, array $extra = []): array {
    return $extra + ['id'=>$id, 'block_code'=>$code, 'display_number'=>'99.7',
        'document_sort_order'=>$order, 'sort_order'=>$order, 'structure_parent_id'=>$parent];
}

function orderingAssertSame(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message.' Expected '.json_encode($expected).' got '.json_encode($actual));
    }
}
