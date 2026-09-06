<?php
declare(strict_types=1);

require_once __DIR__.'/offer_logistics_context_bootstrap.php';

// Classification, numbering, ordering, block data and structure run intact.

function orderingTestBlock(int $id, string $code, int $order, int $parent = 0, array $extra = []): array {
    return $extra + ['id'=>$id, 'block_code'=>$code, 'display_number'=>'99.7',
        'document_sort_order'=>$order, 'sort_order'=>$order, 'structure_parent_id'=>$parent];
}

function orderingAssertSame(mixed $expected, mixed $actual, string $message): void {
    if ($expected !== $actual) {
        throw new RuntimeException($message.' Expected '.json_encode($expected).' got '.json_encode($actual));
    }
}
