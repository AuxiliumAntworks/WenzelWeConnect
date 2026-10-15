<?php
declare(strict_types=1);

$fixture=__DIR__.'/support/tenant_offer_cooperation_create_preview.php';
$render=static function(string $mode)use($fixture):string{
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg($fixture).' '.escapeshellarg($mode),$lines,$status);
    if($status!==0)throw new RuntimeException('KV preview failed: '.$mode);
    return implode("\n",$lines);
};
$assert=static function(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);};
$legacy=$render('legacy');$wenzel=$render('tenant');$other=$render('other');
$existing=$render('existing');$unavailable=$render('unavailable');$error=$render('error');
foreach(['intro_text','customer_contact_id','customer_signatory_manual','wenzel_contact_id','wenzel_signatory_manual'] as $field){
    $assert(str_contains($legacy,'name="'.$field.'"')&&str_contains($wenzel,'name="'.$field.'"'),
        'Existing KV form field lost: '.$field);
}
$assert(str_contains($wenzel,'name="tenant_context"')&&str_contains($wenzel,'name="tenant_signature"'),
    'Signed tenant form fields missing');
$assert(str_contains($wenzel,'data-editorjs="on"')&&str_contains($wenzel,'data-editor-variables="offer-text"'),
    'Original Editor.js or variable picker lost');
$assert(substr_count($wenzel,'wc-page-header__back')===1
    && !str_contains($wenzel,'<span uk-icon="arrow-left"></span> Zurück</a><button')
    && str_contains($wenzel,'href="/system/offers/show?tenant=1&amp;id=12"'),
    'Create return was not moved once to the common header');
$assert(str_contains($wenzel,'Wenzel / Unterschrift')
    && str_contains($other,'GlobalMind / Unterschrift')
    && !str_contains($other,'Wenzel / Unterschrift'),
    'Tenant-specific internal signatory label wrong');
$assert(str_contains($error,'Bitte eine Einleitung')&&str_contains($error,'Sehr geehrte'),
    'Validation state lost entered text');
foreach([$existing,$unavailable] as $html)$assert(substr_count($html,'wc-page-header__back')===1
    && substr_count($html,'Zurück zum Angebot')===1,
    'Existing/unavailable return was duplicated or missing');
$assert(str_contains($existing,'PDF öffnen')&&str_contains($unavailable,'noch nicht angenommen'),
    'Existing/unavailable content changed');
echo "Tenant KV create views: original fields/actions, signed context, Editor.js variables, tenant label, errors and single header returns passed.\n";
