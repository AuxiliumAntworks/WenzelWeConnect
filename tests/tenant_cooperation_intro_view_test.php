<?php
declare(strict_types=1);
function viewAssert(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);}
$fixture=__DIR__.'/support/tenant_cooperation_intro_page.php';
$render=static function(string $mode)use($fixture):string{
    $command=escapeshellarg(PHP_BINARY).' '.escapeshellarg($fixture).' '.escapeshellarg($mode);
    exec($command,$lines,$status);viewAssert($status===0,'KV field fixture failed');return implode("\n",$lines);
};
$legacy=$render('legacy');$tenant=$render('tenant');$second=$render('second');$pending=$render('pending');$conflict=$render('conflict');
viewAssert(substr_count($legacy,'name="cooperation_intro_template"')===1&&strpos($legacy,'wc-tenant-switcher')===false,'Legacy field changed before activation');
viewAssert(strpos($tenant,'name="cooperation_intro_template"')===false&&substr_count($tenant,'name="tenant_cooperation_intro_template"')===1,'Tenant field still posts globally');
viewAssert(substr_count($tenant,'class="w-tab-button"')===2&&substr_count($tenant,'aria-current="page"')===1,'Tenant tabs missing or active selection duplicated');
viewAssert(strpos($second,'tenant_id" value="2"')!==false&&strpos($second,'&tenant=2#cooperation-intro')!==false,'Second tenant selection lost');
viewAssert(strpos($tenant,'data-editorjs="on"')!==false&&strpos($tenant,'data-editor-variables=')!==false,'Editor.js or variable picker missing');
viewAssert(strpos($tenant,'id="tenant-cooperation-intro-form"')!==false&&strpos($tenant,'name="action" value="save_tenant_cooperation_intro"')!==false&&strpos($tenant,'name="tenant_cooperation_intro_template" form="tenant-cooperation-intro-form"')!==false&&strpos($tenant,'type="submit" form="tenant-cooperation-intro-form"')!==false,'Separate tenant save form missing');
viewAssert(strpos($pending,'type="submit" form="tenant-cooperation-intro-form" disabled')!==false,'Wenzel seed gate missing');
viewAssert(strpos($conflict,'Die KV-Einleitung wurde inzwischen geändert.')!==false&&strpos($conflict,'Wenzels bisheriger Text')!==false,'Conflict did not retain input');
echo "Tenant KV intro field: legacy display, tenant tabs, selected context, Editor.js variables, separate save and conflict state passed.\n";
