<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Services/OfferCompanyRuleViolation.php';
require_once dirname(__DIR__).'/app/Services/OfferCompanyService.php';
require_once dirname(__DIR__).'/app/Services/OfferValidationService.php';

use App\Services\OfferCompanyService;
use App\Services\OfferCompanyRuleViolation;
use App\Services\OfferValidationService;

if (!OfferCompanyService::isIntermodalDepartment('Intermodal')) {
    throw new RuntimeException('Intermodal-Abteilung wird für die Firmenvorauswahl nicht erkannt.');
}
if (OfferCompanyService::isIntermodalDepartment('Stückgut')) {
    throw new RuntimeException('Reguläre Abteilung wird fälschlich als Intermodal erkannt.');
}
if (OfferCompanyService::offerNumberForCompanyChange('WL26-00127', 'WL', 'WC') !== 'WC26-00127') {
    throw new RuntimeException('Firmenkorrektur erhält die laufende Angebotsnummer nicht.');
}
$wrongIntermodalCompany = OfferValidationService::companyAssignmentIssue(true, 'all');
if (($wrongIntermodalCompany['title'] ?? '') !== 'Falsches Unternehmen für Intermodal' || !str_contains((string)($wrongIntermodalCompany['message'] ?? ''), 'ausschließlich von WeCombi')) {
    throw new RuntimeException('Die Angebotsprüfung blockiert Intermodal unter Wenzel Logistics nicht eindeutig.');
}
if (OfferValidationService::companyAssignmentIssue(true, 'intermodal') !== null) {
    throw new RuntimeException('Ein korrektes WeCombi-Intermodal-Angebot wird fälschlich beanstandet.');
}
$weCombiWithoutIntermodal = OfferValidationService::companyAssignmentIssue(false, 'intermodal');
if (($weCombiWithoutIntermodal['title'] ?? '') !== 'WeCombi ohne Intermodal-Leistung') {
    throw new RuntimeException('Die Angebotsprüfung erkennt WeCombi ohne Intermodal-Leistung nicht.');
}

$serviceSource = file_get_contents(dirname(__DIR__).'/app/Services/OfferCompanyService.php');
if (!is_string($serviceSource) || !str_contains($serviceSource, 'structure_area AS structure_area_key')) {
    throw new RuntimeException('Die Firmenprüfung liest nicht die reale Instanzspalte structure_area.');
}
if (str_contains($serviceSource, 'group_code,structure_area_key,data_json FROM offer_block_instances')) {
    throw new RuntimeException('Die nicht existente Instanzspalte structure_area_key wird weiterhin direkt abgefragt.');
}

$standardRows = [
    ['block_code'=>'freight.matrix', 'group_code'=>'freight'],
    ['block_code'=>'freight.spot', 'group_code'=>'daily_price'],
    ['block_code'=>'destination.ftl'],
    ['block_code'=>'destination.ltl'],
    ['block_code'=>'destination.stueckgut'],
];

// Wenzel bzw. jede Firma mit „Alle außer Intermodal“ darf die regulären
// Leistungen Stückgut, LTL, FTL und Tagespreis verwenden.
OfferCompanyService::assertServiceScopeAllowsRows('all', $standardRows);

// Das leere Intermodal-Objekt wird technisch auch bei Standardbausteinen
// gespeichert und darf nicht als Intermodal-Leistung gewertet werden.
OfferCompanyService::assertServiceScopeAllowsRows('all', [[
    'block_code'=>'freight.spot',
    'group_code'=>'daily_price',
    'data_json'=>'{"editor":"freight_spot","intermodal":{"title":"Intermodale Zustellung"}}',
]]);

OfferCompanyService::assertServiceScopeAllowsRows('intermodal', [[
    'block_code'=>'intermodal.delivery',
    'group_code'=>'intermodal_delivery',
    'structure_area_key'=>'intermodal_delivery',
    'data_json'=>'{"editor":"intermodal_route","intermodal":{"destination":{"city":"Wien"}}}',
]]);

$expectFailure = static function (string $scope, array $rows, string $messagePart): void {
    try {
        OfferCompanyService::assertServiceScopeAllowsRows($scope, $rows);
    } catch (RuntimeException $e) {
        if (!str_contains($e->getMessage(), $messagePart)) {
            throw new RuntimeException('Unerwartete Fehlermeldung: '.$e->getMessage());
        }
        return;
    }
    throw new RuntimeException('Erwartete Firmen-/Leistungsprüfung wurde nicht ausgelöst.');
};

$expectFailure('all', [['block_code'=>'intermodal.delivery']], 'ausschließlich');
$expectFailure('intermodal', array_merge($standardRows, [['block_code'=>'intermodal.delivery']]), 'dürfen nicht');

$standardViolation = new OfferCompanyRuleViolation('Intermodal-Angebote dürfen nicht mit FTL kombiniert werden.');
$intermodalViolation = new OfferCompanyRuleViolation('Intermodal-Leistungen dürfen ausschließlich angeboten werden.');
if (OfferCompanyService::violationCode($standardViolation) !== 'standard_on_intermodal') {
    throw new RuntimeException('Fehlercode für reguläre Leistung bei Intermodal-Firma ist falsch.');
}
if (OfferCompanyService::violationCode($intermodalViolation) !== 'intermodal_on_standard') {
    throw new RuntimeException('Fehlercode für Intermodal-Leistung bei regulärer Firma ist falsch.');
}

echo "offer company service scope test passed\n";
