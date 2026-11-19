<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: Eine Leistungsgruppe mit „Frachtkosten …“ im Titel ist kein Frachtbaustein
// (Bearbeiten-Stift, Button „Fracht“, Angebotsprüfung, PDF-Frachtzuordnung). Alle Mandanten.
require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferBlockEditorRegistry as Registry;
use App\Services\OfferValidationService as Validation;
use App\Services\OfferStructureService as Structure;

$fail = static function (string $m): never { fwrite(STDERR, $m."\n"); exit(1); };
$group = static fn(string $title, ?string $kind = 'piece_goods'): array => [
    'id'=>100,'block_id'=>46,'block_code'=>'logistics.services','library_code'=>'logistics.services','code'=>'logistics.services',
    'block_type'=>'custom','library_name'=>'Logistik-Leistungen','title'=>$title,'service_group_kind'=>$kind,'data_json'=>'{}',
];
foreach (['Frachtkosten DEU','Frachtkosten Österreich','Frachtmatrix Stückgut','Transportkosten','Fracht Tarif AT','Freight cost DE'] as $title) {
    foreach (['piece_goods', null] as $kind) {
        $b = $group($title, $kind);
        if (Registry::kind($b) !== 'logistics_group') { $fail('Gruppe nicht als Logistikgruppe erkannt: '.$title); }
        if (Registry::isFreightMatrix($b)) { $fail('Leistungsgruppe fälschlich als Frachtbaustein erkannt: '.$title); }
        if (Validation::isRegularFreightBlock($b)) { $fail('Prüfung behandelt Leistungsgruppe als Frachtbaustein: '.$title); }
        if (Structure::area($b) !== 'logistics_container') { $fail('Strukturbereich geändert: '.$title); }
    }
}

// Echte Frachtbausteine bleiben erkannt, auch über Titel/Bibliotheksname.
$freight = [
    ['block_code'=>'freight.table','title'=>'Frachtkosten'],
    ['block_code'=>'custom.freight','title'=>'Frachtkosten Österreich','library_name'=>'Frachtkosten'],
    ['block_code'=>'freight.tariff_matrix','title'=>'Matrix'],
];
foreach ($freight as $b) {
    if (!Registry::isFreightMatrix($b + ['data_json'=>'{}'])) { $fail('Frachtbaustein nicht mehr erkannt: '.$b['block_code']); }
}

// Angebotsprüfung: Gruppe „Frachtkosten DEU“ mit eingeordneter Frachtmatrix ergibt keinen falsch eingeordneten Frachtbaustein.
$blocks = [
    $group('Frachtkosten DEU'),
    ['id'=>120,'block_code'=>'freight.table','code'=>'freight.table','title'=>'Frachtkosten','structure_parent_id'=>100,'service_group_id'=>100,'service_group_order'=>10,'data_json'=>'{}','is_enabled'=>1],
];
$context = Validation::structureContext($blocks);
if (array_column($context['regular_freight_blocks'], 'id') !== [120]) { $fail('Prüfung zählt die Leistungsgruppe als Frachtbaustein.'); }
if (empty($context['regular_freight_nested_ids'][120])) { $fail('Frachtmatrix nicht als unter Logistik-Leistungen eingeordnet erkannt.'); }

echo "offer service group freight title test passed\n";
