<?php
declare(strict_types=1);
foreach (['standard','empty','long','escape'] as $scenario) {
    $html = shell_exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/support/customer_address_translogica_page.php').' '.escapeshellarg($scenario));
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xpath = new DOMXPath($dom);
    $expected = match ($scenario) {
        'empty'=>['',''],
        'long'=>[str_repeat('1234567890',10),str_repeat('Standort-Referenz-',11)],
        'escape'=>['"<script>alert(1)</script>','A&B"<>'],
        default=>['00123456','NIEDERLASSUNG-001'],
    };
    foreach (['translogica_customer_number','translogica_address_number'] as $index=>$name) {
        $inputs = $xpath->query('//form[@method="post"]//input[@name="'.$name.'"]');
        if ($inputs->length !== 1 || $inputs->item(0)->getAttribute('value') !== $expected[$index]) throw new RuntimeException('Missing or corrupted TL field: '.$scenario.' / '.$name);
        $id = $inputs->item(0)->getAttribute('id');
        if ($inputs->item(0)->getAttribute('type') !== 'hidden' && $xpath->query('//label[@for="'.$id.'"]')->length !== 1) throw new RuntimeException('Missing accessible label: '.$scenario.' / '.$id);
    }
    $addition = match ($scenario) {
        'empty'=>'',
        'long'=>str_repeat('Weiterer Firmenname mit langem Zusatz ', 6),
        'escape'=>'Firma & Partner "<script>alert(1)</script>',
        default=>'Bereich Forschung & Entwicklung',
    };
    $field = $xpath->query('//input[@name="name_addition"]');
    if ($field->length !== 1 || $field->item(0)->getAttribute('value') !== $addition || $field->item(0)->getAttribute('maxlength') !== '255') throw new RuntimeException('Company name addition missing or corrupted: '.$scenario);
    if ($xpath->query('//label[@for="customer-address-name_addition" and text()="Weiterer Firmenname"]')->length !== 1) throw new RuntimeException('Company name addition label missing');
    if ($xpath->query('//script[not(@src) and contains(text(),"alert(1)")]')->length > 0) throw new RuntimeException('Unescaped field content');
    if ($xpath->query('//input[@name="shippingnet_customer_number" and @value="0098765"]')->length !== 1) throw new RuntimeException('Shipping.net field changed');
}
echo "Customer address TL view: values, leading zeros, empty/long content, escaping, labels and SN preservation passed.\n";
