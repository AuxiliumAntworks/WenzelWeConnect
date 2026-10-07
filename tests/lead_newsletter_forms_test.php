<?php
declare(strict_types=1);
require __DIR__.'/support/lead_newsletter_preview.php';
function newsletterFormAssert(bool $condition,string $message):void {if(!$condition)throw new RuntimeException($message);}
foreach(['new','draft','queued','template','templates','index','empty']as$variant){
    $html=newsletterPreview($variant);
    $doc=new DOMDocument();$previous=libxml_use_internal_errors(true);$doc->loadHTML($html);libxml_clear_errors();libxml_use_internal_errors($previous);
    $xpath=new DOMXPath($doc);
    newsletterFormAssert($xpath->query('//*[@data-newsletter-context]//input[@name="_lead_tenant" and @value="2"]')->length===1,$variant.': missing AJAX tenant');
    foreach($xpath->query('//form[translate(@method,"POST","post")="post"]')as$form){
        foreach(['_csrf','_lead_tenant','_lead_context','_lead_signature']as$name){
            newsletterFormAssert($xpath->query('.//input[@name="'.$name.'"]',$form)->length===1,$variant.': missing or duplicate '.$name);
        }
        $payload=$xpath->query('.//input[@name="_lead_context"]',$form)->item(0)->getAttribute('value');
        $signature=$xpath->query('.//input[@name="_lead_signature"]',$form)->item(0)->getAttribute('value');
        $signed=App\Tenancy\PermissionFormContext::verify($payload,$signature,$_SESSION['tenant_permission_form_key'],1);
        newsletterFormAssert($signed['tenant']===2 && $signed['type']==='lead_workspace',$variant.': incorrect form binding');
    }
    foreach($xpath->query('//a[@href]|//iframe[@src]')as$link){
        $url=$link->getAttribute($link->tagName==='a'?'href':'src');
        if(!preg_match('~^/system/(?:newsletters|leads)(?:[/?#]|$)~',$url))continue;
        parse_str(parse_url($url,PHP_URL_QUERY)??'',$query);
        newsletterFormAssert(($query['tenant']??'')==='2',$variant.': link lost tenant: '.$url);
    }
    $scripts=$xpath->query('//script[contains(@src,"/assets/admin/newsletters.js")]');
    newsletterFormAssert($scripts->length===($variant==='templates'?0:1),$variant.': unexpected JavaScript count');
    foreach($scripts as $script)newsletterFormAssert(str_contains($script->getAttribute('src'),substr(hash_file('sha256',dirname(__DIR__).'/public/assets/admin/newsletters.js'),0,12)),$variant.': stale asset version');
    if($variant==='new')newsletterFormAssert($xpath->query('//input[@name="source_template_id" and @value="5"]')->length===1,'New draft lost template source');
    if($variant==='queued')newsletterFormAssert($xpath->query('//input[@name="subject" and @disabled]')->length===1,'Queued subject became editable');
}
echo "Newsletter forms: signed original tenant, source template, navigation, locked queue and content-hashed JavaScript passed.\n";
