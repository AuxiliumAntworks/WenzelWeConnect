<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$source = file_get_contents($root.'/public/index.php');
if ($source === false) {
    throw new RuntimeException('public/index.php fehlt');
}

$functionBody = static function(string $name) use ($source): string {
    $start = strpos($source, 'function '.$name.'(');
    if ($start === false) {
        throw new RuntimeException('Funktion fehlt: '.$name);
    }
    $next = strpos($source, "\nfunction ", $start + 1);
    return substr($source, $start, $next === false ? null : $next - $start);
};

$pureDailyBody = $functionBody('wenzel_offer_block_counts_against_pure_daily_price');
if (!str_contains($pureDailyBody, 'offer_is_logistics_group_block')) {
    throw new RuntimeException('Logistik-Strukturgruppe hebt Tagespreisprofil weiterhin auf');
}

$currentProcessorBody = $functionBody('wenzel_current_user_processor_contact_id');
foreach (['current_user_id', 'wenzel_contact_id', 'wenzel_contact_is_valid_for_offer_role', "'processor'"] as $needle) {
    if (!str_contains($currentProcessorBody, $needle)) {
        throw new RuntimeException('Angemeldeter Innendienst wird nicht rollengetreu ermittelt: '.$needle);
    }
}
if (str_contains($currentProcessorBody, 'offer_author_wenzel_contact')) {
    throw new RuntimeException('Tagespreis-Innendienst verwendet weiterhin den Angebotsersteller statt des angemeldeten Benutzers');
}

$initializerBody = $functionBody('wenzel_offer_initialize_daily_price_processor');
foreach (['wenzel_current_user_processor_contact_id', "=== 'processor'", 'wenzel_offer_contact_assignments_save'] as $needle) {
    if (!str_contains($initializerBody, $needle)) {
        throw new RuntimeException('Einmalige Tagespreis-Vorbelegung ist unvollständig: '.$needle);
    }
}

$assignmentStateBody = $functionBody('wenzel_offer_contact_assignment_state');
if (str_contains($assignmentStateBody, 'wenzel_current_user_processor_contact_id')) {
    throw new RuntimeException('Tagespreis-Anzeige überschreibt manuelle Ansprechpartner');
}
if (!str_contains($assignmentStateBody, '&& !$isPureDailyPriceOffer')) {
    throw new RuntimeException('Leerer manueller Innendienst wird bei Tagespreisen weiterhin automatisch ersetzt');
}

$saveBody = $functionBody('wenzel_offer_contact_assignments_save');
if (str_contains($saveBody, 'wenzel_offer_initialize_daily_price_processor')
    || str_contains($saveBody, 'wenzel_current_user_processor_contact_id')) {
    throw new RuntimeException('Manuelles Speichern greift weiterhin in die Tagespreis-Vorbelegung ein');
}

$actionSource = file_get_contents($root.'/app/Services/OfferBlockActionService.php');
if ($actionSource === false) {
    throw new RuntimeException('OfferBlockActionService.php fehlt');
}
foreach (['$isInitialOfferSetup', '$dailyPriceSelected', 'wenzel_offer_initialize_daily_price_processor'] as $needle) {
    if (!str_contains($actionSource, $needle)) {
        throw new RuntimeException('Tagespreis-Vorbelegung ist nicht an die erstmalige Anlage gebunden: '.$needle);
    }
}
if (!str_contains($actionSource, 'SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=:offer_id')) {
    throw new RuntimeException('Erstmalige Angebotsanlage wird nicht anhand fehlender Bausteininstanzen erkannt');
}

$assignmentServiceSource = file_get_contents($root.'/app/Services/OfferContactAssignmentService.php');
if ($assignmentServiceSource === false
    || !str_contains($assignmentServiceSource, '!$this->isPureDailyPriceOffer($pdo,$offerId)')) {
    throw new RuntimeException('Formular-Fallback kann manuelle Tagespreis-Korrekturen weiterhin überschreiben');
}

echo "offer daily price contact rules test passed\n";
