<?php
declare(strict_types=1);

// Keep every existing template field in the single form, including hidden tabs.
$html = shell_exec(PHP_BINARY.' '.escapeshellarg(__DIR__.'/support/mail_templates_page.php'));
$dom = new DOMDocument();
@$dom->loadHTML($html);
$xpath = new DOMXPath($dom);
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$tabs = $xpath->query('//*[@role="tab"]');
$panels = $xpath->query('//*[@data-mail-template-panel]');
$check($tabs->length === 7 && $panels->length === 7, 'Every existing group has a tab and panel');
$check($xpath->query('//form')->length === 1, 'One shared save form');
$check($xpath->query('//button[not(@type) or @type="submit"]')->length === 2, 'Both existing save actions remain');
$check($xpath->query('//*[@data-mail-template-panel and @hidden]')->length === 0, 'All fields remain accessible without JavaScript');
foreach ($tabs as $tab) {
    $panel = $dom->getElementById($tab->getAttribute('aria-controls'));
    $check($panel !== null && $panel->getAttribute('aria-labelledby') === $tab->getAttribute('id'), 'Tab/panel association');
    $check($tab->getAttribute('type') === 'button', 'Tab switch must never submit');
}
$check($dom->getElementById('external-form-settings') !== null, 'Existing external-form deep link preserved');
$check($dom->getElementById('tender-package-template') !== null, 'Existing download-page deep link preserved');
$check($dom->getElementById('cooperation-mail-settings') !== null, 'Cooperation template deep link');
$names = [];
foreach ($xpath->query('//form//input[@name] | //form//textarea[@name]') as $field) {
    $name = $field->getAttribute('name');
    $check(!isset($names[$name]), 'No duplicated template field: '.$name);
    $names[$name] = true;
}
$check(count($names) === 63, 'All remaining mail template settings and CSRF remain in the form');
$check(!isset($names['public_request_document_order_internal_to']), 'Customer-specific document recipients must not be edited under mail templates');
$check((bool)preg_match('~mail-template-tabs\.js\?v=[a-f0-9]{16}~', $html), 'Content-hashed tab asset');
echo "Mail template tabs: groups, fields, save actions, fallback and deep links passed.\n";
