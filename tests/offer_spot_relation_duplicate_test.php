<?php
declare(strict_types=1);

$source=file_get_contents(dirname(__DIR__).'/app/Views/offers/block-edit.php');
if ($source === false) { throw new RuntimeException('Angebotsbaustein-Editor fehlt.'); }

foreach ([
    'js-duplicate-ltl-relation',
    'js-duplicate-ftl-relation',
    'Relation duplizieren',
    'function cloneRelationCard',
    'function duplicateLtlRelation',
    'function duplicateFtlRelation',
    'sourceFields.forEach',
    'target.checked=source.checked',
    'target.value=source.value',
    'renumberAllLtl()',
    'renumberAllFtl()',
] as $needle) {
    if (!str_contains($source,$needle)) { throw new RuntimeException('Relationsduplizierung unvollständig: '.$needle); }
}

echo "offer spot relation duplicate test passed\n";
