<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Views/public-request.php');

foreach ([
    "\$select('frequency','Regelmäßigkeit'",
    "\$field('target_price','Zielpreis / Budget'",
    "\$field('current_forwarder','Aktueller Dienstleister'",
    "['Regelmäßigkeit',selectText('frequency')]",
    "['Zielpreis / Budget',fieldValue('target_price')]",
    "['Aktueller Dienstleister',fieldValue('current_forwarder')]",
] as $removedNeedle) {
    if (str_contains($public, $removedNeedle)) {
        throw new RuntimeException('Entferntes Zusatzfeld ist im öffentlichen Formular noch vorhanden: '.$removedNeedle);
    }
}

foreach ([
    '.w-request-conditional-hidden{display:none!important}',
    "phoneLine.classList.toggle('w-request-conditional-hidden',isOrder)",
    "orderLine.classList.toggle('w-request-conditional-hidden',!isOrder)",
    "\$requestKind === 'order' ? 0",
] as $needle) {
    if (!str_contains($public, $needle)) {
        throw new RuntimeException('Bestellabhängige Telefonkontakt-Anzeige fehlt: '.$needle);
    }
}

foreach ([
    'class="wc-switch__control" type="checkbox" name="dangerous_goods"',
    'class="wc-switch__control" type="checkbox" name="phone_contact_requested"',
] as $needle) {
    if (!str_contains($public, $needle)) {
        throw new RuntimeException('Binäre Option verwendet nicht den definierten Schalter: '.$needle);
    }
}

foreach (['name="privacy_accepted"', 'name="order_dispatch_confirmation"'] as $needle) {
    if (!str_contains($public, 'class="uk-checkbox" type="checkbox" '.$needle)) {
        throw new RuntimeException('Verbindliche Bestätigung muss eine Checkbox bleiben: '.$needle);
    }
}

echo "public request optional fields test passed\n";
